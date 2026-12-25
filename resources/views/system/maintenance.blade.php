{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
@include('errors.layout', [
    'code' => '503',
    'title' => 'Scheduled Maintenance',
    'headline' => 'System maintenance in progress',
    'message' => 'TextileERP is undergoing scheduled maintenance or backup verification and will be back shortly.',
    'hint' => 'Your saved inventory, production orders, and session data remain intact.',
    'tone' => 'warning',
])
