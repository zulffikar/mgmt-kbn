<?php

namespace App\Filament\Resources\ShiftReports\Pages;

use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Filament\Resources\Shifts\ShiftResource;
use Filament\Resources\Pages\CreateRecord;

class CreateShiftReport extends CreateRecord
{
    protected static string $resource = ShiftReportResource::class;

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['reported_by_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ShiftResource::getUrl('index');
    }
}
