pub mod google;
pub mod handlers;

use argon2::{
    password_hash::{rand_core::OsRng, PasswordHash, PasswordHasher, PasswordVerifier, SaltString},
    Argon2,
};
use axum::response::{IntoResponse, Redirect, Response};
use serde::{Deserialize, Serialize};
use sqlx::SqlitePool;
use tower_sessions::Session;

use crate::{
    error::{AppError, AppResult},
    models::User,
};

pub const SESSION_USER_ID: &str = "user_id";
pub const SESSION_FLASH_STATUS: &str = "flash_status";
pub const SESSION_FLASH_ERROR: &str = "flash_error";
pub const SESSION_GOOGLE_STATE: &str = "google_oauth_state";
pub const SESSION_GOOGLE_ROLE: &str = "google_oauth_role";

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct NavUser {
    pub id: i64,
    pub name: String,
    pub username: String,
    pub email: String,
    pub role: String,
    pub karma_score: i64,
    pub daily_quota_remaining: i64,
    pub is_verified: bool,
    pub is_client_or_admin: bool,
    pub is_freelancer: bool,
}

impl From<&User> for NavUser {
    fn from(u: &User) -> Self {
        Self {
            id: u.id,
            name: u.name.clone(),
            username: u.username.clone(),
            email: u.email.clone(),
            role: u.role.clone(),
            karma_score: u.karma_score,
            daily_quota_remaining: u.daily_quota_remaining,
            is_verified: u.is_verified(),
            is_client_or_admin: u.is_client_or_admin(),
            is_freelancer: u.is_freelancer(),
        }
    }
}

pub fn hash_password(password: &str) -> AppResult<String> {
    let salt = SaltString::generate(&mut OsRng);
    Argon2::default()
        .hash_password(password.as_bytes(), &salt)
        .map(|h| h.to_string())
        .map_err(AppError::internal)
}

pub fn verify_password(password: &str, hash: &str) -> bool {
    let Ok(parsed) = PasswordHash::new(hash) else {
        return false;
    };
    Argon2::default()
        .verify_password(password.as_bytes(), &parsed)
        .is_ok()
}

pub async fn current_user(session: &Session, pool: &SqlitePool) -> AppResult<Option<User>> {
    let user_id: Option<i64> = session
        .get(SESSION_USER_ID)
        .await
        .map_err(AppError::internal)?;

    let Some(id) = user_id else {
        return Ok(None);
    };

    let user = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(id)
        .fetch_optional(pool)
        .await?;

    Ok(user)
}

pub async fn require_user(session: &Session, pool: &SqlitePool) -> Result<User, Response> {
    match current_user(session, pool).await {
        Ok(Some(user)) => Ok(user),
        Ok(None) => Err(Redirect::to("/login").into_response()),
        Err(err) => Err(err.into_response()),
    }
}

pub async fn require_verified(session: &Session, pool: &SqlitePool) -> Result<User, Response> {
    let user = require_user(session, pool).await?;
    if !user.is_verified() {
        return Err(Redirect::to("/email/verify").into_response());
    }
    Ok(user)
}

pub async fn take_flash(session: &Session) -> (Option<String>, Option<String>) {
    let status: Option<String> = session
        .remove(SESSION_FLASH_STATUS)
        .await
        .ok()
        .flatten();
    let error: Option<String> = session
        .remove(SESSION_FLASH_ERROR)
        .await
        .ok()
        .flatten();
    (status, error)
}

pub async fn redirect_with_status(session: &Session, to: &str, message: impl Into<String>) -> Response {
    let _ = session.insert(SESSION_FLASH_STATUS, message.into()).await;
    Redirect::to(to).into_response()
}

pub async fn redirect_with_error(session: &Session, to: &str, message: impl Into<String>) -> Response {
    let _ = session.insert(SESSION_FLASH_ERROR, message.into()).await;
    Redirect::to(to).into_response()
}
