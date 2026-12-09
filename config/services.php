<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file stores the configuration for the external services the
    | application talks to. Every value can be overridden in the .env file.
    |
    */

    'fuelwatch' => [
        'driver' => env('FUELWATCH_DRIVER', 'static'),
        'base_url' => env('FUELWATCH_BASE_URL', 'https://api.fuelwatch.example/v1'),
        'timeout' => (int) env('FUELWATCH_TIMEOUT', 10),
    ],

];
