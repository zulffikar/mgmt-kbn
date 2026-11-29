{{-- Top of the shift report: which shift this is, plus the styles for the report form. --}}
<style>
    .kbn-banner { display: flex; align-items: center; gap: .75rem; border-radius: .75rem; padding: .75rem 1rem;
        background: var(--primary-50); border: 1px solid var(--primary-200); }
    .kbn-banner-title { font-weight: 600; font-size: 1rem; }
    .kbn-banner-sub { font-size: .8125rem; color: var(--gray-600); }
    .kbn-banner-warn { background: var(--gray-50); border-color: var(--gray-200); }

    /* Tasks: one big tap target per row, highlighted when ticked. */
    .kbn-tasks .fi-fo-checkbox-list-options { display: grid; gap: .5rem; }
    .kbn-tasks .fi-fo-checkbox-list-option { display: flex; align-items: center; min-height: 3.5rem; margin: 0;
        border: 1px solid var(--gray-200); border-radius: .75rem; background: #fff; padding: .5rem 1rem; cursor: pointer; }
    .kbn-tasks .fi-fo-checkbox-list-option:has(input:checked) { background: var(--primary-50); border-color: var(--primary-400); }
    .kbn-tasks .fi-fo-checkbox-list-option label { display: flex; align-items: center; gap: .75rem; width: 100%; cursor: pointer; font-size: .9375rem; }
    .kbn-tasks input[type=checkbox] { width: 1.75rem; height: 1.75rem; flex: none; border-radius: .5rem; }

    /* Eggs: a big number between a minus and a plus button. */
    .kbn-eggs { display: grid; grid-template-columns: 3.5rem minmax(0, 1fr) 3.5rem; gap: .5rem; align-items: center; }
    .kbn-step { height: 3.5rem; border-radius: .75rem; border: 1px solid var(--gray-300); background: #fff; font-size: 1.75rem; line-height: 1; cursor: pointer; }
    .kbn-step:active { background: var(--gray-100); }
    .kbn-eggs-num { display: grid; justify-items: center; }
    .kbn-eggs-num input { width: 100%; border: 0; background: transparent; text-align: center; font-size: 2.25rem; font-weight: 600; padding: 0; outline: none; }
    .kbn-eggs-num span { font-size: .75rem; color: var(--gray-500); }

    /* Notes: chips that start a note, then the free text. */
    .kbn-chips { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .5rem; }
    .kbn-chip { min-height: 2.5rem; padding: 0 .875rem; border-radius: 1.25rem; border: 1px solid var(--gray-300); background: #fff; font-size: .875rem; cursor: pointer; }
    .kbn-chip[aria-pressed=true] { background: var(--primary-50); border-color: var(--primary-400); }
    .kbn-note { width: 100%; border: 1px solid var(--gray-300); border-radius: .75rem; padding: .625rem .75rem; font-size: .9375rem; background: #fff; }

    /* Tighter spacing on the report pages. */
    .fi-resource-shift-reports:is(.fi-resource-create-record-page, .fi-resource-edit-record-page) .fi-sc-has-gap { gap: .75rem; }
    .fi-resource-shift-reports:is(.fi-resource-create-record-page, .fi-resource-edit-record-page) .fi-page-main,
    .fi-resource-shift-reports:is(.fi-resource-create-record-page, .fi-resource-edit-record-page) .fi-page-content { row-gap: .75rem; }

    /* Submit is a bar above the bottom navigation, always on screen. */
    .fi-resource-shift-reports.fi-resource-create-record-page .fi-page-main { padding-bottom: 5rem; }
    .kbn-submit { position: fixed; top: auto; height: auto; left: 0; right: 0; bottom: calc(4rem + env(safe-area-inset-bottom, 0px)); z-index: 15;
        margin: 0; padding: .75rem 1rem; background: #fff; border-top: 1px solid var(--gray-200); }
    .kbn-submit .fi-ac .fi-btn { width: 100%; justify-content: center; min-height: 3rem; font-size: 1rem; }
    @media (min-width: 1024px) {
        body.fi-body .kbn-submit { left: 50%; right: auto; width: min(100%, 480px); translate: -50% 0; }
    }
</style>

@if ($shift)
    <div class="kbn-banner">
        <div>
            <div class="kbn-banner-title">{{ $shift->session->getLabel() }} shift</div>
            <div class="kbn-banner-sub">
                {{ $shift->date->format('D, j M') }} · {{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }}
                · {{ $shift->assigned_user_id === auth()->id() ? 'yours' : $shift->assignedUser->display_name }}
            </div>
        </div>
    </div>
@else
    <div class="kbn-banner kbn-banner-warn">
        <div class="kbn-banner-sub">No shift of yours is waiting for a report. Pick the shift below.</div>
    </div>
@endif
