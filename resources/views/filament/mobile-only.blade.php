{{-- Forces the phone layout on wide screens (FORCE_MOBILE_VIEW). Only the wide-screen rules are overridden. --}}
<style>
    @media (min-width: 1024px) {
        html { background: #e7e5e4; }

        /* One phone-sized column in the middle of the screen. */
        .fi-body.fi-body-has-navigation {
            max-width: 480px;
            margin-inline: auto;
            min-height: 100dvh;
            background: var(--gray-50);
            box-shadow: 0 0 0 1px rgba(0, 0, 0, .06), 0 10px 40px rgba(0, 0, 0, .12);
        }
        .fi-body.fi-body-has-navigation .fi-main { padding-inline: 1rem; max-width: 100%; }
        .fi-body.fi-body-has-navigation .fi-topbar { padding-inline: .75rem; }

        /* Sidebar as the drawer that the "More" button opens. */
        .fi-body.fi-body-has-navigation .fi-sidebar {
            position: fixed !important;
            inset-inline-start: max(0px, calc(50% - 240px));
            width: min(20rem, 100vw);
            background: #fff;
            visibility: hidden;
            z-index: 40;
        }
        .fi-body.fi-body-has-navigation .fi-sidebar.fi-sidebar-open { visibility: visible; }
        .fi-body.fi-body-has-navigation .fi-sidebar-close-overlay { display: block; }
        .fi-body.fi-body-has-navigation .fi-sidebar:not(.fi-sidebar-open) ~ .fi-sidebar-close-overlay { display: none; }
        .fi-body.fi-body-has-navigation .fi-topbar-open-sidebar-btn,
        .fi-body.fi-body-has-navigation .fi-layout-sidebar-toggle-btn-ctn { display: none !important; }

        /* Dashboard widgets: one per row, like on a phone. */
        .fi-body.fi-body-has-navigation .fi-wi-widget { grid-column: 1 / -1 !important; }

        /* Bottom navigation, always visible and as wide as the column. */
        body.fi-body .fi-bottom-nav {
            display: flex !important;
            left: 50% !important;
            right: auto !important;
            width: min(100%, 480px) !important;
            translate: -50% 0;
        }
        body.fi-body .fi-main { padding-bottom: calc(4rem + env(safe-area-inset-bottom, 0px)) !important; }
    }
</style>
<script>
    // A wide screen starts with the sidebar open; as a phone layout it should start closed.
    document.addEventListener('alpine:initialized', () => {
        if (window.innerWidth >= 1024 && window.Alpine?.store('sidebar')?.isOpen) {
            window.Alpine.store('sidebar').close();
        }
    });
</script>
