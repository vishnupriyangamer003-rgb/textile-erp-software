@include('errors.layout', [
    'code' => '429',
    'title' => 'Too Many Requests',
    'headline' => 'Slow down for a moment',
    'message' => 'Too many requests or sign-in attempts were sent in a short window.',
    'hint' => 'Wait a minute before trying again.',
    'tone' => 'warning',
])
