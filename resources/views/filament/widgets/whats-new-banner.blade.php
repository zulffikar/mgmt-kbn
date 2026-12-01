<x-filament-widgets::widget>
    <div style="display: flex; align-items: center; gap: .75rem; border: 1px solid var(--info-300); background: var(--info-50); border-radius: .75rem; padding: .75rem 1rem;">
        <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 600;">{{ $updates->count() === 1 ? 'The app was updated' : $updates->count().' app updates' }}</div>
            <div style="font-size: .8125rem; color: var(--gray-600);">{{ $updates->pluck('title')->take(3)->join(', ') }}{{ $updates->count() > 3 ? ' and more' : '' }}</div>
        </div>
        <x-filament::button size="sm" tag="a" :href="$url">See what's new</x-filament::button>
    </div>
</x-filament-widgets::widget>
