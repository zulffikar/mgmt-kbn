<x-filament-panels::page>
    <x-filament::section heading="Scan to open the app" :description="$this->getTarget()">
        <style>.kbn-qr svg { width: 100%; height: auto; display: block; }</style>
        <div class="kbn-qr" style="max-width: 280px; margin: 0 auto; background: #fff; padding: 12px; border-radius: 8px">
            {!! $this->getSvg() !!}
        </div>
    </x-filament::section>

    <x-filament::section heading="How it works">
        <ul style="list-style: disc; padding-left: 1.25rem; line-height: 1.7">
            <li>The code only holds the address above. It carries no password, so anyone who scans it still has to sign in.</li>
            <li>The first time, a member signs in on their phone. “Remember me” is ticked by default, so the phone stays signed in for months.</li>
            <li>After that, scanning opens the dashboard straight away. A member on duty today sees a pop-up with their shift and a Fill report button.</li>
            <li>The address never changes, so one printed poster is enough.</li>
        </ul>
    </x-filament::section>
</x-filament-panels::page>
