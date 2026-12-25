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
    'title' => 'Maintenance Mode',
    'headline' => 'Scheduled maintenance in progress',
    'message' => 'TextileERP is temporarily offline for a quick system update or database backup.',
    'hint' => 'Please refresh in a few minutes — your data and sessions remain safe.',
    'tone' => 'warning',
])
