@include('errors.layout', [
    'code' => '419',
    'title' => 'Session Expired',
    'headline' => 'Your form session timed out',
    'message' => 'For security, your session token expired while the page sat idle.',
    'hint' => 'Return to the previous page, refresh once, and submit again.',
    'tone' => 'warning',
])
