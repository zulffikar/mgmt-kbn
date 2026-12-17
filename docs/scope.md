# Scope — mgmt-kbn (v1)

Status: **phase 1 agreed**. Data model in `docs/data-model.md`.

## Goal

Manage the daily care of the community garden and the laying-hen coop:
who is on duty, what was done, how many eggs were collected, and how eggs are
shared among member families.

## Stack

| Need | Choice | Notes |
|---|---|---|
| Framework | Laravel 13 + Filament 5 | Installed: Laravel 13.17, Filament 5.12 |
| Roles & permissions | `bezhansalleh/filament-shield` (on `spatie/laravel-permission`) | Roles: `admin`, `member` |
| Activity log | `spatie/laravel-activitylog` + a Filament viewer page | Logs who changed what on every model |
| Mobile bottom nav | `hammadzafar05/mobile-bottom-nav` | Supports Filament 4 and 5 |
| Automatic backup | `spatie/laravel-backup` (DB + uploads), scheduled daily | Optional Filament page to list and download backups |
| Excel export | Filament's built-in Exporter actions (XLSX/CSV) | No extra package needed; `pxlrbt/filament-excel` is the fallback |
| Email | Laravel Mail + queued notifications | Local: MailHog |
| Scheduler | Laravel scheduler (one cron entry) + queue worker | Needed for reminders, schedule generation, backups |

## Environment (local, for now)

- Database: MariaDB 10.11 in the existing podman container `mcci-db`
  (port 3306), with a new database `mgmt_kbn`.
- Email: the existing podman container `mailhog` (SMTP 1025, web UI 8025).
- The app and queue worker run in podman too: see `docs/local-podman.md`.
- Production hosting: to be decided later.

## Users and roles

- **Admin:** manages members, settings, schedules, and egg distribution; sees
  all reports and logs. Admins are also regular members with shifts.
- **Member:** logs in to see their schedule, fill in shift reports, request
  and answer schedule swaps, and see the eggs their family received.

Members, egg recipients (one per family), and logins are the same `users`
table.

Admins manage them under **Members**: add a member (name, email, initial
password, admin toggle), change an email or password, grant or remove admin
access, and deactivate a member. Members are never deleted, because shifts and
reports refer to them. An admin cannot remove their own admin access or
deactivate themselves. Inactive members cannot log in and are left out of newly
generated schedules and egg splits. Their past shifts and reports stay.
Adding or deactivating a member does not change a schedule that is already
generated; reassign shifts by hand or regenerate the draft.

## Phases

- **Phase 1 (current focus):** daily tasks and shift reports, monthly
  schedule (generation, reminders, swaps), and egg production and
  distribution.
- **Pending (later phase):** chicken population ledger, and structured issues
  (category and status). In phase 1 a free-text notes field on the shift
  report covers both (for example "1 chicken died", "coop roof leaking").

## Members

10 members (one per family), one person per shift:
Awan, Achan, Rizal, Truong, Ferandy, Yusuf, Zul, Dito, Hernu, Gomet.

- Seeded with placeholder emails `<name>@kebunkomunal.com` (for example
  `zul@kebunkomunal.com`), to be replaced with real addresses later.
- Zul gets the `admin` role; the others get `member`. More admins can be
  assigned in the app.
- The November 2026 schedule is seeded from `docs/data/schedule-2026-11.csv`.

## Starting data

Members and the first schedule come from `docs/data/members.csv` and
`docs/data/schedule-2026-11.csv`. Locally, `migrate:fresh --seed` loads them with the password
`password`. On a live server, `php artisan app:load-initial-data` loads the same data with no
demo password (admins get the one typed in, everyone else a random one they replace with
"Forgot password"); see `docs/deploy.md` step 9.

## Admin without shifts

Each member has an **On the duty schedule** switch (Admin → Members; on by default). When
it is off the person never gets generated shifts and cannot be asked to swap one, but keeps
every other right of their role. The seeded admin **Muflih** (`muflih@kebunkomunal.com`) is
set this way: a manager with no daily duty. Turning the switch on later puts the person into
the next generated schedule. Existing schedules are not changed.

## Phase 1 modules

### 1. Shifts

- Two sessions per day: **Morning (Pagi)** 05:00–08:00 and **Evening (Sore)**
  16:00–18:00. Default times are editable in Settings; each shift stores its
  own times so changing the default does not alter past shifts.
- One assigned member per shift.

