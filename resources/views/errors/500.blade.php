@include('errors.layout', [
    'code' => '500',
    'title' => 'Server Error',
    'headline' => 'Something went wrong on our side',
    'message' => 'An unexpected error interrupted this request. No changes were saved — everything is as it was.',
    'hint' => 'Please try again in a moment or contact your platform administrator if the issue repeats.',
    'tone' => 'danger',
])
