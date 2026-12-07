<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Start of the books
    |--------------------------------------------------------------------------
    |
    | Opening balances are booked on this date; nothing before it is accepted.
    |
    */

    'start_date' => '2026-11-25',

    /*
    |--------------------------------------------------------------------------
    | Exchange rates
    |--------------------------------------------------------------------------
    |
    | European Central Bank rates for invoices in another currency than euros.
    |
    */

    'exchange_rate_url' => 'https://api.frankfurter.dev/v1',

];
