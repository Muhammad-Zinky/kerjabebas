use axum::{
    http::StatusCode,
    response::{Html, IntoResponse, Response},
};

#[derive(Debug)]
pub enum AppError {
    NotFound(String),
    Forbidden(String),
    Unauthorized,
    BadRequest(String),
    Internal(String),
}

impl AppError {
    pub fn internal(err: impl std::fmt::Display) -> Self {
        tracing::error!("internal error: {err}");
        Self::Internal("Terjadi kesalahan pada server.".to_string())
    }
}

impl From<sqlx::Error> for AppError {
    fn from(err: sqlx::Error) -> Self {
        match err {
            sqlx::Error::RowNotFound => Self::NotFound("Data tidak ditemukan.".to_string()),
            other => Self::internal(other),
        }
    }
}

impl From<std::io::Error> for AppError {
    fn from(err: std::io::Error) -> Self {
        Self::internal(err)
    }
}

impl IntoResponse for AppError {
    fn into_response(self) -> Response {
        let (status, title, message) = match self {
            AppError::NotFound(msg) => (StatusCode::NOT_FOUND, "404 Not Found", msg),
            AppError::Forbidden(msg) => (StatusCode::FORBIDDEN, "403 Forbidden", msg),
            AppError::Unauthorized => (
                StatusCode::UNAUTHORIZED,
                "401 Unauthorized",
                "Silakan login terlebih dahulu.".to_string(),
            ),
            AppError::BadRequest(msg) => (StatusCode::BAD_REQUEST, "400 Bad Request", msg),
            AppError::Internal(msg) => (
                StatusCode::INTERNAL_SERVER_ERROR,
                "500 Internal Server Error",
                msg,
            ),
        };

        let body = format!(
            r#"<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{title} — KerjaBebas</title>
  <link rel="stylesheet" href="/css/app.css">
</head>
<body>
  <header class="site-header">
    <div class="topbar-inner">
      <a href="/" class="brand-link"><span class="brand-mark">K</span><span>KerjaBebas</span></a>
    </div>
  </header>
  <main class="container">
    <div class="auth-card" style="text-align:center;">
      <h1 class="page-title" style="margin-bottom:8px;">{title}</h1>
      <p class="muted" style="margin:0 0 20px 0;">{message}</p>
      <a href="/" class="btn-black-pill">Kembali ke Job Board</a>
    </div>
  </main>
</body>
</html>"#
        );

        (status, Html(body)).into_response()
    }
}

pub type AppResult<T> = Result<T, AppError>;
