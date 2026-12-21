use askama::Template;
use axum::{
    extract::{Path, Query, State},
    response::Response,
    Form,
};
use rand::Rng;
use serde::Deserialize;
use sqlx::{FromRow, QueryBuilder, Sqlite};
use tower_sessions::Session;

use crate::{
    auth::{
        current_user, redirect_with_error, redirect_with_status, require_verified, take_flash,
        NavUser,
    },
    error::{AppError, AppResult},
    fmt::{format_date_short, format_rupiah, markdown_to_safe_html, render_template, slugify},
    models::{Contract, Job, Proposal, Tag, User},
    policies,
    state::AppState,
};

#[derive(Debug, Deserialize, Default)]
pub struct JobFilterQuery {
    #[serde(default)]
    pub q: String,
    #[serde(default)]
    pub tag: String,
    #[serde(default)]
    pub budget_type: String,
    #[serde(default)]
    pub budget_min: String,
    #[serde(default)]
    pub budget_max: String,
    #[serde(default)]
    pub page: i64,
}

#[derive(FromRow)]
struct JobCardRow {
    id: i64,
    title: String,
    slug: String,
    budget_type: String,
    budget_min: i64,
    budget_max: i64,
    created_at: String,
    client_username: String,
    client_karma: i64,
    proposals_count: i64,
}

pub struct JobCardView {
    pub title: String,
    pub slug: String,
    pub budget_type: String,
    pub budget_label: String,
    pub is_hourly: bool,
    pub date_short: String,
    pub client_username: String,
    pub client_karma: i64,
    pub proposals_count: i64,
    pub tags: Vec<Tag>,
}

pub struct TagCheckView {
    pub id: i64,
    pub name: String,
    pub slug: String,
    pub checked: bool,
}

#[derive(FromRow)]
struct ProposalRow {
    id: i64,
    freelancer_username: String,
    freelancer_karma: i64,
    bid_amount: i64,
    estimated_days: i64,
    cover_letter: String,
    status: String,
}

pub struct ProposalView {
    pub id: i64,
    pub freelancer_username: String,
    pub freelancer_karma: i64,
    pub bid_formatted: String,
    pub estimated_days: i64,
    pub cover_letter: String,
    pub status: String,
    pub is_accepted: bool,
}

pub struct MyProposalView {
    pub created_at: String,
    pub bid_formatted: String,
    pub estimated_days: i64,
    pub status: String,
}

#[derive(Template)]
#[template(path = "jobs/index.html")]
struct JobsIndexTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    jobs: Vec<JobCardView>,
    tags: Vec<Tag>,
    sidebar_tags: Vec<Tag>,
    total_jobs: i64,
    current_page: i64,
    last_page: i64,
    has_prev: bool,
    has_next: bool,
    prev_page: i64,
    next_page: i64,
    filter_q: String,
    filter_tag: String,
    filter_budget_type: String,
    filter_budget_min: String,
    filter_budget_max: String,
    has_active_filters: bool,
    has_sidebar_filters: bool,
}

#[derive(Template)]
#[template(path = "jobs/show.html")]
struct JobShowTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    job: Job,
    description_html: String,
    client_username: String,
    client_karma: i64,
    date_short: String,
    budget_min_fmt: String,
    budget_max_fmt: String,
    proposals_count: i64,
    tags: Vec<Tag>,
    is_owner: bool,
    can_apply: bool,
    contract_id: Option<i64>,
    can_view_contract: bool,
    my_proposal: Option<MyProposalView>,
    proposals: Vec<ProposalView>,
}

#[derive(Template)]
#[template(path = "jobs/create.html")]
struct JobCreateTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    tags: Vec<TagCheckView>,
}

#[derive(Template)]
#[template(path = "jobs/edit.html")]
struct JobEditTemplate {
    active_nav: &'static str,
    user: Option<NavUser>,
    flash_status: Option<String>,
    flash_error: Option<String>,
    job: Job,
    tags: Vec<TagCheckView>,
}

