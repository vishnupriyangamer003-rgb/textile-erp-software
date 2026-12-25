<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

return [
    // Toggled per-environment via DEMO_MODE in .env. Drives the public showcase
    // banner on the login screen and the one-time `php artisan demo:seed` guard.
    'enabled' => env('DEMO_MODE', false),

    // Automatically resets demo data back to the default seed when the date changes.
    'daily_reset' => env('DEMO_DAILY_RESET', true),

    // Shown on the login screen's demo banner when enabled.
    'release_version' => env('DEMO_RELEASE_VERSION', 'v1.0.0'),
    'portfolio_url' => env('DEMO_PORTFOLIO_URL'),
];
