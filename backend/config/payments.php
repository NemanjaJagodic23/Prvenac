<?php

return [
    /*
    | Simulirano plaćanje: oglas se aktivira odmah, bez naplate.
    | Dozvoljeno samo za lokalni razvoj i testiranje. U produkciji mora biti
    | false dok se ne poveže pravi platni sistem — inače svako može besplatno
    | da aktivira (i sponzoriše) oglas pozivom API-ja.
    */
    'simulate' => (bool) env('PAYMENT_SIMULATION', false),
];
