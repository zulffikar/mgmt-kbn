{{-- The bottom bar's middle item (Action) as a raised round button. Items: Home, Schedule, Action, Eggs, More. --}}
<style>
    .fi-bottom-nav > a.fi-bottom-nav-item:nth-of-type(3) {
        color: var(--primary-600);
        font-weight: 600;
    }
    .fi-bottom-nav > a.fi-bottom-nav-item:nth-of-type(3) .fi-bottom-nav-icon-wrapper {
        width: 3.25rem;
        height: 3.25rem;
        margin-top: -1.75rem;
        border-radius: 9999px;
        background: var(--primary-500);
        color: #fff;
        box-shadow: 0 0 0 4px #fff, 0 6px 14px -4px rgb(22 163 74 / .55);
    }
    .dark .fi-bottom-nav > a.fi-bottom-nav-item:nth-of-type(3) .fi-bottom-nav-icon-wrapper {
        box-shadow: 0 0 0 4px var(--gray-900), 0 6px 14px -4px rgb(0 0 0 / .6);
    }
    .fi-bottom-nav > a.fi-bottom-nav-item:nth-of-type(3) .fi-bottom-nav-badge {
        top: -.125rem;
        right: -.125rem;
    }
</style>
