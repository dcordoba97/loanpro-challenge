<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Channel simulate-failure switches
    |--------------------------------------------------------------------------
    |
    | Per-channel boolean flags that force the corresponding sender to return
    | a Failed DeliveryResultDto. Used by the fault-tolerance demo and tests
    | to exercise retry / failed-log behavior without touching real delivery
    | code. Defaults to false in all environments.
    |
    */

    'channels' => [

        'sms' => [
            'simulate_failure' => (bool) env('SIMULATE_SMS_FAILURE', false),
        ],

        'email' => [
            'simulate_failure' => (bool) env('SIMULATE_EMAIL_FAILURE', false),
        ],

        'push' => [
            'simulate_failure' => (bool) env('SIMULATE_PUSH_FAILURE', false),
        ],

    ],

];
