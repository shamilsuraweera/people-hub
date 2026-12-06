# PeopleHub

A compact in-house **HRMS** built with plain PHP 8 and MariaDB: employees, onboarding, attendance, leave workflow, Sri Lankan payroll (EPF / ETF / APIT), reporting, and a REST API. No framework on purpose, so the fundamentals (routing, PDO, sessions, CSRF, RBAC) are all visible in about 3,000 lines of PHP.

## Features

| Area | What it does |
|---|---|
| **Employees** | CRUD, live AJAX search and filters, CSV import with per-line validation report, CSV export (formula-injection safe), pay components (allowances/deductions) |
| **Onboarding** | Template checklist auto-created for every new hire, tasks assigned to HR / manager / employee / admin with due dates, notifications and progress bars |
| **Attendance** | Clock in/out, late and short-day rules (09:00 start, 15 min grace, 8 h), CSV import from biometric exports, monthly summary with an unexplained-absence count; HR can add, correct or delete a day with a mandatory reason (before/after values audited); months with approved payroll are locked |
| **Holidays** | Calendar everyone can see (and upcoming holidays on the dashboard); HR adds/removes dates or bulk-loads a CSV. Changes re-count pending leave requests that cover the date, never approved ones, and are blocked in payroll-locked months |
| **Leave** | Employee → manager → HR approval, working-day maths (weekends and holidays excluded, half days), balance reservation, overlap and balance checks, in-app notifications, optional Slack/Teams webhook |
| **Payroll** | Monthly run from salary + allowances − no-pay days (approved no-pay leave, late joiners and, optionally, unexplained attendance absences); EPF 8/12 %, ETF 3 %, APIT slabs; four-eyes approval; lock; PDF payslips; bank-transfer CSV |
| **Reports** | Headcount, hires vs exits, attrition, leave utilisation, payroll cost; Excel export; salary data restricted to payroll managers |
| **REST API** | Bearer-token JSON API (`/api/v1`), OpenAPI spec in `api/openapi.yaml` |
| **Users & access** | Admin screens to create/edit/deactivate users, link them to employees, change roles, reset passwords (temporary password, forced change at next sign-in, API tokens revoked), plus a roles × permissions matrix; guards against self-lockout and removing the last admin |
| **Account** | Self-service password change with a strength policy |
| **Documents** | Per-employee file upload (PDF/JPG/PNG/DOCX, 5 MB), content-sniffed, stored outside the web root under random names, downloads audited and limited to HR and the owner |
| **Audit log** | Filterable viewer (user, action, entity, date range) for logins, changes, approvals, exports and downloads |
| **Security** | RBAC, Argon2id, CSRF, login throttling, CSP, audit log, hashed API tokens — see [docs/SECURITY.md](docs/SECURITY.md) |
| **Operations** | Backup/restore scripts, deploy scripts (bash + PowerShell), scheduled jobs for leave accrual and approval reminders — see [docs/xampp-windows-deploy.md](docs/xampp-windows-deploy.md) |

Schema: [docs/ERD.md](docs/ERD.md).

## Run it locally

Requirements: PHP ≥ 8.2 (`pdo_mysql`, `mbstring`, `zip`, `gd`, `sodium`), MariaDB/MySQL, Composer.

```bash
composer install
cp .env.example .env                 # set DB_* values
# create the database and user (and a second DB for tests)
php bin/migrate.php                  # apply SQL migrations
php bin/seed.php                     # demo data
composer serve                       # http://localhost:8080
```

Demo logins (password `Password@123`): `admin@`, `hr@`, `manager@`, `employee@peoplehub.test`.

A nice walkthrough: sign in as **employee** → request leave → sign in as **manager** → approve → **hr** → approve → balance is deducted. Then as **hr** run payroll for the month, as **admin** approve it, and as **employee** download your payslip PDF.

## Tests

```bash
composer test        # PHPUnit: 181 tests against the separate DB_NAME_TEST database
```
Unit tests cover validation, routing, payroll maths (hand-computed EPF/ETF/APIT cases) and attendance rules. Integration tests cover login/lockout, RBAC, the leave workflow (incl. self-approval and double-decision guards), payroll lifecycle, onboarding, CSV import, API tokens, user administration (last-admin and self-lockout guards, password reset/change) document upload validation, manual attendance corrections and absence counting, and the holiday calendar.

## Interface

A token-driven design system ("Cortex") in plain CSS and small vanilla-JS modules, with no build step on the server. Fluent icons come from a committed SVG sprite, Manrope is self-hosted, tables become card lists on phones, charts are server-rendered, and confirmations use `<dialog>`. Needs a browser with CSS `light-dark()` (Chrome 123+, Safari 17.5+, Firefox 120+).

**Appearance screen** (Account > Appearance) with a live preview: theme (light/dark/system), six palettes (Slate, Neutral, Warm, Ocean, Forest, Plum), seven accents, five body fonts, text size, density, corner radius, outline or filled menu icons, reduced motion, and sidebar state. Choices apply instantly, are rendered server-side from a whitelisted cookie (no flash, no inline script) and are also saved to the account so they follow you to any browser. A PHPUnit test checks WCAG AA contrast for every palette x accent x theme combination.

**Workspace**: pin up to six menu items to a "Pinned" section; a role-aware menu guide explains each section; employee profiles open in stackable, resizable side drawers (drag or arrow-key the edge; Esc closes the top one); wide tables get floating scroll arrows.

