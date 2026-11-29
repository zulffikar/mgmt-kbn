<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="{ state: $wire.$entangle('{{ $getStatePath() }}', false) }" class="kbn-eggs">
        <button type="button" class="kbn-step" aria-label="One less egg"
            x-on:click="state = Math.max(0, (parseInt(state, 10) || 0) - 1)">−</button>
        <label class="kbn-eggs-num">
            <input type="text" inputmode="numeric" pattern="[0-9]*" aria-label="Eggs collected" x-model="state"
                x-on:focus="$el.select()"
                x-on:change="state = Math.max(0, Math.min(1000, parseInt(state, 10) || 0))">
            <span>eggs collected</span>
        </label>
        <button type="button" class="kbn-step" aria-label="One more egg"
            x-on:click="state = Math.min(1000, (parseInt(state, 10) || 0) + 1)">+</button>
    </div>
</x-dynamic-component>
