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
<x-app-layout title="Suppliers">
    @include('masters.partials.party-index', ['party' => [
        'title' => 'Suppliers',
        'subtitle' => 'Vendors you buy fibre, yarn, dyes, chemicals and machinery spares from.',
        'routeBase' => 'masters.suppliers',
        'singular' => 'supplier',
        'items' => $suppliers,
        'icon' => 'cart',
        'emptyTitle' => 'No suppliers yet',
        'emptyBody' => 'Suppliers are referenced by purchase orders and GRN in the purchase module.',
        'emptyAction' => 'New supplier',
    ]])
</x-app-layout>
