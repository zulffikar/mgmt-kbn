<?php

namespace App\Models;

use App\Enums\SwapStatus;
use App\Notifications\SwapRequested;
use App\Notifications\SwapRequestUpdated;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A member asks another member to take one of their shifts, optionally taking
 * one of the other member's shifts in return. Only the recipient's acceptance is
 * needed; the request expires when either shift starts.
 */
#[Fillable(['requester_id', 'requester_shift_id', 'recipient_id', 'recipient_shift_id', 'status', 'message', 'responded_at'])]
class SwapRequest extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'status' => SwapStatus::class,
            'responded_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function requesterShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'requester_shift_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** Null when the recipient takes over without giving a shift back. */
    public function recipientShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'recipient_shift_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', SwapStatus::Pending);
    }

    /** For example "Awan takes Zul's Mon, 23 Nov · Morning; Zul takes Awan's Fri, 27 Nov · Evening". */
    public function summary(): string
    {
        $text = "{$this->recipient->display_name} takes {$this->requester->display_name}'s {$this->requesterShift->label()}";

        return $this->recipientShift
            ? $text."; {$this->requester->display_name} takes {$this->recipient->display_name}'s {$this->recipientShift->label()}"
            : $text.' (no shift in return)';
    }

    /** Creates a pending request and notifies the recipient. */
    public static function ask(User $requester, Shift $shift, User $recipient, ?Shift $inReturn = null, ?string $message = null): self
    {
        match (true) {
            $shift->assigned_user_id !== $requester->id => throw new RuntimeException('You can only offer your own shifts.'),
            $recipient->is($requester) || ! $recipient->is_active || ! $recipient->on_schedule => throw new RuntimeException('Choose another member who is on the schedule.'),
            $inReturn && $inReturn->assigned_user_id !== $recipient->id => throw new RuntimeException("That shift is not {$recipient->display_name}'s."),
            default => null,
        };

        foreach (array_filter([$shift, $inReturn]) as $s) {
            if ($s->hasStarted() || ! Shift::openForChanges()->whereKey($s->id)->exists()) {
                throw new RuntimeException($s->label().' can no longer be swapped.');
            }
        }

        if (static::pending()->where('requester_shift_id', $shift->id)->exists()) {
            throw new RuntimeException('There is already an open request for '.$shift->label().'. Cancel it first.');
        }

        $swap = static::create([
            'requester_id' => $requester->id,
            'requester_shift_id' => $shift->id,
            'recipient_id' => $recipient->id,
            'recipient_shift_id' => $inReturn?->id,
            'status' => SwapStatus::Pending,
            'message' => $message ?: null,
        ]);

        $recipient->notify(new SwapRequested($swap));

        return $swap;
    }

    /** Swaps the assignments, provided both shifts are still as they were when asked. */
    public function accept(): void
    {
        $this->ensurePending();

        // Throwing inside the transaction would roll back the status change, so report afterwards.
        $stale = DB::transaction(function () {
            $theirs = Shift::lockForUpdate()->findOrFail($this->requester_shift_id);
            $mine = $this->recipient_shift_id ? Shift::lockForUpdate()->findOrFail($this->recipient_shift_id) : null;

            if ($theirs->assigned_user_id !== $this->requester_id || ($mine && $mine->assigned_user_id !== $this->recipient_id)) {
                $this->close(SwapStatus::Cancelled);

                return true;
            }

            $theirs->update(['assigned_user_id' => $this->recipient_id]);
            $mine?->update(['assigned_user_id' => $this->requester_id]);
            $this->close(SwapStatus::Accepted);

            return false;
        });

        if ($stale) {
            throw new RuntimeException('The schedule changed since this request was made, so it was cancelled.');
        }

        $this->requester->notify(new SwapRequestUpdated($this));
    }

    public function decline(): void
    {
        $this->ensurePending();
        $this->close(SwapStatus::Declined);
        $this->requester->notify(new SwapRequestUpdated($this));
    }

    public function cancel(): void
    {
        $this->ensurePending();
        $this->close(SwapStatus::Cancelled);
        $this->recipient->notify(new SwapRequestUpdated($this));
    }

    public function hasExpired(): bool
    {
        return $this->requesterShift->hasStarted() || (bool) $this->recipientShift?->hasStarted();
    }

    /** Marks pending requests whose shift has started as expired and tells the requester. */
    public static function expireStale(): int
    {
        $expired = static::pending()->with(['requesterShift', 'recipientShift', 'requester', 'recipient'])->get()
            ->filter->hasExpired();

        foreach ($expired as $swap) {
            $swap->close(SwapStatus::Expired);
            $swap->requester->notify(new SwapRequestUpdated($swap));
        }

        return $expired->count();
    }

    private function ensurePending(): void
    {
        $this->refresh();

        if ($this->status !== SwapStatus::Pending) {
            throw new RuntimeException('This request is already '.strtolower($this->status->getLabel()).'.');
        }

        if ($this->hasExpired()) {
            $this->close(SwapStatus::Expired);
            throw new RuntimeException('This request expired because the shift has started.');
        }
    }

    private function close(SwapStatus $status): void
    {
        $this->update(['status' => $status, 'responded_at' => now()]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
