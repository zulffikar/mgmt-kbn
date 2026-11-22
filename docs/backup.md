# Backups

Daily at 01:30 the scheduler runs `php artisan backup:run`, which saves a zip
with the database dump (`db-dumps/*.sql`) and the app files (including `.env`
and uploaded files) to `storage/app/private/<APP_NAME>/`. At 01:00 old zips are
removed (`backup:clean`: all for 7 days, then one per day, then one per week).
Admins see, download, and start backups under **Admin → Backups**.

## Settings (`.env`)

| Variable | Purpose |
|---|---|
| `BACKUP_NOTIFY_EMAIL` | Receives an email when a backup or cleanup fails or a backup is unhealthy. Successful runs are not emailed. |
| `BACKUP_ARCHIVE_PASSWORD` | Encrypts the zip. **Set it in production**: the zip contains `.env` with the database password. |
| `DB_DUMP_BINARY_PATH` | Folder containing `mysqldump`. Leave empty when the MariaDB client is installed. |

## Local development

This machine has no `mysqldump`, so `.env` points `DB_DUMP_BINARY_PATH` to
`scripts/podman-dump/`, whose scripts run `mariadb-dump` inside the `mcci-db`
container. Remove that line once the client tools are installed
(`sudo dnf install mariadb`). Set `DB_DUMP_CONTAINER` to use another container.

## Restore

1. Download the zip from the Backups page and unzip it.
2. Database: `mariadb -u <user> -p mgmt_kbn < db-dumps/mariadb-mgmt_kbn.sql`
   (with podman: `podman exec -i mcci-db mariadb -u root -p mgmt_kbn < ...`).
3. Files: copy the unzipped app files over the project folder, then run
   `composer install` and `php artisan migrate --force`.

Restore is not available in the app on purpose: overwriting the live database
should be a deliberate step on the server.

## Limits

- Backups are stored on the same machine as the app. Copy them elsewhere
  (another disk, S3, or a laptop) for real protection: add a disk to
  `backup.destination.disks` in `config/backup.php`.
- The scheduler (cron entry for `php artisan schedule:run`) and the queue
  worker must run, or no backup is made. The page warns when the latest backup
  is more than a day old.