### 2. Shift report

- **Any member can fill in the report for any shift**, because members
  sometimes cover for each other without telling anyone. The report records
  who actually did the shift; when that differs from the assigned member, the
  shift shows as "covered by <name>".
- The form is one phone screen. It opens on the member's latest started shift
  that has no report (or the shift in the link from the dashboard, pop-up, or
  schedule); "Different shift?" and "Someone else did this shift?" are collapsed.
  Tasks are large tap rows, eggs have a − / + stepper (the number can be typed),
  note chips (Sick, Died, Repair, Low feed) start a note, and Submit stays above
  the bottom navigation.
- Task checklist. Every active task applies to every shift (Morning and
  Evening). Tasks come from a master list so new ones can be added later
  without code changes. A task is **required** or **optional** (Tasks screen):
  a report cannot be saved without the required ones, and the optional ones may
  be left out (no watering on a rainy day). Required tasks are listed first;
  optional ones say "(optional)", also in emails and calendar entries. Tasks:
  - Memberi Makan dan Minum Ayam (feed and water the chickens), required
  - Menyiram Tanaman (water the plants), optional
  - Cuci Tempat Pakan dan Minum Ayam (wash the feeders and drinkers), optional
- Eggs collected (count).
- Notes: one free-text area for anything worth recording (sick or dead
  chicken, repairs needed, plants, etc.).

A shift with no report after its end time shows as **missed** on the
dashboard.

**Mark as done (admin):** when a shift has started and has no report, an admin
can mark it done from the Schedule screen or the dashboard's Today list. It
creates a report with the required tasks ticked, who handled it, and optionally
the eggs and a note, so the shift stops showing as pending or missed.

### 3. Eggs: production, stock, and distribution

- Production comes from shift reports; totals are accumulated per day, month,
  and all time.
- Stock = eggs collected + adjustments − distributed.
- **Adjust stock (admin):** a signed correction with a reason and a date, for
  broken or lost eggs (remove) or eggs missed in a report (add). Corrections are
  listed under the Eggs page so the stock can always be explained.
- The admin records each hand-over by hand with four fields: **date, family,
  total eggs, notes**. There is no automatic equal split; the admin decides how
  many eggs each family gets and when. A family can receive eggs many times.
- The total cannot exceed the eggs in stock.
- **Default amount:** the number of eggs starts at **6** (setting `eggs.default_quantity`, changed in Settings → Eggs) in the Distribute form and in the tap pop-up. The admin can change it each time; a saved record keeps its own number.
- **One record per family per batch.** A second record for the same family in the same batch is refused
  ("already has a record ... tap the name to change it"); the next batch starts fresh.
- **History hidden:** the Eggs page no longer lists distributions record by record. It shows the stock
  tiles, the batch list (who got what), and the stock adjustments. Members see their family's total on
  the dashboard. The Excel export (admin) moved to the page header and still has every record.
- **Tap a member in the batch list (admin):** each non-archive batch row opens a pop-up with date, **Skip
  this family**, total eggs (with the stock left), and notes. It creates the record, or changes it when the
  family already has one; **Remove record** returns the family to "Not yet" and the eggs to the stock. The
  family is told (email + bell) only when it goes from nothing or a skip to eggs, not on later corrections.
  Members see the same list without tapping. The **Distribute eggs** button stays as a fallback.
- **Egg batches:** eggs are handed out in rounds. Each round is a **batch** (Batch 8, Batch 9, ...);
  the highest number is the one running. Every distribution record belongs to a batch, which the
  form pre-selects. The Eggs page lists the batches, newest first, open to every member: for each
  batch it shows **every active member, the admin without shifts (Pak Muflih) included**, with a
  check and the eggs received, or "Not yet". This replaces the earlier "Who received eggs" list.
- **Skip a family:** the distribution form has a **Skip this family** switch (away, not receiving this
  round). It hides the egg count and saves the record with **0 eggs** and an optional reason in the notes,
  so the batch list shows "Skipped" instead of "Not yet" and counts it ("6 of 11 received · 1 skipped").
  A skipped family gets no "eggs received" email, the stock does not change, and the Excel export has a
  Status column (Given / Skipped). A real distribution still needs at least 1 egg. A family that got eggs
  and also has a skip record in the same batch counts as received. No migration.
- **Start new batch (admin):** a button on the Eggs page; the start date defaults to today. It
  finishes the running batch; later records go to the new one. The first batch starts by itself
  when the first record is made on an installation that has none.
