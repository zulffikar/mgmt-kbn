<x-filament-panels::page>
    @php
        ['state' => $state, 'shift' => $shift] = $this->situation();
        $today = $this->today();
    @endphp

    <x-filament::section>
        @switch($state)
            @case('now')
                <div class="kbn-duty-kicker">{{ $shift->hasStarted() && now()->gte($shift->endsAt()) ? 'Your shift ended without a report' : 'Your shift is running now' }}</div>
                <div class="kbn-duty-big">{{ $shift->session->getLabel() }}, {{ $shift->date->format('D j M') }}</div>
                <div class="kbn-duty-muted">{{ $shift->timeRange() }} · Bismillah, start with a prayer.</div>
                <div class="kbn-duty-actions">
                    <x-filament::button tag="a" :href="\App\Filament\Resources\Shifts\Tables\ShiftsTable::reportUrl($shift)" icon="heroicon-o-pencil-square">Fill in the report</x-filament::button>
                </div>
                @break

            @case('later')
                <div class="kbn-duty-kicker">Your shift today</div>
                <div class="kbn-duty-big">{{ $shift->session->getLabel() }}, starts {{ substr($shift->starts_at, 0, 5) }}</div>
                <div class="kbn-duty-muted">{{ $shift->startsAt()->diffForHumans() }} · {{ $shift->timeRange() }}</div>
                <div class="kbn-duty-muted">Tasks: {{ \App\Models\Task::active()->get()->map(fn ($t) => $t->name.($t->is_required ? '' : ' (optional)'))->join(', ') }}</div>
                <div class="kbn-duty-actions">
                    {{ $this->shiftAction('requestBackup', $shift) }}
                    {{ $this->shiftAction('cancelBackupRequest', $shift) }}
                </div>
                @break

            @case('next')
                <div class="kbn-duty-kicker">No shift for you today</div>
                <div class="kbn-duty-big">Next: {{ $shift->date->format('D j M') }}, {{ $shift->session->getLabel() }}</div>
                <div class="kbn-duty-muted">{{ $shift->timeRange() }} · in {{ (int) today()->diffInDays($shift->date) }} {{ (int) today()->diffInDays($shift->date) === 1 ? 'day' : 'days' }}</div>
                <div class="kbn-duty-actions">
                    <x-filament::button tag="a" :href="\App\Filament\Resources\Shifts\ShiftResource::getUrl('index')" color="gray" outlined size="sm" icon="heroicon-o-arrows-right-left">Swap</x-filament::button>
                    @if ($url = $this->calendarUrl($shift))
                        <x-filament::button tag="a" :href="$url" color="gray" outlined size="sm" icon="heroicon-o-calendar-days">Add to calendar</x-filament::button>
                    @endif
                    {{ $this->shiftAction('requestBackup', $shift) }}
                    {{ $this->shiftAction('cancelBackupRequest', $shift) }}
                </div>
                @break

            @default
                <div class="kbn-duty-kicker">{{ auth()->user()->on_schedule ? 'No upcoming shifts for you yet' : 'You are not on the schedule' }}</div>
                <div class="kbn-duty-big">Help out today</div>
                <div class="kbn-duty-muted">Remind or cover the shifts below when needed.</div>
        @endswitch
    </x-filament::section>

    <x-filament::section heading="On duty today" compact>
        @forelse ($today as $row)
            <div wire:key="today-{{ $row->id }}" class="kbn-duty-row">
                <div style="flex: 1; min-width: 0;">
                    <div>{{ $row->session->getLabel() }} · {{ $row->timeRange() }}</div>
                    <div class="kbn-duty-muted">
                        {{ $row->assigned_user_id === auth()->id() ? 'You' : $row->assignedUser->display_name }}@if ($row->backupUser), backup {{ $row->backup_user_id === auth()->id() ? 'you' : $row->backupUser->display_name }}@endif
                    </div>
                </div>
                @if ($badge = \App\Filament\Resources\Shifts\Tables\ShiftRow::badge($row))
                    <x-filament::badge :color="['Done' => 'success', 'Covered' => 'warning', 'Missed' => 'danger', 'Needs backup' => 'danger'][$badge] ?? 'gray'">{{ $badge }}</x-filament::badge>
                @endif
                {{ $this->shiftAction('remind', $row) }}
                {{ $this->shiftAction('cover', $row) }}
            </div>
        @empty
            <div class="kbn-duty-muted">No shifts today.</div>
        @endforelse
    </x-filament::section>

    <style>
        .kbn-duty-kicker { font-size: .8125rem; color: var(--gray-500); }
        .kbn-duty-big { font-size: 1.125rem; font-weight: 600; margin-top: .125rem; }
        .kbn-duty-muted { font-size: .8125rem; color: var(--gray-500); margin-top: .25rem; }
        .kbn-duty-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; }
        .kbn-duty-row { display: flex; align-items: center; gap: .5rem; padding: .5rem 0; }
        .kbn-duty-row + .kbn-duty-row { border-top: 1px solid var(--gray-200); }
    </style>
</x-filament-panels::page>
