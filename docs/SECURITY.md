# Security notes

| Concern | What PeopleHub does | Where |
|---|---|---|
| SQL injection | Every query is a PDO prepared statement with native (non-emulated) prepares; sort columns are whitelisted | `app/Core/DB.php`, `Models/Employee.php` |
| XSS | All output goes through `e()` (`htmlspecialchars`); CSP header limits scripts to same origin | `app/Core/helpers.php`, `public/index.php` |
| CSRF | Per-session token required on every web POST (`hash_equals`); API is stateless bearer auth | `app/Core/Csrf.php` |
| Passwords | Argon2id, transparent rehash on login, constant-time-ish verify for unknown users | `app/Core/Auth.php` |
| Password policy | ≥ 10 chars with a letter and a number, not containing the email name, not a common password; admin-set/reset passwords are temporary and force a change; a reset also lifts lockout and revokes API tokens | `PasswordPolicy`, `UserService` |
| Account lifecycle | Cannot deactivate/demote yourself or the last active admin; deactivation takes effect on the next request | `UserService::update` |
| File uploads | MIME sniffed with `finfo` and must match a whitelisted extension, 5 MB cap, random storage names outside `public/`, sanitised display names, `nosniff` + attachment on download, access limited to HR and the owner, all audited | `DocumentService`, `DocumentController` |
| Brute force | 5 failed attempts in 15 min locks the email, including correct passwords during the window | `Auth::throttled` |
| Sessions | HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode, ID regenerated at login, 30-min idle timeout | `app/Core/Session.php` |
| Access control | Role → permission table checked by route middleware *and* by row-level rules in controllers/services (own record, own team, own payslip) | `routes.php`, controllers |
| Segregation of duties | Payroll creator cannot approve the same run; users cannot decide their own leave | `PayrollService::approve`, `LeaveService::decide` |
| Data integrity | Transactions with row locks for approvals; unique constraints; payroll runs lock after approval | `LeaveService`, `PayrollService` |
| Change control | Manual attendance edits and deletions require a reason and log before/after values; attendance and holiday changes are refused for any month whose payroll is approved or locked | `AttendanceService`, `HolidayService`, `PayrollService::periodLocked` |
| Audit | Logins, creates/updates, approvals, exports and payslip downloads are logged with user and IP | `app/Core/Audit.php` |
| API tokens | 192-bit random, stored as SHA-256, shown once, revocable, tied to user's live permissions | `app/Core/ApiAuth.php` |
| CSV exports | Cells starting with `= + - @` are neutralised against formula injection | `EmployeeController::csvSafe` |
| CSV imports | `.csv` only, ≤ 2 MB, parsed from the temp file and never stored | controllers |
| Secrets | `.env` is git-ignored; DB password reaches `mysqldump` through `MYSQL_PWD`, not argv | `bin/backup.sh` |
| Password reset by email | 256-bit single-use token stored only as SHA-256, 60-minute expiry, 3 requests per account per hour, identical response for unknown accounts, links built from `APP_URL` (not the Host header), a reset kills sibling links, API tokens and lockouts, and a "password changed" notice is emailed | `PasswordResetService`, `Mailer` |
| Mail | Queued in the database so a mail outage never breaks a request; subjects and names are stripped of CR/LF (header injection); disabled users are never emailed | `Mailer` |
| Operations | Public `/health` is stateless and reveals only ok/fail; detailed status needs the `users.manage` permission; `.htaccess` blocks dotfiles; HSTS is sent over HTTPS | `HealthService`, `public/.htaccess` |
| UI preferences | Appearance is stored as a whitelisted query string (unknown keys/values are dropped on read and write, so a tampered cookie cannot inject into `<html>`); pins are accepted only for menu items the user can already see and capped at six; the post-pin redirect only goes to a same-site path | `Prefs`, `UserPrefsService`, `AccountController::togglePin` |
| Session management | Every sign-in is registered server-side (only a SHA-256 of the session id is stored); a session with no row is signed out on its next request, and none outlives 12 hours. Changing your password signs out your other devices (and emails you); a reset link, an admin password reset, deactivation and an admin MFA reset end every session; users list and revoke their devices under Account > Security, admins can use *Sign out everywhere* (audited). Sessions that predate the feature are signed out once after upgrading | `SessionRegistry`, `public/index.php`, `MfaController` |
| Multi-factor authentication | TOTP (RFC 6238, verified against the RFC test vectors) with one step of clock drift; authenticator secrets encrypted at rest with libsodium secretbox keyed by `APP_KEY`; used steps cannot be replayed (atomic claim); 10 single-use recovery codes stored as SHA-256 and the owner is emailed when one is used; wrong codes share the 5-in-15-minutes lockout; the password step alone never creates a session (`Auth::completeMfa` refuses without proof of the second factor, which expires in 5 minutes and works once); turning it off needs the password and a code; roles in `MFA_REQUIRED_ROLES` cannot use the app until enrolled and cannot turn it off; an admin can reset a lost device (audited, emailed, never on yourself) | `Totp`, `Crypto`, `MfaService`, `Auth`, `MfaController` |
| Backups | Gzip integrity-checked, mode 600, 14-day retention, optional off-box copy, restore round-trip automated by `bin/verify-backup.sh` (every table must exist; row counts compared) | `bin/backup.sh`, `bin/verify-backup.sh` |

Known gaps (deliberate, for scope): MFA is TOTP only (no WebAuthn/passkeys or SMS), and API bearer tokens are a separate credential that bypasses the second factor by design (creating one needs a fully authenticated session, and tokens are revocable and reset with passwords); no per-token rate limiting (do it at Cloudflare/Apache); uploaded files are not virus-scanned.