- **Earlier batches** (from before the app) are *archive batches*: a date and "every member
  received", without per-member amounts, because those were not recorded. They never change the
  egg stock, which is only collected + adjustments − distributed.
- **Setup command:** `php artisan eggs:setup-batches --current=8 --started=YYYY-MM-DD` creates the
  earlier batches two weeks apart (`--interval=14`), the running batch, and files distributions that
  have no batch yet under it. Running it again changes nothing that exists.
- **Planned:** a chart of eggs collected against eggs given out per batch. The data is already
  there (batch dates, distribution totals per batch, and reports' eggs per day).

### 3b. Chicken feed

Purpose: measure how long a purchase of feed lasts, so the next purchase can be planned.

- An **admin records a purchase** with four fields: date, amount (kg), total price (optional), and notes
  (optional; brand or shop can be written here). Feed type and supplier are deliberately not fields.
- An admin presses **Start using** (the day the first bag was opened) and **Mark finished** (the last day it
  was used). Only one lot is in use at a time. A lot's length counts both its first and its last day.
- **What each role sees.** Every member sees how long each lot lasted ("Lasted 16 days"), the lot in use
  (day N), the average number of days, and the estimate of how many days are left. **Only admins** see
  kilograms, kg per day, prices, cost per day, cost per egg, and notes, and only admins can record,
  start, finish, edit, or export. Members never receive that data in the page (it is not rendered, not
  hidden by CSS).
- **Estimate.** From the finished lots: kilograms used per day (total kg / total days). The lot in use is
  expected to last its kilograms / that rate, counted from its first day. No estimate until one lot has finished.
- **Cost per egg** = price of finished lots / eggs collected in shift reports while they were in use (only lots with a price).
- **Low feed warning (admins).** When the estimate is within `feed.warn_days` (default 5, **Settings**), a banner
  shows on the admin dashboard and each admin gets one notification and email per lot (checked daily at 07:00).
- Permission is not a Shield permission: the list is open to every member and changes are admin-only,
  decided in `FeedPurchasePolicy`, so no role sync is needed on a live server.
- Not included: daily feed amounts in shift reports, and kg per chicken (the chicken count is not recorded yet).

### 4. Monthly schedule generation

- On the **25th** of each month (setting `schedule.generate_day`) the
  scheduler runs `php artisan shifts:generate`, which creates next month's
  schedule as a **draft** unless that month already exists. Admins can also
  generate a month (up to 3 ahead) or regenerate/delete a draft from
  Monthly schedules; published months are never regenerated. The admin
  reviews, reassigns shifts if needed, and publishes.
- Fairness rules, taken from the November 2026 schedule ("Jadwal Piket KPK"):
  - Equal Morning and Evening per member (3 + 3 in a 30-day month).
  - At least 2 rest days between a member's shifts.
  - Every day's Morning + Evening pair is unique within the month.
  - In months that do not divide evenly (28, 29, 31 days), the extra shifts
    go to members who had fewer last month, so it evens out over time.
  - **Session preference** (`users.shift_preference`: any, morning, evening): a
    member who works mornings can ask for Evening only. They get only that session;
    their total number of shifts stays the same, and the members without a preference
    fill the rest of each session as evenly as possible. When too many members ask for
    the same session (their shifts alone exceed the days of the month), generating
    stops with a message naming the session. Only newly generated months change.
  - **Away** (see Schedule swaps and backups): days inside a member's Away period get
    no shift for them, and their share shrinks with the days they are here (for
    example 11 days away in December: 4 shifts instead of 6).

### 5. Reminders and notifications

- On publish: each member gets an email with their schedule for the month.
- Before each shift: email reminder, sent once per shift by `php artisan
  shifts:remind` (every 15 minutes). Morning shifts are reminded the evening
  before at 19:00, Evening shifts the same day at 09:00 (settings
  `reminder.morning` / `reminder.evening`). A reassigned or swapped shift is
  reminded again for its new member.
- **Placeholder addresses never get email.** A member whose address still ends in
  `@kebunkomunal.com` (`PLACEHOLDER_EMAIL_DOMAIN`) gets the bell only, however the email
  switch is set, so no mail bounces to a dummy address. A mail layer check also cancels any
  direct mail (for example a password reset) to such an address. The member starts receiving
  email as soon as they set a real address in the first-login pop-up or on Profile.
- **Remind (anyone):** on the Schedule list (Everyone tab) and the dashboard Today list, a bell
  button reminds the member on a shift that has no report yet, has not ended, and is today or
  tomorrow. Anyone except the member themselves can press it. Each shift can be reminded once
  an hour (`shifts.manual_reminded_at`), whoever pressed it; the button is disabled with the
  time it works again. The reminder says who asked, goes by email (when the member can get
  email) and in the app, and is logged in the activity log.
- In-app Filament notifications mirror the emails. A member who turns
  **Send me emails** off (first-login pop-up or Profile) gets the bell only.
- **Second email:** each member can add an optional second address (`users.second_email`, for example a
  spouse) on Profile, the first-login pop-up, or the admin's member form. Every email to the member goes to
  both addresses in one message (`User::routeNotificationForMail`), and the **Send me emails** switch covers
  both. It must be a real address, different from the login email (a `@kebunkomunal.com` placeholder is
  refused, and never mailed even if it got in). It is not used to log in. A member whose login email is still a
  placeholder but who has a real second address does receive mail there.
- **Developer copy:** every email the app sends is also CC'd to `MAIL_CC_ADDRESS` (unset = no
  copy), so the developer can check delivery. Members see that address in the CC line.
