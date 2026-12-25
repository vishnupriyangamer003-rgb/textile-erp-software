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
@php
    $protectionFlags = [
        'rightClickProtection' => (bool) config('protection.right_click_protection', true),
        'devtoolsShortcutProtection' => (bool) config('protection.devtools_shortcut_protection', true),
        'devtoolsDetection' => (bool) config('protection.devtools_detection', true),
        'textSelectionProtection' => (bool) config('protection.text_selection_protection', true),
        'imageDragProtection' => (bool) config('protection.image_drag_protection', true),
    ];
@endphp
<script>
    window.__ERP_PROTECTION__ = {{ \Illuminate\Support\Js::from($protectionFlags) }};
</script>
