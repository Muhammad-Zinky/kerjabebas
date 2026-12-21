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
    models::{Job, Proposal},
    policies,
    state::AppState,
};

#[derive(Deserialize)]
pub struct CreateProposalForm {
    pub bid_amount: i64,
    pub estimated_days: i64,
    pub cover_letter: String,
}

#[derive(Deserialize)]
pub struct UpdateProposalStatusForm {
    pub status: String,
}

pub async fn store(
    State(state): State<AppState>,
    session: Session,
    Path(slug): Path<String>,
    Form(form): Form<CreateProposalForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE slug = ?")
        .bind(&slug)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Lowongan tidak ditemukan.".to_string()))?;

    if !policies::can_create_proposal(&user, &job) {
        return Err(AppError::Forbidden(
            "Anda tidak dapat mengirim proposal untuk lowongan ini.".to_string(),
        ));
    }

    let cover_letter = form.cover_letter.trim();
    if cover_letter.len() < 20 || form.bid_amount < 1000 || form.estimated_days < 1 {
        return Ok(redirect_with_error(
            &session,
            &format!("/jobs/{}", job.slug),
            "Cover letter minimal 20 karakter, penawaran min Rp 1.000, dan estimasi min 1 hari.",
        )
        .await);
    }

    let mut tx = state.pool.begin().await?;

    let (quota,): (i64,) =
        sqlx::query_as("SELECT daily_quota_remaining FROM users WHERE id = ?")
            .bind(user.id)
            .fetch_one(&mut *tx)
            .await?;

    if quota <= 0 {
        return Ok(redirect_with_error(
            &session,
            &format!("/jobs/{}", job.slug),
            "Kuota lamaran harian Anda (5/hari) sudah habis. Kuota akan direset pukul 00:00.",
        )
        .await);
    }

    let (already,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM proposals WHERE job_id = ? AND freelancer_id = ?")
            .bind(job.id)
            .bind(user.id)
            .fetch_one(&mut *tx)
            .await?;

    if already > 0 {
        return Ok(redirect_with_error(
            &session,
            &format!("/jobs/{}", job.slug),
            "Anda sudah mengirim proposal untuk lowongan ini.",
        )
        .await);
    }

    sqlx::query(
        r#"
        INSERT INTO proposals (job_id, freelancer_id, cover_letter, bid_amount, estimated_days, status)
        VALUES (?, ?, ?, ?, ?, 'submitted')
        "#,
    )
    .bind(job.id)
    .bind(user.id)
    .bind(cover_letter)
    .bind(form.bid_amount)
    .bind(form.estimated_days)
    .execute(&mut *tx)
    .await?;

    sqlx::query("UPDATE users SET daily_quota_remaining = daily_quota_remaining - 1 WHERE id = ?")
        .bind(user.id)
        .execute(&mut *tx)
        .await?;

    tx.commit().await?;

    Ok(redirect_with_status(
        &session,
        &format!("/jobs/{}", job.slug),
        "Proposal berhasil dikirim. Kuota harian berkurang 1.",
    )
    .await)
}

pub async fn update_status(
    State(state): State<AppState>,
    session: Session,
    Path(proposal_id): Path<i64>,
    Form(form): Form<UpdateProposalStatusForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let proposal = sqlx::query_as::<_, Proposal>("SELECT * FROM proposals WHERE id = ?")
        .bind(proposal_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Proposal tidak ditemukan.".to_string()))?;

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE id = ?")
        .bind(proposal.job_id)
        .fetch_one(&state.pool)
        .await?;

    if !policies::can_shortlist_proposal(&user, &job) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak mengubah status proposal ini.".to_string(),
        ));
    }

    let new_status = match form.status.as_str() {
        "shortlisted" => "shortlisted",
        "rejected" => "rejected",
        _ => "submitted",
    };

    sqlx::query("UPDATE proposals SET status = ?, updated_at = datetime('now') WHERE id = ?")
        .bind(new_status)
        .bind(proposal.id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/jobs/{}", job.slug),
        format!("Status proposal diperbarui menjadi {new_status}."),
    )
    .await)
}

pub async fn accept(
    State(state): State<AppState>,
    session: Session,
    Path(proposal_id): Path<i64>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let proposal = sqlx::query_as::<_, Proposal>("SELECT * FROM proposals WHERE id = ?")
        .bind(proposal_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Proposal tidak ditemukan.".to_string()))?;

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE id = ?")
        .bind(proposal.job_id)
        .fetch_one(&state.pool)
        .await?;

    if !policies::can_accept_proposal(&user, &job, &proposal) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak menerima proposal ini.".to_string(),
        ));
    }

    let mut tx = state.pool.begin().await?;

    let (existing_contract,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM contracts WHERE job_id = ?")
            .bind(job.id)
            .fetch_one(&mut *tx)
            .await?;

    if existing_contract > 0 {
        return Ok(redirect_with_error(
            &session,
            &format!("/jobs/{}", job.slug),
            "Lowongan ini sudah memiliki kontrak aktif.",
        )
        .await);
    }

    sqlx::query("UPDATE proposals SET status = 'accepted', updated_at = datetime('now') WHERE id = ?")
        .bind(proposal.id)
        .execute(&mut *tx)
        .await?;

    sqlx::query(
        r#"
        UPDATE proposals
        SET status = 'rejected', updated_at = datetime('now')
        WHERE job_id = ? AND id != ? AND status IN ('submitted', 'shortlisted')
        "#,
    )
    .bind(job.id)
    .bind(proposal.id)
    .execute(&mut *tx)
    .await?;

    sqlx::query("UPDATE jobs SET status = 'in_progress', updated_at = datetime('now') WHERE id = ?")
        .bind(job.id)
        .execute(&mut *tx)
        .await?;

    let res = sqlx::query(
        r#"
        INSERT INTO contracts (job_id, client_id, freelancer_id, agreed_amount, status)
        VALUES (?, ?, ?, ?, 'active')
        "#,
    )
    .bind(job.id)
    .bind(job.client_id)
    .bind(proposal.freelancer_id)
    .bind(proposal.bid_amount)
    .execute(&mut *tx)
    .await?;

    let contract_id = res.last_insert_rowid();
    tx.commit().await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Proposal diterima! Kontrak kerja telah dibuat.",
    )
    .await)
}
