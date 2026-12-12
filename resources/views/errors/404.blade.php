@include('errors.layout', [
    'code' => '404',
    'title' => 'Page Not Found',
    'headline' => 'We could not find that page',
    'message' => 'The link you followed may be outdated, moved, or the record may have been removed or placed in Trash.',
    'hint' => 'Check the URL or use the sidebar menu search (/) to jump to your module.',
    'tone' => 'brand',
])
