# Data model — phase 1

Migration: `database/migrations/2026_11_22_161000_create_phase1_tables.php`
(plus `is_active` on `users`).

| Table | Purpose | Key columns |
|---|---|---|
| `users` | Members (one per family); also logins and egg recipients | `name`, `email`, `is_active`; roles `admin` / `member` via spatie/permission |
| `tasks` | Task master list; every active task applies to every shift | `name`, `sort`, `is_active` |
| `schedule_months` | One schedule per month | `month` (1st of month, unique), `status` (draft, published), `published_at` |
| `shifts` | One row per date and session | `date`, `session` (morning, evening), `starts_at`, `ends_at`, `assigned_user_id`; unique (`date`, `session`) |
| `shift_reports` | At most one report per shift | `performed_by_id` (who actually did it), `reported_by_id` (who filled the form), `eggs_collected`, `notes` |
| `shift_report_task` | Tasks done in a report | `shift_report_id`, `task_id` |
| `egg_distributions` | One distribution round | `distributed_on`, `notes`, `created_by_id` |
| `egg_distribution_items` | Eggs per family in a round | `user_id`, `quantity`; unique per round and user |
| `swap_requests` | Shift swap or takeover requests | `requester_id`, `requester_shift_id`, `recipient_id`, `recipient_shift_id` (null = takeover), `status` (pending, accepted, declined, cancelled, expired), `responded_at` |
| `settings` | Key/value settings | `shift.morning`, `shift.evening` (`{start, end}`), `schedule.generate_day` |

## Derived values

- **Egg stock** = sum of `shift_reports.eggs_collected` − sum of
  `egg_distribution_items.quantity` (`EggDistribution::stock()`).
- **Shift status:** done (has report), covered (report `performed_by_id` ≠
  `assigned_user_id`), pending (no report, not yet ended), missed (no report
  after `ends_at`).

## Framework tables

Laravel (sessions, cache, jobs, job batches, notifications), Filament
(exports, imports), spatie/permission, and spatie/activitylog. Every domain
model uses `LogsActivity`.
