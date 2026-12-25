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
<x-app-layout title="Customers">
    @include('masters.partials.party-index', ['party' => [
        'title' => 'Customers',
        'subtitle' => 'Buyers of your fabric, yarn and made-ups — referenced by sales orders and dispatch.',
        'routeBase' => 'masters.customers',
        'singular' => 'customer',
        'items' => $customers,
        'icon' => 'receipt',
        'emptyTitle' => 'No customers yet',
        'emptyBody' => 'Customers are referenced by sales orders and dispatch in the sales module.',
        'emptyAction' => 'New customer',
    ]])
</x-app-layout>
