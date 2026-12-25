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
    'code' => '419',
    'title' => 'Session Expired',
    'headline' => 'Your form session timed out',
    'message' => 'For security, your session token expired while the page sat idle.',
    'hint' => 'Return to the previous page, refresh once, and submit again.',
    'tone' => 'warning',
])
