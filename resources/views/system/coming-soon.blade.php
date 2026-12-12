@include('errors.layout', [
    'code' => 'SOON',
    'title' => $featureTitle . ' · Coming Soon',
    'headline' => $featureTitle . ' is on the way',
    'message' => 'This capability is scheduled on the roadmap and is not enabled in this workspace yet. All live mill modules, inventory, quality, production, and reports continue operating normally.',
    'hint' => 'Use the sidebar search (/) or return to your Dashboard to access active modules.',
    'tone' => 'brand',
])
