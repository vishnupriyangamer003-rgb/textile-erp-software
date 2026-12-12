@include('errors.layout', [
    'code' => 'HOLD',
    'title' => 'Company Account Suspended',
    'headline' => 'This company workspace is currently suspended',
    'message' => 'Sign-ins and operational writes have been temporarily paused by the platform administrator.',
    'hint' => 'Contact your Super-Admin to review your account status or request an offboarding data export.',
    'tone' => 'danger',
])
