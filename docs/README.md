# Project documentation

Start with the root [README](../README.md) for the feature map, setup and local development.
*Index refreshed 30 Nov 2026 (runtime `560e973` plus the seeder/migration refresh).*

## Start here

| Doc | Status | Contents |
|---|---|---|
| [`HANDOFF.md`](HANDOFF.md) | **current** | Verified state, environment, decisions and next steps — read this first in a new session |
| [`FINANCE-MODULE.md`](FINANCE-MODULE.md) | **current** | Finance domain model, pricing precedence, billing/payment/refund flows, reports and extension points |
| [`DEBT-REGISTER.md`](DEBT-REGISTER.md) | reference | Prioritised technical-debt ledger (6 Nov 2026); several P0/P1 items have since been fixed |
| [`DEPLOY.md`](DEPLOY.md) | **current** | Demo deployment: tunnel, Railway/Render, serverless, demo script |
| [`DEPLOY-SERVER.md`](DEPLOY-SERVER.md) | **current** | Full stack on your own VPS (Caddy, or nginx + certbot), with HTTPS |
| [`DEPLOY-SUPABASE.md`](DEPLOY-SUPABASE.md) | **current** | Supabase Postgres + Storage for a temporary demo |
| [`DEPLOY-PPAKUTHM.md`](DEPLOY-PPAKUTHM.md) | **runbook** | Exact deployment used for the live `ppakuthm.com` instance (nginx + certbot + Docker) |
| [`GITHUB-ACTIONS.md`](GITHUB-ACTIONS.md) | **runbook** | CI/CD: auto-deploy, nightly backup and guarded reseed workflows |
| [`SECURITY-AUDIT-2026-11.md`](SECURITY-AUDIT-2026-11.md) | **audit** | OWASP Top 10 + React/Inertia security audit, fixes and residual risks |
| [`UI-UX-REVIEW.md`](UI-UX-REVIEW.md) | audit | Screenshot-based UI/UX audit (Nov 2026); fixes tracked in `FIX-PLAN-2026-11.md` |
| [`guides/`](guides/) | **current** | Five-page demo handouts for admin, teacher and parent users |
| [`UAT-REPORT-PPAKUTHM-2026-11-26.md`](UAT-REPORT-PPAKUTHM-2026-11-26.md) | baseline | Redacted pre-fix UAT execution report (48 scenarios) |
| [`FIX-PLAN-2026-11.md`](FIX-PLAN-2026-11.md) | **plan** | Combined UI/UX + UAT fix plan, decisions, phases and acceptance criteria |
| [`demo-accounts.txt`](demo-accounts.txt) | reference | Seeded demo emails; public deployments rotate the passwords |

## Plans

| Doc | Status | Contents |
|---|---|---|
| [`ADMIN-CONTROL-PLAN.md`](ADMIN-CONTROL-PLAN.md) | done | Phased admin plan + issue register |
| [`CHECKOUT-PHOTOS-PLAN.md`](CHECKOUT-PHOTOS-PLAN.md) | shipped | Watermarked checkout photos, retention and chat delivery |
| [`PERMATA-CURRICULUM-PLAN.md`](PERMATA-CURRICULUM-PLAN.md) | **KIV** | PERMATA curriculum integration; awaiting stakeholder input |

## Reviews and reference

Historical context — useful when revisiting a module, but `HANDOFF.md` is the source of truth for
the current state.

| Doc | Contents |
|---|---|
| [`ADMIN-REVIEW.md`](ADMIN-REVIEW.md) | Admin sweep: what was fixed, backlog progress |
| [`FUNCTIONAL-REVIEW.md`](FUNCTIONAL-REVIEW.md) | Module-by-module functionality review |
| [`LITTLELIVES-COMPARISON.md`](LITTLELIVES-COMPARISON.md) | Feature comparison vs LittleLives + gap roadmap |
| [`MESSAGES-REVIEW.md`](MESSAGES-REVIEW.md) | Messaging module sweep (functionality, UX, UI) |
| [`PARENT-TEACHER-REVIEW.md`](PARENT-TEACHER-REVIEW.md) | Parent/teacher audit + progress overhaul |

> A separate Linux migration handoff pack lives at `../ppak-uthm-connect_For_LinuxMigration/`.
> It is intentionally untracked and local-only; copy it manually or commit it deliberately.
