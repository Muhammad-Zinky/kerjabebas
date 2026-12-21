use askama::Template;
use axum::{
    extract::{Path, State},
    response::Response,
};
use chrono::Utc;
use sqlx::FromRow;
use tower_sessions::Session;

use crate::{
    auth::{redirect_with_error, redirect_with_status, require_verified, take_flash, NavUser},
    error::{AppError, AppResult},
    fmt::{format_rupiah, is_http_url, render_template},
    models::{Contract, Job, Milestone, User},
    policies,
    state::AppState,
};

#[derive(FromRow)]
struct ContractListRow {
    id: i64,
    job_title: String,
    client_username: String,
    freelancer_username: String,
    agreed_amount: i64,
    milestones_count: i64,
    status: String,
}

pub struct ContractListView {
    pub id: i64,
    pub job_title: String,
    pub client_username: String,
    pub freelancer_username: String,
    pub amount_formatted: String,
    pub milestones_count: i64,
    pub status: String,
}

pub struct MilestoneView {
    pub index: usize,
    pub id: i64,
    pub title: String,
    pub description: Option<String>,
    pub amount_formatted: String,
    pub due_date: Option<String>,
    pub deliverable_url: Option<String>,
    pub deliverable_is_http: bool,
    pub has_payment_proof: bool,
    pub status: String,
    pub status_label: String,
    pub can_submit: bool,
}

#[derive(FromRow)]
struct ChatMessageRow {
    id: i64,
    sender_id: i64,
    sender_username: String,
    body: String,
    attachment_path: Option<String>,
    created_at: String,
}

pub struct ChatMessageView {
    pub id: i64,
    pub is_mine: bool,
    pub sender_username: String,
    pub body: String,
    pub attachment_url: Option<String>,
    pub created_at: String,
}

#[derive(FromRow)]
struct ReviewRow {
    reviewer_username: String,
    reviewee_username: String,
    sentiment: String,
    comment: String,
    created_at: String,
}

pub struct ContractReviewView {
    pub reviewer_username: String,
    pub reviewee_username: String,
    pub sentiment: String,
    pub comment: String,
    pub created_at: String,
}

#[derive(Template)]
#[template(path = "contracts/index.html")]
struct ContractsIndexTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    contracts: Vec<ContractListView>,
}

#[derive(Template)]
#[template(path = "contracts/show.html")]
struct ContractShowTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    contract_id: i64,
    contract_status: String,
    is_active: bool,
    job_title: String,
    client_username: String,
    freelancer_username: String,
    agreed_amount_fmt: String,
    total_milestones_fmt: String,
    approved_amount_fmt: String,
    paid_amount_fmt: String,
    is_client: bool,
    is_freelancer: bool,
    milestones: Vec<MilestoneView>,
    messages: Vec<ChatMessageView>,
    reviews: Vec<ContractReviewView>,
    can_review: bool,
    has_reviewed: bool,
    is_completed: bool,
}

#[derive(Template)]
#[template(path = "contracts/invoice.html")]
struct ContractInvoiceTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    contract_id: i64,
    invoice_code: String,
    print_date: String,
    job_title: String,
    client_name: String,
    client_username: String,
    client_email: String,
    freelancer_name: String,
    freelancer_username: String,
    freelancer_email: String,
    approved_milestones: Vec<MilestoneView>,
    total_approved_fmt: String,
    total_paid_fmt: String,
    balance_due_fmt: String,
}

