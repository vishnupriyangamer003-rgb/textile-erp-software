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
    'code' => '500',
    'title' => 'Server Error',
    'headline' => 'Something went wrong on our side',
    'message' => 'An unexpected error interrupted this request. No changes were saved — everything is as it was.',
    'hint' => 'Please try again in a moment or contact your platform administrator if the issue repeats.',
    'tone' => 'danger',
])
