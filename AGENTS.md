# mgmt-kbn — Kebun Komunal management app

Laravel + Filament app for running the community garden and laying-hen coop:
daily shifts, task checklists, egg production and distribution, chicken
population, and member schedules. The scope lives in `docs/scope.md`.

## Communication

- Chat with the user in English by default, even when the user writes in
  Bahasa Indonesia. Switch only when the user asks.
- Code, comments, commit messages, and docs are in English (the member user
  guide, `docs/user-guide-member.md`, is in Indonesian).
- The screens are in English for now. Emails and notifications to members are
  in friendly Indonesian (see `docs/scope.md`, "Interface language"); keep new
  notifications in that voice and put shared wording in
  `App\Notifications\Concerns\WritesIndonesian`.

## Development log (required)

Record every development session in `docs/devlog.md` before ending the turn
that made the changes. Add a new entry at the top of the log with:

- Date and time (Asia/Jakarta), for example `2026-11-22 15:40 WIB`.
- What changed: features, files or modules touched, migrations added.
- Why: the request or problem behind it.
- Decisions: choices made and alternatives rejected, including scope changes.
- Verification: what was run or checked and the result.
- Next steps or open questions.

Keep entries short and factual. Do not rewrite or delete older entries;
correct them with a new entry instead. When a decision changes the scope,
update `docs/scope.md` in the same session and mention it in the log entry.

## Updates for admins (required)

Every release with a user-visible change adds an entry at the top of `resources/changelog.md` (format in the
file header and in `docs/scope.md`, "What's new"). Write it in plain Indonesian for the admins. The entry is
what they see in the banner, the What's new page, and the bell notification.

## Conventions

- Timezone: `Asia/Jakarta`. Locale: `id`. Currency, if ever needed: IDR.
- Prefer Filament's built-in features before adding a plugin, and check that
  any plugin supports the installed Filament major version.
