<?php

namespace App\Filament\Pages;

use App\Filament\Actions\OnboardingAction;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\On;

/**
 * The dashboard, with a pop-up that tells a member about their shifts today.
 * Opening the app (for example by scanning the QR code at the coop) lands here.
 */
class Dashboard extends BaseDashboard
{
    private const SEEN_KEY = 'duty_popup_seen';

    private const ONBOARDING_SEEN_KEY = 'onboarding_shown';

    public function mount(): void
    {
        // First visit: set up the account before anything else. It shows once per login session.
        if (OnboardingAction::isDue(auth()->user()) && ! session(self::ONBOARDING_SEEN_KEY)) {
            session()->put(self::ONBOARDING_SEEN_KEY, true);
            $this->mountAction('onboarding');

            return;
        }

        // Once per shift and login session, so it does not nag on every page load.
        $unseen = $this->dutyShifts()->reject(fn (Shift $shift) => in_array($shift->id, session(self::SEEN_KEY, [])));

        if ($unseen->isNotEmpty()) {
            session()->put(self::SEEN_KEY, [...session(self::SEEN_KEY, []), ...$unseen->pluck('id')]);
            $this->mountAction('dutyToday');
        }
    }

    /** My shifts today that still have no report. */
    private function dutyShifts(): Collection
    {
        return Shift::openForChanges()
            ->whereDate('date', today())
            ->where(fn ($q) => $q->where('assigned_user_id', auth()->id())->orWhere('backup_user_id', auth()->id()))
            ->whereDoesntHave('report')
            ->chronological()
            ->get();
    }

    /** The banner's "Set up" button opens the same set-up form. */
    #[On('open-account-setup')]
    public function openAccountSetup(): void
    {
        $this->mountAction('onboarding');
    }

    public function onboardingAction(): Action
    {
        return OnboardingAction::make();
    }

    public function dutyTodayAction(): Action
    {
        $shifts = $this->dutyShifts();
        $reportable = $shifts->first(fn (Shift $shift) => ShiftsTable::reportUrl($shift) !== null);

        return Action::make('dutyToday')
            ->modalHeading('You are on duty today')
            ->modalIcon('heroicon-o-bell-alert')
            ->modalDescription(new HtmlString(
                $shifts->map(fn (Shift $shift) => '<strong>'.e($shift->session->getLabel()).' shift</strong>, '
                    .substr($shift->starts_at, 0, 5).'–'.substr($shift->ends_at, 0, 5)
                    .' ('.e($shift->status()->getLabel()).')')
                    ->join('<br>')
                .'<br><br>Feed and water the chickens. Water the plants and wash the feeders when needed. Then fill in the report with the eggs collected.'
            ))
            ->modalSubmitAction($reportable
                ? fn (Action $action) => $action->label('Fill report')->url(ShiftsTable::reportUrl($reportable))
                : false)
            ->modalCancelActionLabel($reportable ? 'Later' : 'OK')
            ->modalWidth('md');
    }
}
