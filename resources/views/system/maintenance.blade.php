@include('errors.layout', [
    'code' => '503',
    'title' => 'Scheduled Maintenance',
    'headline' => 'System maintenance in progress',
    'message' => 'TextileERP is undergoing scheduled maintenance or backup verification and will be back shortly.',
    'hint' => 'Your saved inventory, production orders, and session data remain intact.',
    'tone' => 'warning',
])
