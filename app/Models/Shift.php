<?php

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Enums\ShiftStatus;
use App\Notifications\BackupNeeded;
use App\Notifications\ShiftBackupChanged;
use App\Notifications\ShiftReminder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['schedule_month_id', 'date', 'session', 'starts_at', 'ends_at', 'assigned_user_id', 'backup_user_id', 'backup_note'])]
class Shift extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'session' => ShiftSession::class,
            'reminded_at' => 'datetime',
            'manual_reminded_at' => 'datetime',
            'backup_requested_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A reassigned (or swapped) shift needs a fresh reminder for its new member, and starts without a backup.
        static::saving(function (Shift $shift) {
            if ($shift->exists && $shift->isDirty('assigned_user_id')) {
                $shift->reminded_at = null;
                $shift->backup_user_id = null;
                $shift->backup_note = null;
                $shift->backup_requested_at = null;
                $shift->backup_request_note = null;
            }
        });
    }

    public function scheduleMonth(): BelongsTo
    {
        return $this->belongsTo(ScheduleMonth::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function backupUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'backup_user_id');
    }

    /** Who is expected to do the shift: the backup when there is one, else the assigned member. */
    public function responsibleUser(): User
    {
        return $this->backupUser ?? $this->assignedUser;
    }

    public function report(): HasOne
    {
        return $this->hasOne(ShiftReport::class);
    }

    public function startsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->starts_at);
    }

    public function endsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->ends_at);
    }

    /**
     * When to remind the assigned member: the evening before a Morning shift,
     * the same day for an Evening shift (times from settings).
     */
    public function remindAt(): Carbon
    {
        $time = Setting::get("reminder.{$this->session->value}", $this->session->defaultReminderTime());
        $day = $this->session === ShiftSession::Morning ? $this->date->copy()->subDay() : $this->date->copy();

        return $day->setTimeFromTimeString($time);
    }

    /** Minutes that must pass before the same shift can be reminded again by hand. */
    public const REMINDER_COOLDOWN_MINUTES = 60;

    /** A shift nobody has reported yet, that has not ended, today or tomorrow, in a published month. */
    public function canBeReminded(): bool
    {
        return ! $this->report
            && now()->lt($this->endsAt())
            && $this->date->lte(today()->addDay())
            && $this->scheduleMonth?->status === ScheduleStatus::Published;
    }

    /** When the shift can be reminded again, or null when it can be reminded now. */
    public function remindableAgainAt(): ?Carbon
    {
        $next = $this->manual_reminded_at?->copy()->addMinutes(self::REMINDER_COOLDOWN_MINUTES);

        return $next && $next->isFuture() ? $next : null;
    }

    /**
     * Sends the assigned member a reminder on behalf of $by. Returns false when the shift was already
     * reminded within the last hour. The claim is one conditional update, so two people pressing the
     * button at the same moment send one reminder.
     */
    public function remind(User $by): bool
    {
        $claimed = static::query()
            ->whereKey($this->id)
            ->where(fn (Builder $q) => $q->whereNull('manual_reminded_at')
                ->orWhere('manual_reminded_at', '<=', now()->subMinutes(self::REMINDER_COOLDOWN_MINUTES)))
            ->update(['manual_reminded_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $this->refresh();
        $this->responsibleUser()->notify(new ShiftReminder($this, $by));
        activity()->causedBy($by)->performedOn($this)->log('reminded');

        return true;
    }

    /** A backup can be set or removed until the shift has ended, while it has no report, in a published month. */
    public function canHaveBackup(): bool
    {
        return ! $this->report
            && now()->lt($this->endsAt())
            && $this->scheduleMonth?->status === ScheduleStatus::Published;
    }

    /**
     * Makes $backup cover the shift for the assigned member. Throws when the shift cannot have a backup,
     * the backup is the assigned member, or someone else already took it (unless $replace, for an admin).
     * The claim is one conditional update, so two people pressing at once leave one backup.
     */
    public function setBackup(User $backup, User $by, ?string $note = null, bool $replace = false): void
    {
        $fail = fn (string $message) => throw new RuntimeException($message);

        $backup->is_active || $fail("{$backup->display_name} is not active.");
        $backup->id !== $this->assigned_user_id || $fail('The assigned member cannot be their own backup.');
        $this->canHaveBackup() || $fail('This shift no longer needs a backup.');

        $claimed = static::query()
            ->whereKey($this->id)
            ->when(! $replace, fn (Builder $q) => $q->whereNull('backup_user_id'))
            // A new backup needs the reminder too, so the automatic one is sent again.
            ->update(['backup_user_id' => $backup->id, 'backup_note' => $note ?: null, 'reminded_at' => null]);

        $claimed === 1 || $fail('Someone is already the backup for this shift.');

        $this->refresh();
        $this->notifyBackupChange($backup, $by, false);
        activity()->causedBy($by)->performedOn($this)->withProperties(['backup' => $backup->display_name])->log('backup set');
    }

    public function clearBackup(User $by): void
    {
        $backup = $this->backupUser;
        if (! $backup) {
            return;
        }

        $this->notifyBackupChange($backup, $by, true);
        $this->newQuery()->whereKey($this->id)->update(['backup_user_id' => null, 'backup_note' => null]);
        $this->refresh();
        activity()->causedBy($by)->performedOn($this)->withProperties(['backup' => $backup->display_name])->log('backup removed');
    }

    /** Both people involved hear about it, except the one who did it. */
    private function notifyBackupChange(User $backup, User $by, bool $removed): void
    {
        collect([$this->assignedUser, $backup])
            ->reject(fn (User $user) => $user->is($by))
            ->each->notify(new ShiftBackupChanged($this, $backup, $by, $removed));
    }

    /**
     * Shifts still without a backup whose member asked for one, or is Away on that day: not reported,
     * today or later, in a published month. Today's ended shifts are left to needsBackup() to drop.
     */
    public function scopeNeedingBackup(Builder $query): void
    {
        $query->openForChanges()
            ->whereNull('backup_user_id')
            ->whereDoesntHave('report')
            ->where(fn (Builder $q) => $q->whereNotNull('backup_requested_at')
                ->orWhereHas('assignedUser', fn (Builder $u) => $u
                    ->whereColumn('users.away_until', '>=', 'shifts.date')
                    ->where(fn (Builder $from) => $from->whereNull('users.away_from')->orWhereColumn('users.away_from', '<=', 'shifts.date'))));
    }

    public function needsBackup(): bool
    {
        return $this->backup_user_id === null
            && ($this->backup_requested_at !== null || $this->assignedUser->isAwayOn($this->date))
            && $this->canHaveBackup();
    }

    /** Why a backup is needed, for example "Away until 21 Dec: ke Bandung" or the member's own note. */
    public function backupReason(): ?string
    {
        $owner = $this->assignedUser;

        return $owner->isAwayOn($this->date)
            ? trim($owner->awayLabel().($owner->away_note ? ': '.$owner->away_note : ''))
            : $this->backup_request_note;
    }

    /** The member (or an admin) asks everyone for a backup; all other active members hear about it. */
    public function requestBackup(User $by, ?string $note = null): void
    {
        if ($this->backup_user_id !== null || ! $this->canHaveBackup()) {
            throw new RuntimeException('This shift no longer needs a backup.');
        }

        $this->forceFill(['backup_requested_at' => now(), 'backup_request_note' => $note ?: null])->saveQuietly();
        activity()->causedBy($by)->performedOn($this)->withProperties(['note' => $note])->log('backup requested');
        BackupNeeded::sendToEveryone($this->assignedUser, collect([$this]), $note, $by);
    }

    public function cancelBackupRequest(User $by): void
    {
        $this->forceFill(['backup_requested_at' => null, 'backup_request_note' => null])->saveQuietly();
        activity()->causedBy($by)->performedOn($this)->log('backup request cancelled');
    }

    public function hasStarted(): bool
    {
        return now()->gte($this->startsAt());
    }

    /** Shifts of published months that have not started yet. */
    public function scopeOpenForChanges(Builder $query): void
    {
        $query->whereDate('date', '>=', today())
            ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', ScheduleStatus::Published));
    }

    public function status(): ShiftStatus
    {
        if ($this->report) {
            return $this->report->performed_by_id === $this->assigned_user_id ? ShiftStatus::Done : ShiftStatus::Covered;
        }

        return match (true) {
            now()->lt($this->startsAt()) => ShiftStatus::Upcoming,
            now()->lt($this->endsAt()) => ShiftStatus::InProgress,
            default => ShiftStatus::Missed,
        };
    }

    /** Morning before evening (the enum values do not sort that way). */
    public function scopeChronological(Builder $query): void
    {
        $query->orderBy('date')->orderByRaw("session = 'evening'");
    }

    /** For example "Sun, 22 Nov · Morning". */
    public function label(): string
    {
        return $this->date->format('D, j M').' · '.$this->session->getLabel();
    }

    /** For example "Rabu, 2 Desember · Pagi" (the day and session follow the current locale). Used in emails. */
    public function longLabel(): string
    {
        return $this->date->translatedFormat('l, j F').' · '.$this->session->getLabel();
    }

    /** For example "05.00–08.00", the way times are written in Indonesian. */
    public function timeRange(): string
    {
        return str_replace(':', '.', substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
