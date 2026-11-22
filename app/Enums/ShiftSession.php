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
            self::Morning => 'Morning',
            self::Evening => 'Evening',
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
