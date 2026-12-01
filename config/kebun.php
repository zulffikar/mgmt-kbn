<?php

return [

    /*
    | Title shown before every member's name (Zul becomes "Pak Zul"). It is only a display
    | setting: stored names stay as typed. Set MEMBER_TITLE= (empty) to show plain names.
    */
    'member_title' => env('MEMBER_TITLE', 'Pak'),

    /*
    | Addresses that only stand in for a real one (the seeded members). The first-login pop-up
    | asks for a real address and refuses these.
    */
    'placeholder_email_domain' => env('PLACEHOLDER_EMAIL_DOMAIN', 'kebunkomunal.com'),

    /*
    | The list of app updates that the admins read under What's new.
    */
    'changelog_path' => resource_path('changelog.md'),

    /*
    | Every email the app sends is copied (CC) to this address, for the developer to check and test
    | delivery. Empty means no copy. Members see this address in the CC line.
    */
    'mail_cc' => env('MAIL_CC_ADDRESS'),

    /*
    | The address inside the printed QR code. It is fixed on purpose (not taken from the page
    | the admin happens to open), so the code is the same whether it is printed locally or live.
    */
    'qr_url' => env('QR_URL', 'https://kk.kebunkomunal.com'),

    /*
    | Always show the phone layout (one narrow column, bottom navigation, sidebar as a drawer),
    | also on a laptop or desktop. Set FORCE_MOBILE_VIEW=false to get the normal wide layout back.
    */
    'force_mobile' => (bool) env('FORCE_MOBILE_VIEW', true),

];
