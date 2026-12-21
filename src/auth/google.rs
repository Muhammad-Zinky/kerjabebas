use axum::{
    extract::{Query, State},
    response::{IntoResponse, Redirect, Response},
};
use rand::Rng;
use serde::Deserialize;
use tower_sessions::Session;

use crate::{
    auth::{redirect_with_error, redirect_with_status, SESSION_GOOGLE_ROLE, SESSION_GOOGLE_STATE, SESSION_USER_ID},
    error::AppResult,
    models::User,
    state::AppState,
};

#[derive(Deserialize)]
pub struct GoogleRedirectQuery {
    pub role: Option<String>,
}

#[derive(Deserialize)]
pub struct GoogleCallbackQuery {
    pub code: Option<String>,
    pub state: Option<String>,
    pub error: Option<String>,
}

#[derive(Deserialize)]
struct GoogleTokenResponse {
    access_token: Option<String>,
}

#[derive(Deserialize)]
struct GoogleUserInfo {
    sub: Option<String>,
    email: Option<String>,
    name: Option<String>,
    email_verified: Option<bool>,
}

pub async fn redirect(
    State(state): State<AppState>,
    session: Session,
    Query(query): Query<GoogleRedirectQuery>,
) -> Response {
    if !state.google.is_configured() {
        return redirect_with_error(
            &session,
            "/login",
            "Konfigurasi Google OAuth (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET) belum diatur di .env.",
        )
        .await;
    }

    let oauth_state: String = rand::rng()
        .sample_iter(&rand::distr::Alphanumeric)
        .take(40)
        .map(char::from)
        .collect();

    let _ = session.insert(SESSION_GOOGLE_STATE, &oauth_state).await;

    if let Some(role) = query.role {
        if role == "client" || role == "freelancer" {
            let _ = session.insert(SESSION_GOOGLE_ROLE, role).await;
        }
    }

    let params = [
        ("client_id", state.google.client_id.as_str()),
        ("redirect_uri", state.google.redirect_uri.as_str()),
        ("response_type", "code"),
        ("scope", "openid email profile"),
        ("state", oauth_state.as_str()),
        ("prompt", "select_account"),
    ];

    let url = reqwest::Url::parse_with_params(
        "https://accounts.google.com/o/oauth2/v2/auth",
        &params,
    )
    .map(|u| u.to_string())
    .unwrap_or_else(|_| "/login".to_string());

    Redirect::to(&url).into_response()
}

