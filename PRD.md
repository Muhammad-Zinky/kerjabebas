# PRD: KerjaBebas (Clean High-Contrast Freelance Marketplace)

## 1. Project Overview
- **Product Name:** KerjaBebas
- **Branch Aktif:** `feat/rust-axum` (arsip Laravel lama disimpan di branch `main`)
- **Concept:** A 100% free freelance marketplace (0% commission, 0% subscription, 0% pay-to-apply) combining modern freelance workflow features (milestones, real-time WebSocket chat, P2P invoice tracking, karma-based anti-spam) with a fast, high-contrast SSR interface.
- **Target Performance:** Extremely fast SSR response (< 50ms local), minimal JS, zero heavy frontend frameworks.

---

## 2. Strict Tech Stack & Environment
- **Language & Runtime:** Rust (`1.100.1`, `stable-x86_64-pc-windows-msvc`) + Tokio async runtime.
- **Web Framework:** Axum `0.8` (pure SSR + native WebSocket via `axum::extract::ws`).
- **Template Engine:** Askama `0.12` (compile-time type-safe SSR templates in `templates/`).
- **Database & Migrations:** SQLx `0.8` (local SQLite at `data/kerjabebas.sqlite`, schema kept PostgreSQL-ready).
- **Session & Auth:** `tower-sessions 0.15` (`tower-sessions-sqlx-store 0.15`), Argon2 password hashing, email verification, and Google OAuth 2.0 via `reqwest` (`rustls-tls`).
- **Markdown & Security:** `pulldown-cmark` + `ammonia` (strict anti-XSS sanitization).
- **Styling:** Pure Vanilla CSS in `static/css/app.css` (NO Tailwind, NO Bootstrap, NO frontend framework).

---

## 3. UI/UX Rules (Clean High-Contrast Job Portal)
1. **Color Palette:**
   - Dark Header & Filter Bar: `#141414` (white/muted text `#FFFFFF` / `#A1A1AA`)
   - Content Background: `#F9FAFB` / `#FFFFFF`
   - Card Borders: `1px solid #E5E7EB` with `border-radius: 14px–18px`
   - Primary Action Button: Black pill (`#141414`)
   - Dark Card CTA Button: Light blue pill (`#60A5FA`)
   - Alternating Pastel Top Blocks on Job Cards: peach (`#FFE1CC`), mint (`#D4F6ED`), lavender (`#E3DBFA`), light blue (`#DFF3FE`), soft pink (`#FBE2F4`), soft gray (`#ECEFF4`)
2. **Typography:** `Plus Jakarta Sans` / `Inter` (fallback system-ui) for UI; `monospace` strictly for IDs/codes.
3. **Layout:** Responsive 3-column job card grid; clean cards on Auth, Job Detail, Profile, Proposals, and Contract Workspace pages.
4. **Print Support:** Invoice page (`/contracts/{id}/invoice`) styled with `@media print` for direct PDF export (`Ctrl + P`).

---

## 4. Folder Structure
- `Cargo.toml` — dependencies + 2 binaries (`kerjabebas` & `seed`)
- `migrations/0001_init.sql` — tables: `users` (incl. `google_id`, nullable `password`), `jobs`, `tags`, `job_tag`, `proposals`, `contracts`, `milestones`, `messages`, `reviews`
- `src/auth/` — session auth, Argon2, email verification, Google OAuth 2.0
- `src/handlers/` — `jobs.rs`, `proposals.rs`, `contracts.rs`, `milestones.rs`, `profile.rs`, `chat.rs`, `reviews.rs`
- `src/policies.rs` — authorization guards (return `403 Forbidden` when unauthorized)
- `src/bin/seed.rs` — demo account seeder (`client1@kerjabebas.test`, `freelancer1@kerjabebas.test`, etc., password: `password`)
- `templates/` & `static/css/app.css` — 13 Askama templates + Vanilla CSS
- `tests/` — `phase4_flow.rs` & `phase5_flow.rs` automated integration tests (`cargo test`)

---

## 5. Implementation Status & Roadmap
- **Phase 1–5 + Google OAuth (DONE & Passing `cargo test`):**
  - Job board with keyword/tag/type/budget-range filters
  - Proposal submission with `daily_quota_remaining`
  - Atomic DB transaction for Accept Proposal -> create `Contract`, set job to `in_progress`, redirect to `/contracts/{id}`
  - Policy-protected Contract Workspace (`/contracts/{id}`)
  - Full Milestone management (create, start, upload deliverable URL/file, approve/request revision, upload & view P2P payment proof)
  - Print-ready P2P Invoice (`/contracts/{id}/invoice`)
  - Real-time chat via **native Axum WebSocket + `tokio::sync::broadcast`** + multipart file attachments (max 10MB)
  - Post-contract Reviews (unlocked only when contract status is `completed`, duplicate-protected) + atomic `karma_score` update
  - Background Tokio task to reset `daily_quota_remaining` daily at `00:00`
