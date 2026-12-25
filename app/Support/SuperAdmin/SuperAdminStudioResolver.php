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

namespace App\Support\SuperAdmin;

use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomFieldValue;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XTenantBranding;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Cache-backed resolver for per-company Super-Admin Software Studio settings
 * (custom menus, white-label branding, custom fields, and dashboard widgets).
 */
class SuperAdminStudioResolver
{
    /** @var array<int, array<string, mixed>> */
    private array $memory = [];

    /**
     * @return array{
     *     branding: array<string, ?string>,
     *     menus: array<int, array<string, mixed>>,
     *     widgets: array<int, array<string, mixed>>,
     *     fields: array<string, array<int, array<string, mixed>>>,
     * }
     */
    public function forCompany(?int $companyId): array
    {
        $defaults = [
            'branding' => [
                'display_name' => null,
                'tagline' => null,
                'logo_path' => null,
                'primary_color' => null,
                'accent_color' => null,
                'footer_text' => null,
            ],
            'menus' => [],
            'widgets' => [],
            'fields' => [],
        ];

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        if (isset($this->memory[$companyId])) {
            return $this->memory[$companyId];
        }

        $resolved = Cache::remember($this->cacheKey($companyId), now()->addMinutes(10), function () use ($companyId, $defaults): array {
            $connection = config('superadmin.connection');
            if (! Schema::connection($connection)->hasTable('x_custom_menus')) {
                return $defaults;
            }

            $branding = XTenantBranding::query()->where('company_id', $companyId)->first();

            $menus = XCustomMenu::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (XCustomMenu $m): array => [
                    'id' => $m->id,
                    'parent_id' => $m->parent_id,
                    'group_label' => $m->group_label,
                    'label' => $m->label,
                    'icon' => $m->icon ?: 'grid',
                    'target_url' => $m->target_url,
                    'required_permission' => $m->required_permission,
                    'sort_order' => $m->sort_order,
                ])
                ->all();

            $widgets = XDashboardWidget::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (XDashboardWidget $w): array => [
                    'id' => $w->id,
                    'title' => $w->title,
                    'body' => $w->body,
                    'tone' => $w->tone ?: 'info',
                    'link_label' => $w->link_label,
                    'link_url' => $w->link_url,
                    // Phase 29 — dashboard layout builder fields. `is_visible`
                    // is returned (not filtered) so the Studio panel can edit
                    // hidden tiles; the dashboard itself hides them.
                    'sort_order' => (int) $w->sort_order,
                    'is_visible' => (bool) $w->is_visible,
                    'column_span' => min(3, max(1, (int) $w->column_span)),
                    'area' => in_array($w->area, ['kpi', 'widget'], true) ? $w->area : 'widget',
                ])
                ->all();

            $fields = XCustomField::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->groupBy('entity_type')
                ->map(fn ($group) => $group->map(fn (XCustomField $f): array => [
                    'id' => $f->id,
                    'field_key' => $f->field_key,
                    'field_label' => $f->field_label,
                    'field_type' => $f->field_type,
                    'options' => is_array($f->options) ? $f->options : [],
                    'is_required' => (bool) $f->is_required,
                    'show_in_table' => (bool) $f->show_in_table,
                ])->values()->all())
                ->all();

            return [
                'branding' => [
                    'display_name' => $branding?->display_name,
                    'tagline' => $branding?->tagline,
                    'logo_path' => $branding?->logo_path,
                    'primary_color' => $branding?->primary_color,
                    'accent_color' => $branding?->accent_color,
                    'footer_text' => $branding?->footer_text,
                ],
                'menus' => $menus,
                'widgets' => $widgets,
                'fields' => $fields,
            ];
        });

        return $this->memory[$companyId] = $resolved;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fieldsFor(?int $companyId, string $entityType): array
    {
        return $this->forCompany($companyId)['fields'][$entityType] ?? [];
    }

    /**
     * @return array<string, ?string>
     */
    public function valuesFor(?int $companyId, string $entityType, ?int $entityId): array
    {
        if (! $companyId || ! $entityId) {
            return [];
        }

        $connection = config('superadmin.connection');
        if (! Schema::connection($connection)->hasTable('x_custom_field_values')) {
            return [];
        }

        return XCustomFieldValue::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->with('field:id,field_key')
            ->get()
            ->mapWithKeys(fn (XCustomFieldValue $val): array => [
                ($val->field?->field_key ?? (string) $val->custom_field_id) => $val->value,
            ])
            ->all();
    }

    /**
     * Validates that menu/widget URLs use safe relative paths or http(s) URLs.
     *
     * @throws SuperAdminException
     */
    public function sanitizeUrl(string $url): string
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            throw new SuperAdminException('Target URL cannot be empty.');
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new SuperAdminException('Target URL must start with "/" or use https:// / http://.');
        }

        return $trimmed;
    }

    public function forget(?int $companyId): void
    {
        if ($companyId === null) {
            return;
        }

        unset($this->memory[$companyId]);
        Cache::forget($this->cacheKey($companyId));
    }

    private function cacheKey(int $companyId): string
    {
        return "superadmin.studio.company.{$companyId}";
    }
}
