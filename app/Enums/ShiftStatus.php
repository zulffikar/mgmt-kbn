<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ShiftStatus: string implements HasColor, HasLabel
{
    case Upcoming = 'upcoming';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Covered = 'covered';
    case Missed = 'missed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Upcoming => 'Upcoming',
            self::InProgress => 'In progress',
            self::Done => 'Done',
            self::Covered => 'Covered',
            self::Missed => 'Missed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Upcoming => 'gray',
            self::InProgress => 'info',
            self::Done => 'success',
            self::Covered => 'warning',
            self::Missed => 'danger',
        };
    }
}
