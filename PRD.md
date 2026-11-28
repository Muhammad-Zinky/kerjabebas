# PRD: KerjaBebas (Utilitarian Retro Freelance Marketplace)

## 1. Project Overview
- **Product Name:** KerjaBebas
- **Concept:** A 100% free freelance marketplace (0% commission, 0% subscription, 0% pay-to-apply) combining modern freelance workflow features (milestones, real-time chat, P2P invoice tracking, karma-based anti-spam) with a fast, dense, retro Web 1.0–2.0 utilitarian UI.
- **Target Performance:** Page load < 500ms, total initial page weight < 100KB, minimal JavaScript.

---

## 2. Strict Tech Stack & Environment
- **PHP Version:** `8.5.10` (leverage PHP 8.5 features where appropriate: readonly DTOs with `clone($dto, [...])`, pipe operator `|>`, `array_first()`, `array_last()`).
- **Framework:** Laravel 12 or 13 (latest PHP 8.5-compatible release).
- **Frontend:** Laravel Blade (SSR) + HTMX (or Alpine.js) for partial updates (table filters, chat submission, milestone status toggles). NO SPA, NO React/Vue.
- **Styling:** Pure Vanilla CSS (`public/css/app.css`, keep total size < 15KB). **DO NOT install Tailwind CSS, Bootstrap, DaisyUI, or any CSS framework.**
- **Database:** PostgreSQL (preferred for native Full-Text Search) or MySQL 8.
- **Real-Time:** Laravel Reverb for live text chat and milestone status updates.
- **Invoice Export:** Print-friendly HTML view (`@media print`) as default. Optional PDF via `barryvdh/laravel-dompdf` (`^3.x` compatible with PHP 8.5).
- **Storage:** Local storage / S3-compatible for chat attachments (max 10MB), deliverables, and P2P payment proofs.

---

## 3. UI/UX Rules (Clean High-Contrast Job Portal)
**AGENT MUST FOLLOW THESE RULES STRICTLY:**
1. **Aesthetic Reference:** Clean, modern, high-contrast job portal (dark charcoal header + crisp white/off-white content area with soft pastel job cards).
2. **Color Palette:**
   - Dark Header & Promo Card: `#141414` background, `#FFFFFF` primary text, `#A1A1AA` secondary text, `#262626` dividers.
   - Light Content Area: `#F9FAFB` / `#FFFFFF` background, `#111827` primary text, `#6B7280` secondary text, `#E5E7EB` borders.
   - Accent & Actions: Solid black pill (`#141414`) for primary buttons, light blue pill (`#60A5FA`) for dark-card CTA.
   - Pastel Card Top Blocks (alternating): Peach (`#FFE1CC`), Mint (`#D4F6ED`), Lavender (`#E3DBFA`), Light Blue (`#DFF3FE`), Soft Pink (`#FBE2F4`), Soft Gray (`#ECEFF4`).
3. **Typography:** Clean modern sans-serif (`Inter` or `Plus Jakarta Sans` via Google Fonts, fallback `system-ui, -apple-system, sans-serif`) for UI, `monospace` only for IDs, codes, and technical tokens.
4. **Top Navbar & Filter Bar (Dark Theme):**
   - Top row: "KerjaBebas" brand on the left, horizontal navigation in the center (`Job Board`, `Messages`, `Contracts`, `Post Job`) with white bottom border on active item, and user profile/quota info on the right.
   - Second row (Job Board): Horizontal dark search & filter bar with thin vertical dividers (Keyword search, Skill Tag, Budget Type, Budget Range).
5. **Job Board Layout (Light Theme, 2 Columns):**
   - Left Sidebar (`±240px`): Dark rounded promo/quota card (`#141414`, `border-radius: 16px`) with light blue pill CTA (`#60A5FA`), followed by a clean `Filters` checkbox panel (Budget Type, popular Skill Tags).
   - Main Content (Right): Header with "Available Jobs" + count pill badge and "Sort by" dropdown, followed by a responsive 3-column (2-column tablet, 1-column mobile) grid of job cards (`border-radius: 18px`, `1px solid #E5E7EB`) with pastel top block (`border-radius: 14px`, date pill, client name, bold title, thin skill pills) and white bottom bar (bold budget, applicant count, black `Details` pill button).
6. **Other Pages (Auth, Job Detail, Profile, Proposal Table):**
   - Consistent high-contrast design: `#141414` header, clean white cards (`1px solid #E5E7EB`, `border-radius: 14px`), black pill primary buttons, and clean rounded form inputs.
7. **Tech Constraint:** Pure Vanilla CSS (`public/css/app.css` using CSS Variables, Flexbox, and CSS Grid). **NO Tailwind CSS, Bootstrap, or other CSS frameworks.**

---

## 4. User Roles
1. **Client:** Post jobs (Markdown), compare proposals in a table, chat with candidates, accept proposal to create contract, manage milestones, download/print invoices, upload P2P transfer proof, leave reviews.
2. **Freelancer:** Manage dense text profile & portfolio links, apply to jobs using free daily quota, chat, submit deliverables per milestone, build karma score.
3. **Admin / Moderator:** Review flagged/spam jobs, moderate disputes, suspend abusive accounts.

---

