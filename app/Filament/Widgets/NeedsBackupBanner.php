<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\BackupShiftAction;
use App\Filament\Actions\RequestSwapAction;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** Shifts whose member asked for a backup or is away, for everyone, with Cover and Swap right there. Gone once covered or swapped. */
class NeedsBackupBanner extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    protected static ?int $sort = -7;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.needs-backup-banner';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return self::shifts()->isNotEmpty();
    }

    /** @return Collection<int, Shift> */
    public static function shifts(): Collection
    {
        return Shift::needingBackup()
            ->with(['assignedUser', 'scheduleMonth'])
            ->chronological()
            ->limit(10)
            ->get()
            ->filter->needsBackup()
            ->values();
    }

    public function coverAction(): Action
    {
        return BackupShiftAction::make()
            ->record(fn (array $arguments) => Shift::find($arguments['shift'] ?? null))
            ->button()
            ->size('sm')
            ->color('warning');
    }

    public function offerSwapAction(): Action
    {
        return RequestSwapAction::offer()
            ->record(fn (array $arguments) => Shift::find($arguments['shift'] ?? null))
            ->button()
            ->outlined()
            ->size('sm');
    }

    /** The named action for $shift, or null when it does not apply, such as Cover on the viewer's own shift. */
    public function shiftAction(string $name, Shift $shift): ?Action
    {
        $action = ($this->{$name.'Action'})(['shift' => $shift->id]);

        return $action->isVisible() ? $action : null;
    }

    protected function getViewData(): array
    {
        return ['shifts' => self::shifts()];
    }
}
