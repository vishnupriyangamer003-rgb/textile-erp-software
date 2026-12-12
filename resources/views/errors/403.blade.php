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
