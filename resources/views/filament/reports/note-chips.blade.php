<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="{
        state: $wire.$entangle('{{ $getStatePath() }}', false),
        chips: @js(collect($chips)->map(fn ($chip) => $chip[1])->all()),
        has(key) { return (this.state ?? '').includes(this.chips[key]) },
        toggle(key) {
            const text = this.chips[key]
            const current = this.state ?? ''
            if (this.has(key)) {
                this.state = current.replace(text, '').replace(/\s{2,}/g, ' ').trim()
            } else {
                this.state = (current.trim() ? current.trim() + ' ' : '') + text + (text.endsWith(':') ? ' ' : '')
            }
            this.$nextTick(() => this.$refs.note.focus())
        },
    }">
        <div class="kbn-chips">
            @foreach ($chips as $key => [$label])
                <button type="button" class="kbn-chip" x-bind:aria-pressed="has('{{ $key }}')" x-on:click="toggle('{{ $key }}')">{{ $label }}</button>
            @endforeach
        </div>
        <textarea x-ref="note" x-model="state" rows="3" class="kbn-note"
            placeholder="Add a note (optional): a sick or dead chicken, repairs needed, plants…"></textarea>
    </div>
</x-dynamic-component>
