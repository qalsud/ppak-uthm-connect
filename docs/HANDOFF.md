# Session Handoff — PPAK UTHM Connect

*Updated 30 Nov 2026. The admin plan and UI/i18n sweeps are complete. Recent sessions shipped the
finance module, mobile-first parent/teacher dashboards, landing notice photos + carousel, the
notification centre, PWA shell, group progress activities, a report-only CSP and a demo reseed
built around one clean parent/child/teacher chain. The **PERMATA curriculum plan is on hold (KIV)**
pending stakeholder input, and **Web Push is KIV** by product decision. **Read this first in a new
session.***

> **Session wrap — 30 Nov 2026.** Rebuilt the demo data around the four primary logins: the parent's
> three children are all in the demo teacher's **`5tahun`** class at **Tadika Khalifah Junior**, and
> the pending parent's child is in the same class. Attendance, daily activities, individual and group
> progress, growth, medication, invoices, receipts and four message threads now cover that family, so
> each role sees a complete picture. Also fixed a fresh-MySQL migration failure (the invoice-index
> migration dropped an index still needed by the student foreign key) and the pending-login message,
> which was rendering a raw translation key because of a duplicate `inactive` key. **356 tests /
> 2,652 assertions**; Pint, PHPStan, ESLint, `tsc`, the production build and `check:routes` pass.
>
> **Still open:** real mail delivery (live mailer is `log`), CSP enforcement after report review,
> the live session lifetime (cookie is still 120 minutes), and confirmation of Hostinger's weekly
> VPS backups. Off-site encrypted backup automation is deferred; take a manual encrypted DB/photo
> copy before risky migrations or reseeds.
>
> Local-only leftovers: `docker-compose.yml` has a user port edit, the untracked original
> `UAT-REPORT-PPAKUTHM-2026-11-26.md` at the repo root contains plaintext demo passwords (never
> commit it), and the untracked `ppak-uthm-connect_For_LinuxMigration/` pack must be copied manually
> or committed deliberately.

---

## Read these, in this order

1. **`../README.md`** — the current feature map, stack, config and quality gates
2. **`FINANCE-MODULE.md`** — finance domain model, pricing precedence and billing/payment flows
3. **`SECURITY-AUDIT-2026-11.md`** — OWASP audit, applied fixes and residual risks
4. **`DEPLOY-PPAKUTHM.md`** — the live nginx + Docker + Postgres runbook
5. **`GITHUB-ACTIONS.md`** — CI/CD, auto-deploy, nightly backup and guarded reseed workflows
6. **`ppak-uthm-connect_For_LinuxMigration/START-HERE.md`** — migration handoff pack (local-only,
   untracked; copy it with the repo or read it on the old machine)
7. **`PERMATA-CURRICULUM-PLAN.md`** — **KIV**; resume only when stakeholder questions are answered

---

## Current state (verified)

| | |
|---|---|
| Branch | `main`, pushed to `github.com/qalsud/ppak-uthm-connect` |
| Last runtime commit | `2e73870` — demo seeder, MySQL migration fix and pending-login translation |
| CSP baseline | `560e973` — report-only CSP with nonce and reporting endpoint |
| Docs refresh | `7bed808` — README/HANDOFF refresh (docs only) |
| Previous commits | `e1694b7` Larastan fix; `bd65903` landing notice photos + carousel; `c68e692` dashboard redesign; `8abcf88` finance module |
| Tests | **356 passing / 2,652 assertions** on SQLite; the **Postgres 16** CI job also passes |
| Build | clean (`npm run build`, `tsc`, ESLint, Pint, PHPStan) |
| Route guard | `php artisan check:routes` — frontend route names verified (141 checked) |
| CI / deploy | CI green; production deploy of `560e973` succeeded; `/up` returns 200 |
| Live | **https://ppakuthm.com** — CSP is **report-only**, with a matching nonce and `/csp-report` |
| Branch protection | force-push and deletion blocked, admins included; direct pushes still work |
| PWA | manifest, production service worker and offline page shipped |
| Mail | `MAIL_MAILER=log` — no outbound email configured |
| Session cookie | live `Max-Age=7200` (120 minutes) |
| Working tree | local-only `docker-compose.yml` port edit + untracked UAT report + untracked migration pack |

