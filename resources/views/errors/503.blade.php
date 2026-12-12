@include('errors.layout', [
    'code' => '503',
    'title' => 'Maintenance Mode',
    'headline' => 'Scheduled maintenance in progress',
    'message' => 'TextileERP is temporarily offline for a quick system update or database backup.',
    'hint' => 'Please refresh in a few minutes — your data and sessions remain safe.',
    'tone' => 'warning',
])
