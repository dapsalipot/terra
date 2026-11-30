<?php

return [

    // Where "Go Premium" sends its email. Until this is set, the button says Premium is not open yet.
    'premium_email' => env('JOINR_PREMIUM_EMAIL') ?: null,

];
