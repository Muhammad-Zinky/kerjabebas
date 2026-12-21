use crate::models::{Contract, Job, Proposal, User};

pub fn can_create_job(user: &User) -> bool {
    user.is_client_or_admin()
}

pub fn can_manage_job(user: &User, job: &Job) -> bool {
    user.id == job.client_id || user.role == "admin"
}

pub fn can_create_proposal(user: &User, job: &Job) -> bool {
    user.role == "freelancer" && job.status == "open" && job.client_id != user.id
}

pub fn can_shortlist_proposal(user: &User, job: &Job) -> bool {
    user.id == job.client_id || user.role == "admin"
}

pub fn can_accept_proposal(user: &User, job: &Job, proposal: &Proposal) -> bool {
    (user.id == job.client_id || user.role == "admin")
        && job.status == "open"
        && proposal.status != "accepted"
}

pub fn can_view_contract(user: &User, contract: &Contract) -> bool {
    user.id == contract.client_id
        || user.id == contract.freelancer_id
        || user.role == "admin"
}

pub fn can_manage_milestones(user: &User, contract: &Contract) -> bool {
    user.id == contract.client_id || user.role == "admin"
}

pub fn can_submit_deliverable(user: &User, contract: &Contract) -> bool {
    user.id == contract.freelancer_id
}

pub fn can_access_chat(user: &User, contract: &Contract) -> bool {
    can_view_contract(user, contract)
}

pub fn can_review_contract(user: &User, contract: &Contract) -> bool {
    contract.status == "completed"
        && (user.id == contract.client_id || user.id == contract.freelancer_id)
}