pub async fn index(
    State(state): State<AppState>,
    session: Session,
    Query(query): Query<JobFilterQuery>,
) -> AppResult<Response> {
    let viewer = current_user(&session, &state.pool).await?;
    let (flash_status, flash_error) = take_flash(&session).await;

    let q = query.q.trim().chars().take(100).collect::<String>();
    let tag = query.tag.trim().to_string();
    let budget_type = match query.budget_type.trim() {
        "fixed" => "fixed".to_string(),
        "hourly" => "hourly".to_string(),
        _ => String::new(),
    };
    let budget_min = query.budget_min.trim().parse::<i64>().ok().filter(|v| *v >= 0);
    let budget_max = query.budget_max.trim().parse::<i64>().ok().filter(|v| *v >= 0);

    let per_page: i64 = 12;
    let current_page = query.page.max(1);

    // Count query
    let mut count_qb: QueryBuilder<Sqlite> =
        QueryBuilder::new("SELECT COUNT(*) FROM jobs j WHERE j.status = 'open'");
    apply_job_filters(&mut count_qb, &q, &tag, &budget_type, budget_min, budget_max);
    let (total_jobs,): (i64,) = count_qb.build_query_as().fetch_one(&state.pool).await?;

    let last_page = ((total_jobs as f64) / (per_page as f64)).ceil().max(1.0) as i64;
    let current_page = current_page.min(last_page);
    let offset = (current_page - 1) * per_page;

    // Listing query
    let mut list_qb: QueryBuilder<Sqlite> = QueryBuilder::new(
        r#"
        SELECT
            j.id, j.title, j.slug, j.budget_type, j.budget_min, j.budget_max, j.created_at,
            u.username AS client_username, u.karma_score AS client_karma,
            (SELECT COUNT(*) FROM proposals p WHERE p.job_id = j.id) AS proposals_count
        FROM jobs j
        JOIN users u ON u.id = j.client_id
        WHERE j.status = 'open'
        "#,
    );
    apply_job_filters(&mut list_qb, &q, &tag, &budget_type, budget_min, budget_max);
    list_qb.push(" ORDER BY j.created_at DESC, j.id DESC LIMIT ");
    list_qb.push_bind(per_page);
    list_qb.push(" OFFSET ");
    list_qb.push_bind(offset);

    let rows: Vec<JobCardRow> = list_qb.build_query_as().fetch_all(&state.pool).await?;

    let mut jobs = Vec::with_capacity(rows.len());
    for row in rows {
        let job_tags = sqlx::query_as::<_, Tag>(
            r#"
            SELECT t.id, t.name, t.slug
            FROM tags t
            JOIN job_tag jt ON jt.tag_id = t.id
            WHERE jt.job_id = ?
            ORDER BY t.name ASC
            LIMIT 4
            "#,
        )
        .bind(row.id)
        .fetch_all(&state.pool)
        .await?;

        let budget_label = if row.budget_max > row.budget_min {
            format!(
                "Rp {} - {}",
                format_rupiah(row.budget_min),
                format_rupiah(row.budget_max)
            )
        } else {
            format!("Rp {}", format_rupiah(row.budget_min))
        };

        jobs.push(JobCardView {
            title: row.title,
            slug: row.slug,
            is_hourly: row.budget_type == "hourly",
            budget_type: row.budget_type,
            budget_label,
            date_short: format_date_short(&row.created_at),
            client_username: row.client_username,
            client_karma: row.client_karma,
            proposals_count: row.proposals_count,
            tags: job_tags,
        });
    }

    let tags = sqlx::query_as::<_, Tag>("SELECT id, name, slug FROM tags ORDER BY name ASC")
        .fetch_all(&state.pool)
        .await?;
    let sidebar_tags = tags.iter().take(10).cloned().collect();

    let has_active_filters = !q.is_empty()
        || !tag.is_empty()
        || !budget_type.is_empty()
        || budget_min.is_some()
        || budget_max.is_some();
    let has_sidebar_filters = !tag.is_empty() || !budget_type.is_empty();

    render_template(JobsIndexTemplate {
        active_nav: "jobs",
        user: viewer.as_ref().map(NavUser::from),
        flash_status,
        flash_error,
        jobs,
        tags,
        sidebar_tags,
        total_jobs,
        current_page,
        last_page,
        has_prev: current_page > 1,
        has_next: current_page < last_page,
        prev_page: (current_page - 1).max(1),
        next_page: (current_page + 1).min(last_page),
        filter_q: q,
        filter_tag: tag,
        filter_budget_type: budget_type,
        filter_budget_min: budget_min.map(|v| v.to_string()).unwrap_or_default(),
        filter_budget_max: budget_max.map(|v| v.to_string()).unwrap_or_default(),
        has_active_filters,
        has_sidebar_filters,
    })
}

