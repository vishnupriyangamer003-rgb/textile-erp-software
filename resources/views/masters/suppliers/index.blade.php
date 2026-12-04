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
