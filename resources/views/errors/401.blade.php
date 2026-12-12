@include('errors.layout', [
    'code' => '401',
    'title' => 'Sign-In Required',
    'headline' => 'Please sign in to continue',
    'message' => 'Your account needs to be authenticated before opening this page.',
    'hint' => 'Sign in with your company credentials and try again.',
    'tone' => 'warning',
])
