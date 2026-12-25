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
    'code' => '401',
    'title' => 'Sign-In Required',
    'headline' => 'Please sign in to continue',
    'message' => 'Your account needs to be authenticated before opening this page.',
    'hint' => 'Sign in with your company credentials and try again.',
    'tone' => 'warning',
])
