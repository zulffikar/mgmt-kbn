<x-filament-widgets::widget>
    <div style="display: flex; align-items: center; gap: .75rem; border: 1px solid var(--primary-300); background: var(--primary-50); border-radius: .75rem; padding: .75rem 1rem;">
        <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 600;">Set up your account</div>
            <div style="font-size: .8125rem; color: var(--gray-600);">
                @if ($this->hasPlaceholderEmail())
                    You are not receiving emails yet. Add your real email and choose your own password to get your schedule, reminders, and swap requests.
                @else
                    Choose your own password and confirm your email so you receive your schedule, reminders, and swap requests.
                @endif
            </div>
        </div>
        <x-filament::button size="sm" type="button" x-on:click="$dispatch('open-account-setup')">Set up</x-filament::button>
    </div>
</x-filament-widgets::widget>
