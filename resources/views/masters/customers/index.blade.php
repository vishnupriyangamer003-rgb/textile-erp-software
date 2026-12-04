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
