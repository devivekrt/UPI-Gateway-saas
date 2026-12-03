# Phase 3.3 infrastructure audit

**Observed at:** 2026-11-21 20:14 IST. **Environment:** local worktree and deployment documentation only. No dedicated staging host, SSH target, staging domain, DNS zone, provider sandbox account or purchase approval was provided in this phase. No infrastructure action was taken.

| Requirement | Status | Evidence / decision |
| --- | --- | --- |
| Deployment guidance | **PASS** | Reviewed `docs/VPS.md`, `docs/DEPLOYMENT.md`, `docs/INSTALLATION.md`, `docs/CPANEL.md`, `docs/WEBHOOK-OUTBOX.md`, `.env.example`, `config/{queue,cache,session,filesystems,gateway}.php`, `routes/console.php` and package workflow. Project serves only `public/`; billing receipts use `storage/app/private`. |
| Staging VPS and SSH | **BLOCKED** | No host/address, SSH access method or existing staging inventory was supplied. No server purchase is authorized. |
| Domain, DNS and TLS | **BLOCKED** | No staging hostname or DNS-control access was supplied. No record or certificate was changed. |
| PHP and extensions | **NOT TESTED** on host | Laravel 12 requires PHP ≥8.2 and listed extensions; the local Phase 3.2 rehearsal used PHP 8.2.29. Host version/modules are unknown. [Laravel deployment requirements](https://laravel.com/framework/docs/12.x/deployment). |
| MySQL | **PASS** locally; **NOT TESTED** on host | Disposable local MySQL 9.4 migration/backup/restore passed in Phase 3.2. A staging DB server and network restrictions are unknown. |
| Redis | **NOT TESTED** | Current documented single-node design uses database queue/cache/locks; Redis is optional if a later multi-node design is approved. Do not make Redis a prerequisite without measuring need. |
| Queue and scheduler | **PASS** locally; **NOT TESTED** on host | Phase 3.2 ran `schedule:run`, command jobs and an empty database worker. No persistent service, cron heartbeat or restart alert was observed. |
| Private storage, logs, monitoring | **PASS** for local code/path; **NOT TESTED** on host | Private receipt disk is configured; local log probe worked. Host permissions, receipt restore, centralized alerts and mail delivery remain unknown. |

## Reproducible target (planning assumption)

Start with **2 vCPU, 4 GiB RAM, 40 GiB SSD** for a low-traffic single-node staging rehearsal, then resize from measured queue, MySQL and PHP-FPM usage. This is a sizing estimate, not a throughput claim. Recommend **Ubuntu 24.04 LTS** for a conservative deployment baseline; Canonical states standard security maintenance through May 2029. Use its supported **PHP 8.3 FPM/CLI** packages for the first rehearsal and run the full suite on that exact runtime. Laravel 12 supports PHP 8.2–8.5; PHP 8.3 security support runs through December 2027, so plan an upgrade before then. Prefer **MySQL 8.4 LTS**, managed or installed from an approved official repository, and verify version/SQL behavior in staging. [Ubuntu 24.04 notes](https://documentation.ubuntu.com/release-notes/24.04/), [Laravel 12 support matrix](https://laravel.com/framework/docs/12.x/releases), [PHP support schedule](https://www.php.net/supported-versions.php/), [MySQL LTS guidance](https://dev.mysql.com/doc/refman/8.4/en/which-version.html).

Use a dedicated subdomain such as a user-selected `staging` hostname, an A/AAAA record to the approved host, valid TLS, Nginx root at the release's `public/`, one PHP-FPM pool, a staging-only MySQL schema/user, database queue/cache initially, one scheduler, one supervised worker, private storage, off-host encrypted backups and alerts. Stage with `APP_ENV=production`, `APP_DEBUG=false`, a unique `APP_KEY`, HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and separate provider/test secrets. The application deliberately changes security behavior when `APP_ENV=production`; use that value on staging while keeping infrastructure, data and credentials isolated.

## Dependency gate

Required before deployment: staging host and SSH method, chosen domain/DNS owner, authorized Paytm and PhonePe sandbox accounts, staging-only secrets access path, and explicit approval before any paid service. Until then, the plan in `STAGING_DEPLOYMENT_RUNBOOK.md` is reviewable but **no deployment or external integration test can be marked PASS**.
