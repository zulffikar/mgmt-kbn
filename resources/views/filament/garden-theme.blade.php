{{-- Garden theme: soft green page, tinted headers, colored member avatars. Light mode only; dark mode stays as Filament draws it. --}}
<style>
    html:not(.dark) body.fi-body,
    html:not(.dark) .fi-body.fi-body-has-navigation { background: #f3f7f2; }
    html:not(.dark) .fi-topbar > nav,
    html:not(.dark) .fi-topbar { background: #f0fdf4; }
    html:not(.dark) .fi-section-header,
    html:not(.dark) .fi-ta-header { background: var(--primary-50); }
    html:not(.dark) .fi-bottom-nav { background: #fbfdfb; }

    /* Members: round initials, one color per family. */
    .kbn-avatar {
        width: 2.25rem; height: 2.25rem; flex: none;
        border-radius: 9999px;
        display: flex; align-items: center; justify-content: center;
    }
    .kbn-avatar .fi-ta-text-item-label { color: #1f2937; }
    /* Badges wrap under each other instead of running off the row. */
    .fi-ta-record:has(.kbn-avatar) .fi-ta-split > * { min-width: 0; }
    .kbn-badges.fi-ta-text { max-width: 7.5rem; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .25rem; }
    .kbn-badges .fi-badge { flex: none; }
</style>
