# PPAK UTHM Connect

A kindergarten / early-childhood management system for **Pusat Pendidikan Awal Kanak-Kanak (PPAK),
Universiti Tun Hussein Onn Malaysia** — covering **Taska Hikmah UTHM** and **Tadika Khalifah
Junior**.

Built on **Laravel 12 + Inertia.js + React (TypeScript) + Tailwind CSS v4 + shadcn/ui**, with a
single role-based login for **Admin · Teacher · Parent**, a **bilingual (BM/EN)** UI, attendance with
**temperature/health screening** and **watermarked check-out photos**, **medication** and **growth**
records, a **fee catalogue → billing run → invoice → payment/refund** finance module, institutional
memos with photos, a public landing notice board, realtime notifications and a **PWA shell**.

---

## Stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.2+ · Laravel 12 |
| Frontend | Inertia.js v2 · React 18 · TypeScript · Vite 7 |
| UI | Tailwind CSS v4 · shadcn/ui (Radix) · Lucide |
| Database | MySQL 8 (default) · Postgres 16 (CI + live) · SQLite for tests |
| Payments | Stripe Checkout (provisional adapter) + an offline payment ledger |
| Receipts / reports | dompdf (receipts, statements, progress reports) · CSV exports |
| Images | GD + FreeType (private disk, watermark, compression) |
| Realtime | Laravel Reverb + Echo (chat + notification bell; polling fallback) |
| PWA | Manifest + production service worker + offline page |
| Quality | Pest 3 · Pint · Larastan/PHPStan · ESLint · `tsc` · GitHub Actions |

---

## Features (implemented)

### Public landing (`/`)
- **Bilingual landing page** with audience entry points for parents, teachers and administrators,
  an about section and a contact call to action.
- **Live notice board** — a horizontal, swipeable carousel of public notices (6 by default,
  auto-advancing every 8 seconds, with pause and manual controls). Notices can be pinned and carry
  photos; photos are served through a **live-only public route** so unpublished notices never leak.
- **Installable PWA shell** with a service worker, web manifest and offline fallback page.

### Admin (`/admin`)
- **Dashboard** — KPIs, a **year selector** for the monthly-income chart, a **month-over-month**
  delta, the **class split**, recent payments, and actionable **"unpaid this month" / "not checked in
  today"** tiles that link through.
- **Registrations** — Pending / Active / Rejected tabs, role filter, search, pagination,
  approve/reject (**single + bulk**).
- **Students** — CRUD, **CSV import/export**, **centre + class** filters, server-side search,
  pagination, parent dropdown, and a **student detail page** (attendance + photos, absences with
  proof, medication, growth, progress incl. group activities, payments/invoices).
- **Teachers** — CRUD, CSV import/export, status + **centre** filters, password reset, bulk delete,
  and an **"unrestricted (no centre)" warning**.
- **Parents** — CRUD, children count, status filter, password reset.
- **Finance**
  - **Fee items** — a reusable charge catalogue (tuition, books, uniform, club, activity, …) with
    default prices, **centre/class rates** and **per-student overrides** (fixed amount or percentage,
    with reason and effective dates).
  - **Billing runs** — draft a run for a year/month, centre/class and due date; review invoices, add
    or remove items individually or in bulk, prorate, remove a child, then **publish** to issue
    numbered invoices. Runs can be cancelled while draft.
  - **Payments ledger** — record offline payments, allocate one payment across invoices (partial and
    family payments), apply credits, void, and refund. Receipts are downloadable per invoice.
  - **Finance reports** — collected/outstanding summary, aging buckets, per-class breakdown and
    **CSV export**.
  - **Transactions** — online (Stripe) payments: list, detail and refund.
- **Memos** — create/edit/delete with **audience targeting** (Everyone / Parents / Teachers / a
  class), a **centre**, and up to **3 photos**. A memo can also be published to the **public landing
  notice board**; the admin form warns that public photos leave the authenticated area.
- **Lists** — admin-editable fixed lists (classes, blood types, relationships, absence reasons,
  progress options, daily-activity fields, …): one source of truth for backend validation *and*
  frontend forms.