pub async fn index(State(state): State<AppState>, session: Session) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    let (flash_status, flash_error) = take_flash(&session).await;

    let rows = if user.role == "admin" {
        sqlx::query_as::<_, ContractListRow>(
            r#"
            SELECT
                c.id, j.title AS job_title,
                cu.username AS client_username,
                fu.username AS freelancer_username,
                c.agreed_amount,
                (SELECT COUNT(*) FROM milestones m WHERE m.contract_id = c.id) AS milestones_count,
                c.status
            FROM contracts c
            JOIN jobs j ON j.id = c.job_id
            JOIN users cu ON cu.id = c.client_id
            JOIN users fu ON fu.id = c.freelancer_id
            ORDER BY c.id DESC
            "#,
        )
        .fetch_all(&state.pool)
        .await?
    } else {
        sqlx::query_as::<_, ContractListRow>(
            r#"
            SELECT
                c.id, j.title AS job_title,
                cu.username AS client_username,
                fu.username AS freelancer_username,
                c.agreed_amount,
                (SELECT COUNT(*) FROM milestones m WHERE m.contract_id = c.id) AS milestones_count,
                c.status
            FROM contracts c
            JOIN jobs j ON j.id = c.job_id
            JOIN users cu ON cu.id = c.client_id
            JOIN users fu ON fu.id = c.freelancer_id
            WHERE c.client_id = ? OR c.freelancer_id = ?
            ORDER BY c.id DESC
            "#,
        )
        .bind(user.id)
        .bind(user.id)
        .fetch_all(&state.pool)
        .await?
    };

    let contracts = rows
        .into_iter()
        .map(|r| ContractListView {
            id: r.id,
            job_title: r.job_title,
            client_username: r.client_username,
            freelancer_username: r.freelancer_username,
            amount_formatted: format_rupiah(r.agreed_amount),
            milestones_count: r.milestones_count,
            status: r.status,
        })
        .collect();

    render_template(ContractsIndexTemplate {
        active_nav: "contracts",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        contracts,
    })
}

pub async fn show(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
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

    if !policies::can_view_contract(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak memiliki akses ke kontrak ini.".to_string(),
        ));
    }

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE id = ?")
        .bind(contract.job_id)
        .fetch_one(&state.pool)
        .await?;
    let client = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(contract.client_id)
        .fetch_one(&state.pool)
        .await?;
    let freelancer = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(contract.freelancer_id)
        .fetch_one(&state.pool)
        .await?;
    let raw_milestones = sqlx::query_as::<_, Milestone>(
        "SELECT * FROM milestones WHERE contract_id = ? ORDER BY id ASC",
    )
    .bind(contract.id)
    .fetch_all(&state.pool)
    .await?;

    let total_milestones: i64 = raw_milestones.iter().map(|m| m.amount).sum();
    let approved_amount: i64 = raw_milestones
        .iter()
        .filter(|m| m.status == "approved")
        .map(|m| m.amount)
        .sum();
    let paid_amount: i64 = raw_milestones
        .iter()
        .filter(|m| m.status == "approved" && m.payment_proof_path.is_some())
        .map(|m| m.amount)
        .sum();

    let milestones = raw_milestones
        .into_iter()
        .enumerate()
        .map(|(i, m)| {
            let deliverable_is_http = m.deliverable_url.as_deref().is_some_and(is_http_url);
            let can_submit = matches!(m.status.as_str(), "pending" | "in_progress" | "revision");
            MilestoneView {
                index: i + 1,
                id: m.id,
                title: m.title,
                description: m.description,
                amount_formatted: format_rupiah(m.amount),
                due_date: m.due_date,
                deliverable_url: m.deliverable_url,
                deliverable_is_http,
                has_payment_proof: m.payment_proof_path.is_some(),
                status_label: m.status.replace('_', " "),
                status: m.status,
                can_submit,
            }
        })
        .collect();

    let is_client = policies::can_manage_milestones(&user, &contract);
    let is_freelancer = policies::can_submit_deliverable(&user, &contract);
    let is_active = contract.status == "active";
    let is_completed = contract.status == "completed";

    let raw_messages = sqlx::query_as::<_, ChatMessageRow>(
        r#"
        SELECT m.id, m.sender_id, u.username AS sender_username, m.body, m.attachment_path, m.created_at
        FROM messages m
        JOIN users u ON u.id = m.sender_id
        WHERE m.contract_id = ?
        ORDER BY m.id ASC
        "#,
    )
    .bind(contract.id)
    .fetch_all(&state.pool)
    .await?;

    let messages = raw_messages
        .into_iter()
        .map(|m| ChatMessageView {
            attachment_url: m
                .attachment_path
                .as_ref()
                .map(|_| format!("/contracts/{}/messages/{}/attachment", contract.id, m.id)),
            id: m.id,
            is_mine: m.sender_id == user.id,
            sender_username: m.sender_username,
            body: m.body,
            created_at: m.created_at,
        })
        .collect();

    let raw_reviews = sqlx::query_as::<_, ReviewRow>(
        r#"
        SELECT
            ru.username AS reviewer_username,
            eu.username AS reviewee_username,
            r.sentiment, r.comment, r.created_at
        FROM reviews r
        JOIN users ru ON ru.id = r.reviewer_id
        JOIN users eu ON eu.id = r.reviewee_id
        WHERE r.contract_id = ?
        ORDER BY r.id ASC
        "#,
    )
    .bind(contract.id)
    .fetch_all(&state.pool)
    .await?;

    let reviews = raw_reviews
        .into_iter()
        .map(|r| ContractReviewView {
            reviewer_username: r.reviewer_username,
            reviewee_username: r.reviewee_username,
            sentiment: r.sentiment,
            comment: r.comment,
            created_at: r.created_at,
        })
        .collect();

    let (already_reviewed,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM reviews WHERE contract_id = ? AND reviewer_id = ?")
            .bind(contract.id)
            .bind(user.id)
            .fetch_one(&state.pool)
            .await?;

    let has_reviewed = already_reviewed > 0;
    let can_review = policies::can_review_contract(&user, &contract) && !has_reviewed;

    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(ContractShowTemplate {
        active_nav: "contracts",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        contract_id: contract.id,
        contract_status: contract.status,
        is_active,
        job_title: job.title,
        client_username: client.username,
        freelancer_username: freelancer.username,
        agreed_amount_fmt: format_rupiah(contract.agreed_amount),
        total_milestones_fmt: format_rupiah(total_milestones),
        approved_amount_fmt: format_rupiah(approved_amount),
        paid_amount_fmt: format_rupiah(paid_amount),
        is_client,
        is_freelancer,
        milestones,
        messages,
        reviews,
        can_review,
        has_reviewed,
        is_completed,
    })
}