- Eggs recorded for a family notify that family (email + bell). A test email is
  sent when a member sets up their account, to confirm the address works.

- **Add to calendar:** a button on the Schedule page downloads the member's shifts of the month shown in
  the Month filter as one `.ics` file (`GET /calendar/{month}`, signed-in members only; a guest is sent to
  the login page first). Only the member's own shifts of a published month; a draft month or a member
  without shifts gets 404, and the button is hidden then. Each event has the session, the times (written in
  UTC, so every calendar shows Jakarta time correctly), the active tasks, a link, and a reminder 1 hour
  before. The UID is `shift-{id}@kebunkomunal`, so importing the same file twice does not duplicate. It is a
  one-time copy, not a subscription: a swap made later does not change a calendar that already imported
  it. The monthly schedule email carries the same link.

### 6. Schedule swaps and backups

- **Backup (Cover):** when a member is away, any other member can take over their shift with the **Cover**
  button on a row of the Schedule or the dashboard Today list (shifts of a published month that have no
  report and have not ended). No approval. The assigned member stays the owner, so next month's fairness
  count is unchanged; the row says "backup: name". The owner and the backup are notified (email + bell),
  the backup gets the automatic reminder (the owner still gets it too) and sees the shift under Mine, My
  next shifts, and the duty pop-up. A report the backup fills counts as **Covered**. The backup, the owner,
  or an admin can remove it (Undo / Remove backup). An admin can name any member as backup and replace one;
  a member cannot replace an existing backup. A swap or reassignment clears the backup. Stored in
  `shifts.backup_user_id` and `backup_note`; the attendance export has a Backup column.

- **Needs backup:** a shift needs a backup when its member asked for one or is **Away** on that day, and
  nobody covers it yet.
  - **Need a backup** (help icon) on the member's own shift (an admin can do it for anyone), with an optional
    reason. **Cancel** takes it back ("I can do it after all"); it only shows after asking.
  - **Away from / until** with a note, on Profile ("Availability"; admins also on the member form). Every
    shift of the member in that period that has no backup needs one. The Schedule row shows "Away until …".
  - Every other active member gets an email and a bell notice (`BackupNeeded`): one message per request, or
    one listing all shifts of an Away period (sent when the dates are set or changed).
  - The dashboard shows a "n shifts need a backup" banner to everyone with the shift, the member, and the
    reason, and two buttons: **Cover** (be the backup, as above) and **Swap**, which sends the owner an
    ordinary swap request: I take their shift and they take one of mine (my shifts on their Away days are
    not offered). The shift leaves the banner once covered or swapped; the owner is told.
  - Cover never shows on one's own shift, also not for admins (they ask for a backup instead).
  - Stored in `shifts.backup_requested_at` / `backup_request_note` and `users.away_from` / `away_until` /
    `away_note`. A swap or reassignment clears the request.

- A member picks one of their shifts and asks a specific member to take it,
  optionally offering to take one of the other member's shifts in return.
- A member can also tap **Swap** on one of their own rows on the Schedule screen.
  The Swaps screen reads like an inbox: requests waiting for me first, worded from my side.
