<?php

return [

    // Where "Go Premium" sends its email. Until this is set, the button says Premium is not open yet.
    'premium_email' => env('JOINR_PREMIUM_EMAIL') ?: null,

    // Whether a host can add a place that is not on the list. Off, a host emails us the spot and we add it.
    'allow_unlisted_places' => env('JOINR_ALLOW_UNLISTED_PLACES', true),

];
