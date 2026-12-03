# Dedicated staging deployment runbook

**Prepared:** 2026-11-21 20:14 IST. **Status:** plan only; no host, SSH, DNS, provider credentials or paid-service approval was supplied. Execute only after the owner approves the specific staging host/domain and provides secure access. Never point these steps at production or copy production `.env`, databases, keys or merchant accounts.

## 1. Provision and ownership gate

Record host owner, SSH method, public IP, chosen staging FQDN, DNS owner, approved provider UAT account owners, maintenance window and rollback owner. Budget/paid service purchase and DNS changes require explicit approval. Target a low-traffic 2-vCPU/4-GiB/40-GiB Ubuntu 24.04 LTS VPS, PHP 8.3 FPM/CLI, and a dedicated MySQL 8.4 LTS database; resize based on measurements. PHP 8.3 is the conservative distro package starting point, but run the full test suite on the chosen host runtime before acceptance. Laravel 12 supports PHP ≥8.2. Redis is optional for a single node; start with shared database cache/queue and reassess under measured load. [Laravel deployment requirements](https://laravel.com/framework/docs/12.x/deployment), [Ubuntu 24.04 lifecycle](https://documentation.ubuntu.com/release-notes/24.04/), [MySQL 8.4 LTS selection](https://dev.mysql.com/doc/refman/8.4/en/which-version.html).

## 2. Base host and database

After authorization, patch the host; create a non-root deploy account with SSH keys; restrict SSH and MySQL to approved networks; enable a firewall for 22 (restricted), 80 and 443; synchronize time. Install Nginx, PHP 8.3 FPM/CLI and Laravel-required `ctype`, `curl`, `dom/xml`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo_mysql`, `session`, `tokenizer`, `zip` and `bcmath` extensions. Verify with `php8.3 -v`, `php8.3 -m`, `php8.3 artisan about --only=environment` and `mysql --version`. PHP-FPM must run the same major/minor PHP as CLI.

Create a **staging-only** `utf8mb4` MySQL database. Use separate migration and runtime database users if the operator can manage that safely; runtime user needs only application DML, while migrations need DDL. Keep MySQL off the public internet. Store passwords in the staging secret manager or a permission-restricted `.env`, never in shell history or reports. Confirm connectivity from the PHP-FPM user.

## 3. Release and environment

Deploy a reviewed artifact containing the Phase 3.1 migrations, `vendor/autoload.php` and `public/build/manifest.json` to `/srv/upi-gateway-staging/current`; keep the document root at `.../current/public`. If building on host, run `composer install --no-dev --prefer-dist --optimize-autoloader` and build assets from the locked package versions. Avoid symlinking the entire project into the web root. Give the deploy user ownership and PHP-FPM group access; only `storage` and `bootstrap/cache` need runtime write permission. Keep `storage/app/private/billing/receipts`, `.env` and logs outside `public`. Verify direct HTTP requests for `/.env`, `/storage/logs/...` and `/vendor/...` fail.

Use a new staging-only application key and settings, for example:

```dotenv
APP_NAME="UPI Gateway Staging"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://STAGING_FQDN
APP_KEY=<generated-staging-only-key>
DB_CONNECTION=mysql
DB_HOST=<staging-private-db-host>
DB_DATABASE=<staging-only-database>
DB_USERNAME=<staging-runtime-user>
DB_PASSWORD=<from-secret-manager>
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
QUEUE_CONNECTION=database
CACHE_STORE=database
CACHE_LIMITER=database
MAIL_MAILER=<staging-mail-sink>
LOG_LEVEL=error
GATEWAY_WEBHOOK_ALLOW_INSECURE=false
GATEWAY_ALLOW_INSECURE_REDIRECTS=false
ALLOW_REGISTRATION=true
```

Set `TRUSTED_PROXIES` only for actual proxy IPs/CIDRs, never `*`. Keep provider credentials out of this template; configure staging-only merchant payment accounts through the secured app UI after approval. Set `ALLOW_REGISTRATION=false` if public staging signup should be closed. `MAIL_MAILER=log` is insufficient to verify password recovery or delivery. Run `php artisan config:cache` after settings and inspect effective booleans/driver names without printing keys. Preserve staging `APP_KEY` in the encrypted recovery vault.

## 4. Nginx, PHP-FPM and HTTPS

Create a dedicated PHP-FPM pool (for example `/run/php/php8.3-fpm-upi-staging.sock`) running as the staging web user, with bounded children sized from memory observations. A minimal Nginx virtual host shape is:

```nginx
server {
    listen 80;
    server_name STAGING_FQDN;
    return 301 https://$host$request_uri;
}
server {
    listen 443 ssl http2;
    server_name STAGING_FQDN;
    root /srv/upi-gateway-staging/current/public;
    index index.php;
    ssl_certificate     /path/to/approved/fullchain.pem;
    ssl_certificate_key /path/to/approved/privkey.pem;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm-upi-staging.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

The shown paths/domain are placeholders, not a ready-to-load config. Obtain a valid certificate through the host's approved ACME/provider process after DNS approval. Verify PHP-FPM socket, `nginx -t`, TLS chain, HTTP-to-HTTPS redirect, HSTS policy and proxy headers before reload. Never serve the project root or use a wildcard trusted proxy. Prefer a dedicated subdomain; subdirectory mounts require the existing installer-generated public-only configuration in `docs/DEPLOYMENT.md`.

## 5. Install and first admin

Take an empty staging DB backup record, then run `php artisan migrate --force` and `php artisan migrate:status` with the staging-only environment. Alternatively, use the documented browser installer from a locked-down staging network; do not run both paths blindly. Create the first **staging-only** administrator interactively with `php artisan app:create-admin ADMIN_EMAIL` if using CLI, and confirm the installer is locked afterward. Do not place the password in a command argument. Review seeded ₹0 plan prices; configure a clearly labeled test price and synthetic seller settings before issuing test invoices. Preview legacy backfill and apply only after reviewing test merchant eligibility.

## 6. Worker, scheduler and alerts

Run one supervised database queue worker and one scheduler on the host. Example systemd worker unit:

```ini
[Unit]
Description=UPI Gateway staging queue worker
After=network-online.target mysql.service php8.3-fpm.service
[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/srv/upi-gateway-staging/current
ExecStart=/usr/bin/php8.3 artisan queue:work database --queue=default --sleep=3 --tries=6 --timeout=60
Restart=always
RestartSec=5
TimeoutStopSec=70
[Install]
WantedBy=multi-user.target
```

Run `php8.3 artisan schedule:run` once per minute as the staging web user through one cron entry or systemd timer; do not run two schedulers concurrently. Check `schedule:list`, `queue:failed`, outbox lag, worker restart and daily `billing:mark-overdue`. Keep queue `retry_after` greater than worker timeout. Send failure/heartbeat alerts to an owned staging monitoring channel; verify alert receipt. Provider checks and webhooks must not depend on an interactive shell session.

## 7. Backup and restore drill

Back up MySQL consistently (`mysqldump --single-transaction --quick --no-tablespaces` through a credential-safe login path), private receipts, `.env`/staging key material and release identity to encrypted off-host storage with restricted access. Record backup time, retention and owner. Restore into a **separate disposable** DB/host and compare migration status, table/financial row counts, indexes/FKs, invoice seller snapshots, payment verification and credit/refund states. Test an authorized private receipt download using the restored staging key. Rehearse stop-writes, restore, forward migration repair and worker restart. Financial rollback guards are intentional; never bypass them to force a deploy.

## 8. Acceptance sequence

Follow [staging checklist](STAGING_DEPLOYMENT_CHECKLIST.md) and the [Phase 3.2 report](PHASE3_2_STAGING_REPORT.md): signup → approval/trial → plan/invoice → synthetic manual report → independent test-bank record review → renewal → API keys/internal sandbox → webhook receiver → quota/expiry → credit note and separate refund verification. Then execute [Paytm PG UAT](PHASE3_3_PAYTM_VERIFICATION.md) and [PhonePe PG UAT](PHASE3_3_PHONEPE_VERIFICATION.md) only with authorized test accounts and provider-issued responses. Record redacted IDs, timestamps and outcomes. A browser return alone never proves settlement; check server-side status. Do not test with customer funds. No tax or regulatory compliance claim follows from this runbook.
