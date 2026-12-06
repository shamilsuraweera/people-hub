# Deploying PeopleHub on Windows (XAMPP) behind Cloudflare

Written for a single Windows Server or desktop running XAMPP. Everything below is a checklist you can follow top to bottom; the "Verify" lines tell you how to know each step worked.

## 1. Install
1. XAMPP with **PHP 8.2+** and MariaDB. In `php.ini` enable `pdo_mysql`, `mbstring`, `zip`, `gd`, `curl`, `sodium`, `fileinfo`, `openssl`. Set `upload_max_filesize = 6M` and `post_max_size = 8M` (documents allow 5 MB; PHP's 2 MB default would reject them).
2. Install [Composer](https://getcomposer.org) and Git for Windows. **Node is not needed** on the server: the icon sprite and fonts are committed.
3. `git clone <repo> C:\apps\people-hub`, then `composer install --no-dev --optimize-autoloader`.

*Verify:* `C:\xampp\php\php.exe -v` shows 8.2 or newer; `php bin\healthcheck.php` (after step 2) reports PHP "required extensions loaded".

## 2. Database and configuration
```sql
CREATE DATABASE peoplehub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'peoplehub'@'localhost' IDENTIFIED BY '<a long random password>';
GRANT ALL ON peoplehub.* TO 'peoplehub'@'localhost';
```
Copy `.env.example` to `.env` and set, at minimum:

| Key | Production value |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | the public address, e.g. `https://hr.example.com` (used in emailed links, never taken from the request) |
| `DB_*` | the database above |
| `MAIL_TRANSPORT` | `smtp`, plus `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM` |
| `APP_KEY` | create with `php bin\make-key.php`; encrypts authenticator secrets. **Back it up** with your other secrets: if it is lost, MFA users cannot sign in until an admin resets their MFA |
| `MFA_REQUIRED_ROLES` | `admin,hr` (roles that must use two-factor; they are sent to Account > Security until it is set up) |
| `BACKUP_COPY_TO` | a second disk or network share for off-box backup copies |

Then `php bin\migrate.php`. Run `php bin\seed.php` **only for a demo**; in production create the first admin yourself and never keep the demo accounts (all share `Password@123`).

*Verify:* `php bin\healthcheck.php` shows Database, Migrations and Storage as OK.

## 3. Apache virtual host
Point the document root at **`public\`** only, never the project root. `public\.htaccess` already routes requests to `index.php`, forwards the `Authorization` header (REST API), blocks dotfiles and sets asset caching and compression.
```apache
<VirtualHost *:80>
    ServerName hr.example.com
    DocumentRoot "C:/apps/people-hub/public"
    <Directory "C:/apps/people-hub/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```
Enable `mod_rewrite`, `mod_headers`, `mod_deflate` (and `mod_remoteip` for the Cloudflare option below).

*Verify:* `curl http://hr.example.com/health` returns `{"status":"ok"}`; `curl -I http://hr.example.com/.env` returns 403/404.

## 4. Getting traffic in: pick one

### Option A: Cloudflare Tunnel (recommended: no inbound ports, no public IP needed)
The server makes an outbound connection to Cloudflare, so nothing on the machine listens on the internet.
1. In Cloudflare Zero Trust create a tunnel and copy its install command, or: `cloudflared tunnel login`, `cloudflared tunnel create peoplehub`.
2. `C:\ProgramData\cloudflared\config.yml`:
   ```yaml
   tunnel: peoplehub
   credentials-file: C:\ProgramData\cloudflared\<tunnel-id>.json
   ingress:
     - hostname: hr.example.com
       service: http://localhost:80
     - service: http_status:404
   ```
3. `cloudflared tunnel route dns peoplehub hr.example.com`, then `cloudflared service install` so it starts with Windows.
4. Bind Apache to `127.0.0.1` only (`Listen 127.0.0.1:80`) and keep the firewall closed.
5. Real client IP (audit log and login throttle): add `RemoteIPHeader CF-Connecting-IP` and `RemoteIPInternalProxy 127.0.0.1` to the vhost.

### Option B: Orange-cloud DNS to a public server
Proxied A record, SSL/TLS **Full (strict)** with a Cloudflare Origin Certificate on Apache, firewall limited to [Cloudflare's IP ranges](https://www.cloudflare.com/ips/), and
```apache
RemoteIPHeader CF-Connecting-IP
RemoteIPTrustedProxy <each Cloudflare range>
```

### Either way
- **WAF rate-limit rule** for `/login`, `/forgot` and `/api/*` (the app also locks an email after 5 failed sign-ins and limits password resets to 3 an hour, but edge limits are cheaper).
- Optionally put the whole site, or just `/admin/*` and `/users`, behind **Cloudflare Access**.
- The app sends `Strict-Transport-Security` automatically once it sees HTTPS (including `X-Forwarded-Proto: https`).

## 5. Scheduled jobs
Run once from an **elevated** PowerShell: `.\bin\install-tasks.ps1` (add `-Php D:\path\php.exe` if PHP is elsewhere; `-Remove` unregisters). It creates, running as SYSTEM:

| Task | Command | When |
|---|---|---|
| Backup | `bin\backup.ps1` | daily 01:30 |
| Send Mail | `php bin\send_mail.php` | every minute (delivers the queued emails) |
| Reminders | `php bin\remind_pending.php` | weekdays 09:00 |
| Health Check | `php bin\healthcheck.php --quiet` | every 15 min, appends problems to `storage\logs\health.log` |
| Leave Accrual | `php bin\accrue_leave.php` | 1 Jan 2027 00:05; add a yearly trigger afterwards |

*Verify:* `Get-ScheduledTask PeopleHub*` lists five tasks; after a minute `php bin\healthcheck.php` shows an Email queue with nothing stuck.

## 6. Monitoring
- **Uptime:** point Cloudflare Health Checks, UptimeRobot or similar at `https://hr.example.com/health`. It returns `{"status":"ok"}` (200) or `{"status":"fail"}` (503) and reveals nothing else; it fails when the database is unreachable, a migration is pending, or `storage\` is not writable.
- **Detail for admins:** **Admin → System status** in the app, or `php bin\healthcheck.php` (exit code 0 healthy, 1 needs attention, 2 failing). It also checks: newest backup age (warns after 36 h), stuck or failed emails, risky production config (`APP_DEBUG=true`, non-https `APP_URL`, default DB password), required PHP extensions, free disk (warns under 10%) and unhandled errors in the last 24 h.
- Application errors go to `storage\logs\app.log`; the audit trail (logins, approvals, exports) is in the app under Audit log.

## 7. Backups and the restore drill
- `bin\backup.ps1` writes a zipped dump to `storage\backups`, keeps 14 days, and copies it to `BACKUP_COPY_TO` if set (it exits non-zero if that copy fails, so the task shows as failed). **A backup on the same disk is not a backup.**
- **Restore:** `.\bin\restore.ps1 -File storage\backups\peoplehub-<stamp>.sql.zip -Target peoplehub_restore_test` (defaults to the live database and asks you to type its name first).
- **Do the drill before go-live, then quarterly:** restore the newest backup into a scratch database, open the app against it, and check headcount and a payslip. On Linux, `bin/verify-backup.sh <scratch_db>` automates the restore and compares every table with the live database.

## 8. Updating
`.\bin\deploy.ps1` backs up the database, fast-forwards the code, installs production dependencies and applies new migrations. Check **System status** afterwards.

## 9. Go-live checklist
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, strong DB password; System status shows no configuration warnings
- [ ] `APP_KEY` set and backed up; `MFA_REQUIRED_ROLES=admin,hr`; each admin has enrolled and saved their recovery codes
- [ ] Demo data not loaded; real admin created and its temporary password changed
- [ ] `MAIL_TRANSPORT=smtp` and a test password-reset email received
- [ ] Scheduled tasks registered; a backup exists in `storage\backups` and in `BACKUP_COPY_TO`; restore drill done once
- [ ] `/health` monitored; HTTPS only; WAF rate limit on `/login`, `/forgot`, `/api/*`
- [ ] Payroll rates (EPF/ETF percentages, APIT slabs in `database\migrations\005_apit_slabs.sql`) checked against current statutory tables