pub async fn callback(
    State(state): State<AppState>,
    session: Session,
    Query(query): Query<GoogleCallbackQuery>,
) -> AppResult<Response> {
    let expected_state: Option<String> = session
        .remove(SESSION_GOOGLE_STATE)
        .await
        .ok()
        .flatten();
    let role: String = session
        .remove(SESSION_GOOGLE_ROLE)
        .await
        .ok()
        .flatten()
        .unwrap_or_else(|| "freelancer".to_string());

    let provided_state = query.state.unwrap_or_default();
    if expected_state.as_deref() != Some(provided_state.as_str()) || provided_state.is_empty() {
        return Ok(redirect_with_error(
            &session,
            "/login",
            "Sesi login Google tidak valid atau kedaluwarsa. Silakan coba lagi.",
        )
        .await);
    }

    if query.error.is_some() {
        return Ok(redirect_with_error(&session, "/login", "Autentikasi Google dibatalkan.").await);
    }

    let Some(code) = query.code else {
        return Ok(redirect_with_error(&session, "/login", "Kode autentikasi Google tidak ditemukan.").await);
    };

    let token_res = state
        .http_client
        .post("https://oauth2.googleapis.com/token")
        .form(&[
            ("code", code.as_str()),
            ("client_id", state.google.client_id.as_str()),
            ("client_secret", state.google.client_secret.as_str()),
            ("redirect_uri", state.google.redirect_uri.as_str()),
            ("grant_type", "authorization_code"),
        ])
        .send()
        .await;

    let token_body: Option<GoogleTokenResponse> = match token_res {
        Ok(res) if res.status().is_success() => res.json().await.ok(),
        _ => None,
    };

    let Some(access_token) = token_body.and_then(|t| t.access_token) else {
        return Ok(redirect_with_error(&session, "/login", "Gagal menukarkan token dengan Google.").await);
    };

    let user_res = state
        .http_client
        .get("https://openidconnect.googleapis.com/v1/userinfo")
        .bearer_auth(access_token)
        .send()
        .await;

    let google_user: Option<GoogleUserInfo> = match user_res {
        Ok(res) if res.status().is_success() => res.json().await.ok(),
        _ => None,
    };

    let Some(info) = google_user else {
        return Ok(redirect_with_error(&session, "/login", "Gagal mengambil data profil dari Google.").await);
    };

    let google_id = info.sub.unwrap_or_default();
    let email = info.email.unwrap_or_default().trim().to_lowercase();
    if google_id.is_empty() || email.is_empty() {
        return Ok(redirect_with_error(&session, "/login", "Data email dari akun Google tidak tersedia.").await);
    }

    let existing = sqlx::query_as::<_, User>(
        "SELECT * FROM users WHERE google_id = ? OR lower(email) = ? LIMIT 1",
    )
    .bind(&google_id)
    .bind(&email)
    .fetch_optional(&state.pool)
    .await?;

    if let Some(user) = existing {
        if user.google_id.is_none() {
            sqlx::query("UPDATE users SET google_id = ?, updated_at = datetime('now') WHERE id = ?")
                .bind(&google_id)
                .bind(user.id)
                .execute(&state.pool)
                .await?;
        }
        if !user.is_verified() && info.email_verified.unwrap_or(false) {
            sqlx::query("UPDATE users SET email_verified_at = datetime('now'), updated_at = datetime('now') WHERE id = ?")
                .bind(user.id)
                .execute(&state.pool)
                .await?;
        }

        session.cycle_id().await.ok();
        let _ = session.insert(SESSION_USER_ID, user.id).await;
        return Ok(redirect_with_status(&session, "/", "Berhasil masuk dengan Google.").await);
    }

    let username = generate_unique_username(&state.pool, &email).await?;
    let name = info
        .name
        .filter(|n| !n.trim().is_empty())
        .unwrap_or_else(|| email.split('@').next().unwrap_or("User").to_string());
    let role = if role == "client" { "client" } else { "freelancer" };
    let verified_at = if info.email_verified.unwrap_or(false) {
        Some(chrono::Utc::now().format("%Y-%m-%d %H:%M:%S").to_string())
    } else {
        None
    };

    let result = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, google_id, email_verified_at, password, role, karma_score, daily_quota_remaining)
        VALUES (?, ?, ?, ?, ?, NULL, ?, 0, 5)
        "#,
    )
    .bind(&name)
    .bind(&username)
    .bind(&email)
    .bind(&google_id)
    .bind(&verified_at)
    .bind(role)
    .execute(&state.pool)
    .await?;

    session.cycle_id().await.ok();
    let _ = session.insert(SESSION_USER_ID, result.last_insert_rowid()).await;

    Ok(redirect_with_status(&session, "/", "Akun berhasil dibuat menggunakan Google.").await)
}

async fn generate_unique_username(pool: &sqlx::SqlitePool, email: &str) -> AppResult<String> {
    let prefix = email.split('@').next().unwrap_or("user");
    let mut base: String = prefix
        .chars()
        .map(|c| {
            let l = c.to_ascii_lowercase();
            if l.is_ascii_alphanumeric() || l == '_' || l == '-' {
                l
            } else {
                '_'
            }
        })
        .collect();
    base = base.trim_matches('_').chars().take(24).collect();
    if base.is_empty() {
        base = "user".to_string();
    }

    let mut candidate = base.clone();
    let mut counter = 1u32;
    loop {
        let count: (i64,) = sqlx::query_as("SELECT COUNT(*) FROM users WHERE username = ?")
            .bind(&candidate)
            .fetch_one(pool)
            .await?;
        if count.0 == 0 {
            return Ok(candidate);
        }
        candidate = format!("{base}_{counter}");
        counter += 1;
    }
}
