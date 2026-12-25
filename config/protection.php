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
    'owner' => [
        'name' => 'Vishnupriyan R',
        'email' => 'vishnupriyanrenganathan@gmail.com',
        'mobile' => '+91 9629760070',
        'website' => 'https://vishnupriyanweb.free.nf/',
        'year' => 2026,
    ],

    /*
    |--------------------------------------------------------------------------
    | Browser & Response Source-Protection Toggles
    |--------------------------------------------------------------------------
    | Toggle individual client-side anti-inspection and cache protections
    | without editing multiple layout or JavaScript files.
    */
    'right_click_protection' => (bool) env('RIGHT_CLICK_PROTECTION', true),
    'devtools_shortcut_protection' => (bool) env('DEVTOOLS_SHORTCUT_PROTECTION', true),
    'devtools_detection' => (bool) env('DEVTOOLS_DETECTION', true),
    'text_selection_protection' => (bool) env('TEXT_SELECTION_PROTECTION', true),
    'image_drag_protection' => (bool) env('IMAGE_DRAG_PROTECTION', true),
    'sensitive_response_cache_protection' => (bool) env('SENSITIVE_RESPONSE_CACHE_PROTECTION', true),
];
