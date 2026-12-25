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
    'code' => '429',
    'title' => 'Too Many Requests',
    'headline' => 'Slow down for a moment',
    'message' => 'Too many requests or sign-in attempts were sent in a short window.',
    'hint' => 'Wait a minute before trying again.',
    'tone' => 'warning',
])
