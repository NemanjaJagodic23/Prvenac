<?php

return [
    /*
    | Simulated payment: the ad is activated immediately, without charging.
    | Allowed only for local development and testing. In production it is always
    | off (even if PAYMENT_SIMULATION=true) until a real payment system is
    | connected — otherwise anyone could activate (and sponsor) an ad for free
    | by calling the API.
    */
    'simulate' => env('APP_ENV') !== 'production'
        && (bool) env('PAYMENT_SIMULATION', false),
];
