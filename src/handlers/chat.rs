use axum::{
    body::Body,
    extract::{
        ws::{Message as WsMessage, WebSocket, WebSocketUpgrade},
        FromRequestParts, Multipart, Path, Request, State,
    },
    http::{header, HeaderMap, StatusCode},
    response::{IntoResponse, Response},
    Json,
};
use serde::{Deserialize, Serialize};
use tokio::fs;
use tokio_util::io::ReaderStream;
use tower_sessions::Session;
use uuid::Uuid;

use crate::{
    auth::{redirect_with_error, redirect_with_status, require_verified},
    error::{AppError, AppResult},
    models::{Contract, Message, User},
    policies,
    state::AppState,
};

const ALLOWED_ATTACHMENT_EXT: &[&str] = &[
    "jpg", "jpeg", "png", "webp", "pdf", "txt", "md", "zip", "doc", "docx", "xls", "xlsx",
];
const MAX_ATTACHMENT_BYTES: usize = 10 * 1024 * 1024; // 10MB

#[derive(Debug, Clone, Serialize)]
pub struct ChatBroadcastEvent {
    pub id: i64,
    pub contract_id: i64,
    pub sender_id: i64,
    pub sender_username: String,
    pub body: String,
    pub attachment_url: Option<String>,
    pub created_at: String,
}

#[derive(Deserialize)]
struct WsIncomingPayload {
    body: String,
}

pub async fn ws_handler(
    State(state): State<AppState>,
    session: Session,
    Path(contract_id): Path<i64>,
    req: Request,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_access_chat(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak memiliki akses ke ruang chat kontrak ini.".to_string(),
        ));
    }

    let (mut parts, _) = req.into_parts();
    let ws = WebSocketUpgrade::from_request_parts(&mut parts, &state)
        .await
        .map_err(|_| AppError::BadRequest("Endpoint ini hanya menerima koneksi WebSocket.".to_string()))?;

    Ok(ws.on_upgrade(move |socket| handle_socket(socket, state, contract_id, user)))
}

async fn handle_socket(mut socket: WebSocket, state: AppState, contract_id: i64, user: User) {
    let tx = state.get_or_create_room(contract_id).await;
    let mut rx = tx.subscribe();

    loop {
        tokio::select! {
            broadcast_msg = rx.recv() => {
                match broadcast_msg {
                    Ok(json_text) => {
                        if socket.send(WsMessage::Text(json_text.into())).await.is_err() {
                            break;
                        }
                    }
                    Err(tokio::sync::broadcast::error::RecvError::Lagged(_)) => continue,
                    Err(tokio::sync::broadcast::error::RecvError::Closed) => break,
                }
            }
            ws_msg = socket.recv() => {
                match ws_msg {
                    Some(Ok(WsMessage::Text(raw_text))) => {
                        let raw = raw_text.to_string();
                        let text = if let Ok(parsed) = serde_json::from_str::<WsIncomingPayload>(&raw) {
                            parsed.body
                        } else {
                            raw
                        };
                        let trimmed = text.trim();
                        if trimmed.is_empty() || trimmed.chars().count() > 2000 {
                            continue;
                        }

                        if let Ok(event) = persist_message(&state, contract_id, &user, trimmed, None).await {
                            if let Ok(json) = serde_json::to_string(&event) {
                                let _ = tx.send(json);
                            }
                        }
                    }
                    Some(Ok(WsMessage::Close(_))) | None => break,
                    Some(Ok(_)) => {}
                    Some(Err(_)) => break,
                }
            }
        }
    }
}

