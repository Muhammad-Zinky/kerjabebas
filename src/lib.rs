pub mod auth;
pub mod error;
pub mod fmt;
pub mod handlers;
pub mod models;
pub mod policies;
pub mod state;

use axum::{
    extract::DefaultBodyLimit,
    routing::{get, post},
    Router,
};
use sqlx::sqlite::{SqliteConnectOptions, SqlitePoolOptions};
use sqlx::SqlitePool;
use std::str::FromStr;
use tower_http::{services::ServeDir, trace::TraceLayer};
use tower_sessions::{Expiry, SessionManagerLayer};
use tower_sessions_sqlx_store::SqliteStore;

use crate::state::AppState;

pub async fn init_db(database_url: &str) -> Result<SqlitePool, sqlx::Error> {
    let options = SqliteConnectOptions::from_str(database_url)?
        .create_if_missing(true)
        .foreign_keys(true);

    let pool = SqlitePoolOptions::new()
        .max_connections(10)
        .connect_with(options)
        .await?;

    sqlx::migrate!("./migrations").run(&pool).await?;
    Ok(pool)
}

pub async fn reset_daily_quotas(pool: &SqlitePool) -> Result<u64, sqlx::Error> {
    let res = sqlx::query(
        "UPDATE users SET daily_quota_remaining = 5, updated_at = datetime('now') WHERE role = 'freelancer'",
    )
    .execute(pool)
    .await?;
    Ok(res.rows_affected())
}

pub fn duration_until_next_midnight(now: chrono::DateTime<chrono::Local>) -> std::time::Duration {
    use chrono::{Duration, Local, NaiveTime, TimeZone};

    let next_date = now.date_naive() + Duration::days(1);
    let next_midnight_naive = next_date.and_time(NaiveTime::MIN);
    let next_midnight = Local
        .from_local_datetime(&next_midnight_naive)
        .earliest()
        .unwrap_or_else(|| now + Duration::hours(24));

    (next_midnight - now)
        .to_std()
        .unwrap_or_else(|_| std::time::Duration::from_secs(60))
}

pub async fn build_router(state: AppState) -> Router {
    let session_store = SqliteStore::new(state.pool.clone());
    session_store
        .migrate()
        .await
        .expect("failed to run session store migrations");

    let session_layer = SessionManagerLayer::new(session_store)
        .with_secure(false)
        .with_expiry(Expiry::OnInactivity(
            tower_sessions::cookie::time::Duration::days(7),
        ));

    Router::new()
        // Job Board & Public
        .route("/", get(handlers::jobs::index))
        .route("/jobs", get(handlers::jobs::index).post(handlers::jobs::store))
        .route("/jobs/create", get(handlers::jobs::create))
        .route("/jobs/{slug}", get(handlers::jobs::show))
        .route("/jobs/{slug}/edit", get(handlers::jobs::edit))
        .route("/jobs/{slug}/update", post(handlers::jobs::update))
        .route("/jobs/{slug}/delete", post(handlers::jobs::destroy))
        // Auth & Google OAuth
        .route("/login", get(auth::handlers::show_login).post(auth::handlers::login))
        .route("/register", get(auth::handlers::show_register).post(auth::handlers::register))
        .route("/logout", post(auth::handlers::logout))
        .route("/email/verify", get(auth::handlers::verify_notice))
        .route("/email/verification-notification", post(auth::handlers::verify_resend))
        .route("/auth/google/redirect", get(auth::google::redirect))
        .route("/auth/google/callback", get(auth::google::callback))
        // Profile
        .route("/profile/edit", get(handlers::profile::edit))
        .route("/profile", post(handlers::profile::update))
        .route("/u/{username}", get(handlers::profile::show))
        // Proposals
        .route("/jobs/{slug}/proposals", post(handlers::proposals::store))
        .route("/proposals/{id}/status", post(handlers::proposals::update_status))
        .route("/proposals/{id}/accept", post(handlers::proposals::accept))
        // Contracts & Workspace
        .route("/contracts", get(handlers::contracts::index))
        .route("/contracts/{id}", get(handlers::contracts::show))
        .route("/contracts/{id}/invoice", get(handlers::contracts::invoice))
        .route("/contracts/{id}/complete", post(handlers::contracts::complete))
        // Milestones
        .route("/contracts/{id}/milestones", post(handlers::milestones::store))
        .route(
            "/contracts/{contract_id}/milestones/{milestone_id}/start",
            post(handlers::milestones::start),
        )
        .route(
            "/contracts/{contract_id}/milestones/{milestone_id}/deliverable",
            post(handlers::milestones::submit_deliverable)
                .get(handlers::milestones::view_deliverable),
        )
        .route(
            "/contracts/{contract_id}/milestones/{milestone_id}/review",
            post(handlers::milestones::review),
        )
        .route(
            "/contracts/{contract_id}/milestones/{milestone_id}/payment-proof",
            post(handlers::milestones::upload_payment_proof)
                .get(handlers::milestones::view_payment_proof),
        )
        // Real-time Chat & Reviews (Phase 5)
        .route("/contracts/{id}/ws", get(handlers::chat::ws_handler))
        .route("/contracts/{id}/messages", post(handlers::chat::send_message))
        .route(
            "/contracts/{contract_id}/messages/{message_id}/attachment",
            get(handlers::chat::view_attachment),
        )
        .route("/contracts/{id}/reviews", post(handlers::reviews::store))
        // Static assets (CSS)
        .nest_service("/css", ServeDir::new("static/css"))
        .layer(DefaultBodyLimit::max(12 * 1024 * 1024))
        .layer(session_layer)
        .layer(TraceLayer::new_for_http())
        .with_state(state)
}
