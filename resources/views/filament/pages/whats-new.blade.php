<x-filament-panels::page>
    <style>
        .kbn-upd { border: 1px solid var(--gray-200); border-radius: .75rem; background: #fff; padding: .875rem 1rem; }
        .kbn-upd + .kbn-upd { margin-top: .5rem; }
        .kbn-upd-head { display: flex; align-items: center; gap: .5rem; }
        .kbn-upd-title { font-weight: 600; flex: 1; min-width: 0; }
        .kbn-upd-date { font-size: .75rem; color: var(--gray-500); }
        .kbn-upd ul { margin: .5rem 0 0; padding-left: 1.125rem; list-style: disc; font-size: .875rem; color: var(--gray-700); }
        .kbn-upd li + li { margin-top: .25rem; }
        .kbn-upd-new { font-size: .6875rem; padding: .0625rem .5rem; border-radius: 9999px; background: var(--primary-100); color: var(--primary-800); }
        .kbn-upd a.kbn-upd-link { display: inline-block; margin-top: .5rem; font-size: .875rem; color: var(--primary-700); text-decoration: underline; }
    </style>

    @forelse ($entries as $entry)
        <div class="kbn-upd">
            <div class="kbn-upd-head">
                <span class="kbn-upd-title">{{ $entry['title'] }}</span>
                @if ($this->isNew($entry))
                    <span class="kbn-upd-new">New</span>
                @endif
            </div>
            <div class="kbn-upd-date">{{ $entry['at']->translatedFormat('j F Y') }}</div>
            <ul>
                @foreach ($entry['points'] as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
            @if ($entry['link'])
                <a class="kbn-upd-link" href="{{ $entry['link']['url'] }}">{{ $entry['link']['label'] }}</a>
            @endif
        </div>
    @empty
        <p style="color: var(--gray-500)">No updates yet.</p>
    @endforelse
</x-filament-panels::page>
