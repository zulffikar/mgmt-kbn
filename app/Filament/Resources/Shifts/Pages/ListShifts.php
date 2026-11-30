<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Filament\Resources\Shifts\ShiftResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListShifts extends ListRecords
{
    protected static string $resource = ShiftResource::class;

    protected ?string $heading = 'Schedule';

    public function getTitle(): string
    {
        return 'Schedule';
    }

    /** Members open on their own shifts; admins (who run the schedule) open on everyone's. */
    public function getTabs(): array
    {
        return [
            'mine' => Tab::make('Mine')->modifyQueryUsing(fn (Builder $query) => $query->where('assigned_user_id', auth()->id())),
            'everyone' => Tab::make('Everyone'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return auth()->user()?->isAdmin() ? 'everyone' : 'mine';
    }
}
