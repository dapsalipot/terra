<?php

return [

    // Where "Go Premium" sends its email. Until this is set, the button says Premium is not open yet.
    'premium_email' => env('JOINR_PREMIUM_EMAIL') ?: null,

    // Where Privacy and Terms tell people to write. Falls back to the Premium address; with neither set, the pages leave the address out.
    'contact_email' => env('JOINR_CONTACT_EMAIL') ?: null,

    // How many places a free host can list trips to at a time. Premium has no limit.
    'free_places' => (int) env('JOINR_FREE_PLACES', 5),

    // Whether a host can add a place that is not on the list. Off, a host emails us the spot and we add it.
    'allow_unlisted_places' => env('JOINR_ALLOW_UNLISTED_PLACES', true),

];