fn apply_job_filters(
    qb: &mut QueryBuilder<'_, Sqlite>,
    q: &str,
    tag: &str,
    budget_type: &str,
    budget_min: Option<i64>,
    budget_max: Option<i64>,
) {
    if !tag.is_empty() {
        qb.push(" AND EXISTS (SELECT 1 FROM job_tag jt JOIN tags t ON t.id = jt.tag_id WHERE jt.job_id = j.id AND t.slug = ");
        qb.push_bind(tag.to_string());
        qb.push(")");
    }
    if !budget_type.is_empty() {
        qb.push(" AND j.budget_type = ");
        qb.push_bind(budget_type.to_string());
    }
    if let Some(min) = budget_min {
        qb.push(" AND j.budget_max >= ");
        qb.push_bind(min);
    }
    if let Some(max) = budget_max {
        qb.push(" AND j.budget_min <= ");
        qb.push_bind(max);
    }
    if !q.is_empty() {
        let pattern = format!("%{}%", q.replace('%', "\\%").replace('_', "\\_"));
        qb.push(" AND (j.title LIKE ");
        qb.push_bind(pattern.clone());
        qb.push(" ESCAPE '\\' OR j.description LIKE ");
        qb.push_bind(pattern);
        qb.push(" ESCAPE '\\')");
    }
}

pub async fn show(
    State(state): State<AppState>,
    session: Session,
    Path(slug): Path<String>,
) -> AppResult<Response> {
    let viewer = current_user(&session, &state.pool).await?;
    let (flash_status, flash_error) = take_flash(&session).await;

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE slug = ?")
        .bind(&slug)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Lowongan tidak ditemukan.".to_string()))?;

    let client = sqlx::query_as::<_, User>("SELECT * FROM users WHERE id = ?")
        .bind(job.client_id)
        .fetch_one(&state.pool)
        .await?;

    let tags = sqlx::query_as::<_, Tag>(
        r#"
        SELECT t.id, t.name, t.slug
        FROM tags t
        JOIN job_tag jt ON jt.tag_id = t.id
        WHERE jt.job_id = ?
        ORDER BY t.name ASC
        "#,
    )
    .bind(job.id)
    .fetch_all(&state.pool)
    .await?;

    let (proposals_count,): (i64,) =
        sqlx::query_as("SELECT COUNT(*) FROM proposals WHERE job_id = ?")
            .bind(job.id)
            .fetch_one(&state.pool)
            .await?;

    let contract = sqlx::query_as::<_, Contract>("SELECT * FROM contracts WHERE job_id = ? LIMIT 1")
        .bind(job.id)
        .fetch_optional(&state.pool)
        .await?;

    let is_owner = viewer
        .as_ref()
        .is_some_and(|u| policies::can_manage_job(u, &job));
    let can_apply = viewer
        .as_ref()
        .is_some_and(|u| u.is_freelancer() && u.id != job.client_id);
    let can_view_contract = match (&viewer, &contract) {
        (Some(u), Some(c)) => policies::can_view_contract(u, c),
        _ => false,
    };

    let my_proposal = if let Some(u) = viewer.as_ref().filter(|u| u.is_freelancer()) {
        sqlx::query_as::<_, Proposal>(
            "SELECT * FROM proposals WHERE job_id = ? AND freelancer_id = ? LIMIT 1",
        )
        .bind(job.id)
        .bind(u.id)
        .fetch_optional(&state.pool)
        .await?
        .map(|p| MyProposalView {
            created_at: p.created_at,
            bid_formatted: format_rupiah(p.bid_amount),
            estimated_days: p.estimated_days,
            status: p.status,
        })
    } else {
        None
    };

    let proposals = if is_owner {
        sqlx::query_as::<_, ProposalRow>(
            r#"
            SELECT
                p.id, u.username AS freelancer_username, u.karma_score AS freelancer_karma,
                p.bid_amount, p.estimated_days, p.cover_letter, p.status
            FROM proposals p
            JOIN users u ON u.id = p.freelancer_id
            WHERE p.job_id = ?
            ORDER BY p.created_at DESC, p.id DESC
            "#,
        )
        .bind(job.id)
        .fetch_all(&state.pool)
        .await?
        .into_iter()
        .map(|r| ProposalView {
            id: r.id,
            freelancer_username: r.freelancer_username,
            freelancer_karma: r.freelancer_karma,
            bid_formatted: format_rupiah(r.bid_amount),
            estimated_days: r.estimated_days,
            cover_letter: r.cover_letter,
            is_accepted: r.status == "accepted",
            status: r.status,
        })
        .collect()
    } else {
        Vec::new()
    };

    let description_html = markdown_to_safe_html(&job.description);
    let date_short = format_date_short(&job.created_at);
    let budget_min_fmt = format_rupiah(job.budget_min);
    let budget_max_fmt = format_rupiah(job.budget_max);

    render_template(JobShowTemplate {
        active_nav: "jobs",
        user: viewer.as_ref().map(NavUser::from),
        flash_status,
        flash_error,
        job,
        description_html,
        client_username: client.username,
        client_karma: client.karma_score,
        date_short,
        budget_min_fmt,
        budget_max_fmt,
        proposals_count,
        tags,
        is_owner,
        can_apply,
        contract_id: contract.map(|c| c.id),
        can_view_contract,
        my_proposal,
        proposals,
    })
}