- **Centres** — CRUD (deactivate, never delete) plus a header **centre switcher** that scopes the
  whole admin portal.
- **Settings** — operational rules (fee due day, absence window, message edit/length/attachments,
  photo retention/watermark/upload size, reminder lead time) and **scheduler health**.
- **Administrators** — create/edit/deactivate admin accounts, with guards for the **last active
  admin** and self-deletion.
- **Conversations** — oversight of parent↔teacher threads: **reply as the admin**, delete messages,
  **reassign** the teacher, **close/reopen**.
- **Activity log** — audit trail filterable by **user / action / date range**, with **CSV export**.
- **Trash** — restore or permanently delete soft-deleted records.
- **Teacher views** — the teacher screens (attendance, activities, progress, growth) grouped in a
  collapsible sidebar section; admins act on them directly.

### Teacher (`/teacher`)
- **Dashboard** — mobile-first child cards, quick actions, KPIs, attendance controls and contextual
  actions.
- **Attendance register** — by class + date, live counts, mark **"At school"** with an optional
  **temperature + health note** (amber **"Elevated"** flag at ≥ 37.5 °C), **allergies** flagged per
  child, **check out with a photo** (watermarked; documented override when a photo isn't possible),
  and history. Carries the day's **medication requests** with mark-given / not-given, and absence
  approvals.
- **Growth** — record height/weight per child/day with automatic **BMI** (same-day re-entry
  updates), a **class average BMI**, and latest-per-child + full history tables.
- **Daily activities** — PERMATA/KSPK checklist per child.
- **Progress** — grouped Lesson / Activities / Assessment form with helper text + rating chips,
  **optional photos**, per-student history with filters and a summary, and a **progress-report PDF**
  download per student (period selectable). Also supports **group activities**: one shared activity
  for several children, shared photos and details, per-child proficiency, conflict detection and
  parent notifications.
- **Messages** — parent ↔ teacher chat per child. **Memos**.
- **Admin parity** — every teacher screen is also reachable by admins under **Teacher views** in the
  sidebar (acting as the admin, logged to the audit trail).

### Parent (`/parent`)
- **Dashboard** — mobile-first child cards with today's attendance (and check-out photo), a compact
  outstanding-balance banner, quick actions and a safe-area bottom nav.
- **Attendance** — read-only status + history with photos and the check-in temperature.
- **Activities & progress** — latest individual and group activities and progress with rating chips
  and photos, plus a progress-report PDF.
- **Child page** — profile, balance + pay action, attendance history, **medication requests +
  status**, **growth (height/weight/BMI)**, **absence requests**, and progress/activities.
- **Absences** — file an absence for a child; the teacher approves/declines and it syncs into
  attendance.
- **Financials** — outstanding invoices, **Stripe Checkout** (per child or a family selection),
  payment history, **PDF receipts** and an annual **statement PDF**.
- **Messages · Memos · Teachers** (contact list).

### Cross-cutting
- **Single login, role-based**, with a **pending → approved** registration flow.
- **Bilingual** English / Bahasa Melayu across the whole app, **including the auth and profile pages**.
- **Admin-editable settings & lists** — operational rules live in a `settings` table
  (`setting('x', config('y'))`, so config/`.env` remains the fallback), and fixed lists live in
  `list_options`; both are managed from the admin portal.
- **Notification centre + bell** — a paginated centre (`/notifications`) with category and unread
  filters, mark read/unread, delete and bulk read; the header bell shows the latest items and an
  unread badge. Per-category **email opt-ins** live on the profile page, but email delivery stays on
  the `log` mailer until SMTP/API credentials are configured.
- **Realtime** — chat and the notification bell update live over **Laravel Reverb** (self-hosted
  WebSockets, no vendor/subscription); a polling fallback covers when the socket is down.
- **PWA** — `public/manifest.json`, `public/sw.js` and `public/offline.html`; the service worker is
  registered in production builds only.
- **Scheduled tasks** — `media:prune-photos` (daily 03:00) and `fees:send-reminders` (daily 08:00);
  both stamp their last run, shown on `/admin/settings` (with a stale-schedule warning).
- **Image pipeline** — re-encode + **EXIF/GPS stripped**, **timestamp watermark**, **≤1 MB**
  compression, thumbnail, **private storage served only through an authorising route**, and
  **configurable auto-retention** (default 3 days, `media:prune-photos`).
- **Security** — baseline security headers, a **report-only Content Security Policy** with a
  per-request nonce for Ziggy/Vite and a rate-limited `/csp-report` endpoint, trusted-proxy
  configuration, throttled login and an audit log of admin mutations.
- **Audit log** of admin mutations, filterable with CSV export.

---

## Requirements

- PHP **8.2+** (**8.5** recommended and used by CI/Docker) with `gd`, `exif`, `fileinfo`, `pdo_mysql` (`pdo_pgsql` for Postgres)
- Composer, **Node 26 LTS** / npm (Node 20 is end-of-life; 22 and 24 also work)
- MySQL 8 (Laragon's bundled MySQL, or Docker) — or Postgres 16 for production/Supabase
  (see [`DEPLOY-SUPABASE.md`](docs/DEPLOY-SUPABASE.md))

## Quick start

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed        # or: migrate:fresh --seed
npm run build                     # or: npm run dev
```

Then serve it. With **Laragon** the project is reachable at **http://ppak-uthm-connect.test**;
otherwise `php artisan serve --port=8001` → http://localhost:8001.

**Windows shortcut:** double-click **`scripts\start-server.bat`** — it starts the app, Vite, the queue
worker, the scheduler and Reverb (port **8082**), then opens http://127.0.0.1:8001 in your browser.
Closing the service windows stops everything.

### Or: the whole stack in Docker

```bash
docker compose up --build
```

Brings up the app (`http://localhost:8001` — the same image as the production deploy), **Reverb**
(`ws://localhost:8082`, live chat + bell), the scheduler, MySQL (host `:3307`), Redis (host `:6380`)
and phpMyAdmin (`http://localhost:8081`). Host ports are offset so they don't clash with Laragon,
and it seeds the demo on first boot.

> `php artisan storage:link` is **not required** — attendance/progress photos live on a private disk
> and are streamed through an authorised route.

## Demo accounts (from `--seed`)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@ppakuthm.com` | `password123` |
| Teacher | `teacher@ppakuthm.com` | `password123` |
| Parent | `parent@ppakuthm.com` | `password123` |
| Pending parent | `pending@ppakuthm.com` | `password123` |

> The primary demo chain is deliberate: the parent's three children are all in the demo teacher's
> **`5tahun`** class at **Tadika Khalifah Junior**, and the pending parent's child is in the same
> class. Approving the pending account therefore reveals a complete parent/child/teacher dashboard.
> The extra seeded accounts are background data for admin filters, centre switching and class
> scoping; the primary role checks only need the four logins above.

> The **live** database rotates these passwords. Never reuse the seeded demo password on
> `ppakuthm.com`.

## Registration / approval flow

- A new registration creates a **parent** account with `status = pending`.
- Pending accounts **cannot log in** until an admin approves them (Registrations page).
- Only `status = active` accounts pass `EnsureAccountIsActive`.

---

## Tests & style

```bash
php artisan test       # Pest — 356 tests / 2,652 assertions
vendor/bin/pint --test # Laravel code style
composer analyse       # Larastan/PHPStan
npm run lint           # ESLint (React hooks + TypeScript)
npm run typecheck      # tsc --noEmit
npm run build          # tsc typecheck + Vite production build
php artisan check:routes  # frontend route names vs registered routes
```

CI runs four jobs on every push/PR: **Backend (Pint + tests + Larastan)**, **Backend (Postgres 16)**,
**Frontend (ESLint + typecheck + dependency audit + build)** and a **Docker image build**. A green
`main` build auto-deploys when `AUTO_DEPLOY=true` — see [`GITHUB-ACTIONS.md`](docs/GITHUB-ACTIONS.md).

## Configuration

`.env` keys (all optional — sensible defaults; see `.env.example`):

```ini
# Finance labels/settings live in config/finance.php (currency, prefixes,
# fee categories, payment methods, statuses, aging buckets).
FINANCE_CURRENCY=MYR
FINANCE_INVOICE_PREFIX=INV
FINANCE_PAYMENT_PREFIX=RCPT

# Public landing notice board (carousel).
LANDING_NOTICE_LIMIT=6
LANDING_CAROUSEL_INTERVAL=8000

# Content Security Policy. Report-only until the reports are clean.
CSP_ENABLED=true
CSP_REPORT_ONLY=true
CSP_REPORT_URI=/csp-report
CSP_REVERB_WS=ws://127.0.0.1:8082

# Payments (optional: without keys the UI shows a graceful "unavailable" notice)
# NOTE: the payment gateway is not final; Stripe is a provisional adapter.
STRIPE_PUBLISHABLE_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
# Webhook endpoint: POST /stripe/webhook  (checkout.session.completed)

# Realtime (Laravel Reverb). Start it with `php artisan reverb:start`; without it,
# chat and the bell fall back to polling.
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_HOST="localhost"
REVERB_PORT=8082
REVERB_SCHEME=http

# Attendance / progress photos
MEDIA_DISK=attendance
MEDIA_MAX_UPLOAD_KB=10240
MEDIA_MAX_DIMENSION=1600
MEDIA_TARGET_KB=1024
MEDIA_WATERMARK=true
CHECKOUT_PHOTO_REQUIRED=true
CHECKOUT_PHOTO_RETENTION_DAYS=3

# Mail: configure a real mailer before relying on resets/approvals/reminders.
MAIL_MAILER=log
```

> Most operational rules are **admin-editable** at **`/admin/settings`** (stored in the
> `settings` table): fee due day, absence window, message edit window/length/attachments, photo
> retention/watermark/upload, and reminder lead time. The `.env` values above are the **fallback
> defaults** — code reads `setting('key', config('…'))`, so the DB wins when a row exists and the
> config value is used otherwise. Fee item prices and overrides live at `/admin/fee-items`.

## Where to look

```
routes/web.php                     all routes (admin, teacher, parent, notifications, photos, webhook, CSP)
app/Http/Controllers/Admin/        dashboard, registrations, students (+ contacts), teachers, parents,
                                   fee items, billing runs, payments, transactions, finance reports,
                                   settings, administrators, lists, centres, memos, conversations,
                                   activity log, trash
app/Http/Controllers/Teacher/      dashboard, attendance, activities, progress (individual + group),
                                   growth, messages, memos, medications, absences
app/Http/Controllers/Parent/       dashboard, attendance, activities, child, financials,
                                   payments, messages, memos, contact, medications, absences
app/Services/Finance/              pricing, billing runs, payments, refunds, statements, reports
app/Services/Images/ImageStore.php watermark + compression pipeline (reusable)
app/Support/                       Lists (editable lists), Settings (operational settings),
                                   ActiveCentre (centre switcher)
app/Models/                        User, Student, Centre, Attendance, AttendancePhoto, ProgressRecord,
                                   ProgressGroupActivity, ProgressPhoto, FinancialRecord, FeeItem,
                                   BillingRun, InvoiceItem, Payment, PaymentAllocation, PaymentRefund,
                                   Memo, ListOption, Setting, Message, Conversation, ActivityLog,
                                   MedicationRequest, GrowthRecord, AbsenceRequest, Guardian,
                                   EmergencyContact, AuthorisedCollector
app/Http/Middleware/SecurityHeaders.php  security headers + report-only CSP + nonce
resources/js/Layouts/app-shell.tsx sidebar + top bar, collapsible "Teacher views" group
resources/js/Pages/                Admin · Teacher · Parent · Auth · Profile · Notifications · Welcome
resources/js/Components/           chat-inbox, notification-bell, landing-notice-carousel,
                                   photo-upload/photo-thumb, rating-chip, pagination,
                                   check-in-dialog, checkout-dialog, confirm-dialog, csv-import-dialog, …
resources/views/pdf/               receipt, statement and progress-report templates
config/finance.php                 finance labels, statuses, methods, prefixes, aging buckets
config/landing.php                 public notice limit + carousel interval
config/security.php                CSP enable/report-only/report URI/Reverb origin
database/seeders/DatabaseSeeder.php full demo dataset (centres, attendance, health, growth, fees, chat)
tests/Feature/                     Pest feature suite
lang/en.json · lang/ms.json        bilingual keys
docs/                              project documentation (index: docs/README.md)
scripts/start-server.bat           Windows local dev launcher
```

## Documentation

| File | Contents |
|---|---|
| [`docs/README.md`](docs/README.md) | **Documentation index** — all docs grouped by status |
| [`HANDOFF.md`](docs/HANDOFF.md) | **Read first in a new session** — verified state, environment, next steps |
| [`guides/PPAK-Testing-Guide.pdf`](docs/guides/PPAK-Testing-Guide.pdf) | **Printable user testing guide** — smoke test, role checks, cross-role flows, issue reporting |
| [`FINANCE-MODULE.md`](docs/FINANCE-MODULE.md) | Finance domain model, pricing precedence, billing/payment/refund flows, reports and extension points |
| [`ADMIN-CONTROL-PLAN.md`](docs/ADMIN-CONTROL-PLAN.md) | The phased admin plan (all phases done) + issue register |
| [`PERMATA-CURRICULUM-PLAN.md`](docs/PERMATA-CURRICULUM-PLAN.md) | **On hold (KIV)** — PERMATA curriculum integration; awaiting stakeholder input |
| [`PARENT-TEACHER-REVIEW.md`](docs/PARENT-TEACHER-REVIEW.md) | Historical parent/teacher audit + progress overhaul |
| [`ADMIN-REVIEW.md`](docs/ADMIN-REVIEW.md) | Admin sweep: what was fixed, backlog progress |
| [`CHECKOUT-PHOTOS-PLAN.md`](docs/CHECKOUT-PHOTOS-PLAN.md) | Photo upload design (watermark, retention, chat delivery) |
| [`LITTLELIVES-COMPARISON.md`](docs/LITTLELIVES-COMPARISON.md) | Feature comparison vs LittleLives + gap roadmap |
| [`FUNCTIONAL-REVIEW.md`](docs/FUNCTIONAL-REVIEW.md) | Module-by-module functionality review + prioritized improvements |
| [`DEBT-REGISTER.md`](docs/DEBT-REGISTER.md) | Technical debt register — Tier-1 sweep (6 Nov 2026), prioritised P0–P3 |
| [`MESSAGES-REVIEW.md`](docs/MESSAGES-REVIEW.md) | Messages module sweep (functionality · UX · UI) |
| [`UI-UX-REVIEW.md`](docs/UI-UX-REVIEW.md) | Screenshot-based UI/UX audit (Nov 2026) with prioritised fixes |
| [`SECURITY-AUDIT-2026-11.md`](docs/SECURITY-AUDIT-2026-11.md) | OWASP Top 10 + React/Inertia security audit and residual risks |
| [`GITHUB-ACTIONS.md`](docs/GITHUB-ACTIONS.md) | CI/CD, auto-deploy, nightly backup and guarded reseed workflows |
| [`DEPLOY.md`](docs/DEPLOY.md) | Deploying a demo (tunnel, Railway/Render, serverless) + demo script |
| [`DEPLOY-SERVER.md`](docs/DEPLOY-SERVER.md) | Full stack on your own VPS (Caddy, or nginx + certbot) + HTTPS |
| [`DEPLOY-SUPABASE.md`](docs/DEPLOY-SUPABASE.md) | Supabase Postgres + Storage for a temporary demo |
| [`DEPLOY-PPAKUTHM.md`](docs/DEPLOY-PPAKUTHM.md) | Exact runbook for the live `ppakuthm.com` deployment (nginx + certbot + Docker) |
| [`FIX-PLAN-2026-11.md`](docs/FIX-PLAN-2026-11.md) | Combined UI/UX + UAT fix plan (Nov 2026) |

## Continuing this work (handoff)

**Where we left off.** The current runtime is **`2e73870`** — the demo seeder, MySQL migration and
pending-login translation refresh — on top of the report-only CSP baseline **`560e973`**. **356
tests / 2,652 assertions** pass, CI is green on SQLite and Postgres 16, and the production deploy
succeeded. Recent sessions shipped the **finance module**, the **mobile-first parent/teacher
dashboards**, **landing notice photos + carousel**, the **notification centre**, **PWA shell**,
**group progress activities**, the **report-only CSP** and a **clean parent/child/teacher demo chain**.
Minimal **branch protection** is applied on `main` (force-push and deletion blocked, admins included;
direct pushes still work).

**Known open items:**
- **Mail delivery** — the repo/live mailer is `log`; configure SMTP/API credentials before relying on
  password resets, approvals or fee reminders.
- **CSP enforcement** — review `/csp-report` output in browser consoles and app logs, then set
  `CSP_REPORT_ONLY=false` and recreate the app services.
- **Session lifetime** — the live cookie is still 120 minutes; lowering it to 60 needs SSH/deploy env
  access.
- **Backups** — off-site encrypted automation is deferred; confirm Hostinger's weekly VPS backups and
  keep a manual encrypted DB/photo copy before risky migrations or reseeds.
- **Web Push** — KIV until scope, privacy and VAPID setup are agreed.

**Start a new session** in `C:\laragon\www\ppak-uthm-connect` and read **[`HANDOFF.md`](docs/HANDOFF.md)**
first — verified state, environment notes, working agreements and next steps. A Linux migration
handoff pack lives in the local, untracked `ppak-uthm-connect_For_LinuxMigration/` folder; copy it
manually or commit it deliberately.

**Good places to pick up:**
- **Finance** — [`FINANCE-MODULE.md`](docs/FINANCE-MODULE.md) explains the domain model, pricing
  precedence, billing/payment flows and extension points.
- **PERMATA curriculum** — [`PERMATA-CURRICULUM-PLAN.md`](docs/PERMATA-CURRICULUM-PLAN.md) — **on
  hold (KIV)** pending stakeholder input; the plan and open questions are ready to pick up.
- **Tier 2** ([`LITTLELIVES-COMPARISON.md`](docs/LITTLELIVES-COMPARISON.md)) — school calendar/events,
  growth chart, light admissions pipeline.
- **Realtime** ([`MESSAGES-REVIEW.md`](docs/MESSAGES-REVIEW.md)) — true realtime chat shipped; still
  open: the **general/centre thread** (new schema).

---

## Roadmap

**Shipped:** check-in **temperature + health check** · **health & medication** · **growth tracking**
(height/weight/BMI + class average) · scheduled **fee reminders** · **absence requests** ·
**per-centre/class fees and per-child overrides** · **billing runs + itemised invoices** · **payment
ledger, credits and refunds** · **finance reports + CSV** · parent **statements** · **group progress
activities** · **landing notices with photos** · **notification centre** · **PWA shell** · **realtime
chat/bell** · **report-only CSP**.

**Next up:** mail delivery, CSP enforcement, error tracking, session-lifetime review.

**Later:** school **calendar/events** · growth **chart** · light **admissions pipeline** · Web Push
(KIV) · **general/centre chat thread**.

**Hosting:** deploy (Hostinger or Railway), configure `.env`, run migrations, and ensure the scheduler
runs (`schedule:run` → `media:prune-photos` + `fees:send-reminders`), plus backups.

## Notes for contributors

- `npm install` uses `legacy-peer-deps` (see `.npmrc`).
- **PWA is installed** through `public/sw.js`; the service worker registers in production builds
  only. If a browser holds an old worker after a deploy, unregister it once.
- Photos are **private**: never expose them via `public/`; always serve through the authorised route.
  The single exception is a **live public notice** photo, which uses the dedicated live-only route.
- Finance labels, statuses, prefixes and aging buckets belong in `config/finance.php`, not in
  controllers or views.
- Any new inline script needs the per-request CSP nonce (`request()->attributes->get('csp_nonce')`)
  so the policy can be enforced later without rework.
- Keep secrets in `.env` only.
