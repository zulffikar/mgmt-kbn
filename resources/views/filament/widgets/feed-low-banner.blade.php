<x-filament-widgets::widget>
    <div style="display: flex; align-items: center; gap: .75rem; border: 1px solid var(--danger-300); background: var(--danger-50); border-radius: .75rem; padding: .75rem 1rem;">
        <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 600;">Feed is running low</div>
            <div style="font-size: .8125rem; color: var(--gray-600);">
                @if ($forecast['daysLeft'] > 0)
                    The feed in use is expected to run out around {{ $forecast['endsOn']->format('D, j M') }}, about {{ $forecast['daysLeft'] }} {{ $forecast['daysLeft'] === 1 ? 'day' : 'days' }} from now.
                @else
                    The feed in use should be about used up. Time to buy the next lot.
                @endif
            </div>
        </div>
        <x-filament::button size="sm" tag="a" :href="$url">Feed</x-filament::button>
    </div>
</x-filament-widgets::widget>
