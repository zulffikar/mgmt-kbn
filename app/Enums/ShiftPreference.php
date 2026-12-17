<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which sessions a member gets in newly generated schedules, for example "evening only" for someone who works mornings. */
enum ShiftPreference: string implements HasLabel
{
    case Any = 'any';
    case Morning = 'morning';
    case Evening = 'evening';

    public function getLabel(): string
    {
        return match ($this) {
            self::Any => 'Morning or evening',
            self::Morning => 'Morning only',
            self::Evening => 'Evening only',
        };
    }
}
