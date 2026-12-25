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
    $rawMessage = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $safeMessage = ($rawMessage !== '' && ! str_contains($rawMessage, 'SQLSTATE'))
        ? $rawMessage
        : 'You do not have permission to view or change this resource, or this module is currently restricted for your company.';
@endphp

@include('errors.layout', [
    'code' => '403',
    'title' => 'Access Denied',
    'headline' => 'You cannot open or change this page',
    'message' => $safeMessage,
    'hint' => 'If you need access for your shift or role, ask your Company Administrator or Super-Admin.',
    'tone' => 'danger',
])
