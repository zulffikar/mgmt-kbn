# Development log

Newest entries first. See `AGENTS.md` for the entry format.

## 2026-12-17 19:00 WIB — Compact Members page and garden green theme

- **Request:** make Members simple on a phone like Schedule; make the app colorful. Preview with four color
  directions (amber, garden green, colorful accents, red); the user chose garden green.
- **What changed:** `UsersTable` is one split row (initials avatar, name + email, `badges()`), tap opens Edit,
  no pagination; `ListUsers` Active / Inactive tabs with counts replace the filter. Primary color
  `Color::hex('#15803d')` (Tailwind's green 500 was too bright for button text); new
  `filament.garden-theme` view (soft green page, top bar, section headers, avatars, wrapping badges);
  Action button shadow in green. Docs: scope, changelog.
- **Verification:** `php artisan test` passed (211; Member tests updated for tabs, new badges test). 390px
  browser as admin: Members, Dashboard, Shift report.
- **Not done:** the admin's Today rows on the dashboard still wrap because of the extra admin menu (unchanged);
  guide screenshots still show the old colors. Not committed.

## 2026-12-17 10:40 WIB — Backups 500 fix, session preference, Needs backup / Away, Action button, optional tasks (in progress)

- **Request:** (5) Backups page 500 on live; (2) members can ask for Morning only / Evening only; (6+7) Away
  status and "need a backup" with email + in-app alert, plus Swap from the alert; (3) a middle "Action" button
  (other icon than the preview's bolt); watering and a new washing task optional, feeding required and listed
  first. Preview approved; mid-way requests: hide Cover on one's own shift, help icon for Need a backup, Cancel
  only after asking.
- **What changed:**
  - Backups: Laravel creates local-disk folders as 0700, so a folder made by `deploy` (deploy.sh runs
    `backup:run`) is unreadable for `www-data`. `config/filesystems.php` local disk permissions 0775/0664;
    `deploy.sh` chmods existing folders under `storage/app/private`; the page shows a message instead of a 500.
  - Migrations `2026_12_17_090000` (users `shift_preference`, `away_from/until/note`; shifts
    `backup_requested_at/_note`) and `2026_12_17_090100` (tasks `is_required`, feeding required, adds
    "Cuci Tempat Pakan dan Minum Ayam").
  - `ScheduleGenerator`: shares in proportion to days present, then per-session split by preference; skips
    Away days; clear error when one session is over-asked.
  - `Shift::needingBackup()/needsBackup()/requestBackup()`, `User` Away helpers + announce on change,
    `BackupNeeded` notification, `RequestBackupAction`, `RequestSwapAction::offer()`, `NeedsBackupBanner`
    widget, `AvailabilityFields` (Profile + member form), `Duty` page (`/admin/action`) and explicit bottom
    bar items with a raised middle button (`filament.action-button`), required-task rule on the report form.
- **Decisions:** Away flags are computed, not stored per shift. Swap from the alert reuses swap requests (owner
  accepts). Mark as done ticks only required tasks. Actions rendered with arguments are wrapped in an
  `isVisible()` check (Filament does not check it there; that was the Cancel button bug).
- **Verification:** `php artisan test` passed (210) before the last small Action-page tweak; new tests in
  `BackupsPageTest`, `ScheduleGeneratorTest`, `ShiftScheduleTest`, `NeedsBackupTest`; mutation checks on the disk
  permissions, the Away filter, and the Cover visibility. 390px browser as Awan: dashboard banner, Action page,
  report form, profile Availability.
- **Next (not done yet):** changelog entry, `docs/deploy.md` release note, full test run + pint, UX extras
  (item 4), guide screenshots still show the old bottom bar. Nothing committed or run on live.

## 2026-12-05 19:00 WIB — Fix: Eggs header buttons did nothing

- **Problem:** on the Eggs page only **Distribute eggs** (a link) worked; Start new batch, Adjust stock and Export to Excel did not open.
- **Cause:** a list page renders its action modals inside the table. The earlier change that hid the history emptied the page content, so the modal container was gone (Livewire tests do not render it, so they stayed green).
- **Fix:** `ListEggDistributions::content()` now holds a small view (`filament.pages.action-modals`) that renders `<x-filament-actions::modals />`.
- **Verification:** in a 390px browser as admin, the three buttons open their pop-ups. A new test asserts the page renders the modal container (fails without the fix). `php artisan test` passed.

## 2026-12-05 18:00 WIB — Default of 6 eggs

- **Request:** pre-fill 6 eggs when distributing, with a parameter on the Settings page.
- **What changed:** `EggDistribution::defaultQuantity()` (setting `eggs.default_quantity`, fallback 6); used as the default of the quantity field in the Distribute form and in `GiveEggsAction` (new record, or a skipped one); new **Eggs** section in `ManageSettings` (1–100). Docs: scope, deploy note, changelog.
- **Decisions:** a saved record keeps its own number; only an empty form is pre-filled. No migration: the setting is created when first saved.
- **Verification:** `php artisan test` (a new test in `EggBatchTapTest`; the missing-amount test now sends an explicit empty amount). Mutation: a hard-coded default fails it. In a 390px browser as admin: Settings shows 6, the tap pop-up and the create form open with 6.
- **Not verified:** nothing run on live.

## 2026-12-05 17:00 WIB — Tap a member in the egg batch

- **Request:** hide the distribution history on the Eggs page; tap each member in the batch list to fill eggs or
  skip; keep the Distribute button; refuse a second record for the same family in a batch.
- **What changed:** `ListEggDistributions::content()` is empty (no table) and the export moved to the header;
  `GiveEggsAction` (create or edit the family's record, skip, remove) mounted on the `EggBatches` widget, which
  is now an actions component; tappable rows for admins; `EggDistribution::inBatchFor()`; a one-per-batch rule
  on the form's family field; `EggDistributionForm::stockRule()` shared by both forms. No migration.
- **Decisions:** one record per batch, enforced in the form and, for taps, inside a transaction that locks the
  batch row. The family is notified only on nothing/skip to eggs. The table class keeps its filters though it is
  no longer rendered (the resource is still the owner of the form pages).
- **Verification:** `php artisan test` passed (197; 8 new in `EggBatchTapTest`). Mutation checks: dropping the
  admin guard and dropping the one-per-batch rule each fail a test. In a 390px browser as admin: no history table,
  rows tappable, saving 3 eggs updated the row and count, reopening showed the record, Remove returned "Tap to fill".
- **Not verified:** Skip save in a browser (tests only), a double tap by two admins at once, nothing run on live.

## 2026-12-05 14:00 WIB — Compact Reports, egg skip, backup shifts

- **Request:** (1) make Reports fit a phone like Schedule, (2) skip a family in an egg distribution (away),
  (3) a backup/cover action on Schedule for any member. Preview approved with the recommendations.
- **What changed:**
  - `ShiftReportsTable`: one compact row per report (date, session icon, who, first note line, eggs, badge only
    for "Covered" or "n/m tasks"); row tap opens the report.
  - Egg skip: `Skip this family` switch in the form (saves 0 eggs, hides the count, reason in notes),
    `EggDistribution::isSkipped()`, no "received" notification for a skip, "Skipped" in the list, infolist,
    batch roster (`skipped` flag, counted separately) and Excel (Status column). No migration.
  - Backup: migration `2026_12_05_100000` (`shifts.backup_user_id`, `backup_note`), `Shift::setBackup/clearBackup/
    canHaveBackup/responsibleUser`, `BackupShiftAction` (Cover + remove, icon buttons), `ShiftBackupChanged`
    notification, backup shown in rows, Mine, My next shifts, duty pop-up, report default shift, reminders
    (owner and backup), Remind goes to the backup, attendance export column.
  - Docs: scope, data model, Indonesian guide, deploy note, changelog.
- **Decisions:**
  - Skip is 0 eggs, not a new column, so the batch list can tell "skipped" from "not yet"; a real distribution
    still needs 1 or more.
  - The owner stays assigned so the monthly fairness count is not changed; no approval for a backup (a
    volunteer). A member cannot replace an existing backup; an admin can. A swap clears the backup.
  - Cover and remove are icon buttons: with text buttons the admin's row overflowed 390px (found in the browser).
- **Verification:** `php artisan test` passed (189; 5 new in `EggSkipTest`, 11 in `BackupShiftTest`). In a 390px
  browser as admin: Reports rows, the egg form with the switch on, the Cover modal, and the backup row.
  Local demo data was removed.
- **Not verified:** the member's own Cover flow in a browser (tests only), the Skip save in a browser (tests
  only), real email delivery; nothing was run on live.

## 2026-12-05 11:00 WIB — Second email per member

- **Request:** every member may have a second email; if filled, both receive the reminder emails.
- **What changed:** migration `2026_12_05_090000` (`users.second_email`); `User::mailAddresses()` and
  `routeNotificationForMail()` so every email goes to both addresses in one message; `notificationChannels()`
  now looks at the real addresses; a shared `SecondEmailInput` field on Profile, the first-login pop-up, and the
  admin member form; the activity log tracks it. Docs: scope, data model, guide, deploy note, changelog.
- **Decisions:**
  - One message with two recipients, not two messages: one queue job, one developer copy, and the Remind
    cooldown and "reminded" flags stay per shift.
  - The same placeholder rule as the first address: refused in the form, and skipped when mailing.
  - Not a second login: it is only a delivery address. A password reset also goes to both addresses.
  - A placeholder login email with a real second address now gets mail at the second address.
- **Verification:** `php artisan test` passed (173; 8 new in `SecondEmailTest`). Mutation checks: not skipping
  placeholders and not removing a duplicate address each fail a test. In a 390px browser as a member: the field
  shows on Profile.
- **Not verified:** a real delivery to two inboxes (tests use the array mailer); the admin member form in a
  browser; nothing was run on live.

## 2026-12-05 10:00 WIB — Add shifts to the phone calendar

- **Request:** let every member add their schedule to their calendar. Chosen: a one-time `.ics` download, one tap
  for the whole month (not one button per shift, not a subscription link).
- **What changed:** `GET /calendar/{month}` (`CalendarController`), `ShiftCalendar` service that writes the file,
  an **Add to calendar** header button on the Schedule page (follows the Month filter, hidden when the member has
  no shifts in it), a link in the `SchedulePublished` email, `redirectGuestsTo('/admin/login')`. No migration.
  Docs: scope, deploy release note, Indonesian guide, changelog entry.
- **Decisions:**
  - Times are written in UTC (`...Z`) so no VTIMEZONE block is needed and every calendar shows Jakarta time.
  - Stable UID per shift, so importing again does not duplicate. A shift that was swapped away stays in a calendar
    that already imported it; this is stated in the guide and in the changelog.
  - Subscription link (auto-updating) not built: it needs a secret token per member; can be added later.
  - A past shift of the month is included; harmless.
- **Verification:** `php artisan test` (7 new in `CalendarExportTest`). Mutation checks: dropping the "own shifts"
  filter and dropping the UTC conversion each fail a test. In a 390px browser as a member: button shown, the file
  downloads with the right headers and 7 events.
- **Not verified:** importing the file into a real Google/Apple calendar app; nothing was run on live.

## 2026-12-04 10:00 WIB — "What's new" for admins

- **Request:** show the admins a list of updates at login or in the notifications, so they notice changes.
  Approved: banner only (no pop-up), first content is the December updates, one bell notification per release.
- **What changed:**
  - Migration `2026_12_04_090000`: `users.changelog_seen_until`.
  - `App\Services\Changelog` reads `resources/changelog.md` (6 entries: the December updates so far).
  - `User::unreadUpdates()` / `markUpdatesRead()`; `setAdmin(true)` marks the history read for a brand-new admin.
  - `WhatsNew` page (Admin group), `WhatsNewBanner` on the Dashboard, `UpdatesAnnounced` notification (bell only),
    `updates:announce` (daily 07:30, and in `deploy/deploy.sh`), idempotent through the setting
    `changelog.announced_until`.
  - Docs: `scope.md`, `data-model.md`, `deploy.md` release note, and a new rule in `AGENTS.md` (each release adds a
    changelog entry).
- **Decisions:**
  - A text file in the repo instead of a database table: it is edited with the code, so a release and its note
    ship together, and nothing has to be seeded on live.
  - The page keeps the "New" chips for the visit that marks them read, then shows them as normal entries.
  - Members see nothing of this.
- **Verification:** `php artisan test` passed (158; 11 new in `WhatsNewTest`). The tests found a real bug: the read
  marker was made in UTC and stored as Jakarta time, 7 hours too early, so the newest entry stayed unread. Fixed by
  creating it in the app timezone; reverting the fix fails a test. In a 390px browser as an admin: banner on the
  Dashboard, the page with "New" chips, banner gone after opening the page.
- **Not verified:** the bell notification in the browser (covered by tests); nothing was run on live.
  Locally the admin's read marker was reset so the banner shows again.

## 2026-12-03 10:00 WIB — Chicken feed module

- **Request:** record chicken feed purchases to measure how long they last. Proposal approved with changes: no
  feed type or supplier; price optional; cost per day and per egg only for admins; members only see how long it lasts.
- **What changed:**
  - Migration `2026_12_03_090000`: `feed_purchases`. `FeedPurchase` model: status, days used (first and last day
    both counted), `start()`/`finish()` with date checks and one lot in use at a time, `summary()`, `forecast()`
    (from kg per day of finished lots), `notifyIfLow()`, `eggsCollected()`.
  - Feed resource (list, record purchase, edit/delete), `StartFeedAction`, `FinishFeedAction`, `FeedOverview` tiles,
    `FeedPurchaseExporter` (admin Excel), `FeedLowBanner` on the admin dashboard, `FeedRunningLow` notification
    (Indonesian), daily `feed:check` at 07:00, and a Settings field for the warning days (`feed.warn_days`).
  - `FeedPurchasePolicy`: everyone can view the list, only admins change anything.
  - Docs: `scope.md` (3b), `data-model.md`, the Indonesian guide, `deploy.md` release note.
- **Decisions:**
  - Amounts, prices, and notes are not rendered for members at all (checked by tests that look at the page text),
    rather than hidden with CSS.
  - The estimate uses kilograms per day, not the average number of days, so a bigger lot is expected to last longer.
  - A plain policy instead of Shield permissions, so nothing has to be synced on live.
  - No history is loaded; no invented numbers. The first lot gives no estimate until one has finished.
- **Verification:** `php artisan test` passed (147 tests; 11 new in `FeedPurchaseTest`). Mutation checks: showing
  amounts to members, a notification that repeats, an off-by-one in the days, and an estimate that ignores kilograms
  each fail a test. In a 390px browser as a member (no kg or Rp on the page) and as an admin (tiles, buttons,
  dashboard banner). A mistake of mine (a password stored without hashing through a bulk update) caused a login 500
  during testing and was corrected; it was only in the local database.
- **Not verified:** the record-purchase form, Start using, and Mark finished in a browser (tests only); the Excel
  export file; nothing was run on live. Local demo feed data was removed.
- **Next:** commit and push; on live run the release command, then record the first purchase.

## 2026-12-02 09:00 WIB — Egg batches, with every member listed

- **Request:** on the Eggs page add batches that list the member names (Pak Muflih included), so members
  see who already received eggs. On live the running batch is 8 and seven earlier rounds happened two weeks
  apart; the next one (batch 9) uses the real date. Later, a chart of eggs collected against eggs given out.
  Locally, dummy data is fine.
- **What changed:**
  - Migration `2026_12_02_090000`: `egg_batches` (number, started_on, is_archive, note) and nullable
    `egg_distributions.egg_batch_id`. `EggBatch` model (`current()`, `startNext()`, `roster()`).
  - `EggBatches` widget on the Eggs page replaces `EggRecipients`: every batch newest first, each with every
    active member (plus anyone inactive who received eggs in it), a check and the eggs, or "Not yet".
    Archive batches show only their date and "all received". Open to every member.
  - `StartEggBatchAction` (admin, "Start new batch", date defaults to today). The distribution form has a
    Batch field defaulting to the running batch; the first record on an empty installation starts Batch 1.
    The table, infolist, filter and Excel export show the batch.
  - `php artisan eggs:setup-batches --current=8 --started=Y-m-d [--interval=14]` for live: creates the earlier
    batches, the running one, and files unbatched distributions under it; idempotent.
  - Docs: `scope.md`, `data-model.md`, the Indonesian guide, and a release note in `deploy.md`.
- **Decisions:**
  - Earlier rounds are *archive batches* with a date and no per-member amounts: those amounts were never
    recorded and are not invented. They do not touch the egg stock (stock stays collected + adjustments −
    distributed), so no wrong totals appear.
  - Batch dates before the running one are assumed 14 days apart, as asked; they are placeholders, editable in
    the database.
  - Pak Muflih is included in the batch lists although he has no shifts: he is a member who receives eggs.
  - The chart is not built yet; the batch dates and per-batch totals are what it will read.
- **Verification:** `php artisan test` passed (136 tests; 8 new in `EggBatchTest`: batch dates, idempotent
  command, refusal of bad input, the list with Muflih and an inactive recipient, Start new batch for admin only,
  default batch in the form, stock unchanged). Locally ran the setup command (batches 1–8, 2026-08-25 to
  2026-12-01) and added dummy data: four batch-8 records and a +60 adjustment. Viewed the Eggs page as a member
  at 390px.
- **Not verified:** the new distribution form and Start new batch in a browser (covered by tests only); nothing was
  run on live. The local dummy data is still in the local database.
- **Next:** run the setup command on live after confirming the batch-8 start date; the chart.

## 2026-12-01 21:30 WIB — Emails and notifications in friendly Indonesian, with Bismillah and Alhamdulillah

- **Request:** use friendly Indonesian for the emails first; the reminder starts with a prayer before feeding and
  thanks after. The wording was proposed and approved before building ("Bismillah" and "Alhamdulillah").
- **What changed:**
  - Rewritten in Indonesian (email and bell text): `ShiftReminder`, `SchedulePublished`, `SwapRequested`,
    `SwapRequestUpdated`, `EggsReceived`, `EmailCheck`. The reminder says "Sebelum memberi pakan, mulai dengan
    membaca Bismillah" and "Setelah selesai, ucapkan Alhamdulillah sebagai tanda syukur", and lists the tasks.
  - `User::preferredLocale()` = `id`, so Laravel builds every notification in Indonesian; `lang/id.json` translates the
    framework mail layout ("Salam hangat", the "button does not work" note, the footer) and the password reset email.
  - `WritesIndonesian` trait (greeting, shift text, swap summary); `Shift::longLabel()` and `Shift::timeRange()`;
    session labels go through `__()` (Morning/Evening stay English on screen, Pagi/Sore in emails).
  - `AGENTS.md` and `docs/scope.md` (Interface language) updated.
- **Decisions:**
  - Locale per recipient, not a global switch, so the English screens are untouched until they are moved too.
  - The prayer lines are only in the reminder email (and a short line in its bell text), as asked; the report screen
    was left for later.
  - Tasks are listed as bullets because two task names contain "dan", which read badly in one sentence.
- **Verification:** `php artisan test` passed (129 tests; 6 new in `IndonesianEmailTest`, which fail when the locale
  is not `id`). Sent all six emails through the queue worker to MailHog and viewed the reminder and schedule emails
  at 480px. Trial swap, eggs, emails and December status were restored afterwards.
- **Not verified:** the Filament password reset email only by a test of the notification (not clicked through in
  the browser); how Gmail renders the emoji.
- **Next:** Indonesian for the screens (menus, buttons, forms), then the prayer lines on the report screen if wanted.

## 2026-12-01 20:00 WIB — Reminder test in MailHog, "mail not sent" checklist for the server

- **Request:** run the app and test the email reminder (it does not work on live); then instructions to patch the live server.
- **Local test (MailHog, temporary real-looking addresses and a published December, all restored):** the automatic
  `shifts:remind` sent one email; the Remind button sent one saying who asked; a second press in the hour was refused;
  a placeholder-address member got only the bell; the developer CC was added; no failed jobs. Added a `kbn-scheduler`
  podman container (`php artisan schedule:work`) next to `kbn-web` and `kbn-queue`.
- **Finding:** the live app is in `/var/www/kk.ikiopo.com/mgmt-kbn`, not `/var/www/mgmt-kbn`. The systemd queue unit and
  the cron file in `docs/deploy.md` use `/var/www/mgmt-kbn`; copied as written they run in a folder that does not exist,
  so no email or reminder is sent. This is the likely cause; it is not confirmed (no server access from here).
- **What changed:** `docs/deploy.md` step 10 now says the path is in three files; section 13 has an "Emails or reminders
  are not sent" checklist with commands and fixes.
- **Next:** run the checklist on the server and send the output if something is still wrong.

## 2026-12-01 13:00 WIB — Dashboard banner to finish the account set-up

- **Question:** does the set-up reminder appear only at login? Members with "Remember me" stay signed in.
- **Finding:** it opens from `Dashboard::mount()`, once per session (`onboarding_shown`), never on other pages, and
  "Later" hides it for the rest of that session. Sessions last 7 days, so a remembered phone could go days without it.
- **What changed:** `AccountSetupBanner` widget at the top of the dashboard, shown while the member is not set up
  (`onboarded_at` empty) or still has a placeholder email. Its **Set up** button dispatches `open-account-setup`, which
  `Dashboard` turns into the same form. Pop-up text, `docs/scope.md`, and the guide updated.
- **Decisions:** a persistent banner instead of re-showing the pop-up more often, so it never blocks a member who
  only came to fill a report. Dashboard only, as asked.
- **Verification:** `php artisan test` passed; new tests for banner visibility, staying after "Later", the button
  opening the form, and disappearing after saving. In a 390px browser as a member: pop-up, "Later", banner, button opens the form.

## 2026-12-01 12:00 WIB — Placeholder emails stay silent, Remind button, who received eggs

- **Request:** (1) never send email to members who still have a `@kebunkomunal.com` placeholder address, to avoid
  failed attempts; (2) a reminder on the dashboard and the schedule, sendable by anyone, at most once an hour per
  shift; (3) members see which families have received eggs.
- **What changed:**
  - `User::isPlaceholderEmail()` / `hasPlaceholderEmail()`; `notificationChannels()` returns the bell only for a
    placeholder address, so every notification skips email. `AppServiceProvider` also cancels any direct mail whose
    recipients are all placeholders (password reset), logging it. The first-login pop-up reuses the same check.
  - Migration `2026_12_01_090000` adds `shifts.manual_reminded_at`. `Shift::canBeReminded()`, `remindableAgainAt()`
    and `remind($by)`: the cooldown is claimed with one conditional update, so two people pressing at once send one
    reminder. `ShiftReminder` takes an optional `$askedBy` and says who asked. The reminder is logged in the activity log.
  - `RemindShiftAction` (bell icon button with confirmation) on the Schedule list and the dashboard Today list;
    hidden for the member's own shift, a reported shift, a finished shift, or beyond tomorrow; disabled during the
    hour with the time it works again. The result message says when only the bell was used.
  - `EggRecipients` widget on the Eggs page: every duty-schedule family, total eggs, last received date, those with
    nothing yet first.
  - Docs: `scope.md`, `data-model.md`, the Indonesian guide, and a release note in `deploy.md`.
- **Decisions:**
  - Placeholder check at two levels: notification channels (so the bell still works and no queued mail job is made)
    and a mail-level safety net (for mail that is not a notification). The safety net runs before the developer CC,
    so a cancelled mail is not copied either.
  - The cooldown is per shift, not per person: \"once an hour\" by anyone, as asked.
  - Only today and tomorrow, because an older reminder is the automatic one's job and a later shift is not urgent.
  - Members could already see the Eggs page and every distribution; the new part is the per-family summary.
- **Verification:** `php artisan test` passed (121 tests; new ones for the bell-only rule, the cancelled mail, remind
  permissions, the hourly limit, the disabled button, and the recipients list). Mutation checks: removing the
  placeholder rule, the cancel, the cooldown or the atomic claim each fails a test. In a 390px browser as a member:
  Remind opened its confirmation, sent a reminder to a placeholder-address member (nothing reached MailHog, one bell
  notification), and the button then showed as disabled; the recipients list rendered. Trial data removed, December
  returned to draft.
- **Not verified:** the Remind button on the dashboard Today list in a browser (same action, covered only by the
  Schedule tests); delivery of a reminder to a real address (MailHog only).
- **Next:** commit and push; on the server run the release command (one migration).

## 2026-11-30 11:30 WIB — Local podman run, Gmail test, delivery summary

- **Request:** run `git pull`, start the app with podman, test email through Gmail, and write notes for the recent work.
- **What changed:** new `docs/local-podman.md` (the image, the two containers, everyday commands, and how to try real
  email without storing a password); `docs/scope.md` points to it. No application code changed in this entry.
- **What was done (no repo change):**
  - `git pull origin main` was up to date each time (the repo is only pushed from this machine).
  - Built `localhost/kbn-php83` (PHP 8.3 CLI plus `pdo_mysql`, `intl`, `zip`, `gd`, `bcmath`, `exif`, `pcntl`) and started
    `kbn-web` (port 8010) and `kbn-queue` with `--restart unless-stopped`. From inside the container: 11 users, 122 shifts,
    a test mail reached MailHog.
  - Sent one test email through Gmail SMTP (port 587) with the settings passed on the command line only. Gmail accepted it;
    delivery to the inbox was not seen from here.
- **Decisions:**
  - The Containerfile is described in the doc instead of added to the repo: it is a local-machine convenience, and the
    server uses the plain PHP stack from `docs/deploy.md`.
  - The Gmail app password was never written to `.env` or the repo. It was shared in chat, so it should be revoked.
- **Delivery state:** everything up to the member guide page is on `main` (`0f1be1f` mobile screens and QR, `7b3012d`
  compact lists, `a89fd09` CC and guide page). Server release: add `MAIL_CC_ADDRESS` to `.env`, then run `deploy/deploy.sh`.
- **Open items:** DNS and HTTPS for `kk.kebunkomunal.com` (the QR code and `/panduan` cannot be reached from a phone
  until then); December is still a draft (publishing emails every member); members should set up their account at first login.

## 2026-11-30 10:40 WIB — Member guide as a web page

- **Request:** make the user guide available as HTML, as an independent page or with a library.
- **What changed:** public route `/panduan` (`UserGuideController`, view `guide.blade.php`) renders
  `docs/user-guide-member.md` with Laravel's built-in CommonMark (`Str::markdown`, no new package); screenshots are
  served from `/panduan/gambar/{file}` (PNG file names only). Linked from the login page (render hook) and the user
  menu ("User guide"). Tests: `UserGuideTest` (4). `docs/scope.md` and the guide itself mention the address.
- **Decisions:**
  - Rendered from the Markdown at request time instead of a copied HTML file, so one source cannot drift.
  - Public (no login): the guide has no secrets, and a member who forgot the password still needs it.
  - Raw HTML in the Markdown is stripped; the heading ids are set so the contents links work.
- **Verification:** `php artisan test` passed; in a 390px browser the page shows the text and all 9 screenshots,
  with no sideways scroll. The login link and user-menu item are covered by a test / not opened in a browser.
- **Not verified:** the user-menu item in a browser.

## 2026-11-30 10:00 WIB — CC on every email, member user guide in Indonesian

- **Request:** CC all emails to the developer's address for checking and testing; write the member
  user guide in Bahasa Indonesia.
- **What changed:**
  - `MAIL_CC_ADDRESS` (`config/kebun.php` `mail_cc`): a `MessageSending` listener in `AppServiceProvider`
    adds it as CC on every outgoing email (notifications, password reset, tests), unless that address
    is already a recipient. `.env.example` has it empty; `docs/deploy.md` template and the local `.env`
    use `izulffikar@gmail.com`.
  - `docs/user-guide-member.md` (Bahasa Indonesia) with nine 390px screenshots in `docs/images/user-guide/`.
  - The Stock adjustments list now uses the same compact row as the other lists.
  - Tests: `MailCopyTest` (2).
- **Decisions:**
  - CC (visible), as asked, so members can see the developer address; BCC would hide it.
  - One listener instead of editing each notification, so password-reset and future mails are covered too.
  - The guide is Indonesian because the members read Indonesian; the repo rule (docs in English) was
    set aside for this file at the user's request. Screenshot labels stay English like the app.
- **Verification:** `php artisan test` passed (110 tests). Sent a real `EmailCheck` through the queue worker
  to MailHog: `To: awan@kebunkomunal.com`, `Cc: izulffikar@gmail.com`. Screenshots were taken as Awan with
  temporary demo data (December briefly published, a swap, egg records), all removed afterwards.
- **Not verified:** delivery of the CC to Gmail (only MailHog); the guide has not been read by a member.
- **Next:** commit and push; on the server add `MAIL_CC_ADDRESS` to `.env` and run the release command.

## 2026-11-30 09:10 WIB — Compact member lists

- **Request:** make the pages members use compact, with no blank space (starting with Schedule);
  preview first, then build. The preview was the artifact "Compact member screens".
- **What changed:**
  - `ShiftRow` (one compact line per shift) used by Schedule, Today, and My next shifts. Schedule has
    Mine / Everyone tabs (`ListShifts::getTabs()`), replacing the "My shifts only" filter, and opens on the
    month of the member's next shift (`ShiftsTable::defaultMonthId()`). Pagination and filter chips are
    gone from Schedule; admin row actions moved into a menu.
  - Eggs: three small stat tiles in one row, one line per distribution, adjustments list hidden while empty.
  - Swaps: no labels, large Accept / Decline / Cancel buttons, status badge only outside the Pending view.
  - `resources/views/filament/compact-rows.blade.php` (always loaded) puts row actions beside the row on
    phones and shrinks the empty-state and stat tiles.
- **Decisions:**
  - Used Filament's own `Split` / `Stack` layout plus a small CSS file, not custom Blade tables, so saving,
    filters, and permissions are unchanged.
  - Kept the month, session, and member filters behind the funnel (admins use them).
- **Verification:** `php artisan test` passed (108 tests, 1 new: Schedule opens on the next shift's month;
  it fails with the old default). Checked in a 390px browser as a member and an admin: Schedule, Dashboard,
  Eggs, Swaps. Test swaps and egg records were removed and December set back to draft.
- **Not verified:** the Everyone tab as a member, and "Mark as done" from the new row menu in a browser
  (covered by tests).
- **Next:** the member user guide (plan approved to follow).

## 2026-11-30 07:30 WIB — Server update note, commit and push

- **Question:** does the live server need a guide for the recent changes, or only a pull?
- **Finding:** more than a pull (two new migrations, optional new `.env` keys), but `deploy/deploy.sh` already
  does all of it. Added a short "Release of 2026-11-30" note to `docs/deploy.md` section 12 instead of a new guide.
- **Committed and pushed** the mobile member screens and the QR code change to `main`.

## 2026-11-30 07:10 WIB — QR code points at kk.kebunkomunal.com

- **Request:** make the QR code point to `kk.kebunkomunal.com` instead of the address of the page it is opened from.
- **What changed:** `QrCodeController::target()` now returns `config('kebun.qr_url')` (`QR_URL` in `.env`,
  default `https://kk.kebunkomunal.com`). Removed the "opened from localhost" warning on Admin → QR code
  (no longer relevant). `.env.example`, `docs/deploy.md` (template, step 4, troubleshooting) and `docs/scope.md` updated.
- **Decisions:** the code holds the bare domain; `/` redirects to `/admin`, so scanning still lands on login or the
  dashboard. `/kandang` still works for anything printed earlier. A fixed config value instead of the request host
  so the poster is identical whether printed locally or live.
- **Verification:** `php artisan test` passed (107 tests, 1 new). Rendered the SVG to PNG and decoded it with OpenCV: `https://kk.kebunkomunal.com`.
- **Not verified:** the domain itself (DNS and HTTPS on the server) is not set up yet, so a phone scan cannot reach it until the deploy is done.

## 2026-11-30 06:30 WIB — Mobile-first member screens

- **Request:** build the proposed mobile design, starting with Create Shift Report.
- **What changed:**
  - Shift report form rebuilt (`ShiftReportForm`, `CreateShiftReport`, views in
    `resources/views/filament/reports/`): shift banner, "Different shift?" collapsed, big task rows,
    egg stepper (typeable), note chips, "Someone else did this shift?" collapsed, fixed Submit bar above
    the bottom navigation. The default shift is the member's latest started shift without a report
    (`ShiftReportForm::defaultShiftId()`), or the `?shift=` link.
  - `RequestSwapAction` shared by the Swaps page and a new **Swap** button on each own row of Schedule.
  - Swaps table reads from the viewer's side and puts requests waiting for me first.
  - Schedule opens on "My shifts only" for members.
  - Dashboard order: Today, My next shifts, eggs; Welcome card removed. Egg stats show the family total first.
- **Decisions:**
  - Kept the Filament form and its validation instead of a custom page, so saving and rules are unchanged.
  - No task summary line in the submit bar (the draft had one); it needs custom JS for little value.
  - Home "Now" big button not built: the Today list already has Fill report.
- **Verification:** `php artisan test` passed (106 tests, 5 new: default shift, no default shift, schedule
  "mine" default, Swap row action, swap wording). In a 390px browser: report form (ticking, stepper, chip,
  submit saved shift/eggs/tasks/note correctly, test report deleted), Swaps inbox, Schedule with Swap
  button, dashboard order. A screenshot showed the recipient wording was wrong ("you take" for the
  recipient's own shift); fixed and covered by a test. Test swaps removed, December set back to draft.
- **Not verified:** the Swap modal was not clicked through in a browser (covered by tests); Eggs and
  Profile were reordered or left as they were, not redesigned.
- **Next steps:** user review on a phone; publish December when ready.

## 2026-11-30 05:45 WIB — Phone layout, first-login pop-up, email trial, Mark as done, Adjust stock

- **Request:** force the mobile view; propose a mobile design (Create Shift Report first); a
  first-login pop-up for everyone (real email, new password, email on/off); trial the email
  notifications; generate December; admin "Mark as done"; adjust the egg total.
- **What changed:**
  - Phone layout always on (`FORCE_MOBILE_VIEW`, default true → `config/kebun.php` `force_mobile`;
    `resources/views/filament/mobile-only.blade.php` through a `panels::head.end` hook).
  - Migrations `2026_11_30_090000` (`users.email_notifications`, `users.onboarded_at`) and
    `2026_11_30_090100` (`egg_adjustments`).
  - `OnboardingAction` (opened from `Dashboard::mount()`, once per login session; refuses
    placeholder-domain emails, duplicates, and an unchanged password; sends an `EmailCheck` mail).
    Custom `EditProfile` page adds the "Send me emails" switch.
  - All notifications use `RespectsEmailPreference` (`User::notificationChannels()`): emails off
    means bell only. New `EggsReceived` (to the family when an egg record is created) and `EmailCheck`.
  - `MarkShiftDoneAction` (admin; Schedule table and dashboard Today list).
  - `EggAdjustment`, `AdjustEggStockAction` ("Adjust stock", admin) and `EggAdjustmentsList` footer on
    the Eggs page; `EggDistribution::stock()` = collected + adjustments − distributed.
  - Docs: `scope.md`, `data-model.md`, `.env.example`, `deploy.md` env template.
  - December 2026 generated as a **draft** (62 shifts) with `php artisan shifts:generate 2026-12`.
- **Decisions:**
  - December stays a draft: publishing emails every member, so the admin does that deliberately.
  - Mark as done ticks every active task (admin can still add eggs and a note) rather than asking per task.
  - Adjustments are separate signed rows, not edits to reports, so the history of why stock changed is kept.
  - The mobile redesign is a draft only (artifact "Mobile member screens"); nothing is built until approved.
- **Verification:** `php artisan test` passed (101 tests); mutation checks failed the tests when the
  email-channel logic, stock adjustment, or same-password rule was broken. In a 390px browser:
  onboarding pop-up (placeholder email rejected; valid save showed the toast, kept the session, and
  delivered a MailHog mail), Adjust stock (stock 5, "Includes +5 from adjustments"), and the Mark as
  done modal opened (its saving is covered by tests, not clicked through). Email trial with real
  records and the queue worker: 6 mails in MailHog (check, eggs, reminder, swap declined, swap request,
  December schedule), 0 failed jobs, and an opted-out member got only the bell. Trial data removed.
- **Not verified:** a run on a real server; real mail delivery (only MailHog).
- **Next steps:** user picks a direction on the mobile draft, then build it; publish December when ready.

## 2026-11-27 WIB — Starting data for the live server

- **Question:** do migrations and a seeder exist to put the local data on live?
- **Finding:** migrations yes (15; `migrate --force` builds the whole schema). The old seeder was
  local only (known password, hard-coded names) and refuses to run in production, and
  `app:install` creates only one admin, so there was no safe way to load the 11 members and the
  first schedule on live.
- **What changed:**
  - `docs/data/members.csv` (name, email, role, on_schedule): the 11 local members.
  - `App\Services\InitialData`: reads and validates the members and schedule CSV files, creates
    only what is missing (members matched by email; existing members keep password, roles, and
    settings; a month that already exists is left alone). Used by both the seeder and the command.
  - `php artisan app:load-initial-data` (`--members=`, `--schedule=`, `--no-schedule`, `--draft`,
    `--admin-password=`): baseline, members, and the November 2026 schedule. Admins get the password
    typed in; other members a random one nobody knows. Sends no emails; warns about placeholder emails.
  - `DatabaseSeeder` now uses `InitialData` (same local result as before: 11 users, 60 shifts).
  - `docs/deploy.md` step 9, `docs/scope.md`, `docs/data-model.md` updated.
  - Tests: `LoadInitialDataTest` (7).
- **Decisions:**
  - A command instead of making the seeder production-safe, so the demo seeder can keep refusing
    production and a mistake cannot create members with a known password on live.
  - Non-admin members get random passwords. They use "Forgot password" (needs working email), or an admin sets one.
  - Real emails go in a CSV kept outside the repo; tracked files are never edited on the server.
  - Schedule is published by default; `--draft` / `--no-schedule` exist because past days of the month show as Missed.
- **Verification:** `php artisan test` passed 86 tests; making the loader overwrite roles on a re-run
  failed a test. On a scratch MariaDB database in production mode: `migrate`, `app:load-initial-data`
  (11 members, 60 shifts, 0 differences from the CSV, Zul's password works, Awan's is not `password`),
  a second run changed nothing, and `app:install` afterwards reported the existing admin. The scratch
  database was dropped.
- **Not verified:** a run on a real server.

## 2026-11-22 WIB — Admin Muflih and the "on the duty schedule" setting

- **What changed:**
  - New `users.on_schedule` (default true; migration `2026_11_22_200000`), `User::onSchedule()` scope
    (active and on schedule), an **On the duty schedule** switch in the Member form and a column in
    the Members list, and it is recorded in the activity log.
  - `ScheduleGenerator` uses the scope, so members with it off get no generated shifts. Swap requests
    can no longer be sent to them (dropdown and `SwapRequest::ask()`).
  - Seeder adds **Muflih** (`muflih@kebunkomunal.com`, password `password` locally): admin, `on_schedule` off.
    The original November schedule still comes only from the CSV (still 60 shifts, 10 members).
  - Tests: member form switch, generator excludes Muflih (0 of 62 December shifts, 10 other members
    all present), swap to Muflih refused; two existing tests updated for 11 users.
- **Why:** user asked to add an admin who has no daily schedule.
- **Decisions:**
  - A per-member switch instead of a hard-coded name list, so it can be changed in the app for
    anyone and survives into production.
  - Muflih stays active, so he can still be chosen as the family for an egg distribution and is
    included in "Family" dropdowns; admins can still reassign a shift to him by hand.
- **Production:** `app:install` is unchanged. Add Muflih (or anyone) under Members with the switch off.
- **Verification:** `php artisan test` passed 79 tests; making the generator ignore the switch failed 4.
  In Chrome at 390 px: Muflih logs in, sees Members, and gets no duty pop-up.

## 2026-11-22 WIB — Seeder check and reset to the original November schedule

- **Question:** do migrations and a seeder exist for a fresh start, and is the schedule the original one?
- **Finding:** yes. 14 migrations build the schema (Laravel, Filament, permissions, activity log, then the
  phase 1 tables, `reminded_at`, and the one-family egg change). `DatabaseSeeder` (local demo only) loads
  10 members (Zul admin, password `password`), roles, tasks, settings, and November 2026 from
  `docs/data/schedule-2026-11.csv`. Production uses `app:install` instead (no demo data).
- **Problem:** the local database had drifted from the CSV in 3 shifts (23 Nov morning, 27 Nov morning,
  28 Nov evening) from my swap simulations, plus 3 swap requests, 2 test reports, and a published December draft.
- **What changed:** took a database backup, proved `migrate:fresh --seed` on a scratch database gives
  60 shifts with 0 differences from the CSV, dropped it, then ran `migrate:fresh --seed` on the local database.
  New test: the seeded November schedule equals the CSV row by row.
- **Effect:** local data is back to the clean start: no reports, swaps, egg records, or December schedule.
- **Next:** generate and publish December from Monthly schedules when needed.

## 2026-11-22 WIB — Fix: activity log error after the egg change

- **Problem:** `/admin/activity-logs` failed with "Failed to open stream ... EggDistributionItem.php". Old log
  entries still pointed at the removed `EggDistributionItem` class, and the page eager-loaded every entry's record.
- **Fix:** the page no longer loads the record (it only shows the type name and id, which are stored in the entry);
  one regression test covers an entry whose class no longer exists.
- **Verification:** 76 tests pass; putting the eager load back makes the new test fail. The page opens in Chrome.
- **Lesson:** removing a model that was logged leaves entries in the log; the log must not depend on the class.

## 2026-11-22 WIB — One-family egg distributions and "Pak" title

- **What changed:**
  - **Egg distribution** is now one record per family: date, family, total eggs, notes. The
    equal split, "Split equally" button, repeater and `egg_distribution_items` table are gone.
    New migration `2026_11_22_190000_simplify_egg_distributions` adds `user_id` and `quantity`
    to `egg_distributions`, turns each old family line into its own record (nothing is lost),
    and drops the items table. `EggDistributionItem` and `equalSplit()` removed.
  - Eggs list shows date, family, total, notes, with filters (family, "My family only", date);
    the detail page, Excel export (one row per distribution), dashboard card and
    "Your family received" were adapted. The stock card no longer mentions an equal split.
  - **Title before names:** `User::display_name` (for example "Pak Zul"), configured by
    `config/kebun.php` (`MEMBER_TITLE`, default `Pak`, in `.env` and the server template).
    Stored names are unchanged; no database change. Used in dropdowns, tables, filters,
    emails and notifications, exports, and Filament's own welcome card and user menu
    (`HasName`). A name that already starts with the title is not doubled; empty turns it off.
  - Tests: `EggDistributionTest` rewritten (6), egg export test rewritten, `MemberTitleTest` (4).
- **Why:** user asked for the egg form with only date, family, total eggs, notes and no equal
  split, and for "Pak" before member names, switched on through `.env` or config only.
- **Decisions:**
  - Changed the data model rather than hiding a one-line list in the old form: a one-item
    "round" would only add confusion.
  - Family dropdown lists active members, plus the record's own family when editing.
  - The stored name stays "Zul"; the title is only added when shown, so it can be turned off or
    changed (for example "Bu") without touching data. Login and Members form still use the plain name.
  - The avatar shows initials of the display name ("PZ").
- **Verification:** `php artisan test` passed 75 tests; removing the stock check failed 2 tests
  and removing the title from `display_name` failed 7. In Chrome at 390 px as Zul: the form
  shows exactly four fields with "In stock: 5 eggs"; the dropdown lists "Pak Achan" … "Pak Zul";
  a record for Pak Awan (3 eggs) saved and appeared in the list, stock fell from 5 to 2. That
  test record was then deleted. Not re-checked in the browser: the export file, the swap and
  report screens with the title (covered by tests).
- **Next:** commit; hosting questions still open.

## 2026-11-22 WIB — Deploy guide rewritten as an agent runbook

- **What changed:**
  - `docs/deploy.md` is now a runbook for an AI agent working on the VPS: YAML frontmatter
    (audience, target, status, what to ask the human first, and hard rules), then numbered
    steps with a **Verify** block each, a smoke-test list, release and rollback, and a
    troubleshooting table.
  - The Caddyfile, systemd queue unit, cron line, and `.env` template moved from `deploy/`
    into the document; those four files were deleted. `deploy/deploy.sh` stays in the repo
    because it changes with every release and is the tested part.
  - `deploy.sh`'s missing-`.env` message now points to the document.
- **Why:** user wants only a Markdown document with frontmatter: an agent on the server will
  follow it, so no separate setup artifacts are needed.
- **Decisions:**
  - Kept `deploy.sh` rather than inlining it: it is pulled with every release, so the server
    never has a stale copy, and it was exercised end to end.
  - The agent never chooses the admin password: the human runs `app:install` themselves, so
    the password does not pass through the chat. The generated backup password is handed
    over once, because backups cannot be opened without it.
  - SSH hardening is only recommended, never done by the agent, since a mistake locks everyone out.
- **Bugs found while checking the document:**
  - The `.env` verify step used `grep '=$'`, which flags `APP_KEY` as empty because base64 keys
    end in `=`; replaced by a per-key check.
  - The `.env` helper broke on passwords containing `"`, `\` or `${...}`; it now escapes them.
  - Caddy runs as user `caddy`, which cannot reach PHP-FPM's `www-data` socket; the runbook adds
    `caddy` to group `www-data` (a classic 502 otherwise).
- **Verification:** the frontmatter parses as YAML; all 17 shell blocks pass `bash -n`; the
  Caddyfile, service, and cron blocks are byte-identical to the files tested earlier; the `.env`
  template, filled in with the helper, parses with the app's own dotenv parser and four
  awkward passwords round-trip exactly; the verify loop reports an empty template and passes a
  filled one.
- **Not verified:** none of the system steps (apt packages, Caddy install and config, systemd,
  cron, permissions, Gmail) has run on a real server, and `caddy validate` was not available
  here.
- **Next:** the hosting decisions (domain, provider, Gmail, real member emails), then let the
  agent follow the runbook on a real server and correct whatever differs.

## 2026-11-22 WIB — app:install and deploy script

- **What changed:**
  - Committed the QR code, duty pop-up, and hosting plan (`a0f2020`, local only).
  - `app:install` (`InstallApp`): sets up a fresh installation: roles, member permissions,
    permission rows for every screen, tasks, default settings, and the first admin (prompted,
    or `--name/--email/--password`; password at least 12 characters). Idempotent: never
    touches existing members, roles, tasks, or settings; creates no second admin. In
    production it warns about a localhost `APP_URL` and an empty `BACKUP_ARCHIVE_PASSWORD`.
  - `BaselineData` service shared by `app:install` and the demo `DatabaseSeeder`, which is
    now local-only and **throws in production**.
  - `deploy/deploy.sh` (backup, maintenance mode, update code, `composer install --no-dev`,
    Filament assets, migrate, caches, `queue:restart`, `/up` check; rollback with
    `deploy.sh <commit>`), `deploy/Caddyfile`, `deploy/mgmt-kbn-queue.service`,
    `deploy/mgmt-kbn.cron`, `deploy/env.production.example`, and `docs/deploy.md`.
  - `/` now redirects to `/admin` instead of the Laravel welcome page.
  - `tests/Feature/InstallAppTest.php` (6 tests).
- **Why:** blockers 1 and 4 in `docs/hosting-plan.md`; user asked to build them.
- **Decisions:**
  - On failure the site stays in maintenance mode and the script prints how to go back,
    rather than serving a half-updated app. A migration that already ran is not undone.
  - The script refuses a dirty tree, non-production `.env`, or `APP_DEBUG=true`.
  - First deploy (no `vendor/`) skips backup and maintenance mode, since nothing exists yet.
  - No unattended server-setup script: root-level commands I cannot test here are written as
    a guide (`docs/deploy.md`) instead of a script that might half-run.
- **Bugs found by testing:**
  - First deploy failed before dependencies existed (`artisan down` needs `vendor/`); fixed.
  - My new install tests passed alone but failed in the full suite: the test database is
    seeded once per run, so they now empty it inside their own transaction.
  - `db:seed` itself refuses in production, so the seeder-guard test calls the seeder directly.
- **Verification:** `php artisan test` passed 69 tests; disabling the admin-exists check, the
  password rule, or the seeder guard each made a test fail. `app:install` was run on a new
  empty MariaDB database (weak password refused; admin created; second run a no-op; login
  works; 115 permission rows; no demo data). `deploy.sh` was run from a bare origin into a
  fresh clone against MariaDB: refusal outside production, first deploy, deploy with backup,
  a release with a migration and route, a broken migration (site 503, rollback hint printed),
  rollback, and a dirty tree (refused, site untouched). A web server (`artisan serve`) served
  `/up` for the health check.
- **Not verified:** Caddy, PHP-FPM, systemd, and cron files (no Caddy or systemd service here);
  file permissions between `deploy` and `www-data`; Gmail SMTP; a real server at all.
- **Next:** user answers the hosting questions (domain, provider, email service, real member
  emails, offsite backup target); then a dry run on a real server.

## 2026-11-22 WIB — QR code for the coop and duty pop-up

- **What changed:**
  - `/kandang` redirects to `/admin` (login page, or the dashboard when signed
    in). The QR code encodes that address.
  - **Admin → QR code** page (`QrCode`), printable A5 poster
    (`/qr/poster`) and SVG download (`/qr/download`), admin only;
    `QrCodeController` renders the SVG with `bacon/bacon-qr-code`.
  - Custom `Login` page with **Remember me ticked by default**;
    `SESSION_LIFETIME` raised from 120 to 10080 minutes.
  - Custom `Dashboard` page: a pop-up "You are on duty today" for members
    with an unreported shift today, with a Fill report button (hidden when
    the shift has not started), once per shift per session.
  - `tests/Feature/QrAndDutyPopupTest.php` (10 tests).
- **Why:** user plans to print a QR code for the coop so members scan it,
  get logged in automatically, and see a pop-up when they have duty.
- **Decisions:**
  - **The QR code does not log anyone in.** A printed code is identical for
    everyone, so a login token in it would let anyone who scans it into the
    account. Instead it holds only the address; the phone stays signed in via
    "Remember me" and a long session, so after the first login scanning is
    effectively automatic.
  - Pop-up once per shift and session, so it does not nag on every page load.
  - The QR page warns when opened from localhost, because phones cannot reach
    it and a printed code would be useless.
- **Verification:** `php artisan test` passed 63 tests; removing the
  "no report yet" or "published months only" conditions made tests fail. The
  generated SVG was rendered in headless Chrome and decoded with OpenCV: it
  returns the exact address. In Chrome at 390 px: `/kandang` landed on the
  login page with Remember me ticked; logging in as Truong showed the pop-up
  with Fill report; the admin QR page and poster rendered (the QR was first
  oversized on phones; fixed).
- **Not verified:** scanning with a real phone camera and a second device
  (the dev server only listens on this machine's localhost), and how long
  a given phone browser keeps the cookie (iOS Safari can clear site data
  after prolonged inactivity).
- **A test caught as risky:** one test had no real assertion and its name
  promised a draft-month case it did not cover; split into two tests.
- **Next:** try it on a real phone over the local network, then production
  hosting (`APP_URL`, print the poster from the live site).

## 2026-11-22 WIB — Production hosting plan

- **What changed:**
  - Committed password reset and profile (`92b5fe8`, local only).
  - Added `docs/hosting-plan.md`: requirements, three hosting options,
    recommended layout, production `.env`, setup and deploy steps, decisions
    needed from the user, and blockers in the app. No code changed.
- **Why:** user asked to plan production hosting.
- **Decisions:**
  - Recommended one small VPS with direct installs (Caddy, PHP-FPM, MariaDB,
    systemd queue worker, cron) over podman containers or shared hosting. The
    queue worker and the cron are hard requirements, and shared hosting often
    cannot keep a worker running.
  - Did not compare provider prices.
- **Finding:** `DatabaseSeeder` is unsafe for production: default password
  `password`, placeholder emails, the November CSV, and `syncRoles` resets
  roles on every run. Plan is a one-time `app:install` command (roles, tasks,
  settings, first admin) and keeping the seeder for local use only.
- **Verification:** checked the facts the plan relies on in the repo (`/up`
  health route, scheduler and queue usage, seeder behavior, nothing secret or
  generated tracked by git). Not verified: provider specifics.
- **Next:** user answers section 6 of the plan; then build `app:install`, the
  deploy script, and server config files.

## 2026-11-22 WIB — Password reset and profile page

- **What changed:**
  - Committed the backups page (`88db2d6`, local only).
  - Enabled Filament's built-in password reset (`->passwordReset()`) and
    profile page (`->profile(isSimple: false)`, inside the normal layout so
    the bottom nav stays) in `AdminPanelProvider`. No custom code.
  - `tests/Feature/PasswordAndProfileTest.php` (5 tests).
- **Why:** user asked for password reset and a profile page.
- **Decisions:**
  - Used Filament's built-ins instead of building our own: they already
    handle tokens, throttling, and not revealing whether an email exists.
  - Kept Filament's rule that changing the email or password needs the
    current password, so a stolen session cannot redirect reset emails.
  - Email changes take effect at once; no verification email, because
    placeholder addresses (`@kebunkomunal.com`) are replaced with real ones.
    Admins can still change any member's email under Members.
- **Verification:** `php artisan test` passed 53 tests (a first test version
  expected email changes without the current password; fixed to match
  Filament). End to end in Chrome with the queue worker: requested a reset for
  Awan, read the email in MailHog (link on the right host), set a new
  password, logged in with it, then changed it back to `password` on the
  profile page.
- **Notes:** reset emails are queued, so they need the worker. Links use the
  request's host, so production needs `APP_URL` set correctly for any link made
  outside a request (reminders, schedule emails).
- **Next:** copy backups off the machine, production hosting, member
  invitation email, UI polish.

## 2026-11-22 WIB — Backups page

- **What changed:**
  - Committed member management (`82033fc`, local only).
  - **Backups** page (`Backups`, admin only): latest backup with an age
    warning, list of all zips (newest first, size, time), Download, and
    "Back up now" (queued `backup:run`). Refreshes every 10 seconds.
  - `config/backup.php`: excluded `.git`, logs, temp, and Excel exports;
    only failures are emailed (to `BACKUP_NOTIFY_EMAIL`).
  - Local `mysqldump` workaround: `scripts/podman-dump/` runs `mariadb-dump`
    inside `mcci-db`; wired through `DB_DUMP_BINARY_PATH` in
    `config/database.php` (`dump` option).
  - `docs/backup.md` with settings, restore steps, and limits.
  - `tests/Feature/BackupsPageTest.php` (4 tests).
- **Why:** user asked for the backup page; this also closed the known gap
  that `backup:run` failed locally.
- **Decisions:**
  - No restore button: overwriting the live database stays a deliberate
    server step (documented).
  - Download only serves files that the page lists, so a path cannot be
    chosen freely.
  - The zip includes `.env`; `BACKUP_ARCHIVE_PASSWORD` should be set in
    production.
  - Times are shown in the app time zone (first version showed UTC).
- **Bugs found:** timestamps were UTC (7 hours behind); fixed and covered by
  a test. The queue worker I started earlier had died, so "Back up now"
  waited in the queue until I restarted it.
- **Verification:** `php artisan test` passed 48 tests; removing the
  download check failed 1, and dropping the time-zone fix failed 1. A real
  `backup:run` produced a zip with the SQL dump (the `shifts` table present)
  and 300 app files, and "Back up now" from Chrome ran through the queue
  worker. Page checked at 390 px.
- **Next:** copy backups off the machine (second disk), password reset and
  profile page, production hosting.

## 2026-11-22 WIB — Member management

- **What changed:**
  - Committed settings, tasks, and dashboard cards (`a07bcfd`, local only).
  - **Members** resource (`UserResource`, `/admin/users`, admin only via a
    Shield policy): list (active by default, search, role badge), create, and
    edit with name, email, password (optional on edit), Admin toggle, and
    Active toggle.
  - `User::setAdmin()` keeps the `member` role and adds or removes `admin`.
  - `tests/Feature/MemberManagementTest.php` (6 tests).
- **Why:** user asked for member management (add members, set admins).
- **Decisions:**
  - No delete: shifts, reports, and egg rounds refer to members.
  - An admin cannot remove their own admin access or deactivate themselves.
    No separate last-admin check: only an active admin can edit members, so
    at least one always remains. (A first version of that check was redundant
    and its test could not fail; removed.)
  - New members are not added to an already generated schedule automatically.
    They appear in the next generated month and the next egg split.
  - The new password is set by the admin; there is no invite email yet.
- **Verification:** `php artisan test` passed 44 tests; removing the
  self-protection rule failed 1. Checked the Members list and edit form in
  Chrome at 390 px as Zul.
- **Next:** backup page and a real backup run (needs `mysqldump`), a password
  reset / invite flow, profile page so members can change their own password.

## 2026-11-22 WIB — Settings screen, tasks, dashboard cards

- **What changed:**
  - Committed exports and activity log (`ea2e526`, local only).
  - **Settings** page (`ManageSettings`, admin only): shift start/end and
    reminder time per session, and the schedule generation day, stored in the
    `settings` table that the generator and reminders already read.
  - **Tasks** resource (admin, Shield policy): add, rename, reorder, and
    deactivate; no delete, because reports reference tasks.
  - Dashboard: `TodayShifts` and `MyNextShifts` widgets next to the egg stock
    cards. `ShiftsTable::reportUrl()` is now public so widgets share it.
  - `tests/Feature/SettingsAndDashboardTest.php` (5 tests).
- **Why:** user asked for the settings screen and dashboard cards.
- **Decisions:**
  - Changing times does not rewrite existing shifts (each shift stores its
    own times), matching the scope.
  - Generation day limited to 1-28 so every month has it.
  - "My next shifts" lists shifts without a report, so a shift in progress
    or just ended stays until its report is filled.
- **Verification:** `php artisan test` passed 38 tests; ignoring the saved
  reminder time failed 1. In Chrome at 390 px as Zul: dashboard and settings
  pages checked; the Today table first cut off its action link on phones, fixed
  by stacking it.
- **Next:** backup page and a real backup run (needs `mysqldump`), Shield role
  editing check, member management (add/edit members, set admins).

## 2026-11-22 WIB — Excel export and activity log

- **What changed:**
  - Committed reminders and swaps (`7958859`, local only).
  - Excel exports (admin only, queued, `.xlsx`): Reports
    (`ShiftReportExporter`), Schedule attendance (`ShiftExporter`), and Eggs
    (`EggDistributionExporter`, one row per round, a column per member). Each
    follows its table's filters. The Eggs table got a date-range filter.
  - Activity log (`ActivityLogResource`, `/admin/activity-logs`): read-only,
    admin-only, with filters by record type, person, and event, and a
    one-line summary such as "status: pending → accepted".
  - `tests/Feature/ExportAndActivityLogTest.php` (5 tests).
- **Why:** user asked for Excel export for reporting and an activity log page.
- **Decisions:**
  - Filament's built-in exporter, as planned in the scope; no extra package.
  - Export buttons are admin only. Members can still see the data on screen.
  - A first egg exporter with one row per family failed: a list page exports
    its own table's query. Switched to one row per round.
  - The activity log is not under Shield permissions; it checks `isAdmin()`.
- **Known limits:** the activity log shows user ids (for example
  `assigned_user_id: 1 → 7`), not names. Exports need the queue worker.
- **Verification:** `php artisan test` passed 33 tests; breaking the covered
  rule failed 1. In Chrome as Zul: exported reports from the UI with a queue
  worker and read the generated `.xlsx` (correct columns and values). The
  activity log page showed the swap and reassignment history.
- **Local test state:** the 22 Nov evening report (Gomet, 3 eggs) was entered
  by the user while testing; left untouched. A fresh queue worker is running.
- **Next:** backup page, settings screen (shift and reminder times, task
  list), dashboard widgets (today's shifts, my next shifts).

## 2026-11-22 WIB — Email reminders and schedule swaps

- **What changed:**
  - Committed the generator (`8fb8ccf`, local only).
  - Notifications (mail + in-app, queued): `SchedulePublished` (each member's
    shifts), `ShiftReminder`, `SwapRequested`, `SwapRequestUpdated`.
  - `ScheduleMonth::publish()` publishes and emails each member; the Publish
    action uses it.
  - `shifts:remind` (every 15 minutes) sends each reminder once, tracked by
    new `shifts.reminded_at`; reassigning a shift clears it. Reminder times
    are settings `reminder.morning` (19:00 the day before) and
    `reminder.evening` (09:00 the same day).
  - Swaps (`SwapRequestResource`, `/admin/swap-requests`): "Request a swap"
    (my shift, who to ask, optional shift in return, message); Accept /
    Decline for the recipient, Cancel for the requester; badge in the nav
    shows requests waiting for you. Members see only their own requests,
    admins see all. Logic lives in `SwapRequest::ask/accept/decline/cancel`.
  - Pending requests expire when either shift starts (`SwapRequest::expireStale()`,
    scheduled every 15 minutes).
  - `tests/Feature/SwapAndReminderTest.php` (11 tests).
- **Why:** user asked for email reminders and schedule swaps.
- **Decisions:**
  - Accept only works while both shifts still belong to the original owners;
    otherwise the request is cancelled and the schedule stays as is.
  - One open request per shift; only shifts that have not started in
    published months can be offered.
  - No admin approval, as agreed.
- **Bug found by tests:** a stale request was marked cancelled inside the
  transaction and then threw, so the rollback undid the status. The check now
  reports after commit.
- **Verification:** `php artisan test` passed 28 tests. With a queue worker,
  publishing December sent 10 emails and a swap request sent 1, all visible in
  MailHog. The Swaps page was checked in Chrome at 390 px as Ferandy.
- **Local test state:** December 2026 is published, and one pending swap
  (Hernu asks Ferandy to take 24 Nov morning) exists. A queue worker is
  running (`php artisan queue:work`); emails are queued and need one.
- **Next:** Excel export, activity log viewer, backup page, and a reminder
  settings screen.

## 2026-11-22 WIB — Monthly schedule generator

- **What changed:**
  - Committed egg stock and distribution (`1e71550`, local only).
  - `App\Services\ScheduleGenerator`: depth-first search over the month's
    slots (day 1 Morning, day 1 Evening, …), most constrained member first,
    random among equals, with a pruning check that every member can still
    fit their remaining shifts. Restarts up to 50 times.
  - `php artisan shifts:generate {YYYY-MM?} {--force}`; scheduled daily at
    06:00 and runs only on `schedule.generate_day` (default 25).
  - Monthly schedules: "Generate schedule" (current month + 3 ahead,
    excluding months that exist), and Regenerate / Delete on drafts.
  - Shift times come from the `shift.morning` / `shift.evening` settings.
  - `tests/Feature/ScheduleGeneratorTest.php` (6 tests).
- **Why:** user asked for the monthly schedule generator.
- **Decisions:**
  - Rules (from the November schedule): Morning and Evening each differ by
    at most 1 between members; at least 2 rest days between a member's
    shifts, including across the month boundary; unique Morning + Evening
    pair per day.
  - Uneven months: members are ordered by last month's shift count (fewest
    first); extra Morning shifts go to the first members, extra Evening
    shifts to the next ones, so nobody gets two extras before everyone has
    one. 31 days → two members get 7; 28 days → six get 6, four get 5.
  - Published months are never regenerated; unpublish first.
  - Command name `shifts:generate` avoids Laravel's own `schedule:*`.
- **Bug found by tests:** querying previous-month shifts with
  `whereBetween` on plain dates missed the last day in SQLite (dates stored
  with a time), so boundary spacing broke. Switched to `whereDate`.
- **Verification:** `php artisan test` passed 17 tests; the generator tests
  passed 3 more runs (search is random). Disabling the pair rule failed 2
  tests; removing the carry-over ordering failed 1. Generated December 2026
  in Chrome as Zul: draft with 62 shifts. In MariaDB: minimum gap 3 days
  including November, 31/31 unique pairs, Ferandy and Rizal have 7.
  The December draft is left in the local database for review.
- **Next:** email reminders (on publish and before each shift) and swaps.

## 2026-11-22 WIB — Egg stock and equal-split distribution

- **What changed:**
  - Committed the schedule and report screens (`706fd1e`, local only).
  - **Eggs** (`EggDistributionResource`, `/admin/egg-distributions`): list
    of distribution rounds with "Your family", total, and families; detail
    page with eggs per family.
  - **Distribute eggs** form (admin): date, notes, and one row per family,
    pre-filled with an equal split of the current stock (remainder stays in
    stock). "Split equally" recalculates; quantities can be adjusted. Live
    "Total · Left in stock" summary. Validation rejects totals above the
    available stock; when editing, the round's own eggs count as available.
  - `EggStockOverview` widget (dashboard and Eggs page): eggs in stock with
    the per-family share, collected today / this month, and your family's
    total. Removed the Filament info widget from the dashboard.
  - `EggDistribution::available()` and `equalSplit()`.
  - Members get view permissions on distributions; Shield policy generated.
  - `tests/Feature/EggDistributionTest.php` (4 tests).
- **Why:** user asked for egg stock and the equal-split distribution.
- **Decisions:**
  - Split among active members (one per family), ordered by name; zero
    shares are left out of the form.
  - Repeater shown as a 2-column card grid on phones; the table layout
    stacked into one long column.
  - Stock widget says "Not enough for 10 families yet" when stock < 10.
- **Verification:** `php artisan test` passed 11 tests. Removing the stock
  check failed 2 tests; dropping the "own eggs" rule failed 1. In Chrome at
  390 px: Zul distributed 25 eggs as 2 each (stock left 5); Awan saw the
  round with "Your family 2 eggs" and only a View action. Test data was
  deleted afterwards (stock 0).
- **Next:** schedule generator, reminders, and swaps.

## 2026-11-22 WIB — Schedule and shift report screens

- **What changed:**
  - Committed the scaffold (local `main`, not pushed).
  - **Schedule** (`ShiftResource`, `/admin/schedule`): shifts grouped by
    day, Morning before Evening. Each shows its status (Upcoming, In
    progress, Done, Covered, Missed) and "Covered by <name>". Filters:
    month (defaults to the current one), member, session, "My shifts only",
    and "Hide past days" (on by default). Tapping a row opens its report, or
    the form once the shift has started. Admins can reassign a shift or
    change its times.
  - **Shift reports** (`ShiftReportResource`, `/admin/shift-reports`): form
    with shift, "Done by" (defaults to the current user), task checklist
    with "Select all", eggs collected, and notes. `reported_by_id` is set
    automatically. List shows "Covering <name>", tasks done, eggs, and
    notes, and can be filtered by date range, member, and notes.
  - **Monthly schedules** (`ScheduleMonthResource`, admin only): list with
    Open, Publish, and Unpublish.
  - `ShiftStatus` enum; `Shift::status()`, `chronological()`, `label()`;
    `User::isAdmin()`.
  - Shield policies generated; `member` role gets view on shifts and
    view/create/update on shift reports. Bottom nav shows 4 slots
    (Dashboard, Schedule, Reports, More). All tables stack on mobile.
  - `tests/Feature/ShiftScheduleTest.php`.
- **Why:** user asked for the shift report and schedule screens.
- **Decisions:**
  - Turned on Shield's `super_admin.define_via_gate`; without it the admin
    role had no permissions.
  - Members can see published months only. Admins also see drafts.
  - Any member can edit any report (they cover for each other); only admins
    can delete one. The activity log records who changed what.
  - A shift's report can be filled from the shift's start time onwards.
- **Verification:** `php artisan test` passed 7 tests. To confirm the tests
  can fail, I temporarily broke the draft-month rule and the test caught it.
  In Chrome at 390 px wide: Awan filled the 22 Nov evening report for
  Gomet, and the schedule showed "Covered by Awan". The database had both
  tasks, 14 eggs, and the activity log entry. As Awan, the Monthly
  schedules, Reassign, and Roles pages were all Forbidden. As Zul: Publish,
  Unpublish, and Reassign were visible.
- **Next:** egg stock and distribution, then the schedule generator,
  reminders, and swaps.

## 2026-11-22 WIB — App scaffold, data model, seed data

- **What changed:**
  - Laravel 13.17 skeleton and Filament 5.12 panel at `/admin`, with
    database notifications, Filament Shield, and the mobile bottom nav.
  - Installed spatie/laravel-activitylog, spatie/laravel-backup, and
    spatie/laravel-permission (via Shield).
  - Phase 1 migration, models, and enums (`docs/data-model.md`).
  - `DatabaseSeeder`: 10 members, roles, 2 tasks, default settings, and the
    November 2026 schedule from the CSV.
  - Daily backup schedule in `routes/console.php`.
  - `.env`: timezone Asia/Jakarta, MariaDB `mgmt_kbn` on `mcci-db`, MailHog
    SMTP 1025.
- **Why:** user confirmed both tasks are done in every Morning and Evening
  shift, which closed the last scope question.
- **Decisions:**
  - Laravel 13 instead of 12 (current stable from composer).
  - Created a dedicated MariaDB user `mgmt_kbn` (password only in `.env`)
    instead of reusing the HRIS credentials in `mcci-db`.
  - Shield role names: super-admin role is `admin`, panel user role is
    `member`. Zul has both.
  - Report stores `performed_by_id` and `reported_by_id` separately so
    covering without notice is visible.
  - Seeded password is `password` (override with `SEED_PASSWORD`); local only.
- **Verification:** `migrate:fresh --seed` passed; tinker showed 10 users,
  Zul as admin, 60 shifts with 3 + 3 per member, and 22 Nov = Truong / Gomet,
  matching the image. Logged in as Zul in Chrome at 390 px wide: the
  dashboard loaded, and the bottom nav showed Dashboard, Roles, More.
- **Known gap:** no `mysqldump`/`mariadb-dump` on this machine, so
  `backup:run` will fail locally until one is installed.
- **Next:** Filament resources and the shift report form, then eggs,
  generator, reminders, swaps.

## 2026-11-22 WIB — Scope answers from the user

- **What changed:** `docs/scope.md` rewritten with the user's answers;
  `AGENTS.md` now says the UI is in English.
- **Why:** user answered the open scope questions.
- **Decisions:**
  - Any member can fill in any shift report; the report records who actually
    did the shift ("covered by"), since members cover without notice.
  - Eggs are split equally among all 10 families whenever the admin decides
    there are enough; the remainder stays in stock.
  - Swaps need only the invited member's acceptance, no admin approval.
  - Zul is the initial admin; admins also have shifts.
  - UI language: English.
  - Local environment: MariaDB in podman `mcci-db` (new DB `mgmt_kbn`),
    MailHog in podman `mailhog`. Production hosting deferred.
  - Next month's draft is generated on the 25th. November 2026 is seeded from
    the CSV. Members get placeholder emails `<name>@kebunkomunal.com`.
- **Verification:** checked podman: `mcci-db` (MariaDB 10.11, port 3306) is
  running; `mailhog` (1025/8025) exists but is stopped.
- **Next:** user answers whether both tasks apply to both shifts; then data
  model and scaffolding.

## 2026-11-22 WIB — Phase 1 focus, members, November schedule

- **What changed:** `docs/scope.md` restructured into phases; added
  `docs/data/schedule-2026-11.csv` (November 2026 schedule from the user's
  image, 10 members).
- **Why:** user narrowed the first step to daily tasks, scheduling, and egg
  distribution, and shared the member list and current schedule.
- **Decisions:**
  - Pending for a later phase: chicken population ledger and structured
    issues. Phase 1 uses one free-text notes field on the shift report.
  - One member per shift.
  - Generator fairness rules taken from the November schedule: equal Pagi and
    Sore per member, at least 2 rest days between a member's shifts, unique
    Pagi + Sore pair per day.
- **Verification:** a script over the CSV confirmed the November schedule
  meets all three rules (3 + 3 per member, minimum 3-day spacing, 30 unique
  pairs).
- **Next:** user answers the open questions in `docs/scope.md`.

## 2026-11-22 WIB — Scope discussion and project rules

- **What changed:** added `AGENTS.md` (English chat by default, required dev
  log, conventions), `docs/scope.md` (v1 scope draft), and this log.
- **Why:** first step of the project is agreeing on the application scope.
- **Decisions:**
  - Stack: Laravel + Filament 5, Filament Shield for roles, Spatie activity
    log, Spatie backup, Filament's built-in Excel export,
    `hammadzafar05/mobile-bottom-nav` (supports Filament 4 and 5).
  - Proposed tracking chickens and eggs as ledgers (entries that sum to a
    total) rather than single editable numbers, to keep history.
  - Proposed turning free-text notes into issues with category and status.
  - Monthly schedule is generated as a draft for admin review before publish.
- **Verification:** none, no code yet.
- **Next:** resolve the open questions in `docs/scope.md`, then design the
  data model and scaffold the Laravel app.
