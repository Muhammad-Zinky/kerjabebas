use std::path::PathBuf;
use sqlx::SqlitePool;

#[derive(Clone)]
pub struct GoogleOAuthConfig {
    pub client_id: String,
    pub client_secret: String,
    pub redirect_uri: String,
}

impl GoogleOAuthConfig {
    pub fn from_env() -> Self {
        Self {
            client_id: std::env::var("GOOGLE_CLIENT_ID").unwrap_or_default(),
            client_secret: std::env::var("GOOGLE_CLIENT_SECRET").unwrap_or_default(),
            redirect_uri: std::env::var("GOOGLE_REDIRECT_URI")
                .unwrap_or_else(|_| "http://localhost:8000/auth/google/callback".to_string()),
        }
    }

    pub fn is_configured(&self) -> bool {
        !self.client_id.trim().is_empty() && !self.client_secret.trim().is_empty()
    }
}

#[derive(Clone)]
pub struct AppState {
    pub pool: SqlitePool,
    pub storage_dir: PathBuf,
    pub http_client: reqwest::Client,
    pub google: GoogleOAuthConfig,
    pub app_url: String,
}

impl AppState {
    pub fn new(pool: SqlitePool) -> Self {
        let storage_dir = std::env::var("STORAGE_DIR")
            .map(PathBuf::from)
            .unwrap_or_else(|_| PathBuf::from("storage"));

        let app_url = std::env::var("APP_URL")
            .unwrap_or_else(|_| "http://localhost:8000".to_string());

        Self {
            pool,
            storage_dir,
            http_client: reqwest::Client::new(),
            google: GoogleOAuthConfig::from_env(),
            app_url,
        }
    }
}
