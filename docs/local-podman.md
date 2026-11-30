# Running the app locally with podman

For the developer machine only (production is described in `docs/deploy.md`). The database
(`mcci-db`, MariaDB, port 3306) and MailHog (`mailhog`, SMTP 1025, web UI 8025) are existing
podman containers; the app and its queue worker run in two more containers built from one small image.

## 1. The image

The repo has no Containerfile. The PHP images already on the machine lack `pdo_mysql` and `intl`,
so build `localhost/kbn-php83` once from this file (any folder outside the repo):

```dockerfile
FROM docker.io/library/php:8.3-cli
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip gd bcmath exif pcntl opcache
```

```bash
podman build -t localhost/kbn-php83:latest .
```

It compiles extensions, so the first build takes a few minutes.

## 2. Start

Host networking lets the containers reach MariaDB and MailHog on `127.0.0.1`, as `.env` expects.
The repo is mounted, so code changes apply without a rebuild.

```bash
cd mgmt-kbn
COMMON="--network host --security-opt label=disable -v $PWD:/app -w /app --restart unless-stopped -d"
podman run $COMMON --name kbn-web   localhost/kbn-php83:latest php artisan serve --host=0.0.0.0 --port=8010
podman run $COMMON --name kbn-queue localhost/kbn-php83:latest php artisan queue:work --tries=1 --sleep=1
```

App: `http://127.0.0.1:8010/admin` (other devices on the same network: `http://<this machine's IP>:8010/admin`;
links in emails follow `APP_URL`). The queue worker is needed for every email and Excel export.

## 3. Everyday commands

| Task | Command |
|---|---|
| Restart both (for example after a `.env` change) | `podman restart kbn-web kbn-queue` |
| Stop both | `podman stop kbn-web kbn-queue` |
| Run artisan inside | `podman exec kbn-web php artisan <command>` |
| Logs | `podman logs kbn-queue` |
| Reset to the original November data | `php artisan migrate:fresh --seed --force`, then `php artisan shifts:generate 2026-12` for the December draft |
| Clear the MailHog inbox | `curl -X DELETE http://127.0.0.1:8025/api/v1/messages` |

## 4. Trying real email (Gmail) without touching `.env`

To check real delivery once, pass the SMTP settings for a single command so the password is never
stored in the repo or `.env`:

```bash
MAIL_MAILER=smtp MAIL_HOST=smtp.gmail.com MAIL_PORT=587 MAIL_SCHEME=smtp \
MAIL_USERNAME=<account> MAIL_PASSWORD=<app password> MAIL_FROM_ADDRESS=<account> \
php artisan tinker --execute 'Mail::raw("test", fn ($m) => $m->to("you@example.com")->subject("test"));'
```

Gmail needs an app password (not the account password). An app password that has been pasted
into a chat or ticket should be revoked afterwards.