pub async fn create(State(state): State<AppState>, session: Session) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    if !policies::can_create_job(&user) {
        return Err(AppError::Forbidden(
            "Hanya Client atau Admin yang dapat memasang lowongan.".to_string(),
        ));
    }

    let tags = sqlx::query_as::<_, Tag>("SELECT id, name, slug FROM tags ORDER BY name ASC")
        .fetch_all(&state.pool)
        .await?
        .into_iter()
        .map(|t| TagCheckView {
            id: t.id,
            name: t.name,
            slug: t.slug,
            checked: false,
        })
        .collect();
    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(JobCreateTemplate {
        active_nav: "post_job",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        tags,
    })
}

pub async fn store(
    State(state): State<AppState>,
    session: Session,
    Form(pairs): Form<Vec<(String, String)>>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };
    if !policies::can_create_job(&user) {
        return Err(AppError::Forbidden(
            "Hanya Client atau Admin yang dapat memasang lowongan.".to_string(),
        ));
    }

    let (title, description, budget_type, budget_min, budget_max, _, tag_ids, tags_input) =
        parse_job_form(&pairs);

    if title.len() < 5 || description.len() < 20 || budget_max < budget_min {
        return Ok(redirect_with_error(
            &session,
            "/jobs/create",
            "Periksa kembali judul (min 5), deskripsi (min 20), dan rentang budget.",
        )
        .await);
    }

    let suffix: String = rand::rng()
        .sample_iter(&rand::distr::Alphanumeric)
        .take(6)
        .map(|c| (c as char).to_ascii_lowercase())
        .collect();
    let slug = format!("{}-{suffix}", slugify(&title));

    let res = sqlx::query(
        r#"
        INSERT INTO jobs (client_id, title, slug, description, budget_type, budget_min, budget_max, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'open')
        "#,
    )
    .bind(user.id)
    .bind(&title)
    .bind(&slug)
    .bind(&description)
    .bind(&budget_type)
    .bind(budget_min)
    .bind(budget_max)
    .execute(&state.pool)
    .await?;

    let job_id = res.last_insert_rowid();
    sync_tags(&state.pool, job_id, &tag_ids, &tags_input).await?;

    Ok(redirect_with_status(
        &session,
        &format!("/jobs/{slug}"),
        "Lowongan berhasil dipublikasikan.",
    )
    .await)
}

pub async fn edit(
    State(state): State<AppState>,
    session: Session,
    Path(slug): Path<String>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE slug = ?")
        .bind(&slug)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Lowongan tidak ditemukan.".to_string()))?;

    if !policies::can_manage_job(&user, &job) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak mengedit lowongan ini.".to_string(),
        ));
    }

    let selected: Vec<(i64,)> = sqlx::query_as("SELECT tag_id FROM job_tag WHERE job_id = ?")
        .bind(job.id)
        .fetch_all(&state.pool)
        .await?;
    let selected_ids: Vec<i64> = selected.into_iter().map(|r| r.0).collect();

    let tags = sqlx::query_as::<_, Tag>("SELECT id, name, slug FROM tags ORDER BY name ASC")
        .fetch_all(&state.pool)
        .await?
        .into_iter()
        .map(|t| TagCheckView {
            checked: selected_ids.contains(&t.id),
            id: t.id,
            name: t.name,
            slug: t.slug,
        })
        .collect();
    let (flash_status, flash_error) = take_flash(&session).await;

    render_template(JobEditTemplate {
        active_nav: "jobs",
        user: Some(NavUser::from(&user)),
        flash_status,
        flash_error,
        job,
        tags,
    })
}

