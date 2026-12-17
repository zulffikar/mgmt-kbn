<x-filament-widgets::widget>
    <div style="border: 1px solid var(--warning-300); background: var(--warning-50); border-radius: .75rem; padding: .75rem 1rem;">
        <div style="font-weight: 600; display: flex; align-items: center; gap: .375rem;">
            <x-filament::icon icon="heroicon-o-question-mark-circle" style="width: 1.125rem; height: 1.125rem; color: var(--warning-600);" />
            {{ $shifts->count() }} {{ $shifts->count() === 1 ? 'shift needs' : 'shifts need' }} a backup
        </div>

        @foreach ($shifts as $shift)
            <div wire:key="needs-backup-{{ $shift->id }}" style="display: flex; align-items: center; gap: .75rem; padding-top: .625rem; @if (! $loop->first) margin-top: .625rem; border-top: 1px solid var(--warning-200); @endif">
                <div style="flex: 1; min-width: 0;">
                    <div style="font-size: .875rem;">{{ $shift->label() }}, {{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }}</div>
                    <div style="font-size: .8125rem; color: var(--gray-600);">
                        {{ $shift->assigned_user_id === auth()->id() ? 'You' : $shift->assignedUser->display_name }}@if ($reason = $shift->backupReason()): {{ $reason }}@endif
                    </div>
                </div>
                <div style="display: flex; gap: .375rem; flex: none;">
                    {{ $this->shiftAction('offerSwap', $shift) }}
                    {{ $this->shiftAction('cover', $shift) }}
                </div>
            </div>
        @endforeach
    </div>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