- The invited member is notified (email + in-app) and accepts or declines.
  If the schedule changed in the meantime (for example an admin reassigned the
  shift), accepting cancels the request instead.
  **No admin approval**: on accept, the assignments swap immediately and both
  members are notified.
- Requests expire if not answered before the shift starts.

### 7. Dashboard

- **Egg stock** cards: eggs in stock, eggs
  collected today and this month, and your family's total.
- **Today:** both shifts with member, status, and a Fill/View report link.
- **My next shifts:** your next 5 shifts without a report, with a link to Swaps and Need a backup.
- **Needs backup** banner (everyone) above Today, while any shift needs a backup (see Schedule swaps and backups).

### 8. Reports and export

Admins get an Excel (.xlsx) export button on three screens. Each export
follows the filters set on that screen (date range, month, member), runs in
the queue, and arrives as a download link in the notifications bell:

- **Reports:** one row per shift report (date, session, assigned, done by,
  covered, tasks, eggs, notes).
- **Reports screen (phone):** one compact row per report (date, session icon, who did it, the first line
  of the note, eggs), like the Schedule rows. A badge shows only when needed: "Covered" or "n/m tasks".
  Tap a row to open the report. The filters sit behind the funnel icon.
- **Schedule:** attendance, one row per shift with status and who did it.
- **Eggs:** one row per distribution: date, family, batch, eggs, status, notes. The button is in the Eggs page header.

Admins also have a read-only **Activity log** (who changed what, when).

### QR code at the coop and duty pop-up

- Admins open **Admin → QR code** to print a poster (or download the SVG) to
  put up at the coop. The code holds only the app's address
  (`QR_URL`, default `https://kk.kebunkomunal.com`, the same wherever the page is opened), never a password or token, so it is safe on a wall
  and one printed copy keeps working. It cannot log anyone in by itself,
  because a printed code cannot tell who scanned it.
- A member signs in once on their phone; **Remember me is ticked by default**
  and sessions last 7 days of inactivity (`SESSION_LIFETIME=10080`) plus a long
  remember cookie. After that, scanning opens the dashboard directly.
- When a member opens the dashboard and has a shift today without a report, a
  pop-up shows the shift (time, status), the tasks, and a **Fill report**
  button. It shows once per shift per login session.

### Account (every member)

- **Forgot password:** link on the login page; the member gets an email with a
  reset link (needs the queue worker). Unknown emails get no email and no hint.
- **First-login pop-up:** every member who has not set up their account is asked,
  once per login session, for a real email (a `@kebunkomunal.com` placeholder, an
  address already in use, or an unchanged password is refused), a new password,
  and whether to receive emails. It opens when the dashboard is opened, once per
  session, so a phone that stays signed in ("Remember me") may not see it for days.
  "Later" dismisses it for now.
- **Set-up banner:** until the account is set up (the pop-up was never saved, or the
  address is still a placeholder), a banner at the top of the dashboard says so and its
  **Set up** button opens the same form. It disappears once the form is saved.
- **Profile** (user menu, top right): change own name, email, and password.
  Changing the email or password asks for the current password. Roles cannot be
  changed here; admins manage them under Members.

### User guide (public web page)

- `docs/user-guide-member.md` (Bahasa Indonesia, written for members) is also served as a web page at
  `/panduan` (`<domain>/panduan`), with no login so members can open it from a link. It is linked from the
  login page and from the user menu (**User guide**). The page is rendered from the Markdown file, so the file
  in git stays the only source; the screenshots in `docs/images/user-guide/` are served from `/panduan/gambar/`.

### What's new (admin only)

Admins are told when the app is updated, so they notice new features. The list lives in
`resources/changelog.md` (plain Indonesian, one `## YYYY-MM-DD HH:MM Title` entry with bullet points and an
optional `Link: Label | /path`). Every user-visible release adds an entry there.

- **Banner** on the admin Dashboard while there are entries the admin has not read (banner only, no pop-up).
- **What's new page** (Admin group) lists every entry, newest first, with a "New" chip on the unread ones.
  Opening the page marks everything as read.
- **One bell notification** per release, sent by `updates:announce` (daily 07:30 and at the end of
  `deploy/deploy.sh`). It only announces entries added since the last run, so it never repeats.
- A user who becomes admin starts from today: the old history is not news to them. Members never see any of this.

### Backups (admin only)

