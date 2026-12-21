use axum::{
    extract::{Path, State},
    response::Response,
    Form,
};
use serde::Deserialize;
use tower_sessions::Session;

use crate::{
    auth::{redirect_with_error, redirect_with_status, require_verified},
    error::{AppError, AppResult},
    models::Contract,
    policies,
    state::AppState,
};

#[derive(Deserialize)]
pub struct CreateReviewForm {
    pub sentiment: String,
    pub comment: String,
}

pub async fn store(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
    Form(form): Form<CreateReviewForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = sqlx::query_as::<_, Contract>("SELECT * FROM contracts WHERE id = ?")
        .bind(contract_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Kontrak tidak ditemukan.".to_string()))?;

    if !policies::can_review_contract(&user, &contract) {
        return Err(AppError::Forbidden(
            "Review hanya dapat diberikan oleh pihak terkait setelah kontrak selesai.".to_string(),
        ));
    }

    let sentiment = form.sentiment.trim();
    let karma_delta: i64 = match sentiment {
        "positive" => 1,
        "neutral" => 0,
        "negative" => -1,
        _ => {
            return Ok(redirect_with_error(
                &session,
                &format!("/contracts/{contract_id}#reviews"),
                "Pilihan sentimen tidak valid.",
            )
            .await);
        }
    };

    let comment = form.comment.trim();
    if comment.chars().count() < 5 || comment.chars().count() > 2000 {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}#reviews"),
            "Komentar review wajib diisi (5–2000 karakter).",
        )
        .await);
    }

    let reviewee_id = if user.id == contract.client_id {
        contract.freelancer_id
    } else {
        contract.client_id
    };

    let mut tx = state.pool.begin().await?;

    let (already,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM reviews WHERE contract_id = ? AND reviewer_id = ?")
            .bind(contract.id)
            .bind(user.id)
            .fetch_one(&mut *tx)
            .await?;

    if already > 0 {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}#reviews"),
            "Anda sudah memberikan review untuk kontrak ini.",
        )
        .await);
    }

    sqlx::query(
        r#"
        INSERT INTO reviews (contract_id, reviewer_id, reviewee_id, sentiment, comment)
        VALUES (?, ?, ?, ?, ?)
        "#,
    )
    .bind(contract.id)
    .bind(user.id)
    .bind(reviewee_id)
    .bind(sentiment)
    .bind(comment)
    .execute(&mut *tx)
    .await?;

    if karma_delta != 0 {
        sqlx::query(
            "UPDATE users SET karma_score = karma_score + ?, updated_at = datetime('now') WHERE id = ?",
        )
        .bind(karma_delta)
        .bind(reviewee_id)
        .execute(&mut *tx)
        .await?;
    }

    tx.commit().await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}#reviews"),
        "Terima kasih! Review dan karma pengguna berhasil diperbarui.",
    )
    .await)
}
