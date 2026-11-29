<?php

$production = env('APP_ENV', 'production') === 'production';

return [
    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Start in report-only mode so the browser reports violations without
    | blocking the app. Once the reports are clean, set CSP_REPORT_ONLY=false
    | and recreate the app containers.
    |
    */

    'csp' => [
        'enabled' => filter_var(env('CSP_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'report_only' => filter_var(env('CSP_REPORT_ONLY', true), FILTER_VALIDATE_BOOLEAN),
        'report_uri' => env('CSP_REPORT_URI', '/csp-report'),

        // Browser WebSocket origin used by Reverb/Echo.
        'reverb_ws' => env('CSP_REVERB_WS', $production
            ? 'wss://ws.ppakuthm.com'
            : 'ws://127.0.0.1:8082'),
    ],
];
