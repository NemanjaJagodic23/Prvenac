<?php

return [
    /*
    | Simulirano plaćanje: oglas se aktivira odmah, bez naplate.
    | Dozvoljeno samo za lokalni razvoj i testiranje. U produkciji je uvek
    | isključeno (čak i ako je PAYMENT_SIMULATION=true) dok se ne poveže pravi
    | platni sistem — inače svako može besplatno da aktivira (i sponzoriše)
    | oglas pozivom API-ja.
    */
    'simulate' => env('APP_ENV') !== 'production'
        && (bool) env('PAYMENT_SIMULATION', false),
];
