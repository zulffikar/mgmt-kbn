# Data model — phase 1

Migration: `database/migrations/2026_11_22_161000_create_phase1_tables.php`
(plus `is_active` on `users`).

| Table | Purpose | Key columns |
|---|---|---|
| `users` | Members (one per family); also logins and egg recipients | `name`, `email`, `is_active`, `on_schedule` (false = never gets generated shifts), `second_email` (optional extra address that gets the same emails; not a login), `email_notifications` (false = bell only), `onboarded_at` (null = first-login pop-up still due), `changelog_seen_until` (admin: the newest What's new entry already read; null = none read yet); roles `admin` / `member` via spatie/permission |
| `tasks` | Task master list; every active task applies to every shift | `name`, `sort`, `is_active` |
| `schedule_months` | One schedule per month | `month` (1st of month, unique), `status` (draft, published), `published_at` |
| `shifts` | One row per date and session | `date`, `session` (morning, evening), `starts_at`, `ends_at`, `assigned_user_id`, `reminded_at` (automatic reminder sent), `manual_reminded_at` (last time someone pressed Remind), `backup_user_id` (nullable: the member covering the shift while the assigned member is away) and `backup_note`; unique (`date`, `session`) |
| `shift_reports` | At most one report per shift | `performed_by_id` (who actually did it), `reported_by_id` (who filled the form), `eggs_collected`, `notes` |
| `shift_report_task` | Tasks done in a report | `shift_report_id`, `task_id` |
| `egg_distributions` | Eggs handed to one family on one day | `distributed_on`, `user_id`, `egg_batch_id` (nullable; the batch), `quantity`, `notes`, `created_by_id` |
| `egg_batches` | One round of handing out eggs (the highest `number` is running) | `number` (unique), `started_on`, `is_archive` (earlier round, no per-member amounts), `note` |
| `egg_adjustments` | Signed stock corrections (broken, lost, or missed eggs) | `adjusted_on`, `quantity` (negative removes), `reason`, `created_by_id` |
| `swap_requests` | Shift swap or takeover requests | `requester_id`, `requester_shift_id`, `recipient_id`, `recipient_shift_id` (null = takeover), `status` (pending, accepted, declined, cancelled, expired), `responded_at` |
| `feed_purchases` | One purchase (lot) of chicken feed | `purchased_on`, `quantity_kg`, `price` (nullable, rupiah), `notes`, `started_on`, `finished_on`, `low_notified_at`, `created_by_id` |
| `settings` | Key/value settings | `shift.morning`, `shift.evening` (`{start, end}`), `schedule.generate_day`, `feed.warn_days` |

## Starting data

`docs/data/members.csv` (name, email, role, on_schedule) and `docs/data/schedule-2026-11.csv`
are the single source for the starting members and the first month. The demo seeder (local) and
`php artisan app:load-initial-data` (live) both read them through `App\Services\InitialData`.

## Derived values

- **Egg stock** = sum of `shift_reports.eggs_collected` + sum of
  `egg_adjustments.quantity` − sum of `egg_distributions.quantity`
  (`EggDistribution::stock()`).
- **Shift status:** done (has report), covered (report `performed_by_id` ≠
  `assigned_user_id`), pending (no report, not yet ended), missed (no report
  after `ends_at`).

## Framework tables

Laravel (sessions, cache, jobs, job batches, notifications), Filament
(exports, imports), spatie/permission, and spatie/activitylog. Every domain
model uses `LogsActivity`.
