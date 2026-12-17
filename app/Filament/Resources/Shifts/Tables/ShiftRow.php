<?php

namespace App\Filament\Resources\Shifts\Tables;

use App\Enums\ShiftSession;
use App\Enums\ShiftStatus;
use App\Models\Shift;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;

/**
 * One compact line per shift, shared by Schedule, Today, and My next shifts:
 * day number and weekday, the session with its time, and a badge only when the status matters.
 */
class ShiftRow
{
    private const BADGE_COLORS = [
        'Done' => 'success',
        'Covered' => 'warning',
        'Missed' => 'danger',
        'In progress' => 'info',
        'Today' => 'info',
        'Tomorrow' => 'warning',
        'Needs backup' => 'danger',
    ];

    /**
     * @param  bool  $member  show who the shift belongs to under the time
     * @param  bool  $badge  show the status badge
     * @return array<Split>
     */
    public static function columns(bool $member = true, bool $badge = true): array
    {
        return [
            Split::make([
                Stack::make([
                    TextColumn::make('date')->date('j')->size(TextSize::Large)->weight(FontWeight::Medium)->alignCenter(),
                    TextColumn::make('weekday')
                        ->state(fn (Shift $record) => $record->date->format('D'))
                        ->size(TextSize::ExtraSmall)
                        ->color('gray')
                        ->alignCenter(),
                ])->grow(false)->extraAttributes(['style' => 'width: 2.5rem; flex: none;']),
                Stack::make([
                    TextColumn::make('session')
                        ->icon(fn (ShiftSession $state) => $state === ShiftSession::Morning ? Heroicon::OutlinedSun : Heroicon::OutlinedMoon)
                        ->iconColor(fn (ShiftSession $state) => $state === ShiftSession::Morning ? 'warning' : 'info')
                        // On the "Mine" tab every row is the member's own, so the name is left out.
                        ->description(fn (Shift $record, $livewire) => self::detail($record, $member && ($livewire->activeTab ?? null) !== 'mine')),
                ]),
                TextColumn::make('badge')
                    ->state(fn (Shift $record) => $badge ? self::badge($record) : null)
                    ->badge()
                    ->color(fn (?string $state) => self::BADGE_COLORS[$state] ?? 'gray')
                    ->grow(false),
            ]),
        ];
    }

    /** The time, then the member (when shown) and who covered. */
    private static function detail(Shift $record, bool $member): string
    {
        $parts = [substr($record->starts_at, 0, 5).'–'.substr($record->ends_at, 0, 5)];

        if ($member) {
            $parts[] = $record->assigned_user_id === auth()->id() ? 'you' : $record->assignedUser->display_name;
        }
        // Why it needs a backup, or that the member is away (when someone already covers it).
        $reason = match (true) {
            (bool) $record->report => null,
            $record->needsBackup() => $record->backupReason(),
            $record->assignedUser->isAwayOn($record->date) => $record->assignedUser->awayLabel(),
            default => null,
        };
        if ($reason) {
            $parts[] = $reason;
        }
        if ($record->backup_user_id && ! $record->report) {
            $parts[] = 'backup: '.($record->backup_user_id === auth()->id() ? 'you' : $record->backupUser->display_name);
        }
        if ($record->report && $record->report->performed_by_id !== $record->assigned_user_id) {
            $parts[] = 'covered by '.$record->report->performedBy->display_name;
        }

        return implode(' · ', $parts);
    }

    /** Null for an ordinary future shift: "Upcoming" is implied. */
    public static function badge(Shift $record): ?string
    {
        $status = $record->status();

        if ($record->needsBackup()) {
            return 'Needs backup';
        }

        if ($status !== ShiftStatus::Upcoming) {
            return $status->getLabel();
        }

        return match (true) {
            $record->date->isToday() => 'Today',
            $record->date->isTomorrow() => 'Tomorrow',
            default => null,
        };
    }
}
