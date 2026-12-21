use askama::Template;
use axum::{
    extract::State,
    response::{IntoResponse, Redirect, Response},
    Form,
};
use serde::Deserialize;
use tower_sessions::Session;

use crate::{
    auth::{
        current_user, hash_password, redirect_with_error, redirect_with_status, require_user,
        take_flash, verify_password, NavUser, SESSION_USER_ID,
    },
    error::AppResult,
    fmt::render_template,
    models::User,
    state::AppState,
};

#[derive(Template)]
#[template(path = "auth/login.html")]
struct LoginTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    old_email: String,
}

#[derive(Template)]
#[template(path = "auth/register.html")]
struct RegisterTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    old_name: String,
    old_username: String,
    old_email: String,
    old_role: String,
}

#[derive(Template)]
#[template(path = "auth/verify_email.html")]
struct VerifyEmailTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
}

#[derive(Deserialize)]
pub struct LoginForm {
    pub email: String,
    pub password: String,
}

#[derive(Deserialize)]
pub struct RegisterForm {
    pub name: String,
    pub username: String,
    pub email: String,
    pub role: String,
    pub password: String,
    pub password_confirmation: String,
}

pub async fn show_login(State(state): State<AppState>, session: Session) -> AppResult<Response> {
    if current_user(&session, &state.pool).await?.is_some() {
        return Ok(Redirect::to("/").into_response());
    }
    let (flash_status, flash_error) = take_flash(&session).await;
    render_template(LoginTemplate {
        active_nav: "login",
        user: None,
        flash_status,
        flash_error,
        old_email: String::new(),
    })
}

pub async fn login(
    State(state): State<AppState>,
    session: Session,
    Form(form): Form<LoginForm>,
) -> AppResult<Response> {
    let email = form.email.trim().to_lowercase();
    let user = sqlx::query_as::<_, User>("SELECT * FROM users WHERE lower(email) = ?")
        .bind(&email)
        .fetch_optional(&state.pool)
        .await?;

    let valid = match &user {
        Some(u) => u
            .password
            .as_deref()
            .is_some_and(|hash| verify_password(&form.password, hash)),
        None => false,
    };

    if !valid {
        return render_template(LoginTemplate {
            active_nav: "login",
            user: None,
            flash_status: None,
            flash_error: Some("Email atau password tidak sesuai.".to_string()),
            old_email: email,
        });
    }

    let user = user.unwrap();
    session.cycle_id().await.ok();
    session
        .insert(SESSION_USER_ID, user.id)
        .await
        .map_err(crate::error::AppError::internal)?;

    Ok(Redirect::to("/").into_response())
}

pub async fn show_register(
    State(state): State<AppState>,
    session: Session,
) -> AppResult<Response> {
    if current_user(&session, &state.pool).await?.is_some() {
        return Ok(Redirect::to("/").into_response());
    }
    let (flash_status, flash_error) = take_flash(&session).await;
    render_template(RegisterTemplate {
        active_nav: "register",
        user: None,
        flash_status,
        flash_error,
        old_name: String::new(),
        old_username: String::new(),
        old_email: String::new(),
        old_role: "freelancer".to_string(),
    })
}

pub async fn register(
    State(state): State<AppState>,
    session: Session,
    Form(form): Form<RegisterForm>,
) -> AppResult<Response> {
    let name = form.name.trim().to_string();
    let username = form.username.trim().to_lowercase();
    let email = form.email.trim().to_lowercase();
    let role = if form.role == "client" {
        "client".to_string()
    } else {
        "freelancer".to_string()
    };

    let mut err_msg = None;
    if name.is_empty() {
        err_msg = Some("Nama lengkap wajib diisi.");
    } else if username.len() < 3
        || username.len() > 32
        || !username
            .chars()
            .all(|c| c.is_ascii_lowercase() || c.is_ascii_digit() || c == '_' || c == '-')
    {
        err_msg = Some("Username harus 3–32 karakter (huruf kecil, angka, underscore/strip).");
    } else if !email.contains('@') {
        err_msg = Some("Format email tidak valid.");
    } else if form.password.len() < 8 {
        err_msg = Some("Password minimal 8 karakter.");
    } else if form.password != form.password_confirmation {
        err_msg = Some("Konfirmasi password tidak cocok.");
    }

    if err_msg.is_none() {
        let exists: (i64,) =
            sqlx::query_as("SELECT COUNT(*) FROM users WHERE lower(email) = ? OR lower(username) = ?")
                .bind(&email)
                .bind(&username)
                .fetch_one(&state.pool)
                .await?;
        if exists.0 > 0 {
            err_msg = Some("Email atau username sudah terdaftar.");
        }
    }

    if let Some(msg) = err_msg {
        return render_template(RegisterTemplate {
            active_nav: "register",
            user: None,
            flash_status: None,
            flash_error: Some(msg.to_string()),
            old_name: name,
            old_username: username,
            old_email: email,
            old_role: role,
        });
    }

    let password_hash = hash_password(&form.password)?;

    let result = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, email_verified_at)
        VALUES (?, ?, ?, ?, ?, 0, 5, datetime('now'))
        "#,
    )
    .bind(&name)
    .bind(&username)
    .bind(&email)
    .bind(&password_hash)
    .bind(&role)
    .execute(&state.pool)
    .await?;

    let user_id = result.last_insert_rowid();
    session.cycle_id().await.ok();
    session
        .insert(SESSION_USER_ID, user_id)
        .await
        .map_err(crate::error::AppError::internal)?;

    Ok(redirect_with_status(
        &session,
        "/",
        "Akun berhasil dibuat! Selamat datang di KerjaBebas.",
    )
    .await)
}

pub async fn logout(session: Session) -> Response {
    let _ = session.flush().await;
    Redirect::to("/").into_response()
}

pub async fn verify_notice(
    State(state): State<AppState>,
    session: Session,
) -> AppResult<Response> {
    let user = match require_user(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    if user.is_verified() {
        return Ok(Redirect::to("/").into_response());
    }
    let (flash_status, flash_error) = take_flash(&session).await;
    render_template(VerifyEmailTemplate {
        active_nav: "",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
    })
}

pub async fn verify_resend(
    State(state): State<AppState>,
    session: Session,
) -> AppResult<Response> {
    let user = match require_user(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    if user.is_verified() {
        return Ok(Redirect::to("/").into_response());
    }

    sqlx::query("UPDATE users SET email_verified_at = datetime('now'), updated_at = datetime('now') WHERE id = ?")
        .bind(user.id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(&session, "/", "Email berhasil diverifikasi.").await)
}

pub async fn require_error_redirect(session: &Session, to: &str, msg: &str) -> Response {
    redirect_with_error(session, to, msg).await
}
