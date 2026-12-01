<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ShiftSession: string implements HasLabel
{
    case Morning = 'morning';
    case Evening = 'evening';

    public function getLabel(): string
    {
        return match ($this) {
            self::Morning => __('Morning'),
            self::Evening => __('Evening'),
        };
    }

    /** Default reminder time: the day before for Morning, the same day for Evening. */
    public function defaultReminderTime(): string
    {
        return match ($this) {
            self::Morning => '19:00',
            self::Evening => '09:00',
        };
    }

    /** Default [start, end] times; overridable in settings. */
    public function defaultTimes(): array
    {
        return match ($this) {
            self::Morning => ['05:00', '08:00'],
            self::Evening => ['16:00', '18:00'],
        };
    }
}