pub async fn send_message(
    State(state): State<AppState>,
    session: Session,
    headers: HeaderMap,
    Path(contract_id): Path<i64>,
    mut multipart: Multipart,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_access_chat(&user, &contract) {
        return Err(AppError::Forbidden(
            "Anda tidak memiliki akses untuk mengirim pesan di kontrak ini.".to_string(),
        ));
    }

    let wants_json = headers
        .get(header::ACCEPT)
        .and_then(|v| v.to_str().ok())
        .is_some_and(|v| v.contains("application/json"));

    let mut body_text = String::new();
    let mut attachment_path: Option<String> = None;

    while let Some(field) = multipart.next_field().await.map_err(AppError::internal)? {
        let name = field.name().unwrap_or_default().to_string();
        if name == "body" {
            body_text = field.text().await.map_err(AppError::internal)?.trim().to_string();
        } else if name == "attachment" {
            let orig_name = field.file_name().unwrap_or_default().to_string();
            if orig_name.is_empty() {
                continue;
            }
            let ext = orig_name.rsplit('.').next().unwrap_or("").to_ascii_lowercase();
            if !ALLOWED_ATTACHMENT_EXT.contains(&ext.as_str()) {
                return fail_message_response(
                    wants_json,
                    &session,
                    contract_id,
                    "Ekstensi file lampiran tidak diizinkan.",
                )
                .await;
            }
            let bytes = field.bytes().await.map_err(AppError::internal)?;
            if bytes.is_empty() {
                continue;
            }
            if bytes.len() > MAX_ATTACHMENT_BYTES {
                return fail_message_response(
                    wants_json,
                    &session,
                    contract_id,
                    "Ukuran lampiran maksimal 10MB.",
                )
                .await;
            }

            let rel_path = format!(
                "chat-attachments/{}/{}.{}",
                contract_id,
                Uuid::new_v4(),
                ext
            );
            let full_path = state.storage_dir.join(&rel_path);
            if let Some(parent) = full_path.parent() {
                fs::create_dir_all(parent).await?;
            }
            fs::write(&full_path, &bytes).await?;
            attachment_path = Some(rel_path);
        }
    }

    if body_text.is_empty() && attachment_path.is_none() {
        return fail_message_response(
            wants_json,
            &session,
            contract_id,
            "Pesan atau lampiran tidak boleh kosong.",
        )
        .await;
    }

    if body_text.chars().count() > 2000 {
        return fail_message_response(
            wants_json,
            &session,
            contract_id,
            "Pesan maksimal 2000 karakter.",
        )
        .await;
    }

    let final_body = if body_text.is_empty() {
        "[Lampiran file]".to_string()
    } else {
        body_text
    };

    let event = persist_message(&state, contract_id, &user, &final_body, attachment_path).await?;
    let tx = state.get_or_create_room(contract_id).await;
    if let Ok(json) = serde_json::to_string(&event) {
        let _ = tx.send(json);
    }

    if wants_json {
        return Ok((StatusCode::CREATED, Json(event)).into_response());
    }

    Ok(redirect_with_status(
        &session,
        &format!("/contracts/{contract_id}#chat"),
        "Pesan terkirim.",
    )
    .await)
}

pub async fn view_attachment(
    State(state): State<AppState>,
    session: Session,
    Path((contract_id, message_id)): Path<(i64, i64)>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let contract = fetch_contract(&state, contract_id).await?;
    if !policies::can_access_chat(&user, &contract) {
        return Err(AppError::Forbidden("Akses ditolak.".to_string()));
    }

    let msg = sqlx::query_as::<_, Message>(
        "SELECT * FROM messages WHERE id = ? AND contract_id = ?",
    )
    .bind(message_id)
    .bind(contract_id)
    .fetch_optional(&state.pool)
    .await?
    .ok_or_else(|| AppError::NotFound("Pesan tidak ditemukan.".to_string()))?;

    let rel_path = msg
        .attachment_path
        .ok_or_else(|| AppError::NotFound("Lampiran tidak ditemukan.".to_string()))?;

    let full_path = state.storage_dir.join(&rel_path);
    let file = fs::File::open(&full_path)
        .await
        .map_err(|_| AppError::NotFound("File lampiran tidak ditemukan di server.".to_string()))?;

    let mime = mime_guess::from_path(&full_path)
        .first_or_octet_stream()
        .to_string();
    let body = Body::from_stream(ReaderStream::new(file));

    Ok((StatusCode::OK, [(header::CONTENT_TYPE, mime)], body).into_response())
}

async fn persist_message(
    state: &AppState,
    contract_id: i64,
    user: &User,
    body: &str,
    attachment_path: Option<String>,
) -> AppResult<ChatBroadcastEvent> {
    let res = sqlx::query(
        r#"
        INSERT INTO messages (contract_id, sender_id, body, attachment_path)
        VALUES (?, ?, ?, ?)
        "#,
    )
    .bind(contract_id)
    .bind(user.id)
    .bind(body)
    .bind(&attachment_path)
    .execute(&state.pool)
    .await?;

    let msg_id = res.last_insert_rowid();
    let (created_at,): (String,) =
        sqlx::query_as("SELECT created_at FROM messages WHERE id = ?")
            .bind(msg_id)
            .fetch_one(&state.pool)
            .await?;

    let attachment_url = attachment_path
        .as_ref()
        .map(|_| format!("/contracts/{contract_id}/messages/{msg_id}/attachment"));

    Ok(ChatBroadcastEvent {
        id: msg_id,
        contract_id,
        sender_id: user.id,
        sender_username: user.username.clone(),
        body: body.to_string(),
        attachment_url,
        created_at,
    })
}

async fn fail_message_response(
    wants_json: bool,
    session: &Session,
    contract_id: i64,
    msg: &str,
) -> AppResult<Response> {
    if wants_json {
        return Ok((
            StatusCode::BAD_REQUEST,
            Json(serde_json::json!({ "error": msg })),
        )
            .into_response());
    }
    Ok(redirect_with_error(session, &format!("/contracts/{contract_id}#chat"), msg).await)
}

async fn fetch_contract(state: &AppState, contract_id: i64) -> AppResult<Contract> {
    sqlx::query_as::<_, Contract>("SELECT * FROM contracts WHERE id = ?")
        .bind(contract_id)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Kontrak tidak ditemukan.".to_string()))
}
