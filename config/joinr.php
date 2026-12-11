<?php

return [

    // Where "Go Premium" sends its email. Set JOINR_PREMIUM_EMAIL to use another address; with none at all the button says Premium is not open yet.
    'premium_email' => env('JOINR_PREMIUM_EMAIL') ?: 'admin@joinr.ph',

    // Where Privacy and Terms tell people to write. Set JOINR_CONTACT_EMAIL to use another address.
    'contact_email' => env('JOINR_CONTACT_EMAIL') ?: 'admin@joinr.ph',

    // How many places a free host can list trips to at a time. Premium has no limit.
    'free_places' => (int) env('JOINR_FREE_PLACES', 5),

    // Whether a host can add a place that is not on the list. Off, a host emails us the spot and we add it.
    'allow_unlisted_places' => env('JOINR_ALLOW_UNLISTED_PLACES', true),

];
