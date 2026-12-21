use axum::{
    body::Body,
    http::{header, Request, StatusCode},
};
use http_body_util::BodyExt;
use kerjabebas::{
    auth::hash_password,
    build_router, init_db, reset_daily_quotas,
    state::AppState,
};
use tower::ServiceExt;

async fn setup_app() -> (axum::Router, sqlx::SqlitePool) {
    let pool = init_db("sqlite::memory:").await.unwrap();
    let state = AppState::new(pool.clone());
    let app = build_router(state).await;
    (app, pool)
}

async fn login_cookie(app: &axum::Router, email: &str, password: &str) -> String {
    let body = format!("email={email}&password={password}");
    let req = Request::builder()
        .method("POST")
        .uri("/login")
        .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
        .body(Body::from(body))
        .unwrap();

    let res = app.clone().oneshot(req).await.unwrap();
    assert_eq!(res.status(), StatusCode::SEE_OTHER);

    res.headers()
        .get(header::SET_COOKIE)
        .expect("missing set-cookie header")
        .to_str()
        .unwrap()
        .split(';')
        .next()
        .unwrap()
        .to_string()
}

#[tokio::test]
async fn test_chat_authorization_attachment_review_karma_and_quota_reset() {
    let (app, pool) = setup_app().await;
    let pw = hash_password("password").unwrap();

    let client_id = sqlx::query(
        "INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, email_verified_at) VALUES ('Client', 'client_p5', 'c5@test.local', ?, 'client', 0, 5, datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let freelancer_id = sqlx::query(
        "INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, email_verified_at) VALUES ('Freelancer', 'free_p5', 'f5@test.local', ?, 'freelancer', 10, 0, datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    sqlx::query(
        "INSERT INTO users (name, username, email, password, role, email_verified_at) VALUES ('Stranger', 'stranger_p5', 's5@test.local', ?, 'freelancer', datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap();

    let job_id = sqlx::query(
        "INSERT INTO jobs (client_id, title, slug, description, budget_type, budget_min, budget_max, status) VALUES (?, 'WebSocket Chat Job', 'ws-chat-job', 'Implement realtime chat.', 'fixed', 1000000, 2000000, 'in_progress')",
    )
    .bind(client_id)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let contract_id = sqlx::query(
        "INSERT INTO contracts (job_id, client_id, freelancer_id, agreed_amount, status) VALUES (?, ?, ?, 1500000, 'active')",
    )
    .bind(job_id)
    .bind(client_id)
    .bind(freelancer_id)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let client_cookie = login_cookie(&app, "c5@test.local", "password").await;
    let freelancer_cookie = login_cookie(&app, "f5@test.local", "password").await;
    let stranger_cookie = login_cookie(&app, "s5@test.local", "password").await;

    // 1. Stranger gets 403 Forbidden on WS & message POST
    let ws_stranger = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(format!("/contracts/{contract_id}/ws"))
                .header(header::COOKIE, &stranger_cookie)
                .header(header::CONNECTION, "Upgrade")
                .header(header::UPGRADE, "websocket")
                .header("sec-websocket-version", "13")
                .header("sec-websocket-key", "dGhlIHNhbXBsZSBub25jZQ==")
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(ws_stranger.status(), StatusCode::FORBIDDEN);

    let msg_stranger = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/messages"))
                .header(header::COOKIE, &stranger_cookie)
                .header(header::CONTENT_TYPE, "multipart/form-data; boundary=----B")
                .body(Body::from("------B--\r\n"))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(msg_stranger.status(), StatusCode::FORBIDDEN);

    // 2. Freelancer sends message + valid txt attachment via multipart
    let boundary = "----Phase5Boundary";
    let multipart_body = format!(
        "--{boundary}\r\nContent-Disposition: form-data; name=\"body\"\r\n\r\nHalo Client, file sudah siap!\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"attachment\"; filename=\"notes.txt\"\r\nContent-Type: text/plain\r\n\r\nCatatan deliverable\r\n--{boundary}--\r\n"
    );

    let res_msg = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/messages"))
                .header(header::COOKIE, &freelancer_cookie)
                .header(header::ACCEPT, "application/json")
                .header(
                    header::CONTENT_TYPE,
                    format!("multipart/form-data; boundary={boundary}"),
                )
                .body(Body::from(multipart_body))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_msg.status(), StatusCode::CREATED);

    let json_bytes = res_msg.into_body().collect().await.unwrap().to_bytes();
    let payload: serde_json::Value = serde_json::from_slice(&json_bytes).unwrap();
    assert_eq!(payload["body"], "Halo Client, file sudah siap!");
    let att_url = payload["attachment_url"].as_str().unwrap().to_string();

    // Client can download attachment (200 OK), stranger gets 403
    let att_client = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(&att_url)
                .header(header::COOKIE, &client_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(att_client.status(), StatusCode::OK);

    let att_stranger = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(&att_url)
                .header(header::COOKIE, &stranger_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(att_stranger.status(), StatusCode::FORBIDDEN);

    // 3. Review before contract completion is forbidden (403)
    let res_early_review = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/reviews"))
                .header(header::COOKIE, &client_cookie)
                .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
                .body(Body::from("sentiment=positive&comment=Mantap+sekali"))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_early_review.status(), StatusCode::FORBIDDEN);

    // 4. Client completes contract -> submits positive review -> freelancer karma increases +1
    let res_complete = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/complete"))
                .header(header::COOKIE, &client_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_complete.status(), StatusCode::SEE_OTHER);

    let res_review = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/reviews"))
                .header(header::COOKIE, &client_cookie)
                .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
                .body(Body::from("sentiment=positive&comment=Kerja+sangat+rapi+dan+tepat+waktu"))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_review.status(), StatusCode::SEE_OTHER);

    let (karma_after,): (i64,) = sqlx::query_as("SELECT karma_score FROM users WHERE id = ?")
        .bind(freelancer_id)
        .fetch_one(&pool)
        .await
        .unwrap();
    assert_eq!(karma_after, 11);

    // Duplicate review from same client must not insert or modify karma
    let _ = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/reviews"))
                .header(header::COOKIE, &client_cookie)
                .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
                .body(Body::from("sentiment=negative&comment=Duplicate+review+attempt"))
                .unwrap(),
        )
        .await
        .unwrap();

    let (review_count,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM reviews WHERE contract_id = ? AND reviewer_id = ?")
            .bind(contract_id)
            .bind(client_id)
            .fetch_one(&pool)
            .await
            .unwrap();
    assert_eq!(review_count, 1);

    let (karma_still,): (i64,) = sqlx::query_as("SELECT karma_score FROM users WHERE id = ?")
        .bind(freelancer_id)
        .fetch_one(&pool)
        .await
        .unwrap();
    assert_eq!(karma_still, 11);

    // 5. Daily quota reset restores freelancer quota from 0 -> 5
    let affected = reset_daily_quotas(&pool).await.unwrap();
    assert_eq!(affected, 2); // freelancer_p5 and stranger_p5

    let (quota_after,): (i64,) =
        sqlx::query_as("SELECT daily_quota_remaining FROM users WHERE id = ?")
            .bind(freelancer_id)
            .fetch_one(&pool)
            .await
            .unwrap();
    assert_eq!(quota_after, 5);
}
