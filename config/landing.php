<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Public landing notice board
    |--------------------------------------------------------------------------
    |
    | The landing page shows a horizontally sliding notice board. Keep the
    | number of notices and the auto-advance speed configurable so the board
    | can be tuned without touching the React component.
    |
    */

    'notice_limit' => (int) env('LANDING_NOTICE_LIMIT', 6),

    // Milliseconds between automatic slides. Manual navigation also resets it.
    'carousel_interval' => (int) env('LANDING_CAROUSEL_INTERVAL', 8000),
];
