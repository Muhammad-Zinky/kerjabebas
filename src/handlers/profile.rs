use askama::Template;
use axum::{
    extract::{Path, State},
    response::Response,
    Form,
};
use serde::Deserialize;
use sqlx::FromRow;
use tower_sessions::Session;

use crate::{
    auth::{current_user, redirect_with_status, require_verified, take_flash, NavUser},
    error::{AppError, AppResult},
    fmt::{format_date_iso, format_rupiah, render_template},
    models::{PortfolioLinks, User},
    state::AppState,
};

#[derive(FromRow)]
struct CompletedContractRow {
    id: i64,
    job_title: String,
    partner_username: String,
    agreed_amount: i64,
    completed_at: Option<String>,
}

struct CompletedContractView {
    id: i64,
    job_title: String,
    partner_username: String,
    amount_formatted: String,
    completed_date: String,
}

#[derive(Template)]
#[template(path = "profile/show.html")]
struct ProfileShowTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    profile: User,
    is_own_profile: bool,
    joined_date: String,
    is_verified: bool,
    is_freelancer: bool,
    links: Vec<(String, String)>,
    completed_contracts: Vec<CompletedContractView>,
}

#[derive(Template)]
#[template(path = "profile/edit.html")]
struct ProfileEditTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    profile: User,
    github: String,
    linkedin: String,
    website: String,
}

#[derive(Deserialize)]
pub struct UpdateProfileForm {
    pub name: String,
    pub bio: Option<String>,
    pub github: Option<String>,
    pub linkedin: Option<String>,
    pub website: Option<String>,
}

pub async fn show(
    State(state): State<AppState>,
    session: Session,
    Path(username): Path<String>,
) -> AppResult<Response> {
    let viewer = current_user(&session, &state.pool).await?;
    let profile = sqlx::query_as::<_, User>("SELECT * FROM users WHERE username = ?")
        .bind(&username)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Pengguna tidak ditemukan.".to_string()))?;

    let rows = sqlx::query_as::<_, CompletedContractRow>(
        r#"
        SELECT
            c.id,
            j.title AS job_title,
            CASE WHEN c.client_id = ? THEN fu.username ELSE cu.username END AS partner_username,
            c.agreed_amount,
            c.completed_at
        FROM contracts c
        JOIN jobs j ON j.id = c.job_id
        JOIN users cu ON cu.id = c.client_id
        JOIN users fu ON fu.id = c.freelancer_id
        WHERE c.status = 'completed' AND (c.client_id = ? OR c.freelancer_id = ?)
        ORDER BY c.completed_at DESC, c.id DESC
        "#,
    )
    .bind(profile.id)
    .bind(profile.id)
    .bind(profile.id)
    .fetch_all(&state.pool)
    .await?;

    let completed_contracts = rows
        .into_iter()
        .map(|r| CompletedContractView {
            id: r.id,
            job_title: r.job_title,
            partner_username: r.partner_username,
            amount_formatted: format_rupiah(r.agreed_amount),
            completed_date: r
                .completed_at
                .as_deref()
                .map(format_date_iso)
                .unwrap_or_else(|| "-".to_string()),
        })
        .collect();

    let links = PortfolioLinks::from_json(profile.portfolio_links.as_deref()).non_empty_pairs();
    let is_own_profile = viewer.as_ref().is_some_and(|v| v.id == profile.id);
    let joined_date = format_date_iso(&profile.created_at);
    let is_verified = profile.is_verified();
    let is_freelancer = profile.is_freelancer();
    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(ProfileShowTemplate {
        active_nav: "",
        user: viewer.as_ref().map(NavUser::from),
        flash_status,
        flash_error,
        profile,
        is_own_profile,
        joined_date,
        is_verified,
        is_freelancer,
        links,
        completed_contracts,
    })
}

pub async fn edit(State(state): State<AppState>, session: Session) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let links = PortfolioLinks::from_json(user.portfolio_links.as_deref());
    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(ProfileEditTemplate {
        active_nav: "",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        profile: user,
        github: links.github.unwrap_or_default(),
        linkedin: links.linkedin.unwrap_or_default(),
        website: links.website.unwrap_or_default(),
    })
}

pub async fn update(
    State(state): State<AppState>,
    session: Session,
    Form(form): Form<UpdateProfileForm>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let name = form.name.trim().to_string();
    if name.is_empty() {
        return Err(AppError::BadRequest("Nama tidak boleh kosong.".to_string()));
    }

    let links = PortfolioLinks {
        github: form.github.map(|s| s.trim().to_string()).filter(|s| !s.is_empty()),
        linkedin: form.linkedin.map(|s| s.trim().to_string()).filter(|s| !s.is_empty()),
        website: form.website.map(|s| s.trim().to_string()).filter(|s| !s.is_empty()),
    };
    let links_json = serde_json::to_string(&links).map_err(AppError::internal)?;
    let bio = form.bio.map(|s| s.trim().to_string()).filter(|s| !s.is_empty());

    sqlx::query(
        "UPDATE users SET name = ?, bio = ?, portfolio_links = ?, updated_at = datetime('now') WHERE id = ?",
    )
    .bind(&name)
    .bind(&bio)
    .bind(&links_json)
    .bind(user.id)
    .execute(&state.pool)
    .await?;

    Ok(redirect_with_status(
        &session,
        &format!("/u/{}", user.username),
        "Profil berhasil diperbarui.",
    )
    .await)
}