pub async fn invoice(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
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

    if !policies::can_view_contract(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak memiliki akses ke invoice ini.".to_string(),
        ));
    }

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE id = ?")
        .bind(contract.job_id)
        .fetch_one(&state.pool)
        .await?;
    let client = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(contract.client_id)
        .fetch_one(&state.pool)
        .await?;
    let freelancer = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(contract.freelancer_id)
        .fetch_one(&state.pool)
        .await?;
    let raw_milestones = sqlx::query_as::<_, Milestone>(
        "SELECT * FROM milestones WHERE contract_id = ? AND status = 'approved' ORDER BY id ASC",
    )
    .bind(contract.id)
    .fetch_all(&state.pool)
    .await?;

    let total_approved: i64 = raw_milestones.iter().map(|m| m.amount).sum();
    let total_paid: i64 = raw_milestones
        .iter()
        .filter(|m| m.payment_proof_path.is_some())
        .map(|m| m.amount)
        .sum();
    let balance_due = (total_approved - total_paid).max(0);

    let approved_milestones = raw_milestones
        .into_iter()
        .enumerate()
        .map(|(i, m)| MilestoneView {
            index: i + 1,
            id: m.id,
            title: m.title,
            description: m.description,
            amount_formatted: format_rupiah(m.amount),
            due_date: m.due_date,
            deliverable_url: None,
            deliverable_is_http: false,
            has_payment_proof: m.payment_proof_path.is_some(),
            status_label: m.status.replace('_', " "),
            status: m.status,
            can_submit: false,
        })
        .collect();

    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(ContractInvoiceTemplate {
        active_nav: "contracts",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        contract_id: contract.id,
        invoice_code: format!("#KB-{:05}", contract.id),
        print_date: Utc::now().format("%d %b %Y").to_string(),
        job_title: job.title,
        client_name: client.name,
        client_username: client.username,
        client_email: client.email,
        freelancer_name: freelancer.name,
        freelancer_username: freelancer.username,
        freelancer_email: freelancer.email,
        approved_milestones,
        total_approved_fmt: format_rupiah(total_approved),
        total_paid_fmt: format_rupiah(total_paid),
        balance_due_fmt: format_rupiah(balance_due),
    })
}

pub async fn complete(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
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

    if !policies::can_manage_milestones(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak menyelesaikan kontrak ini.".to_string(),
        ));
    }

    if contract.status != "active" {
        return Ok(redirect_with_error(
            &session,
            &format!("/contracts/{contract_id}"),
            "Hanya kontrak aktif yang dapat diselesaikan.",
        )
        .await);
    }

    sqlx::query(
        "UPDATE contracts SET status = 'completed', completed_at = datetime('now'), updated_at = datetime('now') WHERE id = ?",
    )
    .bind(contract.id)
    .execute(&state.pool)
    .await?;

    sqlx::query("UPDATE jobs SET status = 'closed', updated_at = datetime('now') WHERE id = ?")
        .bind(contract.job_id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}"),
        "Kontrak ditandai selesai.",
    )
    .await)
}
