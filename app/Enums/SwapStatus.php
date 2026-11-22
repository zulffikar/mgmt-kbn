<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SwapStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
