use serde::{Deserialize, Serialize};
use sqlx::FromRow;

#[derive(Debug, Clone, FromRow, Serialize, Deserialize)]
pub struct User {
    pub id: i64,
    pub name: String,
    pub username: String,
    pub email: String,
    pub google_id: Option<String>,
    pub email_verified_at: Option<String>,
    pub password: Option<String>,
    pub role: String,
    pub karma_score: i64,
    pub daily_quota_remaining: i64,
    pub bio: Option<String>,
    pub portfolio_links: Option<String>,
    pub created_at: String,
    pub updated_at: String,
}

impl User {
    pub fn is_verified(&self) -> bool {
        self.email_verified_at
            .as_deref()
            .is_some_and(|v| !v.is_empty())
    }

    pub fn is_client_or_admin(&self) -> bool {
        self.role == "client" || self.role == "admin"
    }

    pub fn is_freelancer(&self) -> bool {
        self.role == "freelancer"
    }
}

#[derive(Debug, Clone, FromRow)]
pub struct Tag {
    pub id: i64,
    pub name: String,
    pub slug: String,
}

#[derive(Debug, Clone, FromRow)]
pub struct Job {
    pub id: i64,
    pub client_id: i64,
    pub title: String,
    pub slug: String,
    pub description: String,
    pub budget_type: String,
    pub budget_min: i64,
    pub budget_max: i64,
    pub status: String,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, FromRow)]
pub struct Proposal {
    pub id: i64,
    pub job_id: i64,
    pub freelancer_id: i64,
    pub cover_letter: String,
    pub bid_amount: i64,
    pub estimated_days: i64,
    pub status: String,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, FromRow)]
pub struct Contract {
    pub id: i64,
    pub job_id: i64,
    pub client_id: i64,
    pub freelancer_id: i64,
    pub agreed_amount: i64,
    pub status: String,
    pub completed_at: Option<String>,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, FromRow)]
pub struct Milestone {
    pub id: i64,
    pub contract_id: i64,
    pub title: String,
    pub description: Option<String>,
    pub amount: i64,
    pub due_date: Option<String>,
    pub deliverable_url: Option<String>,
    pub payment_proof_path: Option<String>,
    pub status: String,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, FromRow, Serialize, Deserialize)]
pub struct Message {
    pub id: i64,
    pub proposal_id: Option<i64>,
    pub contract_id: Option<i64>,
    pub sender_id: i64,
    pub body: String,
    pub attachment_path: Option<String>,
    pub read_at: Option<String>,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, FromRow, Serialize, Deserialize)]
pub struct Review {
    pub id: i64,
    pub contract_id: i64,
    pub reviewer_id: i64,
    pub reviewee_id: i64,
    pub sentiment: String,
    pub comment: String,
    pub created_at: String,
    pub updated_at: String,
}

#[derive(Debug, Clone, Default, Serialize, Deserialize)]
pub struct PortfolioLinks {
    pub github: Option<String>,
    pub linkedin: Option<String>,
    pub website: Option<String>,
}

impl PortfolioLinks {
    pub fn from_json(raw: Option<&str>) -> Self {
        raw.and_then(|s| serde_json::from_str::<Self>(s).ok())
            .unwrap_or_default()
    }

    pub fn non_empty_pairs(&self) -> Vec<(String, String)> {
        let mut out = Vec::new();
        for (label, opt) in [
            ("github", &self.github),
            ("linkedin", &self.linkedin),
            ("website", &self.website),
        ] {
            if let Some(url) = opt.as_deref() {
                let trimmed = url.trim();
                if !trimmed.is_empty() {
                    out.push((label.to_string(), trimmed.to_string()));
                }
            }
        }
        out
    }
}
