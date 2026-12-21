use axum::{
    body::Body,
    http::{header, Request, StatusCode},
};
use http_body_util::BodyExt;
use kerjabebas::{auth::hash_password, build_router, init_db, state::AppState};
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
async fn test_accept_proposal_policy_403_and_milestone_invoice_flow() {
    let (app, pool) = setup_app().await;
    let pw = hash_password("password").unwrap();

    let client_id = sqlx::query(
        "INSERT INTO users (name, username, email, password, role, email_verified_at) VALUES ('Client', 'client1', 'c1@test.local', ?, 'client', datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let freelancer_id = sqlx::query(
        "INSERT INTO users (name, username, email, password, role, email_verified_at) VALUES ('Freelancer', 'free1', 'f1@test.local', ?, 'freelancer', datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    sqlx::query(
        "INSERT INTO users (name, username, email, password, role, email_verified_at) VALUES ('Stranger', 'stranger1', 's1@test.local', ?, 'freelancer', datetime('now'))",
    )
    .bind(&pw)
    .execute(&pool)
    .await
    .unwrap();

    let job_id = sqlx::query(
        "INSERT INTO jobs (client_id, title, slug, description, budget_type, budget_min, budget_max, status) VALUES (?, 'Rust API Project', 'rust-api-project', 'Build an Axum REST API service.', 'fixed', 2000000, 4000000, 'open')",
    )
    .bind(client_id)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let proposal_id = sqlx::query(
        "INSERT INTO proposals (job_id, freelancer_id, cover_letter, bid_amount, estimated_days, status) VALUES (?, ?, 'Saya sangat berpengalaman dengan Rust dan Axum.', 3000000, 10, 'submitted')",
    )
    .bind(job_id)
    .bind(freelancer_id)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let client_cookie = login_cookie(&app, "c1@test.local", "password").await;
    let freelancer_cookie = login_cookie(&app, "f1@test.local", "password").await;
    let stranger_cookie = login_cookie(&app, "s1@test.local", "password").await;

    // 1. Client accepts proposal -> redirected to /contracts/{id}
    let res = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/proposals/{proposal_id}/accept"))
                .header(header::COOKIE, &client_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res.status(), StatusCode::SEE_OTHER);
    let location = res.headers().get(header::LOCATION).unwrap().to_str().unwrap();
    assert!(location.starts_with("/contracts/"), "unexpected redirect: {location}");
    let contract_id: i64 = location.trim_start_matches("/contracts/").parse().unwrap();

    // 2. Stranger gets 403 Forbidden on workspace & invoice
    let res_stranger = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(format!("/contracts/{contract_id}"))
                .header(header::COOKIE, &stranger_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_stranger.status(), StatusCode::FORBIDDEN);

    let res_inv_stranger = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(format!("/contracts/{contract_id}/invoice"))
                .header(header::COOKIE, &stranger_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_inv_stranger.status(), StatusCode::FORBIDDEN);

    // 3. Client adds a milestone
    let res_ms = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/milestones"))
                .header(header::COOKIE, &client_cookie)
                .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
                .body(Body::from("title=Tahap+1+API&amount=1500000&due_date=2026-12-30"))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_ms.status(), StatusCode::SEE_OTHER);

    let (milestone_id,): (i64,) =
        sqlx::query_as("SELECT id FROM milestones WHERE contract_id = ? LIMIT 1")
            .bind(contract_id)
            .fetch_one(&pool)
            .await
            .unwrap();

    // 4. Freelancer submits deliverable URL (multipart)
    let boundary = "----KerjaBebasBoundary";
    let multipart_body = format!(
        "--{boundary}\r\nContent-Disposition: form-data; name=\"deliverable_url\"\r\n\r\nhttps://github.com/example/repo\r\n--{boundary}--\r\n"
    );
    let res_deliv = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/milestones/{milestone_id}/deliverable"))
                .header(header::COOKIE, &freelancer_cookie)
                .header(
                    header::CONTENT_TYPE,
                    format!("multipart/form-data; boundary={boundary}"),
                )
                .body(Body::from(multipart_body))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_deliv.status(), StatusCode::SEE_OTHER);

    // 5. Client approves milestone
    let res_approve = app
        .clone()
        .oneshot(
            Request::builder()
                .method("POST")
                .uri(format!("/contracts/{contract_id}/milestones/{milestone_id}/review"))
                .header(header::COOKIE, &client_cookie)
                .header(header::CONTENT_TYPE, "application/x-www-form-urlencoded")
                .body(Body::from("decision=approve"))
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_approve.status(), StatusCode::SEE_OTHER);

    // 6. Invoice renders approved milestone cleanly
    let res_inv = app
        .clone()
        .oneshot(
            Request::builder()
                .method("GET")
                .uri(format!("/contracts/{contract_id}/invoice"))
                .header(header::COOKIE, &client_cookie)
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(res_inv.status(), StatusCode::OK);
    let bytes = res_inv.into_body().collect().await.unwrap().to_bytes();
    let html = String::from_utf8(bytes.to_vec()).unwrap();
    assert!(html.contains("INVOICE"));
    assert!(html.contains("Tahap 1 API"));
    assert!(html.contains("1.500.000"));
}
