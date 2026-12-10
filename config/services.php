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

    /*
    | Historical exchange rates per day, used to convert purchases in another currency to euros.
    | The key is sent in the apikey header, so it never shows up in a URL or an access log.
    */
    'freecurrency' => [
        'base_url' => env('FREECURRENCY_BASE_URL', 'https://api.freecurrencyapi.com/v1'),
        'api_key' => env('FREECURRENCY_API_KEY', ''),
        'timeout' => (int) env('FREECURRENCY_TIMEOUT', 10),
    ],

    /*
    | Autorola has no public API. The integration talks to the API behind the Autorola web app,
    | at most one request per two seconds, and it sends the header the web app sends to say which
    | Autorola site it belongs to.
    */
    'autorola' => [
        'api_url' => env('AUTOROLA_API_URL', 'https://mobilebidding.mp.autorolaapis.com'),
        'trade_service_url' => env('AUTOROLA_TRADE_SERVICE_URL', 'https://tradeservice.autorola.com'),
        'vehicle_description_url' => env('AUTOROLA_VEHICLE_DESCRIPTION_URL', 'https://vehicledescription.autorola.com'),
        'locale' => env('AUTOROLA_LOCALE', 'en_GB_d3'),
        'history_start' => env('AUTOROLA_HISTORY_START', '2024-07-25'),
        'import_delay_minutes' => (int) env('AUTOROLA_IMPORT_DELAY_MINUTES', 1),
        'import_delay_max_minutes' => (int) env('AUTOROLA_IMPORT_DELAY_MAX_MINUTES', 3),
        'app_host' => env('AUTOROLA_APP_HOST', 'www.autorola.nl'),
        'username' => env('AUTOROLA_USERNAME', ''),
        'password' => env('AUTOROLA_PASSWORD', ''),
        'timeout' => (int) env('AUTOROLA_TIMEOUT', 15),
        'min_request_interval_ms' => (int) env('AUTOROLA_MIN_REQUEST_INTERVAL_MS', 2000),
        'user_agent' => env(
            'AUTOROLA_USER_AGENT',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36',
        ),
    ],

];