Automatic daily backup of the database and files (spatie/laravel-backup), with a
**Backups** page to see the list, download a zip, and start a backup now.
Failures are emailed. Details and restore steps: `docs/backup.md`.

### 9. Settings (admin only)

- **Settings page:** start and end time and reminder time for each session,
  the day of the month the next draft is generated, and how many days before the feed runs out the admins are warned, and how many eggs are pre-filled for each family (`eggs.default_quantity`, default 6). New times apply to
  newly generated schedules; existing shifts keep theirs.
- **Tasks:** the task master list (add, rename, reorder, deactivate). Active
  tasks appear on every new shift report; tasks are deactivated, not deleted,
  so old reports keep their history.

## Display of names

Members are shown with a title in front of their name (for example "Pak Zul"). It
is a display setting only: names are stored as typed and the title is added when
shown (screens, dropdowns, emails, exports). Change or turn it off with
`MEMBER_TITLE` in `.env` (empty means plain names; a name that already starts with
the title is not doubled). No database change is involved.

## Mobile layout

The app is used on phones, so the phone layout is always on, also on a laptop or
desktop (one narrow centred column, bottom navigation, sidebar as a drawer behind
More). `FORCE_MOBILE_VIEW=false` brings back the normal wide layout.

Member screens follow the mobile design draft: the Shift report is one screen (see
Shift report), Swaps is an inbox, and the dashboard shows Today, then My next shifts, then
the egg numbers (your family's total first). The Welcome card was removed; the user menu
is in the top bar.

**Colors (garden theme):** the main color is leaf green (`#15803d`, buttons, the Action button, active
items); amber stays for warnings, Morning shifts, and the Admin badge. Light mode has a soft green page, a
light green top bar, and tinted section headers (`filament.garden-theme`). Dark mode is unchanged.

**Bottom bar:** Home, Schedule, **Action** (a raised round button in the middle), Eggs, More.
Action is "what do I do now": while the member's shift runs, or ended today without a report, it opens the
report directly and shows a red badge. Otherwise it opens the Action page: their shift later today (time,
tasks, Need a backup), or their next shift (date, Swap, Add to calendar, Need a backup), or for someone
without shifts "Help out today"; below that, who is on duty today with Remind and Cover.

Lists are compact: one line per record, with the action beside it instead of under it.
- **Schedule:** day number and weekday, session with its time, a badge only when it matters
  (Needs backup, Today, Tomorrow, In progress, Done, Covered, Missed; "Upcoming" is implied), and a Swap
  button on the member's own rows. A **Mine / Everyone** switch replaces the "My shifts only"
  filter; members open on Mine, admins on Everyone. The list opens on the month of the
  member's next shift, so on the last day of a month it shows the next month. Admin actions
  (Mark as done, Reassign) sit behind a menu on each row.
- **Eggs:** the three numbers are small tiles in one row, then the batch list (one line per member). The
  record-by-record history is not shown. The Stock adjustments list only appears once there is one.
- **Members (admin):** one line per member: colored round initials, "Pak Name" with the email under it,
  and badges only when they matter (Admin, No shifts, Morning/Evening only, Away until …, No real email).
  Tap a row to edit. **Active / Inactive** tabs with counts replace the Active filter.
- **Swaps:** a request shows its text and large Accept / Decline (or Cancel) buttons; the
  status badge is shown only when the list is not the default Pending view.

## Interface language

The screens are in **English** for now. Task names are data and can be renamed in the task
master list.

**Emails and notifications to members are in friendly Indonesian** ("Halo Pak Awan, ...",
members addressed as "Bapak", times written as 05.00–08.00, days and months in Indonesian).
`User::preferredLocale()` returns `id`, so every notification (and the in-app bell text) is built
in Indonesian, and the password reset email uses the translations in `lang/id.json`. The shared
wording helpers are in `App\Notifications\Concerns\WritesIndonesian`.

The reminder email starts the day's work with a prayer and ends it with thanks: *"Sebelum memberi
pakan, mulai dengan membaca Bismillah"* and *"Setelah selesai, ucapkan Alhamdulillah sebagai
tanda syukur"*. Moving the rest of the screens to Indonesian is the next step.

## Out of scope for v1

Chicken population ledger and structured issues (pending, see Phases), feed
and medicine inventory, money (egg sales, dues, expenses), WhatsApp
notifications, a public website, a native mobile app (the Filament panel is
used on mobile with the bottom nav), production hosting, and multiple gardens.

## Open questions

None for phase 1.
