<x-filament-panels::page wire:poll.10s>
    @php($backups = $this->getBackups())

    <x-filament::section heading="Latest backup" :description="$backups ? $backups[0]['made']->diffForHumans().' · '.$backups[0]['made']->format('D, j M Y H:i') : null">
        @if ($this->error)
            <p style="color: var(--danger-600)">{{ $this->error }}</p>
        @elseif (! $backups)
            <p style="color: var(--danger-600)">No backups yet. Press “Back up now”.</p>
        @elseif ($backups[0]['made']->lt(now()->subDay()))
            <p style="color: var(--danger-600)">The latest backup is more than a day old. Check that the scheduler (cron) and the queue worker are running.</p>
        @else
            <p>Daily backups run automatically at 01:30. Old ones are cleaned up at 01:00.</p>
        @endif
    </x-filament::section>

    @if ($backups)
        <x-filament::section heading="All backups">
            @foreach ($backups as $backup)
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.75rem 0; @if (! $loop->first) border-top: 1px solid rgba(128, 128, 128, 0.25); @endif">
                    <div>
                        <div style="font-weight: 600">{{ $backup['made']->format('D, j M Y H:i') }}</div>
                        <div style="opacity: 0.7; font-size: 0.875rem">{{ $backup['size'] }} · {{ $backup['made']->diffForHumans() }}</div>
                    </div>
                    <x-filament::button color="gray" size="sm" icon="heroicon-o-arrow-down-tray" wire:click="download('{{ $backup['file'] }}')">
                        Download
                    </x-filament::button>
                </div>
            @endforeach
        </x-filament::section>
    @endif
</x-filament-panels::page>
