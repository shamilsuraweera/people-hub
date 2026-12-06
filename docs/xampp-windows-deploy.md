# Deploying on XAMPP / Windows Server (behind Cloudflare)

## 1. Install
1. XAMPP with PHP 8.2+ and MariaDB. Enable in `php.ini`: `extension=pdo_mysql`, `mbstring`, `zip`, `gd`, `curl`, `sodium`, `fileinfo`.
2. Install [Composer](https://getcomposer.org) and Git for Windows.
3. `git clone <repo> C:\apps\people-hub` then `composer install --no-dev --optimize-autoloader`.

## 2. Database
```sql
CREATE DATABASE peoplehub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'peoplehub'@'localhost' IDENTIFIED BY '<strong password>';
GRANT ALL ON peoplehub.* TO 'peoplehub'@'localhost';
```
Copy `.env.example` to `.env`, set `APP_ENV=production`, `APP_DEBUG=false`, and the DB values. Then:
```
php bin\migrate.php
php bin\seed.php      # demo data only - skip in production and create real users instead
```

Set `upload_max_filesize = 6M` and `post_max_size = 8M` in `php.ini` (document uploads allow 5 MB; the default 2 MB limit would reject larger files).

## 3. Apache virtual host
Point the document root at **`public\`** only (never the project root):
```apache
<VirtualHost *:80>
    ServerName hr.example.com
    DocumentRoot "C:/apps/people-hub/public"
    <Directory "C:/apps/people-hub/public">
        AllowOverride All
        Require all granted
    </Directory>
    # Pass the Authorization header to PHP (needed by the API)
    SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
</VirtualHost>
```
Enable `mod_rewrite` and `mod_remoteip`.

## 4. Cloudflare
- DNS: proxied (orange cloud) A record to the server; SSL/TLS mode **Full (strict)** with a Cloudflare Origin Certificate on Apache.
- Real client IP (for the audit log and login throttle):
  ```apache
  RemoteIPHeader CF-Connecting-IP
  RemoteIPTrustedProxy <Cloudflare ranges from cloudflare.com/ips>
  ```
- Add a WAF rate-limit rule for `/login` and `/api/*`; restrict the origin firewall to Cloudflare IPs.
- Optionally put the admin area behind Cloudflare Access.

## 5. Scheduled jobs (Task Scheduler)
| Job | Command | When |
|---|---|---|
| Backup | `powershell -File C:\apps\people-hub\bin\backup.ps1` | daily 01:30 |
| Leave accrual | `php C:\apps\people-hub\bin\accrue_leave.php` | 1 Jan 00:05 |
| Reminders | `php C:\apps\people-hub\bin\remind_pending.php` | weekdays 09:00 |

Copy backups off the server (another disk/share) - a backup on the same disk is not a backup.

## 6. Updating
`.\bin\deploy.ps1` backs up the database, fast-forwards the code, installs dependencies and runs new migrations.

## 7. Restore drill (do this once before go-live)
```
C:\xampp\mysql\bin\mysql.exe -u peoplehub -p peoplehub_restore_test < backup.sql
```
