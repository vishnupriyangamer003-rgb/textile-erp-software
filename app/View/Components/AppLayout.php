<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class AppLayout extends Component
{
    public function __construct(
        public ?string $title = null,
    ) {}

    /**
     * Sidebar navigation with permission filtering applied (config/navigation.php).
     * Empty groups are dropped entirely so a viewer never sees blank sections.
     *
     * @return array<int, array{label: string, items: array<int, array<string, mixed>>}>
     */
    public function navGroups(): array
    {
        $user = auth()->user();

        return collect(config('navigation'))
            ->map(function (array $group, $index) use ($user) {
                $items = collect($group['items'])
                    ->filter(fn (array $item) => blank($item['permission'] ?? null) || $user?->can($item['permission']))
                    ->values();

                if ($items->isEmpty()) {
                    return null;
                }

                return [
                    'label' => $group['label'],
                    'items' => $items->all(),
                    'order' => $index,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function render(): View
    {
        return view('layouts.app', [
            'navGroups' => $this->navGroups(),
        ]);
    }
}
