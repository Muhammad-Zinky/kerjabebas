use kerjabebas::{auth::hash_password, fmt::slugify, init_db};
use std::collections::HashMap;

#[tokio::main]
async fn main() {
    dotenvy::dotenv().ok();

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
        .expect("failed to connect database");

    let (existing_users,): (i64,) = sqlx::query_as("SELECT COUNT(*) FROM users")
        .fetch_one(&pool)
        .await
        .expect("failed to query users");

    if existing_users > 0 {
        println!("Database sudah terisi ({existing_users} users). Seeding dilewati.");
        return;
    }

    let pw = hash_password("password").expect("failed to hash password");

    let client1_id = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, bio, portfolio_links, email_verified_at)
        VALUES (?, ?, ?, ?, 'client', 12, 5, ?, ?, datetime('now'))
        "#,
    )
    .bind("Budi Santoso")
    .bind("budi_client")
    .bind("client1@kerjabebas.test")
    .bind(&pw)
    .bind("Founder of a small SaaS in Jakarta looking for reliable backend & systems engineers.")
    .bind(r#"{"website":"https://example.com"}"#)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let client2_id = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, bio, portfolio_links, email_verified_at)
        VALUES (?, ?, ?, ?, 'client', 8, 5, ?, ?, datetime('now'))
        "#,
    )
    .bind("Siti Rahayu")
    .bind("siti_studio")
    .bind("client2@kerjabebas.test")
    .bind(&pw)
    .bind("Product manager hiring freelancers for web tools, scrapers, and internal dashboards.")
    .bind(r#"{"linkedin":"https://linkedin.com/in/siti-studio"}"#)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let freelancer1_id = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, bio, portfolio_links, email_verified_at)
        VALUES (?, ?, ?, ?, 'freelancer', 25, 5, ?, ?, datetime('now'))
        "#,
    )
    .bind("Andi Pratama")
    .bind("andi_dev")
    .bind("freelancer1@kerjabebas.test")
    .bind(&pw)
    .bind("Full-stack Rust & PostgreSQL developer. 6 years experience building fast SSR web apps.")
    .bind(r#"{"github":"https://github.com/andi-dev","website":"https://andi.dev"}"#)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let freelancer2_id = sqlx::query(
        r#"
        INSERT INTO users (name, username, email, password, role, karma_score, daily_quota_remaining, bio, portfolio_links, email_verified_at)
        VALUES (?, ?, ?, ?, 'freelancer', 15, 5, ?, ?, datetime('now'))
        "#,
    )
    .bind("Dewi Lestari")
    .bind("dewi_sys")
    .bind("freelancer2@kerjabebas.test")
    .bind(&pw)
    .bind("Backend engineer, Python/Rust automation, Linux server administration, and API integration.")
    .bind(r#"{"github":"https://github.com/dewi-sys","linkedin":"https://linkedin.com/in/dewi-sys"}"#)
    .execute(&pool)
    .await
    .unwrap()
    .last_insert_rowid();

    let mut tag_map = HashMap::new();
    for name in ["Rust", "Axum", "PostgreSQL", "Python", "HTML/CSS", "HTMX", "Linux", "API"] {
        let id = sqlx::query("INSERT INTO tags (name, slug) VALUES (?, ?)")
            .bind(name)
            .bind(slugify(name))
            .execute(&pool)
            .await
            .unwrap()
            .last_insert_rowid();
        tag_map.insert(name, id);
    }

    let jobs_data = [
        (
            client1_id,
            "Build Internal Inventory & Invoice Tracker in Rust Axum",
            "Need a fast, clean internal inventory and invoice tracker.\n\nRequirements:\n- Rust Axum + Askama SSR\n- CSV export & print-friendly invoice\n- Clean SQLite/PostgreSQL schema",
            "fixed",
            3_500_000i64,
            5_000_000i64,
            vec!["Rust", "Axum", "PostgreSQL"],
        ),
        (
            client1_id,
            "Optimize Slow PostgreSQL Queries on Reporting Dashboard",
            "Our reporting endpoint takes 8 seconds on 2M rows.\n\nScope:\n- Analyze EXPLAIN ANALYZE\n- Add composite/partial indexes\n- Refactor SQLx queries",
            "hourly",
            150_000,
            250_000,
            vec!["PostgreSQL", "Rust"],
        ),
        (
            client2_id,
            "Migrate Legacy jQuery Admin Table to HTMX + Askama Partials",
            "Replace legacy jQuery DataTables with lightweight HTMX partial rendering.\n\nNo heavy JS frameworks. Must load under 100ms.",
            "fixed",
            2_000_000,
            3_000_000,
            vec!["HTML/CSS", "HTMX", "Axum"],
        ),
        (
            client2_id,
            "Python CLI Scraper for Public Government Tender Data",
            "Build a reliable Python CLI script to fetch, parse, and store daily public tender listings into JSON/CSV.",
            "fixed",
            1_500_000,
            2_500_000,
            vec!["Python", "Linux"],
        ),
        (
            client1_id,
            "Integrate Xendit/QRIS Webhook Verification Service",
            "Need a clean Rust service module with unit tests to verify incoming payment webhooks and log audit trails.",
            "hourly",
            125_000,
            200_000,
            vec!["Rust", "API", "Axum"],
        ),
    ];

    let mut job_ids = Vec::new();
    for (idx, (cid, title, desc, btype, bmin, bmax, jtags)) in jobs_data.into_iter().enumerate() {
        let slug = format!("{}-{}", slugify(title), idx + 1);
        let jid = sqlx::query(
            r#"
            INSERT INTO jobs (client_id, title, slug, description, budget_type, budget_min, budget_max, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'open')
            "#,
        )
        .bind(cid)
        .bind(title)
        .bind(&slug)
        .bind(desc)
        .bind(btype)
        .bind(bmin)
        .bind(bmax)
        .execute(&pool)
        .await
        .unwrap()
        .last_insert_rowid();

        for tname in jtags {
            if let Some(&tid) = tag_map.get(tname) {
                sqlx::query("INSERT INTO job_tag (job_id, tag_id) VALUES (?, ?)")
                    .bind(jid)
                    .bind(tid)
                    .execute(&pool)
                    .await
                    .unwrap();
            }
        }
        job_ids.push(jid);
    }

    let proposals_data = [
        (
            job_ids[0],
            freelancer1_id,
            "I have built 4 similar Rust Axum + Askama inventory systems with @media print invoices. Can deliver MVP in 7 days.",
            4_200_000i64,
            7i64,
            "submitted",
        ),
        (
            job_ids[0],
            freelancer2_id,
            "Experienced in PostgreSQL schema design and Rust backend APIs. Happy to build this with clean migrations and tests.",
            4_500_000,
            10,
            "shortlisted",
        ),
        (
            job_ids[1],
            freelancer1_id,
            "I can profile your slow queries using EXPLAIN ANALYZE and add proper covering indexes.",
            200_000,
            3,
            "submitted",
        ),
        (
            job_ids[3],
            freelancer2_id,
            "Built multiple Python CLI scrapers with retry/backoff and cron scheduling on Ubuntu.",
            1_800_000,
            5,
            "submitted",
        ),
    ];

    for (jid, fid, letter, bid, days, status) in proposals_data {
        sqlx::query(
            r#"
            INSERT INTO proposals (job_id, freelancer_id, cover_letter, bid_amount, estimated_days, status)
            VALUES (?, ?, ?, ?, ?, ?)
            "#,
        )
        .bind(jid)
        .bind(fid)
        .bind(letter)
        .bind(bid)
        .bind(days)
        .bind(status)
        .execute(&pool)
        .await
        .unwrap();
    }

    println!("Seeding selesai! Akun demo (password: password):");
    println!("  Client 1:     client1@kerjabebas.test");
    println!("  Client 2:     client2@kerjabebas.test");
    println!("  Freelancer 1: freelancer1@kerjabebas.test");
    println!("  Freelancer 2: freelancer2@kerjabebas.test");
}
