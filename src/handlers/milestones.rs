use axum::{
    body::Body,
    extract::{Multipart, Path, State},
    http::{header, StatusCode},
    response::{IntoResponse, Response},
    Form,
};
use serde::Deserialize;
use tokio::fs;
use tokio_util::io::ReaderStream;
use tower_sessions::Session;
use uuid::Uuid;

use crate::{
    auth::{redirect_with_error, redirect_with_status, require_verified},
    error::{AppError, AppResult},
    fmt::is_http_url,
    models::{Contract, Milestone},
    policies,
    state::AppState,
};

#[derive(Deserialize)]
pub struct CreateMilestoneForm {
    pub title: String,
    pub description: Option<String>,
    pub amount: i64,
    pub due_date: Option<String>,
}

#[derive(Deserialize)]
pub struct ReviewMilestoneForm {
    pub decision: String,
}

const ALLOWED_DELIVERABLE_EXT: &[&str] = &[
    "pdf", "zip", "png", "jpg", "jpeg", "webp", "txt", "md", "doc", "docx", "xls", "xlsx",
];
const ALLOWED_PROOF_EXT: &[&str] = &["jpg", "jpeg", "png", "webp", "pdf"];
const MAX_UPLOAD_BYTES: usize = 10 * 1024 * 1024; // 10MB

pub async fn store(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
    Form(form): Form<CreateMilestoneForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_manage_milestones(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak menambahkan milestone pada kontrak ini.".to_string(),
        ));
    }

    if contract.status != "active" {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Milestone hanya dapat ditambahkan pada kontrak aktif.",
        )
        .await);
    }

    let title = form.title.trim();
    if title.len() < 3 || form.amount < 1000 {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Judul minimal 3 karakter dan nominal minimal Rp 1.000.",
        )
        .await);
    }

    let description = form.description.map(|s| s.trim().to_string()).filter(|s| !s.is_empty());
    let due_date = form.due_date.map(|s| s.trim().to_string()).filter(|s| !s.is_empty());

    sqlx::query(
        r#"
        INSERT INTO milestones (contract_id, title, description, amount, due_date, status)
        VALUES (?, ?, ?, ?, ?, 'pending')
        "#,
    )
    .bind(contract.id)
    .bind(title)
    .bind(&description)
    .bind(form.amount)
    .bind(&due_date)
    .execute(&state.pool)
    .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Milestone baru berhasil ditambahkan.",
    )
    .await)
}

pub async fn start(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_submit_deliverable(&user, &contract) {
        return Err(AppError::Forbidden(
            "Hanya Freelancer terkait yang dapat memulai milestone.".to_string(),
        ));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    if milestone.status != "pending" {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Hanya milestone berstatus pending yang dapat dimulai.",
        )
        .await);
    }

    sqlx::query("UPDATE milestones SET status = 'in_progress', updated_at = datetime('now') WHERE id = ?")
        .bind(milestone.id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Milestone dimulai.",
    )
    .await)
}

pub async fn submit_deliverable(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
    mut multipart: Multipart,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_submit_deliverable(&user, &contract) {
        return Err(AppError::Forbidden(
            "Hanya Freelancer terkait yang dapat mengirim deliverable.".to_string(),
        ));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    if !matches!(milestone.status.as_str(), "pending" | "in_progress" | "revision") {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Milestone tidak berada pada status yang menerima deliverable.",
        )
        .await);
    }

    let mut deliverable_url: Option<String> = None;
    let mut uploaded_path: Option<String> = None;

    while let Some(field) = multipart.next_field().await.map_err(AppError::internal)? {
        let name = field.name().unwrap_or_default().to_string();
        if name == "deliverable_url" {
            let text = field.text().await.map_err(AppError::internal)?;
            let trimmed = text.trim();
            if !trimmed.is_empty() {
                if !is_http_url(trimmed) {
                    return Ok(redirect_with_error(
                        &session,
                        &format!("/contracts/{contract_id}"),
                        "URL deliverable harus diawali http:// atau https://.",
                    )
                    .await);
                }
                deliverable_url = Some(trimmed.to_string());
            }
        } else if name == "deliverable_file" {
            let orig_name = field.file_name().unwrap_or_default().to_string();
            if orig_name.is_empty() {
                continue;
            }
            let ext = file_extension(&orig_name);
            if !ALLOWED_DELIVERABLE_EXT.contains(&ext.as_str()) {
                return Ok(redirect_with_error(
                    &session,
                    &format!("/contracts/{contract_id}"),
                    "Ekstensi file deliverable tidak didukung.",
                )
                .await);
            }
            let bytes = field.bytes().await.map_err(AppError::internal)?;
            if bytes.is_empty() {
                continue;
            }
            if bytes.len() > MAX_UPLOAD_BYTES {
                return Ok(redirect_with_error(
                    &session,
                    &format!("/contracts/{contract_id}"),
                    "Ukuran file maksimal 10MB.",
                )
                .await);
            }

            let rel_path = format!("deliverables/{}/{}", contract_id, format!("{}.{}", Uuid::new_v4(), ext));
            let full_path = state.storage_dir.join(&rel_path);
            if let Some(parent) = full_path.parent() {
                fs::create_dir_all(parent).await?;
            }
            fs::write(&full_path, &bytes).await?;
            uploaded_path = Some(rel_path);
        }
    }

    let final_value = uploaded_path.or(deliverable_url);
    let Some(val) = final_value else {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Masukkan URL deliverable atau unggah file hasil kerja.",
        )
        .await);
    };

    sqlx::query(
        "UPDATE milestones SET deliverable_url = ?, status = 'in_review', updated_at = datetime('now') WHERE id = ?",
    )
    .bind(&val)
    .bind(milestone.id)
    .execute(&state.pool)
    .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Hasil kerja berhasil dikirim untuk direview Client.",
    )
    .await)
}

