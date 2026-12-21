use kerjabebas::{build_router, init_db, state::AppState};
use std::net::SocketAddr;
use tracing_subscriber::{layer::SubscriberExt, util::SubscriberInitExt};

#[tokio::main]
async fn main() {
    dotenvy::dotenv().ok();

    tracing_subscriber::registry()
        .with(
            tracing_subscriber::EnvFilter::try_from_default_env()
                .unwrap_or_else(|_| "kerjabebas=debug,tower_http=info".into()),
        )
        .with(tracing_subscriber::fmt::layer())
        .init();

    let database_url = std::env::var("DATABASE_URL")
        .unwrap_or_else(|_| "sqlite:data/kerjabebas.sqlite?mode=rwc".to_string());

    if let Some(path_part) = database_url.strip_prefix("sqlite:") {
        let file_path = path_part.split('?').next().unwrap_or(path_part);
        if file_path != ":memory:" {
            if let Some(parent) = std::path::Path::new(file_path).parent() {
                if !parent.as_os_str().is_empty() {
                    std::fs::create_dir_all(parent).ok();
                }
            }
        }
    }

    let pool = init_db(&database_url)
        .await
        .expect("failed to initialize SQLite database");

    let state = AppState::new(pool);
    std::fs::create_dir_all(state.storage_dir.join("deliverables")).ok();
    std::fs::create_dir_all(state.storage_dir.join("payment-proofs")).ok();

    let app = build_router(state).await;

    let bind_addr: SocketAddr = std::env::var("BIND_ADDR")
        .unwrap_or_else(|_| "127.0.0.1:8000".to_string())
        .parse()
        .expect("invalid BIND_ADDR");

    tracing::info!("KerjaBebas (Rust/Axum) running at http://{bind_addr}");

    let listener = tokio::net::TcpListener::bind(bind_addr)
        .await
        .expect("failed to bind TCP listener");

    axum::serve(listener, app).await.expect("server error");
}
