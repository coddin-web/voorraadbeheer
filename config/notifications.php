<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Failure notifications
    |--------------------------------------------------------------------------
    |
    | Where a failure is reported. Every channel is a Laravel notification
    | channel: add its name to FAILURE_NOTIFICATION_CHANNELS, give it a route
    | below and a to<Channel>() method on FailureNotification. The same failure
    | is sent at most once per throttle period; later occurrences are only logged.
    |
    */

    'failure' => [
        'channels' => array_values(array_filter(array_map('trim', explode(',', (string) env('FAILURE_NOTIFICATION_CHANNELS', 'mail'))))),
        'routes' => [
            'mail' => array_values(array_filter(array_map('trim', explode(',', (string) env('FAILURE_NOTIFICATION_MAIL', ''))))),
        ],
        'throttle_minutes' => (int) env('FAILURE_NOTIFICATION_THROTTLE_MINUTES', 60),
    ],

];