pub async fn review(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
    Form(form): Form<ReviewMilestoneForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_manage_milestones(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak mereview milestone ini.".to_string(),
        ));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    if milestone.status != "in_review" {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Hanya milestone berstatus in_review yang dapat direview.",
        )
        .await);
    }

    let (new_status, msg) = if form.decision == "approve" {
        (
            "approved",
            "Milestone disetujui! Anda kini dapat mengunggah bukti transfer P2P.",
        )
    } else if form.decision == "revision" {
        ("revision", "Permintaan revisi telah dikirim ke Freelancer.")
    } else {
        return Err(AppError::BadRequest("Keputusan review tidak valid.".to_string()));
    };

    sqlx::query("UPDATE milestones SET status = ?, updated_at = datetime('now') WHERE id = ?")
        .bind(new_status)
        .bind(milestone.id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(&session, &format!("/contracts/{contract_id}"), msg).await)
}

pub async fn upload_payment_proof(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
    mut multipart: Multipart,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_manage_milestones(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak mengunggah bukti bayar.".to_string(),
        ));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    if milestone.status != "approved" {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Bukti transfer hanya dapat diunggah untuk milestone yang sudah approved.",
        )
        .await);
    }

    let mut uploaded_path: Option<String> = None;

    while let Some(field) = multipart.next_field().await.map_err(AppError::internal)? {
        if field.name() != Some("payment_proof") {
            continue;
        }
        let orig_name = field.file_name().unwrap_or_default().to_string();
        let ext = file_extension(&orig_name);
        if !ALLOWED_PROOF_EXT.contains(&ext.as_str()) {
            return Ok(redirect_with_error(
                &session,
                &format!("/contracts/{contract_id}"),
                "Bukti transfer harus berupa file JPG, PNG, WEBP, atau PDF.",
            )
            .await);
        }
        let bytes = field.bytes().await.map_err(AppError::internal)?;
        if bytes.is_empty() || bytes.len() > MAX_UPLOAD_BYTES {
            return Ok(redirect_with_error(
                &session,
                &format!("/contracts/{contract_id}"),
                "Ukuran file tidak valid (maks. 10MB).",
            )
            .await);
        }

        let rel_path = format!("payment-proofs/{}/{}.{}", contract_id, Uuid::new_v4(), ext);
        let full_path = state.storage_dir.join(&rel_path);
        if let Some(parent) = full_path.parent() {
            fs::create_dir_all(parent).await?;
        }
        fs::write(&full_path, &bytes).await?;
        uploaded_path = Some(rel_path);
        break;
    }

    let Some(new_path) = uploaded_path else {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "File bukti transfer wajib diunggah.",
        )
        .await);
    };

    sqlx::query(
        "UPDATE milestones SET payment_proof_path = ?, updated_at = datetime('now') WHERE id = ?",
    )
    .bind(&new_path)
    .bind(milestone.id)
    .execute(&state.pool)
    .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Bukti transfer P2P berhasil diunggah.",
    )
    .await)
}

pub async fn view_payment_proof(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_view_contract(&user, &contract) {
        return Err(AppError::Forbidden("Akses ditolak.".to_string()));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    let rel_path = milestone
        .payment_proof_path
        .ok_or_else(|| AppError::NotFound("Bukti transfer tidak ditemukan.".to_string()))?;

    stream_stored_file(&state, &rel_path).await
}

pub async fn view_deliverable(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, milestone_id)): Path<(i64, i64)>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_view_contract(&user, &contract) {
        return Err(AppError::Forbidden("Akses ditolak.".to_string()));
    }
    let milestone = fetch_milestone(&state, contract_id, milestone_id).await?;
    let rel_path = milestone
        .deliverable_url
        .filter(|p| !is_http_url(p))
        .ok_or_else(|| AppError::NotFound("File deliverable tidak ditemukan.".to_string()))?;

    stream_stored_file(&state, &rel_path).await
}

async fn fetch_contract(state: &AppState, contract_id: i64) -> AppResult<Contract> {
    sqlx::query_as::<_, Contract>("SELECT * FROM contracts WHERE id = ?")
        .bind(contract_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Kontrak tidak ditemukan.".to_string()))
}

async fn fetch_milestone(
    state: &AppState,
    contract_id: i64,
    milestone_id: i64,
) -> AppResult<Milestone> {
    sqlx::query_as::<_, Milestone>("SELECT * FROM milestones WHERE id = ? AND contract_id = ?")
        .bind(milestone_id)
        .bind(contract_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Milestone tidak ditemukan.".to_string()))
}

fn file_extension(name: &str) -> String {
    name.rsplit('.')
        .next()
        .unwrap_or("")
        .to_ascii_lowercase()
}

async fn stream_stored_file(state: &AppState, rel_path: &str) -> AppResult<Response> {
    let full_path = state.storage_dir.join(rel_path);
    let file = fs::File::open(&full_path)
        .await
        .map_err(|_| AppError::NotFound("File tidak ditemukan di server.".to_string()))?;

    let mime = mime_guess::from_path(&full_path)
        .first_or_octet_stream()
        .to_string();
    let stream = ReaderStream::new(file);
    let body = Body::from_stream(stream);

    Ok((
        StatusCode::OK,
        [(header::CONTENT_TYPE, mime)],
        body,
    )
        .into_response())
}