## 5. Core Features (MVP Scope)
1. **Auth & Profile:**
   - Email/password auth with mandatory email verification.
   - Dense text profile: username, role, bio, karma score, portfolio links (JSON: GitHub, LinkedIn, website), completed contract history.
2. **Job Board (`/` & `/jobs`):**
   - Dense table/list showing: Title, Skill Tags, Budget (`Fixed`/`Hourly`), Proposal Count, Posted Time.
   - Instant filtering by skill tag, budget range, budget type, and full-text search (via HTMX or standard GET query).
3. **Proposal & Anti-Spam Quota System:**
   - Every freelancer gets `5` free daily proposal quotas (reset daily at 00:00 via Laravel Scheduler).
   - Positive reviews increase `karma_score`, which can raise max daily quota.
   - Client views all proposals for a job in a side-by-side comparison table.
4. **Contract & Milestone Workspace (`/contracts/{id}`):**
   - Accepting a proposal creates a `Contract` and sets job status to `in_progress`.
   - Break contract into `Milestones` with statuses: `pending`, `in_progress`, `in_review`, `revision`, `approved`.
   - Freelancer submits `deliverable_url` or file; Client approves or requests revision.
5. **Lightweight Real-Time Chat:**
   - IRC/classic web-chat text layout inside proposal/contract view powered by Laravel Reverb.
   - Supports file attachments up to 10MB with strict MIME-type validation.
6. **P2P Payment Tracking & Invoice:**
   - No payment gateway/escrow fees.
   - Auto-generated print-friendly invoice (`/contracts/{id}/invoice`) per approved milestone.
   - Client uploads `payment_proof_path` (transfer receipt) to mark milestone as paid.
7. **Transparent Reviews:**
   - Only unlocked when contract status is `completed`.
   - Sentiment (`positive`, `neutral`, `negative`) + mandatory text comment. Updates `karma_score`.

---

## 6. Database Schema
- `users`: `id`, `name`, `username` (unique), `email` (unique), `password`, `role` (`client`|`freelancer`|`admin`), `karma_score` (int, default 0), `daily_quota_remaining` (int, default 5), `bio` (text, nullable), `portfolio_links` (json, nullable), `email_verified_at`, `timestamps`.
- `jobs`: `id`, `client_id` (FK -> users), `title`, `slug` (unique), `description` (text/Markdown), `budget_type` (`fixed`|`hourly`), `budget_min` (unsignedBigInteger), `budget_max` (unsignedBigInteger), `status` (`open`|`in_progress`|`closed`), `timestamps`.
- `tags`: `id`, `name`, `slug` (unique), `timestamps`.
- `job_tag`: `job_id` (FK), `tag_id` (FK), primary(`job_id`, `tag_id`).
- `proposals`: `id`, `job_id` (FK), `freelancer_id` (FK -> users), `cover_letter` (text), `bid_amount` (unsignedBigInteger), `estimated_days` (unsignedInteger), `status` (`submitted`|`shortlisted`|`accepted`|`rejected`), `timestamps`.
- `contracts`: `id`, `job_id` (FK), `client_id` (FK), `freelancer_id` (FK), `agreed_amount` (unsignedBigInteger), `status` (`active`|`completed`|`cancelled`), `completed_at` (timestamp, nullable), `timestamps`.
- `milestones`: `id`, `contract_id` (FK), `title`, `description` (text, nullable), `amount` (unsignedBigInteger), `due_date` (date, nullable), `deliverable_url` (string, nullable), `payment_proof_path` (string, nullable), `status` (`pending`|`in_progress`|`in_review`|`revision`|`approved`), `timestamps`.
- `messages`: `id`, `proposal_id` (nullable FK), `contract_id` (nullable FK), `sender_id` (FK -> users), `body` (text), `attachment_path` (string, nullable), `read_at` (timestamp, nullable), `timestamps`.
- `reviews`: `id`, `contract_id` (FK), `reviewer_id` (FK -> users), `reviewee_id` (FK -> users), `sentiment` (`positive`|`neutral`|`negative`), `comment` (text), `timestamps`.

---

## 7. Security & Non-Functional Requirements
- Strictly sanitize rendered Markdown output to prevent XSS.
- Enforce Laravel Policies on all Contract, Milestone, Proposal, and Message actions.
- Rate-limit proposal submissions and chat messages.
- Validate true MIME types on all file uploads.
- Keep core flows functional even with minimal/no JavaScript (progressive enhancement).

---

## 8. Recommended Build Order (For Agent Execution)
1. **Phase 1 — Foundation:** Initialize Laravel (PHP 8.5.10), configure DB, create all migrations, models, relationships, and seeders.
2. **Phase 2 — Retro Layout & Auth:** Build `layouts/app.blade.php` + `public/css/app.css` (<15KB, zero AI slop) and basic email-verified auth + user profile.
3. **Phase 3 — Job Board & Proposals:** Build Job CRUD, dense table Job Board with filters/search, and daily-quota Proposal submission + comparison table.
4. **Phase 4 — Workspace & Milestones:** Build Contract creation, Milestone state machine, deliverable submission, P2P payment proof upload, and `@media print` Invoice.
5. **Phase 5 — Real-Time Chat & Reviews:** Integrate Laravel Reverb for IRC-style chat, add post-contract Reviews + Karma calculation, and scheduled daily quota reset.
