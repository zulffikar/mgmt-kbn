<x-filament-widgets::widget>
    <x-filament::section heading="Egg batches" description="Each batch is one round of handing eggs to the members.">
        <style>
            .kbn-batch { border: 1px solid var(--gray-200); border-radius: .75rem; background: #fff; }
            .kbn-batch + .kbn-batch { margin-top: .5rem; }
            .kbn-batch > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: .5rem; padding: .75rem 1rem; }
            .kbn-batch > summary::-webkit-details-marker { display: none; }
            .kbn-batch-title { font-weight: 600; }
            .kbn-batch-sub { font-size: .75rem; color: var(--gray-500); }
            .kbn-batch-count { margin-left: auto; font-size: .75rem; padding: .125rem .5rem; border-radius: 9999px; background: var(--gray-100); color: var(--gray-700); white-space: nowrap; }
            .kbn-batch-count.is-done { background: var(--success-50); color: var(--success-700); }
            .kbn-roster { border-top: 1px solid var(--gray-200); }
            .kbn-roster-row { display: flex; align-items: center; gap: .5rem; padding: .5rem 1rem; font-size: .875rem; }
            .kbn-roster-row + .kbn-roster-row { border-top: 1px solid var(--gray-100); }
            .kbn-roster-row .name { flex: 1; min-width: 0; }
            .kbn-roster-row .got { color: var(--success-700); font-weight: 500; white-space: nowrap; }
            .kbn-roster-row .not-yet { color: var(--gray-400); white-space: nowrap; }
            .kbn-roster-row svg { width: 1.125rem; height: 1.125rem; flex: none; }
            .kbn-roster-row.is-tappable { cursor: pointer; min-height: 2.75rem; }
            .kbn-roster-row.is-tappable:active { background: var(--gray-50); }
            .kbn-note { padding: .5rem 1rem; font-size: .8125rem; color: var(--gray-500); }
        </style>

        @forelse ($batches as $row)
            @php($batch = $row['batch'])
            <details class="kbn-batch" @if ($batch->id === $currentId) open @endif>
                <summary>
                    <div>
                        <div class="kbn-batch-title">{{ $batch->label() }}@if ($batch->id === $currentId) · running @endif</div>
                        <div class="kbn-batch-sub">{{ $batch->started_on->format('D, j M Y') }}@if ($batch->note) · {{ $batch->note }}@endif</div>
                    </div>
                    <span class="kbn-batch-count @if ($row['received'] + $row['skipped'] === $row['roster']->count()) is-done @endif">
                        @if ($batch->is_archive)
                            earlier round · all received
                        @else
                            {{ $row['received'] }} of {{ $row['roster']->count() }} received @if ($row['skipped'] > 0)· {{ $row['skipped'] }} skipped @endif
                        @endif
                    </span>
                </summary>
                @if ($batch->is_archive)
                    <p class="kbn-note kbn-roster">From before the app: every member received eggs in this round. The number of eggs per member was not recorded.</p>
                @else
                    <div class="kbn-roster">
                        @foreach ($row['roster'] as $member)
                            <div class="kbn-roster-row @if ($canEdit) is-tappable @endif"
                                @if ($canEdit)
                                    role="button" tabindex="0"
                                    wire:click="mountAction('giveEggs', { batch: {{ $batch->id }}, user: {{ $member['user']->id }} })"
                                    wire:keydown.enter="mountAction('giveEggs', { batch: {{ $batch->id }}, user: {{ $member['user']->id }} })"
                                @endif
                            >
                                @if ($member['received'])
                                    <x-filament::icon icon="heroicon-m-check-circle" style="color: var(--success-600)" />
                                @elseif ($member['skipped'])
                                    <x-filament::icon icon="heroicon-o-minus-circle" style="color: var(--gray-400)" />
                                @else
                                    <x-filament::icon icon="heroicon-o-clock" style="color: var(--gray-400)" />
                                @endif
                                <span class="name">{{ $member['user']->display_name }}</span>
                                @if ($member['received'])
                                    <span class="got">{{ $member['eggs'] }} {{ $member['eggs'] === 1 ? 'egg' : 'eggs' }}</span>
                                @elseif ($member['skipped'])
                                    <span class="not-yet">Skipped</span>
                                @else
                                    <span class="not-yet">{{ $canEdit ? 'Tap to fill' : 'Not yet' }}</span>
                                @endif
                                @if ($canEdit)
                                    <x-filament::icon icon="heroicon-m-chevron-right" style="color: var(--gray-400)" />
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </details>
        @empty
            <p class="kbn-note">No batch yet. The first batch starts when eggs are recorded for the first family.</p>
        @endforelse

        @if ($unbatched > 0)
            <p class="kbn-note">{{ $unbatched }} earlier record(s) are not in a batch yet.</p>
        @endif
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
