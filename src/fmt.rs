use askama::Template;
use axum::response::{Html, IntoResponse, Response};
use chrono::NaiveDateTime;
use pulldown_cmark::{html, Options, Parser};

use crate::error::AppError;

pub fn render_template<T: Template>(tpl: T) -> Result<Response, AppError> {
    let rendered = tpl.render().map_err(AppError::internal)?;
    Ok(Html(rendered).into_response())
}

/// Format integer amount with Indonesian dot thousands separator: 1500000 -> "1.500.000"
pub fn format_rupiah(amount: i64) -> String {
    let negative = amount < 0;
    let digits = amount.unsigned_abs().to_string();
    let mut out = String::with_capacity(digits.len() + digits.len() / 3 + 1);

    for (i, ch) in digits.chars().rev().enumerate() {
        if i > 0 && i % 3 == 0 {
            out.push('.');
        }
        out.push(ch);
    }

    if negative {
        out.push('-');
    }

    out.chars().rev().collect()
}

/// Convert title/name to URL slug
pub fn slugify(input: &str) -> String {
    let mut slug = String::new();
    let mut last_dash = false;

    for ch in input.trim().chars() {
        let lower = ch.to_ascii_lowercase();
        if lower.is_ascii_alphanumeric() {
            slug.push(lower);
            last_dash = false;
        } else if !last_dash && !slug.is_empty() {
            slug.push('-');
            last_dash = true;
        }
    }

    let trimmed = slug.trim_matches('-').to_string();
    if trimmed.is_empty() {
        "item".to_string()
    } else {
        trimmed
    }
}

/// Render Markdown to XSS-safe HTML using pulldown-cmark + ammonia
pub fn markdown_to_safe_html(markdown: &str) -> String {
    let mut options = Options::empty();
    options.insert(Options::ENABLE_STRIKETHROUGH);
    options.insert(Options::ENABLE_TABLES);

    let parser = Parser::new_ext(markdown.trim(), options);
    let mut raw_html = String::new();
    html::push_html(&mut raw_html, parser);

    ammonia::clean(&raw_html)
}

/// Format SQLite timestamp "2026-11-28 10:00:00" to "28 Nov, 2026"
pub fn format_date_short(ts: &str) -> String {
    if let Ok(dt) = NaiveDateTime::parse_from_str(ts, "%Y-%m-%d %H:%M:%S") {
        return dt.format("%d %b, %Y").to_string();
    }
    if ts.len() >= 10 {
        return ts[..10].to_string();
    }
    ts.to_string()
}

/// Return just YYYY-MM-DD from timestamp
pub fn format_date_iso(ts: &str) -> String {
    if ts.len() >= 10 {
        ts[..10].to_string()
    } else {
        ts.to_string()
    }
}

/// Return true if URL starts with http:// or https://
pub fn is_http_url(s: &str) -> bool {
    s.starts_with("http://") || s.starts_with("https://")
}
