<?php

namespace App\Filament\Resources\ShiftReports\Pages;

use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Filament\Resources\Shifts\ShiftResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateShiftReport extends CreateRecord
{
    protected static string $resource = ShiftReportResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Shift report';
    }

    /** One button, full width above the bottom navigation. */
    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction()->label('Submit report')];
    }

    public function getFormActionsContentComponent(): Component
    {
        return parent::getFormActionsContentComponent()->extraAttributes(['class' => 'kbn-submit']);
    }

    public function hasFullWidthFormActions(): bool
    {
        return true;
    }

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
