{{-- Compact list rows (Schedule, Today, My next shifts): the action sits beside the row, not under it, also on a phone. --}}
<style>
    .fi-ta-record-content-ctn:has(.fi-ta-split) { flex-direction: row; align-items: center; column-gap: .5rem; row-gap: 0; padding-block: .5rem; }
    .fi-ta-record-content-ctn:has(.fi-ta-split) > .fi-ta-record-content-ctn,
    .fi-ta-record-content-ctn:has(.fi-ta-split) > :nth-child(1) { min-width: 0; }
    .fi-ta-record-content-ctn:has(.fi-ta-split) .fi-ta-actions { flex-shrink: 0; flex-wrap: nowrap; padding-inline: 0 .75rem; }
    .fi-ta-record-content-ctn:has(.fi-ta-split) .fi-ta-record-content { padding-block: 0; }

    /* Egg numbers: three small tiles in one row. */
    .fi-wi-stats-overview .fi-grid { gap: .5rem; }
    .fi-wi-stats-overview-stat { padding: .625rem .75rem; }
    .fi-wi-stats-overview-stat-content { row-gap: .125rem; }
    .fi-wi-stats-overview-stat-value { font-size: 1.5rem; line-height: 2rem; }
    .fi-wi-stats-overview-stat-label, .fi-wi-stats-overview-stat-description { font-size: .6875rem; line-height: 1rem; }

    /* Empty lists take a short strip instead of a big card. */
    .fi-ta-empty-state { padding-block: 1.25rem; }
    .fi-ta-empty-state-icon-bg { display: none; }
    .fi-ta-empty-state-heading { font-size: .875rem; }
</style>
