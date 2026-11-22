# Production hosting plan

Status: **proposal, waiting for the decisions in section 6.** Nothing here is
set up yet.

## 1. What the app needs

- PHP 8.3 with `intl`, `zip`, `gd`, `bcmath`, `mbstring`, `pdo_mysql`; Composer.
- MariaDB 10.11 (what we develop against).
- A web server in front of PHP with HTTPS.
- **A cron entry** running `php artisan schedule:run` every minute. It drives
  daily backups, the draft schedule on the 25th, shift reminders every 15
  minutes, and expiry of old swap requests.
- **A queue worker** (`php artisan queue:work`) that stays running. All emails
  (reminders, swaps, publish, password reset) and Excel exports go through it.
- Outgoing email through a real SMTP service (MailHog is local only).
- `mariadb-dump`/`mysqldump` on the server for backups.
- Size: about 10 users and a few requests a day. Any small VPS is enough;
  1 vCPU and 1–2 GB RAM is plenty. Use 2 GB if you build on the server (Composer
  can run out of memory on 1 GB).

## 2. Options

| | A. One small VPS, installed directly (**recommended**) | B. VPS with podman/Docker containers | C. Shared hosting (cPanel) |
|---|---|---|---|
| Fit | Everything the app needs is a standard package | Same, but each piece is a container | Often no persistent queue worker, may lack PHP 8.3 or `mysqldump` |
| Effort | Lowest. One server to understand | More moving parts (images, networks, volumes) for a 10-person app | Lowest to start, hardest to make reliable |
| Risk | Server updates are on us | Same, plus container updates | Reminders and emails can silently stop |
| Verdict | Best match for this app | Only if you want it to mirror your other podman projects | Not recommended. If forced: cron `queue:work --stop-when-empty` every minute |

**Recommendation: A.** Ubuntu 24.04 LTS, Caddy (automatic HTTPS), PHP 8.3-FPM,
MariaDB on the same machine, a systemd service for the queue worker, and cron
for the scheduler. I have not compared provider prices; pick a provider close
to Indonesia that you can pay easily, and check current plans.

## 3. Layout on the server

```
Internet ── 443 ──▶ Caddy ──▶ PHP-FPM ──▶ Laravel app (/var/www/mgmt-kbn)
                                              │
                                              ├─ MariaDB (localhost only)
                                              ├─ queue worker (systemd, restarts on failure)
                                              └─ cron every minute: schedule:run
Backups: storage/app/private/<app>/*.zip ──▶ copied off the server nightly
```

- Only ports 22 (SSH), 80 and 443 are open. MariaDB listens on localhost only.
- App runs as an unprivileged user (`deploy`), PHP-FPM as `www-data`; only
  `storage/` and `bootstrap/cache/` are writable.
- SSH by key only; automatic security updates on; basic fail2ban.

## 4. Production settings (`.env` on the server only)

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<your domain>          # reset links and email links use this
APP_KEY=<new key from php artisan key:generate>
DB_HOST=127.0.0.1 / DB_DATABASE / DB_USERNAME / DB_PASSWORD   # a new, strong password
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp, MAIL_HOST/PORT/USERNAME/PASSWORD/SCHEME of the email service
MAIL_FROM_ADDRESS=<an address the email service allows>
BACKUP_ARCHIVE_PASSWORD=<long random password, stored in a password manager>
BACKUP_NOTIFY_EMAIL=<admin's real email>
# no DB_DUMP_BINARY_PATH, no SEED_PASSWORD
```

## 5. Setup and deployment steps

First time (about an hour):

1. Create the VPS, add SSH key, enable firewall and automatic updates.
2. Install PHP 8.3 + extensions, MariaDB (+ client tools), Caddy, Git, Composer.
3. Create the database and a dedicated database user.
4. Point the domain's DNS at the server; Caddy gets the HTTPS certificate.
5. Clone the repository, create `.env`, then
   `composer install --no-dev --optimize-autoloader`,
   `php artisan migrate --force`, `php artisan filament:optimize`,
   `php artisan optimize`.
6. **Initial data** (see the blocker below), then log in and check.
7. Add the cron line and the systemd queue worker; check `schedule:list`.
8. Send a test email, run "Back up now", download the zip.

Every later release (a small `deploy.sh`, which I can write after the
decisions):

`php artisan backup:run` → `git pull` → `composer install --no-dev` →
`migrate --force` → `optimize` → `queue:restart`. Roll back by checking out
the previous commit and, only if a migration broke data, restoring the
backup taken in the first step.

Backups off the server (choose one in section 6): a second disk in
`config/backup.php` (S3-compatible storage or Google Drive via rclone), or a
nightly copy to another machine. A zip kept only on the server is lost with
the server.

Monitoring: a free uptime check on `https://<domain>/up`, failure emails from
the backup job, and the age warning on the Backups page.

## 6. Decisions needed from you

1. **Domain:** do you own one (for example `kebun.<yourdomain>`), or should we
   use a free subdomain? HTTPS needs a real name.
2. **Provider and location:** which VPS provider will you use?
3. **Email sending:** which service sends the emails? Gmail SMTP with an app
   password is the quickest and is enough for about 25 emails a day. A domain
   email (`noreply@yourdomain`) looks more professional but needs DNS records
   (SPF/DKIM) so emails do not land in spam. The placeholder `@kebunkomunal.com`
   addresses only work as real addresses if you own that domain.
4. **Real member emails:** you need the 10 real addresses before go-live,
   because reminders, swap requests, and password reset go to them.
5. **Offsite backup target:** Google Drive, an S3-compatible bucket, or another
   machine?
6. **Who maintains the server** (updates, renewals, restoring a backup)?

## 7. Blockers to fix in the app before go-live

1. **The seeder is not safe for production.** It creates all members with
   password `password` and placeholder emails, loads the November schedule,
   and re-running it resets roles (it would remove admin access from anyone
   except Zul). Plan: replace the production path with a one-time
   `app:install` command that creates the roles, tasks, and settings, plus the
   first admin from a prompt (name, real email, strong password); admins then
   add the other members under Members, and each member sets their own password
   with "Forgot password". The seeder stays for local development only.
2. **The schedule for the go-live month:** a fresh server has no schedule.
   An admin generates it from Monthly schedules and publishes it (publishing
   emails every member), or the next draft appears on the 25th.
3. **`APP_URL`:** must be the real address, otherwise links in reminder and
   schedule emails point to `localhost`. The QR code poster uses the address
   of the page it was opened from, so **print the poster only from the live
   site**, never from localhost (the QR page warns about this).
4. **A deploy script and the server config files** (Caddyfile, systemd unit,
   cron line) written into `deploy/` after you choose the provider.

## 8. Rough order of work

1. You decide section 6 (items 1–3 are enough to start).
2. I build `app:install`, the deploy script, and the server config files, and
   test them on a local container that mimics the server.
3. You create the VPS and domain; we set it up together step by step.
4. Dry run with 2–3 members for a week, then everyone.