All phases of `ADMIN-CONTROL-PLAN.md` are complete and the issue register is clear.

> **Open decision — payment gateway.** Stripe is a **provisional adapter**; do not build more
> gateway-specific UI/logic until a provider is chosen. The payment-completion race (`SEC-11`) is
> fixed provider-agnostically, so the gateway choice no longer blocks it.

---

## Recent work

- **Demo reseed for role testing (30 Nov 2026).** The primary parent has three children, all in the
  demo teacher's `5tahun` class at Khalifah Junior; the pending parent's child is in the same class.
  The seed now includes full attendance, daily activities, individual and group progress, growth,
  medication, invoices (including a paid receipt) and four message threads for that family, plus two
  public landing notices. Fresh MySQL installs also work: the invoice-index migration now adds the
  replacement unique index before dropping the old one, so the `student_id` foreign key keeps its
  index. The pending-login error was moved to `auth.inactive` to avoid a duplicate-key collision.
- **Report-only CSP (29 Nov 2026).** `SecurityHeaders` generates a per-request nonce, adds
  `Content-Security-Policy-Report-Only`, and sets `Reporting-Endpoints`. Ziggy's inline route script
  and Vite tags carry the nonce. The policy allows same-origin assets, Google Fonts, Reverb
  (`wss://ws.ppakuthm.com`), private/blob images, the PWA worker and same-origin forms. `/csp-report`
  is public, rate-limited, CSRF-exempt and logs a bounded, sanitised payload. Enforcement is pending
  a clean report review; set `CSP_REPORT_ONLY=false` and recreate the app services.
- **Finance module.** Fee catalogue (`FeeItem` + centre/class rates + per-child overrides), draft
  **billing runs**, itemised invoices, a payment ledger with allocations/credits/refunds, parent
  family checkout and statements, finance reports with CSV export. See `FINANCE-MODULE.md`.
- **Mobile-first dashboards.** Compact parent payment banner, child-first cards, contextual teacher
  attendance actions and a safe-area bottom nav.
- **Landing notice photos + carousel.** Public notices can carry photos through a live-only public
  route; the board is a horizontal carousel with 8-second auto-advance, pause and manual controls.
  Limits live in `config/landing.php` / `LANDING_*`.
- **Notification centre, PWA and group activities.** Paginated notification centre with category and
  unread filters; service worker/manifest/offline page; shared group progress activities with
  per-child proficiency, shared photos, conflict detection and parent notifications.
- **Linux migration pack.** Fifteen documents under `ppak-uthm-connect_For_LinuxMigration/`,
  intentionally untracked. `START-HERE.md` and `07-CURRENT-STATE-AND-ROADMAP.md` are the current
  entry points.

Earlier milestones (all shipped): UAT/UI-UX fix batch (`d2d2e78`), Tier-1 debt sweep, Postgres
readiness, realtime chat (Reverb), memo photos, progress-report PDF, seeded two-centre demo.

---

## Immediate next steps

0. **PERMATA curriculum** — **KIV** pending stakeholder input; see
   [`PERMATA-CURRICULUM-PLAN.md`](PERMATA-CURRICULUM-PLAN.md).
1. **Review CSP reports, then enforce.**
   - browse the app normally and check browser console warnings;
   - inspect the app log:
     ```bash
     cd /opt/ppak
     docker compose -f docker-compose.nginx.yml logs app | grep "CSP violation"
     ```
   - if clean, set `CSP_REPORT_ONLY=false` in the live `.env` and recreate the app services.
2. **Configure mail** once SMTP/API credentials exist, then test registration approval and password
   reset. The profile page already exposes per-category email opt-ins.
3. **Session lifetime** — lower the live `SESSION_LIFETIME` from 120 to 60 and recreate
   `app queue scheduler reverb` (needs SSH/deploy access).
4. **Backups** — confirm Hostinger's weekly VPS backups are enabled; keep a manual encrypted
   DB/photo copy before risky migrations or reseeds. Off-site encrypted automation is deferred.
5. **Optional** — tighten branch protection to require a PR plus the three CI checks. This would stop
   direct pushes and therefore direct auto-deploys, so decide deliberately.
6. **Web Push** — **KIV** until scope, privacy and VAPID setup are agreed.

### Issue register — clear