| | |
|---|---|
| ![Dashboard](docs/screenshots/dashboard-light.png) | ![Reports, dark](docs/screenshots/reports-dark.png) |
| ![Appearance, dark ocean](docs/screenshots/appearance-dark-ocean.png) | ![Appearance, warm light](docs/screenshots/appearance-warm-light.png) |
| ![Drawers](docs/screenshots/drawers.png) | ![Phone](docs/screenshots/employees-mobile-dark.png) |

Node is only needed to regenerate the icon sprite and fonts (`npm run build:icons`, `npm run build:fonts`); the outputs are committed.

## Two-factor authentication

Authenticator-app (TOTP) MFA, no third-party service: enrol under **Account > Security** by scanning a QR code and confirming a code, then keep the ten single-use recovery codes shown once. Sign-in becomes password then code; the password alone never creates a session. Secrets are encrypted at rest (`APP_KEY`, create one with `php bin/make-key.php`), used codes cannot be replayed, wrong codes are rate-limited, and roles listed in `MFA_REQUIRED_ROLES` (for example `admin,hr`) must enrol before using anything else. An administrator can reset a lost device from **Users**. Signed-in devices are tracked too: **Account > Security** lists them with a *Sign out* button each, changing your password signs out the rest, and admins can sign a user out everywhere. Details and limits are in [docs/SECURITY.md](docs/SECURITY.md).

![MFA setup](docs/screenshots/mfa-setup.png)

## Email and password reset

- **Queue, not inline sends.** Every in-app notification (leave submitted/decided, reminders, "your payslip is available" when a run is approved) is also emailed, through a `mail_queue` table, so a slow mail server never slows a request. Messages retry up to 5 times, then show as `failed`. Users can opt out of notification emails under Account > Password; security emails are always sent.
- **Transports.** `MAIL_TRANSPORT=log` (default) writes to `storage/logs/mail.log` and needs no server, which is ideal for demos. `MAIL_TRANSPORT=smtp` uses PHPMailer with `MAIL_HOST/PORT/ENCRYPTION/USER/PASS/FROM` from `.env`; schedule `php bin/send_mail.php` every minute (cron, or Windows Task Scheduler), or set `MAIL_SYNC=true` to send during the request.
- **Forgot password** (`/forgot`): the same response whether or not the account exists; 3 requests per account per hour; the emailed link carries a 256-bit random token that is stored only as a SHA-256 hash, works once, expires in 60 minutes, and dies if another reset succeeds. A successful reset applies the password policy, revokes API tokens, lifts any login lockout, and sends a "your password was changed" notice. Links are built from `APP_URL`, never from the request's Host header.

## Operations

`GET /health` is a stateless probe for uptime monitors (`{"status":"ok"}` or 503; no detail leaks). **Admin → System status** and `php bin/healthcheck.php` (exit 0/1/2) add backup age, stuck email, risky production config, PHP extensions, disk space and recent errors. `bin/install-tasks.ps1` registers the scheduled jobs on Windows (backup, email delivery, reminders, health check, leave accrual); `bin/backup.*` optionally copies each backup off-box, `bin/restore.ps1` / `bin/restore.sh` restore, and `bin/verify-backup.sh` proves a backup restores. The full XAMPP + Cloudflare Tunnel guide and go-live checklist is in [docs/xampp-windows-deploy.md](docs/xampp-windows-deploy.md); security design is in [docs/SECURITY.md](docs/SECURITY.md).

## Layout

```
public/        front controller, assets (css tokens/base/components/layout/charts, js ES modules, icons.svg, fonts)
app/Core/      Router, DB, Auth, ApiAuth, Csrf, Session, SessionRegistry, Validator, Audit
app/Services/  LeaveService, PayrollService, AttendanceService, OnboardingService, ReportService, Notifier
app/Controllers, app/Models, app/Views
database/migrations/   versioned SQL (run by bin/migrate.php)
bin/           migrate, seed, backup/restore, deploy, scheduled jobs
tests/         PHPUnit
```

## Payroll assumptions

**Unexplained absences are opt-in per run** (a checkbox when calculating) and only for months that have ended. An absence is a working day with no attendance record and no approved leave of any kind, after hire and before exit. Employees with no attendance records at all that month are *skipped and flagged*, not docked, so un-tracked staff are never charged a whole month. Each absence day costs basic ÷ 30 (same rule as no-pay leave), is shown on the run page and the payslip, and can be cleared by correcting attendance and recalculating the draft; approval freezes it. Late arrivals and short days are never deducted. EPF/ETF are calculated on basic salary after no-pay deductions; the daily rate is basic ÷ 30; APIT uses the monthly bands in `database/migrations/005_apit_slabs.sql` (first band is the tax-free threshold). **Verify all rates against current statutory tables before real use** — they are data, so changing them needs no code change to the bands (EPF/ETF percentages are constants in `PayrollService`). **Before approval, employees get a say:** HR can send an absence notice from a draft run (employees are notified in-app and by email with the exact dates), each employee sees their own unexplained days under Attendance and can query a day with a reason, HR resolves each query (usually by correcting attendance), and a run that deducts absences cannot be approved while any query for its month is open. Queries are refused once the month is approved. Staff with no attendance data that month never see or incur absences, matching payroll.
