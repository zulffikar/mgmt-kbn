---
title: Deploy Kebun Komunal (mgmt-kbn) to a VPS
audience: an AI agent working on the server, supervised by a human
target: one Ubuntu 24.04 LTS VPS, root or sudo access
stack: Laravel 13, Filament 5, PHP 8.3-FPM, MariaDB, Caddy, systemd queue worker, cron scheduler
repo: https://github.com/zulffikar/mgmt-kbn
app_dir: /var/www/mgmt-kbn
estimated_time: 45-90 minutes
status: >
  deploy/deploy.sh and `php artisan app:install` were tested locally against MariaDB.
  Steps 1-11 (packages, Caddy, systemd, cron, permissions, Gmail) have NEVER run on a
  real server. If a step does not work as written, fix the cause, then tell the human
  what differed so this document can be corrected.
ask_the_human_first:
  - domain: the address for the app (for example kebun.example.com). Its DNS A record must already point to this server's IPv4 address.
  - repo_access: is the repository public? If private, which deploy key or token should be used to clone it.
  - mail: the Gmail address that sends emails and a Gmail app password (not the account password). Or another SMTP service's host, port, username, password.
  - members: the real email address of every member (name, email, role admin or member, on_schedule 1 or 0), in the format of docs/data/members.csv. Without it the placeholder @kebunkomunal.com addresses are loaded and must be replaced later. Also ask whether to load the November 2026 schedule (see step 9). The human types the admin password themselves in step 9 (do not choose it for them).
  - backup_email: where failed-backup alerts go (usually the admin's email).
rules:
  - Do the steps in order. Run the "Verify" commands of each step. Stop and report on a failed verification instead of improvising around it.
  - Never print, paste, or commit secrets (.env values, passwords, tokens). The one exception is step 11, handing generated passwords to the human once.
  - Never run `db:seed`, `migrate:fresh`, `migrate:reset`, or `db:wipe`. They destroy or fake data. `db:seed` refuses in production anyway.
  - Never edit files tracked by git on the server. Releases overwrite them, and deploy.sh refuses to run if they changed.
  - Never set APP_DEBUG=true. Never open the database port (3306) to the internet.
  - Ask the human before: changing SSH settings, deleting anything, installing packages not listed here, or deviating from this plan.
---

# Deploy Kebun Komunal to a VPS

The app is a small Laravel + Filament admin panel for a community garden and chicken coop
(about 10 members). It needs, besides the web server: **a cron entry** (daily backups,
next month's draft schedule, shift reminders) and **a queue worker that stays running**
(every email and Excel export goes through it). Without either, the app looks fine but
emails and backups silently stop. Both are set up below, and both are verified.

Commands assume you are root (or use `sudo`) unless a step says `deploy`. Shell variables do
not survive between separate command invocations, so set them again in each new shell.

```bash
# Fill these in from the human's answers. DOMAIN has no https:// and no trailing slash.
export DOMAIN="kebun.example.com"
export REPO_URL="https://github.com/zulffikar/mgmt-kbn.git"
export APP_DIR="/var/www/mgmt-kbn"
```

## 1. Preflight

```bash
lsb_release -d                                  # expect Ubuntu 24.04
id -un                                          # root, or a user with sudo
df -h / | tail -1; free -m | sed -n '1,2p'      # at least 5 GB free; note the RAM
getent hosts "$DOMAIN"; curl -4 -s https://ifconfig.me; echo   # the two IPs must match
```

**Verify:** the domain resolves to this server's IP. If it does not, stop and tell the human
(Caddy cannot get an HTTPS certificate otherwise, and DNS can take minutes to hours).

If RAM is 1 GB or less and there is no swap, add 2 GB, because `composer install` can run out
of memory:

```bash
swapon --show | grep -q . || { fallocate -l 2G /swapfile && chmod 600 /swapfile \
  && mkswap /swapfile && swapon /swapfile && echo '/swapfile none swap sw 0 0' >> /etc/fstab; }
```

## 2. Packages

```bash
apt update && apt upgrade -y
apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-intl php8.3-zip php8.3-gd \
  php8.3-bcmath php8.3-mbstring php8.3-xml php8.3-curl mariadb-server \
  git unzip curl composer ufw unattended-upgrades cron
```

Install Caddy from its official repository (source: https://caddyserver.com/docs/install):

```bash
apt install -y debian-keyring debian-archive-keyring apt-transport-https curl gnupg
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' | tee /etc/apt/sources.list.d/caddy-stable.list
chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg /etc/apt/sources.list.d/caddy-stable.list
apt update && apt install -y caddy
```

**Verify:**

```bash
php -v | head -1                                   # PHP 8.3.x
php -m | grep -iE '^(intl|zip|gd|bcmath|mbstring|pdo_mysql)$' | sort | tr '\n' ' '   # all six
composer --version                                 # 2.2 or newer
caddy version; systemctl is-active mariadb php8.3-fpm caddy cron   # four lines: active
ls /run/php/php8.3-fpm.sock                        # exists
command -v mysqldump || ln -s "$(command -v mariadb-dump)" /usr/local/bin/mysqldump   # backups need mysqldump
mysqldump --version
```

## 3. Firewall and updates

```bash
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp && ufw --force enable
dpkg-reconfigure -f noninteractive unattended-upgrades
ss -ltnp | grep 3306                               # must show 127.0.0.1:3306 only, never 0.0.0.0
```

Do **not** change `sshd_config` (for example disabling password login) unless the human
confirms that key login works in a second session first, because a mistake locks everyone out.
Recommend it to the human in the final report instead.

## 4. The `deploy` user and the app folder

The `deploy` user releases new versions. The web user (`www-data`) runs the app. They share the
folder through the group `www-data`.

```bash
id deploy 2>/dev/null || adduser --disabled-password --gecos "" deploy
usermod -aG www-data deploy
usermod -aG www-data caddy        # Caddy must be able to reach the PHP-FPM socket
mkdir -p "$APP_DIR" && chown deploy:www-data "$APP_DIR"
# Let the human log in as deploy with the same SSH key as root (skip if you are not root):
[ -f /root/.ssh/authorized_keys ] && install -d -m 700 -o deploy -g deploy /home/deploy/.ssh \
  && install -m 600 -o deploy -g deploy /root/.ssh/authorized_keys /home/deploy/.ssh/authorized_keys
systemctl restart caddy
```

**Verify:** `id deploy` lists `www-data`; `id caddy` lists `www-data`.

## 5. Database

Generate the password once and keep it in the shell until step 7 writes it into `.env`.

```bash
export DB_PW="$(openssl rand -hex 24)"
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS mgmt_kbn CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'mgmt_kbn'@'localhost' IDENTIFIED BY '$DB_PW';
ALTER USER 'mgmt_kbn'@'localhost' IDENTIFIED BY '$DB_PW';
GRANT ALL PRIVILEGES ON mgmt_kbn.* TO 'mgmt_kbn'@'localhost';
FLUSH PRIVILEGES;
SQL
```

**Verify:** `mariadb -umgmt_kbn -p"$DB_PW" -e 'SELECT 1' mgmt_kbn` prints `1`.

## 6. Get the code (as `deploy`)

```bash
sudo -u deploy git clone "$REPO_URL" "$APP_DIR"     # a private repo needs a deploy key or token
sudo -u deploy find "$APP_DIR" -type d -exec chmod g+s {} +   # new folders keep group www-data
sudo -u deploy git -C "$APP_DIR" log --oneline | head -3
```

**Verify:** the log prints commits and the branch is `main` (`git -C "$APP_DIR" branch --show-current`).

## 7. Settings (`.env`)

Create `$APP_DIR/.env` from this template. Never commit it. It is already git-ignored.

```dotenv
APP_NAME="Kebun Komunal"
APP_ENV=production
APP_DEBUG=false
APP_KEY=
APP_URL=https://kebun.example.com
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=en
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mgmt_kbn
DB_USERNAME=mgmt_kbn
DB_PASSWORD=

MEMBER_TITLE=Pak
FORCE_MOBILE_VIEW=true
PLACEHOLDER_EMAIL_DOMAIN=kebunkomunal.com
QR_URL=https://kk.kebunkomunal.com
MAIL_CC_ADDRESS=izulffikar@gmail.com

SESSION_DRIVER=database
SESSION_LIFETIME=10080
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_SCHEME=smtp
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="${APP_NAME}"

BACKUP_ARCHIVE_PASSWORD=
BACKUP_NOTIFY_EMAIL=
```

Notes: for Gmail on port 587 keep `MAIL_SCHEME=smtp` (it upgrades to TLS itself); for port 465
use `smtps`. `MAIL_FROM_ADDRESS` should be the same Gmail address, because Gmail rewrites other
senders. Do **not** add `DB_DUMP_BINARY_PATH` or `SEED_PASSWORD`: they are for local development.

Fill it in with this helper. It quotes values that need quoting and passes them through the
environment, so secrets never appear in the process list:

```bash
cd "$APP_DIR"
set_env() { K="$1" V="$2" python3 -I - <<'PY'
import os, re
k, v = os.environ['K'], os.environ['V']
t = open('.env').read()
esc = v.replace('\\', '\\\\').replace('"', '\\"').replace('$', '\\$')
line = f'{k}="{esc}"' if re.search(r'[\s#"$\\]', v) else f'{k}={v}'
t, n = re.subn(rf'^{k}=.*$', lambda m: line, t, flags=re.M)
open('.env', 'w').write(t if n else t + line + '\n')
PY
}
# after saving the template above as .env (owned by deploy):
set_env APP_URL "https://$DOMAIN"
set_env APP_KEY "base64:$(openssl rand -base64 32)"
set_env DB_PASSWORD "$DB_PW"
export BACKUP_PW="$(openssl rand -hex 32)"; set_env BACKUP_ARCHIVE_PASSWORD "$BACKUP_PW"
set_env BACKUP_NOTIFY_EMAIL "<backup_email from the human>"
set_env MAIL_USERNAME "<gmail address>"; set_env MAIL_PASSWORD "<gmail app password>"
set_env MAIL_FROM_ADDRESS "<gmail address>"
chown deploy:www-data .env && chmod 640 .env
```

**Verify** (names only, no secrets printed). This must print nothing; every key listed below
needs a value:

```bash
for k in APP_KEY APP_URL DB_PASSWORD MAIL_USERNAME MAIL_PASSWORD MAIL_FROM_ADDRESS \
         BACKUP_ARCHIVE_PASSWORD BACKUP_NOTIFY_EMAIL; do
  grep -qE "^$k=.+" .env || echo "MISSING: $k"
done
ls -l .env      # -rw-r----- deploy www-data
```

## 8. First deploy (as `deploy`)

This installs dependencies, creates the database tables, and builds the caches.

```bash
sudo -u deploy bash -c "cd '$APP_DIR' && ./deploy/deploy.sh"
chgrp -R www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
```

On a first deploy `deploy.sh` skips the backup and maintenance mode (nothing exists yet). Its
last step checks `https://$DOMAIN/up`. **Exit code 2 and a warning about `/up` is expected
here** because Caddy is not configured until step 10. Any other failure: read the error, fix the
cause, run it again (it is safe to repeat).

**Verify:** `sudo -u deploy bash -c "cd '$APP_DIR' && php artisan migrate:status | tail -3"`
shows every migration as `Ran`.

## 9. Starting data (members and first schedule)

Two commands exist. Both only ever *add* what is missing, never change existing data, and are
safe to run again. Neither sends any email.

- `app:load-initial-data` (**preferred**): roles, tasks, default settings, **all members** from
  a CSV (`name,email,role,on_schedule`; the repo's `docs/data/members.csv` has the 11 local
  members: Zul and Muflih as admins, Muflih with `on_schedule` 0) and the **November 2026
  schedule** from `docs/data/schedule-2026-11.csv`, published. Admins get the password the
  human types; every other member gets a random password nobody knows and sets their own with
  "Forgot password" (needs working email, step 11), or an admin sets one under Members.
- `app:install`: roles, tasks, settings, and a single first admin. Use it instead when the human
  wants to add every member by hand in the app.

The repo's member file has placeholder emails (`@kebunkomunal.com`). Never edit tracked files
on the server. For real addresses, ask the human for a CSV in the same format, save it
**outside** the repo (for example `/home/deploy/members.csv`, mode 600), and pass it with
`--members`.

The schedule is loaded as published, so past days of that month show as "Missed" on the
dashboard. If the month is mostly over, pass `--no-schedule` and let an admin generate the next
month under Admin → Monthly schedules instead.

Ask the human to run this themselves in a terminal, so the password never passes through this
chat:

```bash
sudo -u deploy bash -c "cd '$APP_DIR' && php artisan app:load-initial-data --members=/home/deploy/members.csv"
# or, with the repo's own list:   php artisan app:load-initial-data
# or only a first admin:          php artisan app:install
```

It prompts for a password of at least 12 characters for the new admins (`app:install` asks for
the name and a real email too). If the human cannot, generate a password, run the command with
`--admin-password` (or `--name`, `--email`, `--password` for `app:install`), give the password
to the human once, and tell them to change it on the Profile page after the first login.

**Verify:** the output says `Members: N created` and the schedule line (or `An admin already
exists`). Running it again is harmless. Read its warnings. `app:install` also warns when
`APP_URL` or `BACKUP_ARCHIVE_PASSWORD` is not set (step 7 was not completed); run it once
after loading the data (it changes nothing) to get those checks:
`sudo -u deploy bash -c "cd '$APP_DIR' && php artisan app:install --no-interaction"`.

## 10. Web server, queue worker, scheduler

Caddyfile (`/etc/caddy/Caddyfile`). Replace `kebun.example.com` with `$DOMAIN`. Caddy gets and
renews the HTTPS certificate by itself and redirects HTTP to HTTPS.

```caddyfile
# /etc/caddy/Caddyfile. Replace the domain; Caddy gets and renews the HTTPS certificate itself.
kebun.example.com {
	root * /var/www/mgmt-kbn/public
	encode zstd gzip

	# Never serve dotfiles (.env, .git), except /.well-known used for certificates.
	@hidden path_regexp ^/\.(?!well-known)
	respond @hidden 404

	header {
		Strict-Transport-Security "max-age=31536000"
		X-Content-Type-Options "nosniff"
		Referrer-Policy "strict-origin-when-cross-origin"
		-Server
	}

	php_fastcgi unix//run/php/php8.3-fpm.sock
	file_server
}
```

Queue worker (`/etc/systemd/system/mgmt-kbn-queue.service`). Change `/var/www/mgmt-kbn` only
if `$APP_DIR` differs. **The same path is also in the Caddyfile and in the cron file below**: if
`$APP_DIR` differs (for example `/var/www/kk.ikiopo.com/mgmt-kbn`), replace it in all three, or the
worker and the scheduler run in a folder that does not exist and no email or reminder is ever sent.

```ini
# /etc/systemd/system/mgmt-kbn-queue.service
# Sends emails (reminders, swaps, reset links) and builds Excel exports in the background.
[Unit]
Description=Kebun Komunal queue worker
After=network.target mariadb.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/mgmt-kbn
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --timeout=120 --max-time=3600
# The worker exits after an hour and on every deploy (queue:restart); systemd starts it again.
Restart=always
RestartSec=5
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
```

Scheduler (`/etc/cron.d/mgmt-kbn`). Must be owned by root with mode 644.

```cron
# /etc/cron.d/mgmt-kbn
# The Laravel scheduler: daily backups, next month's draft schedule, shift reminders, swap expiry.
* * * * * www-data cd /var/www/mgmt-kbn && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

```bash
# after saving the three blocks above to their paths:
sed -i "s/kebun.example.com/$DOMAIN/" /etc/caddy/Caddyfile
caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
chown root:root /etc/cron.d/mgmt-kbn && chmod 644 /etc/cron.d/mgmt-kbn
systemctl daemon-reload
systemctl enable --now mgmt-kbn-queue
systemctl reload caddy
```

**Verify:**

```bash
systemctl is-active mgmt-kbn-queue                         # active
curl -sS -o /dev/null -w '%{http_code}\n' "https://$DOMAIN/up"          # 200 (give Caddy a minute for the certificate)
curl -sS -o /dev/null -w '%{http_code} -> %{redirect_url}\n' "http://$DOMAIN/"   # 308 -> https://...
curl -sS -o /dev/null -w '%{http_code}\n' "https://$DOMAIN/.env"        # 404, never 200
curl -sS -o /dev/null -w '%{http_code}\n' "https://$DOMAIN/admin/login" # 200
sleep 65; journalctl -u cron --since "3 min ago" | grep -c mgmt-kbn      # 1 or more: cron is running the scheduler
sudo -u www-data bash -c "cd '$APP_DIR' && php artisan schedule:list"    # backups, shifts:generate, shifts:remind, swaps:expire
```

If the certificate fails, check `journalctl -u caddy -n 50` and the DNS record. If `/up` gives
502, the PHP-FPM socket path or the `caddy` user's group membership (step 4) is wrong.

## 11. Smoke tests

Do these as `www-data`, because that is the user the app runs as:

```bash
cd "$APP_DIR"
# 1. Email works (ask the human to confirm they received it):
sudo -u www-data php artisan tinker --execute 'Mail::raw("Test from the Kebun Komunal server", fn ($m) => $m->to(config("mail.from.address"))->subject("Kebun Komunal test")); echo "sent\n";'
# 2. A backup works end to end (needs mysqldump and write access to storage):
sudo -u www-data php artisan backup:run --no-interaction && ls -l storage/app/private/*/ | tail -2
# 3. No failed background jobs so far:
sudo -u www-data php artisan queue:failed
```

Then ask the human to do the parts only they can:

1. Open `https://$DOMAIN`, log in as the admin.
2. **Admin → Members:** add themselves with a second real address and log in on their phone;
   try **Forgot password** (proves the queue worker and email together).
3. **Admin → Monthly schedules → Generate schedule**, review it, and publish
   (publishing emails every member).
4. **Admin → QR code:** print the poster and scan it with a phone. The QR holds `QR_URL`
   (default `https://kk.kebunkomunal.com`); set `QR_URL` in `.env` if the live domain differs.
5. Confirm every member has a real email address under Admin → Members, then ask each one to use "Forgot password" on the login page.

**Final report to the human.** Give them: the app address; what was installed; that
`BACKUP_ARCHIVE_PASSWORD` is in `$APP_DIR/.env` and must **also be saved in a password manager**,
because backups cannot be opened without it and the server's copy dies with the server (print it
once: `echo "$BACKUP_PW"`); anything that deviated from this document; and the open items in
section 13. Then clear it: `unset BACKUP_PW DB_PW`.

## 12. Every later release, and rollback

On the human's computer: commit and push to `main`. On the server:

```bash
sudo -u deploy bash -c "cd '$APP_DIR' && ./deploy/deploy.sh"
```

The script backs up first, puts the site in maintenance mode, updates the code, installs
dependencies, migrates, rebuilds caches, restarts the queue worker, brings the site back, and
checks `/up`. If a step fails the site **stays in maintenance mode** and the script prints the
command to go back. Do not run `php artisan up` until the cause is understood.

- **Go back to an earlier version:** `./deploy/deploy.sh <commit>`. This does **not** undo
  migrations that already ran. If data is wrong, restore the backup the script took at the
  start (see `docs/backup.md`), after asking the human.
- **It refuses** to run when git-tracked files were edited on the server, when `APP_ENV` is
  not `production`, or when `APP_DEBUG=true`.
- **Exit code 2** means the code deployed but `/up` did not answer: check Caddy, PHP-FPM, and
  `storage/logs/`.

### Release of 2026-11-30 (phone layout, first-login pop-up, QR code, swaps)

Nothing extra to do beyond the release command above. It runs two new migrations
(`users.email_notifications` and `users.onboarded_at`, and the `egg_adjustments` table), which are
additive and safe on live data. Things to know:

- **New `.env` keys are optional.** `FORCE_MOBILE_VIEW` (default `true`), `PLACEHOLDER_EMAIL_DOMAIN`
  (default `kebunkomunal.com`), and `QR_URL` (default `https://kk.kebunkomunal.com`). Add `QR_URL` only
  if the live domain is different. The template in section 7 lists them.
- **Every member sees a "Set up your account" pop-up at their next login** (real email, new password,
  email on/off). "Later" skips it. It sends a test email, so the mail settings must work first
  (section 11, test 1). Tell members to expect it.
- **The QR code** (Admin → QR code) now always holds `QR_URL`. Print the poster after the domain
  answers on HTTPS.
- **Verify:** `sudo -u deploy bash -c "cd '$APP_DIR' && php artisan migrate:status | tail -3"` shows
  `Ran`, and the queue worker is running (`systemctl is-active mgmt-kbn-queue`).

### Release of 2026-12-01 (Remind, egg recipients, placeholder emails)

Run the release command as usual. It runs one new additive migration
(`shifts.manual_reminded_at`). Things to know:

- **Members who still have a `@kebunkomunal.com` address now get the bell only**, no email, also
  for the schedule and password reset. Real addresses are unaffected. Change
  `PLACEHOLDER_EMAIL_DOMAIN` only if the placeholder domain is different.
- **Remind** (bell button on Schedule and the dashboard) sends a reminder email through the queue
  worker, so the worker must be running.
- Nothing new is needed in `.env`.

### Release of 2026-12-02 (egg batches, Indonesian emails)

Run the release command. It runs one additive migration (`egg_batches`, and `egg_batch_id` on
`egg_distributions`). Then, **once**, create the batches on the live data. Batch 8 is the running
round; use the date it really started (here 2026-12-01 is a placeholder), and check the number with
the human first:

```bash
sudo -u www-data php artisan eggs:setup-batches --current=8 --started=2026-12-01
```

It creates Batches 1–7 as archive batches two weeks apart before the start date, creates Batch 8, and
files every existing distribution that has no batch under Batch 8. Running it again changes nothing.
Distributions that belong to an earlier round can be moved by an admin by editing the record and
choosing its batch (only the running batch is offered, so ask the human before moving old records).
From Batch 9 on, an admin presses **Start new batch** on the Eggs page.

Emails and bell notifications to members are now in Indonesian; no setting is needed. The release
also adds `lang/id.json` (translations of the mail layout).

### Release of 2026-12-03 (chicken feed)

Run the release command. It runs one additive migration (`feed_purchases`). Nothing is needed in `.env`.
The daily check that warns the admins when the feed runs low (`feed:check`, 07:00) is part of the Laravel
scheduler, so the cron entry from step 10 must be running (see the "Emails or reminders are not sent"
checklist). The Feed menu is open to every member; changes and amounts are admin-only, and the screen
needs no role sync. There is no starting data to load: an admin records the first purchase and presses
**Start using**.

### Release of 2026-12-04 (What's new for admins)

Run the release command. It runs one additive migration (`users.changelog_seen_until`). Nothing is needed in
`.env`. `deploy/deploy.sh` now runs `php artisan updates:announce` after the caches are rebuilt, so every admin
gets one bell notification for the entries in `resources/changelog.md` and sees the banner on the Dashboard;
the same command also runs daily at 07:30 from the scheduler. Running it twice sends nothing new. Existing
admins start with nothing read, so they see all entries once.

### Release of 2026-12-17 (Action button, needs backup, session preference, optional tasks)

Run the release command. Two additive migrations: users `shift_preference` (default `any`), `away_from`,
`away_until`, `away_note`; shifts `backup_requested_at`, `backup_request_note`; tasks `is_required`, which also
marks "Memberi Makan dan Minum Ayam" required and adds the optional task "Cuci Tempat Pakan dan Minum Ayam".
Nothing is needed in `.env`.

The Backups page 500 came from the backup folder being created as `0700` by the `deploy` user. `deploy.sh`
now runs `chmod g+rwX` on what it owns under `storage/app/private` before the backup, and new folders are
created group-readable. If the page still shows "cannot be read by the web server", run once as root:

```bash
chgrp -R www-data "$APP_DIR/storage/app/private" && chmod -R g+rwX "$APP_DIR/storage/app/private"
```

### Release of 2026-12-05 (Add to calendar)

Run the release command. No migration and nothing in `.env`. A new route `/calendar/{month}` downloads a
member's shifts as an `.ics` file, and guests are sent to `/admin/login` (set in `bootstrap/app.php`). Caddy
needs no change: it already sends every path to PHP.

### Release of 2026-12-05 (tap a member in the egg batch)

Run the release command. No migration and nothing in `.env`. The default of 6 eggs needs no data: Settings → Eggs changes it (stored as setting `eggs.default_quantity` once saved). Existing records are untouched. If live already has
two records for the same family in one batch, both stay (the rule only blocks new ones); the batch list sums them.

### Release of 2026-12-05 (compact Reports, egg skip, backup shifts)

Run the release command. One additive migration (`shifts.backup_user_id` and `backup_note`). Nothing is needed
in `.env`; the Reports and egg changes need no data change. Existing shifts have no backup.

### Release of 2026-12-05 (second email)

Run the release command. One additive migration (`users.second_email`, nullable). Nothing is needed in
`.env`. Existing members have no second email until they add one.

## 13. Troubleshooting and open items

### Emails or reminders are not sent

Set `APP_DIR` to the real folder first (the examples use `/var/www/kk.ikiopo.com/mgmt-kbn`). Run as root.

```bash
export APP_DIR="/var/www/kk.ikiopo.com/mgmt-kbn"
cd "$APP_DIR" && pwd
systemctl cat mgmt-kbn-queue | grep -E "WorkingDirectory|ExecStart|User="   # path must be $APP_DIR
cat /etc/cron.d/mgmt-kbn; ls -l /etc/cron.d/mgmt-kbn                          # path must be $APP_DIR, root:root, 644
systemctl is-active mgmt-kbn-queue; journalctl -u mgmt-kbn-queue -n 15 --no-pager
journalctl -u cron --since "10 min ago" --no-pager | grep -c mgmt-kbn          # 1 or more: cron runs the scheduler
sudo -u www-data php artisan schedule:list                                     # includes shifts:remind
sudo -u www-data php artisan queue:failed
grep -E "^(APP_URL|APP_TIMEZONE|QUEUE_CONNECTION|QR_URL|MAIL_[A-Z_]*)=" .env | sed -E 's/(PASSWORD=).*/\1(hidden)/'
sudo -u www-data php artisan tinker --execute 'App\Models\User::all()->each(fn($u)=>print($u->name.": ".$u->email." ".($u->hasPlaceholderEmail()?"PLACEHOLDER (no email)":"ok")."\n"));'
```

| What you see | Fix |
|---|---|
| Queue service or cron points at the wrong folder | `sed -i "s#/var/www/mgmt-kbn#$APP_DIR#g" /etc/systemd/system/mgmt-kbn-queue.service`, then `systemctl daemon-reload && systemctl enable --now mgmt-kbn-queue && systemctl restart mgmt-kbn-queue`. Rewrite `/etc/cron.d/mgmt-kbn` with the real path, `chown root:root`, `chmod 644`. |
| Queue is not `active` | `journalctl -u mgmt-kbn-queue -n 50`; fix the cause, then `systemctl restart mgmt-kbn-queue`. Without the worker no email is sent. |
| `QUEUE_CONNECTION` is not `database` | Set it, then rebuild the config cache (below). |
| `APP_TIMEZONE` is not `Asia/Jakarta` | Set it: reminder times (19:00 and 09:00) use it. |
| `APP_URL` or `QR_URL` are wrong | Set both to the live address (`QR_URL` defaults to `https://kk.kebunkomunal.com`). |
| `queue:failed` lists jobs | Read the error (usually the Gmail login), fix `MAIL_*`, then `php artisan queue:retry all`. |
| Members listed as PLACEHOLDER | By design: addresses ending in `@kebunkomunal.com` get in-app notifications only. They start receiving email after they set a real address (Dashboard banner). |
| A month's reminders never go out | The month must be **published**; a draft sends nothing. |

After any `.env` change: `sudo -u deploy bash -c "cd '$APP_DIR' && php artisan optimize:clear && php artisan optimize" && systemctl restart mgmt-kbn-queue`.

Prove email end to end (the human confirms the inbox, spam included):

```bash
sudo -u www-data php artisan tinker --execute '$u=App\Models\User::where("email","izulffikar@gmail.com")->firstOrFail(); $u->notify(new App\Notifications\EmailCheck); echo "queued\n";'
sleep 10; journalctl -u mgmt-kbn-queue -n 5 --no-pager      # EmailCheck ... DONE
sudo -u www-data php artisan queue:failed                   # no failed jobs
sudo -u www-data php artisan shifts:remind                  # "Sent N reminders."
```

### Other problems

| Symptom | Likely cause and fix |
|---|---|
| Page shows a 500 error | `tail -50 $APP_DIR/storage/logs/laravel-*.log`. Usually `storage/` or `bootstrap/cache/` is not writable by `www-data`: repeat the `chgrp`/`chmod` in step 8. |
| 502 from Caddy | PHP-FPM is down, the socket path in the Caddyfile is wrong, or `caddy` is not in group `www-data` (`id caddy`, then `systemctl restart caddy`). |
| Emails never arrive | `systemctl status mgmt-kbn-queue`, `journalctl -u mgmt-kbn-queue -n 50`, `php artisan queue:failed`; then check the Gmail app password and `MAIL_*`. |
| Reminders or backups never run | Cron is not running the scheduler: `journalctl -u cron`, check `/etc/cron.d/mgmt-kbn` is root-owned, mode 644, and has no stray characters. |
| `Backup failed` mentioning `mysqldump` | `command -v mysqldump` is empty: link it as in step 2. |
| Reset links point to the wrong address, or the QR code to the wrong domain | `APP_URL` (links) or `QR_URL` (QR code) in `.env` is wrong. Fix it, then run the release command again (it rebuilds the config cache). |
| A change to `.env` has no effect | Config is cached. Run the release command (or `php artisan optimize:clear && php artisan optimize` as `deploy`). |

Still open after setup (tell the human):

- **Offsite backups.** Backups are zips in `storage/app/private/<app name>/` on this same
  server, so losing the server loses them. Add a second disk (S3-compatible storage, or Google
  Drive through rclone) in `config/backup.php`, or copy that folder to another machine nightly.
- **Uptime check.** Point a free monitor at `https://$DOMAIN/up`.
- **SSH hardening.** Recommend key-only SSH login, once the human has confirmed key access.
- **Updates.** Security updates are automatic. Kernel and PHP version upgrades are manual.