pub async fn update(
    State(state): State<AppState>,
    session: Session,
    Path(slug): Path<String>,
    Form(pairs): Form<Vec<(String, String)>>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE slug = ?")
        .bind(&slug)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Lowongan tidak ditemukan.".to_string()))?;

    if !policies::can_manage_job(&user, &job) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak mengubah lowongan ini.".to_string(),
        ));
    }

    let (title, description, budget_type, budget_min, budget_max, status_opt, tag_ids, tags_input) =
        parse_job_form(&pairs);
    let status = match status_opt.as_str() {
        "in_progress" => "in_progress",
        "closed" => "closed",
        _ => "open",
    };

    sqlx::query(
        r#"
        UPDATE jobs
        SET title = ?, description = ?, budget_type = ?, budget_min = ?, budget_max = ?, status = ?, updated_at = datetime('now')
        WHERE id = ?
        "#,
    )
    .bind(&title)
    .bind(&description)
    .bind(&budget_type)
    .bind(budget_min)
    .bind(budget_max)
    .bind(status)
    .bind(job.id)
    .execute(&state.pool)
    .await?;

    sync_tags(&state.pool, job.id, &tag_ids, &tags_input).await?;

    Ok(redirect_with_status(
        &session,
        &format!("/jobs/{}", job.slug),
        "Perubahan lowongan berhasil disimpan.",
    )
    .await)
}

pub async fn destroy(
    State(state): State<AppState>,
    session: Session,
    Path(slug): Path<String>,
) -> AppResult<Response> {
    let user = match require_verified(&session, &state.pool).await {
        Ok(u) => u,
        Err(resp) => return Ok(resp),
    };

    let job = sqlx::query_as::<_, Job>("SELECT * FROM jobs WHERE slug = ?")
        .bind(&slug)
        .fetch_optional(&state.pool)
        .await?
        .ok_or_else(|| AppError::NotFound("Lowongan tidak ditemukan.".to_string()))?;

    if !policies::can_manage_job(&user, &job) {
        return Err(AppError::Forbidden(
            "Anda tidak berhak menghapus lowongan ini.".to_string(),
        ));
    }

    sqlx::query("DELETE FROM jobs WHERE id = ?")
        .bind(job.id)
        .execute(&state.pool)
        .await?;

    Ok(redirect_with_status(&session, "/jobs", "Lowongan berhasil dihapus.").await)
}

fn parse_job_form(
    pairs: &[(String, String)],
) -> (String, String, String, i64, i64, String, Vec<i64>, String) {
    let mut title = String::new();
    let mut description = String::new();
    let mut budget_type = "fixed".to_string();
    let mut budget_min = 0i64;
    let mut budget_max = 0i64;
    let mut status = "open".to_string();
    let mut tag_ids = Vec::new();
    let mut tags_input = String::new();

    for (k, v) in pairs {
        match k.as_str() {
            "title" => title = v.trim().to_string(),
            "description" => description = v.trim().to_string(),
            "budget_type" => {
                budget_type = if v == "hourly" {
                    "hourly".to_string()
                } else {
                    "fixed".to_string()
                };
            }
            "budget_min" => budget_min = v.trim().parse::<i64>().unwrap_or(0).max(0),
            "budget_max" => budget_max = v.trim().parse::<i64>().unwrap_or(0).max(0),
            "status" => status = v.trim().to_string(),
            "tag_ids" | "tag_ids[]" => {
                if let Ok(id) = v.trim().parse::<i64>() {
                    tag_ids.push(id);
                }
            }
            "tags_input" => tags_input = v.trim().to_string(),
            _ => {}
        }
    }

    (
        title,
        description,
        budget_type,
        budget_min,
        budget_max,
        status,
        tag_ids,
        tags_input,
    )
}

async fn sync_tags(
    pool: &sqlx::SqlitePool,
    job_id: i64,
    tag_ids: &[i64],
    tags_input: &str,
) -> AppResult<()> {
    let mut all_ids: Vec<i64> = tag_ids.to_vec();

    for raw in tags_input.split(',') {
        let name = raw.trim();
        if name.is_empty() {
            continue;
        }
        let slug = slugify(name);
        let existing: Option<(i64,)> = sqlx::query_as("SELECT id FROM tags WHERE slug = ?")
            .bind(&slug)
            .fetch_optional(pool)
            .await?;

        let tid = if let Some((id,)) = existing {
            id
        } else {
            let res = sqlx::query("INSERT INTO tags (name, slug) VALUES (?, ?)")
                .bind(name)
                .bind(&slug)
                .execute(pool)
                .await?;
            res.last_insert_rowid()
        };
        if !all_ids.contains(&tid) {
            all_ids.push(tid);
        }
    }

    sqlx::query("DELETE FROM job_tag WHERE job_id = ?")
        .bind(job_id)
        .execute(pool)
        .await?;

    for tid in all_ids {
        sqlx::query("INSERT OR IGNORE INTO job_tag (job_id, tag_id) VALUES (?, ?)")
            .bind(job_id)
            .bind(tid)
            .execute(pool)
            .await?;
    }

    Ok(())
}
