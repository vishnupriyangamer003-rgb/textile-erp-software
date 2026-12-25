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
    'code' => 'HOLD',
    'title' => 'Company Account Suspended',
    'headline' => 'This company workspace is currently suspended',
    'message' => 'Sign-ins and operational writes have been temporarily paused by the platform administrator.',
    'hint' => 'Contact your Super-Admin to review your account status or request an offboarding data export.',
    'tone' => 'danger',
])
