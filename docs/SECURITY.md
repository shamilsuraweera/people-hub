# Security notes

| Concern | What PeopleHub does | Where |
|---|---|---|
| SQL injection | Every query is a PDO prepared statement with native (non-emulated) prepares; sort columns are whitelisted | `app/Core/DB.php`, `Models/Employee.php` |
| XSS | All output goes through `e()` (`htmlspecialchars`); CSP header limits scripts to same origin | `app/Core/helpers.php`, `public/index.php` |
| CSRF | Per-session token required on every web POST (`hash_equals`); API is stateless bearer auth | `app/Core/Csrf.php` |
| Passwords | Argon2id, transparent rehash on login, constant-time-ish verify for unknown users | `app/Core/Auth.php` |
| Brute force | 5 failed attempts in 15 min locks the email, including correct passwords during the window | `Auth::throttled` |
| Sessions | HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode, ID regenerated at login, 30-min idle timeout | `app/Core/Session.php` |
| Access control | Role → permission table checked by route middleware *and* by row-level rules in controllers/services (own record, own team, own payslip) | `routes.php`, controllers |
| Segregation of duties | Payroll creator cannot approve the same run; users cannot decide their own leave | `PayrollService::approve`, `LeaveService::decide` |
| Data integrity | Transactions with row locks for approvals; unique constraints; payroll runs lock after approval | `LeaveService`, `PayrollService` |
| Audit | Logins, creates/updates, approvals, exports and payslip downloads are logged with user and IP | `app/Core/Audit.php` |
| API tokens | 192-bit random, stored as SHA-256, shown once, revocable, tied to user's live permissions | `app/Core/ApiAuth.php` |
| CSV exports | Cells starting with `= + - @` are neutralised against formula injection | `EmployeeController::csvSafe` |
| Uploads | Import endpoints accept `.csv` only, ≤ 2 MB, never stored on disk | controllers |
| Secrets | `.env` is git-ignored; DB password reaches `mysqldump` through `MYSQL_PWD`, not argv | `bin/backup.sh` |
| Backups | Gzip integrity-checked, mode 600, 14-day retention, restore round-trip verified manually (row counts compared) | `bin/backup.sh` |

Known gaps (deliberate, for scope): no MFA, no per-token rate limiting (do it at Cloudflare/Apache), no password-reset email flow, no employee document upload UI (table exists).