Full detail lives in `ADMIN-CONTROL-PLAN.md` → *Issue register*. The only previously-open item
(`G-i5`, per-centre fee rates) closed with Phase B; `G-i11` / `C-i5` / `C-i8` were accepted by
decision and documented.

---

## Environment (local dev)

- **URL:** `http://ppak-uthm-connect.test` (Laragon)
- **DB:** `ppak_uthm` / `ppak_uthm` / `ppak_secret`
- **PHP:** 8.2+ required; CI/Docker run 8.3 (local Laragon may still be older)
- **XAMPP's MySQL owns 127.0.0.1:3306** — that is what the app uses. Laragon's MySQL is shadowed.
- Tests use **SQLite in-memory** (`phpunit.xml`), so `php artisan test` is DB-independent.
- **Realtime:** run **`php artisan reverb:start --port=8082`** (ws://localhost:8082) for live chat +
  bell; without it they fall back to polling. `.env` already holds generated `REVERB_*` keys.

### Demo accounts & data (from `--seed`)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@ppakuthm.com` | `password123` |
| Teacher | `teacher@ppakuthm.com` | `password123` |
| Parent | `parent@ppakuthm.com` | `password123` |
| Pending parent | `pending@ppakuthm.com` | `password123` |

A fresh `migrate:fresh --seed` produces a complete two-centre demo: children, today's attendance
(including an elevated temperature), medication, growth, an upcoming absence, fee items and rates,
billing/payment data, centre-aware memos and activity-log rows. The primary demo chain is deliberate:
the parent's three children share the teacher's `5tahun` class at Khalifah Junior, and the pending
parent's child is in the same class. The **live** database rotates these passwords; never reuse the
seeded demo password on `ppakuthm.com`.

---

## Working agreements (learned the hard way)

1. **Verify after every edit.** The `edit` tool can fail on CRLF/whitespace mismatches and still
   report success. After a non-trivial edit, confirm (grep/syntax check/read back).
2. **Run the suite after each batch**, not at the end.
3. **Avoid PowerShell `-replace` for code edits** — it eats backticks. Use the `edit` tool, or
   `[System.IO.File]::WriteAllText` with explicit `::ReadAllText`.
4. **`php artisan check:routes`** catches frontend/backend route-name drift.
5. Keep `ADMIN-CONTROL-PLAN.md` → *Issue register* updated as issues are found **and** fixed.
6. **After any migration, run `php artisan migrate` on the dev MySQL DB.** Tests use SQLite
   `:memory:` and rebuild the schema every run, so a missing table/column **passes the suite** and
   only surfaces in the browser as a `Column not found` 500.
7. **Finance labels/settings belong in `config/finance.php`.** Do not hard-code currency, prefixes,
   payment methods, statuses or aging buckets in controllers/views.
8. **Photo routes are audience-sensitive.** Internal memo photos use the authenticated route; public
   notice photos use the live-only `landing.memo-photos.show` route. Never make the internal route
   public.
9. **New inline scripts need the CSP nonce** from `request()->attributes->get('csp_nonce')`, so
   enforcement does not require a rewrite.
10. **Do not commit** `.env`, the local `docker-compose.yml` port edit, the root UAT report or the
    migration pack.

---

## Commands worth knowing

```bash
php artisan test                    # Pest suite
php artisan test --compact          # compact output
vendor/bin/pint --test              # code style check (drop --test to fix)
composer analyse                    # Larastan/PHPStan
npm run lint                        # ESLint
npm run typecheck                   # tsc --noEmit
npm run build                       # tsc + Vite production build
php artisan check:routes            # frontend route names vs registered routes
php artisan reverb:start --port=8082  # realtime WebSockets (ws://localhost:8082)
php artisan migrate                 # apply pending migrations (dev MySQL!)
php artisan migrate:fresh --seed    # reset local DB with the full demo dataset
```

---

## Deferred / not planned

- **Pusher / Ably** — Reverb is the shipped transport; switching is a `BROADCAST_CONNECTION` change.
- **Web Push** — KIV until scope, privacy and VAPID setup are agreed.
- **PERMATA curriculum** — KIV pending stakeholder input.
- **Off-site encrypted backups** — deferred; rely on Hostinger weekly VPS backups plus manual
  encrypted copies before risky changes.
- Auth pages use Laravel Breeze defaults (localised and styled with the app's design tokens).
