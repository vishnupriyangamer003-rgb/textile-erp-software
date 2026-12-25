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

use App\Models\Company;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XCustomField;
use App\Models\SuperAdmin\XCustomFieldValue;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\SuperAdmin\XDashboardWidget;
use App\Models\SuperAdmin\XTenantBranding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Transactional writer for all Phase 17 Software Studio x_* customizations.
 */
class SuperAdminStudioService
{
    public function __construct(
        private readonly SuperAdminStudioResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertBranding(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XTenantBranding
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($company, $data, $actor, $reason, $ip): XTenantBranding {
            $branding = XTenantBranding::query()->firstOrNew(['company_id' => $company->id]);
            $keys = ['display_name', 'tagline', 'logo_path', 'primary_color', 'accent_color', 'footer_text'];
            $before = $branding->exists ? $branding->only($keys) : null;

            $branding->fill([
                'display_name' => $this->nullIfEmpty($data['display_name'] ?? null),
                'tagline' => $this->nullIfEmpty($data['tagline'] ?? null),
                'logo_path' => $this->nullIfEmpty($data['logo_path'] ?? null),
                'primary_color' => $this->nullIfEmpty($data['primary_color'] ?? null),
                'accent_color' => $this->nullIfEmpty($data['accent_color'] ?? null),
                'footer_text' => $this->nullIfEmpty($data['footer_text'] ?? null),
                'updated_by' => $actor->id,
            ]);
            $branding->save();

            $this->recordAudit($company->id, $actor->id, 'studio_branding', $before === null ? 'created' : 'updated', $before, $branding->only($keys), $reason, $ip);
            $this->resolver->forget($company->id);

            return $branding;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createMenu(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XCustomMenu
    {
        $reason = $this->requireReason($reason);
        $targetUrl = $this->resolver->sanitizeUrl((string) ($data['target_url'] ?? ''));

        return DB::transaction(function () use ($company, $data, $targetUrl, $actor, $reason, $ip): XCustomMenu {
            $menu = XCustomMenu::query()->create([
                'company_id' => $company->id,
                'parent_id' => ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
                'group_label' => trim((string) ($data['group_label'] ?? 'Custom')) ?: 'Custom',
                'label' => trim((string) $data['label']),
                'icon' => trim((string) ($data['icon'] ?? 'grid')) ?: 'grid',
                'target_url' => $targetUrl,
                'required_permission' => $this->nullIfEmpty($data['required_permission'] ?? null),
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 10)),
                'is_active' => true,
                'updated_by' => $actor->id,
            ]);

            $this->recordAudit($company->id, $actor->id, 'studio_menu', 'created', null, $menu->only(['group_label', 'label', 'target_url', 'required_permission']), $reason, $ip);
            $this->resolver->forget($company->id);

            return $menu;
        });
    }

    public function deleteMenu(Company $company, XCustomMenu $menu, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = $this->requireReason($reason);
        if ((int) $menu->company_id !== (int) $company->id) {
            throw new SuperAdminException('Menu does not belong to this company.');
        }

        DB::transaction(function () use ($company, $menu, $actor, $reason, $ip): void {
            $before = $menu->only(['group_label', 'label', 'target_url']);
            $menu->delete();

            $this->recordAudit($company->id, $actor->id, 'studio_menu', 'deleted', $before, ['deleted' => true], $reason, $ip);
            $this->resolver->forget($company->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createField(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XCustomField
    {
        $reason = $this->requireReason($reason);
        $entityType = (string) $data['entity_type'];
        $fieldType = (string) ($data['field_type'] ?? 'text');
        $fieldKey = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', trim((string) $data['field_key'])));
        $fieldKey = trim($fieldKey, '_');

        if ($fieldKey === '') {
            throw new SuperAdminException('Field key must contain letters or numbers.');
        }

        if (! array_key_exists($entityType, XCustomField::ENTITIES)) {
            throw new SuperAdminException("Unsupported entity type [{$entityType}].");
        }

        if (! in_array($fieldType, XCustomField::TYPES, true)) {
            throw new SuperAdminException("Unsupported field type [{$fieldType}].");
        }

        $options = [];
        if ($fieldType === 'select' && ! empty($data['options_text'])) {
            $options = array_values(array_filter(array_map('trim', explode(',', (string) $data['options_text']))));
        }

        return DB::transaction(function () use ($company, $data, $entityType, $fieldKey, $fieldType, $options, $actor, $reason, $ip): XCustomField {
            $field = XCustomField::query()->create([
                'company_id' => $company->id,
                'entity_type' => $entityType,
                'field_key' => $fieldKey,
                'field_label' => trim((string) $data['field_label']),
                'field_type' => $fieldType,
                'options' => $options ?: null,
                'is_required' => (bool) ($data['is_required'] ?? false),
                'show_in_table' => (bool) ($data['show_in_table'] ?? false),
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 10)),
                'is_active' => true,
                'updated_by' => $actor->id,
            ]);

            $this->recordAudit($company->id, $actor->id, 'studio_field', 'created', null, $field->only(['entity_type', 'field_key', 'field_label', 'field_type']), $reason, $ip);
            $this->resolver->forget($company->id);

            return $field;
        });
    }

    public function deleteField(Company $company, XCustomField $field, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = $this->requireReason($reason);
        if ((int) $field->company_id !== (int) $company->id) {
            throw new SuperAdminException('Custom field does not belong to this company.');
        }

        DB::transaction(function () use ($company, $field, $actor, $reason, $ip): void {
            $before = $field->only(['entity_type', 'field_key', 'field_label']);
            $field->delete();

            $this->recordAudit($company->id, $actor->id, 'studio_field', 'deleted', $before, ['deleted' => true], $reason, $ip);
            $this->resolver->forget($company->id);
        });
    }

    /**
     * Validates and saves dynamic x_custom_fields inputs submitted on core entity forms.
     *
     * @param  array<string, mixed>  $submitted
     *
     * @throws ValidationException
     */
    public function saveEntityFieldValues(int $companyId, string $entityType, int $entityId, array $submitted): void
    {
        $connection = config('superadmin.connection');
        if (! Schema::connection($connection)->hasTable('x_custom_fields')) {
            return;
        }

        $fields = XCustomField::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($fields->isEmpty()) {
            return;
        }

        $errors = [];
        $normalized = [];

        foreach ($fields as $field) {
            $raw = $submitted[$field->field_key] ?? null;
            $val = is_string($raw) ? trim($raw) : $raw;

            if ($field->field_type === 'checkbox') {
                $normalized[$field->id] = ($raw === '1' || $raw === true || $raw === 'on') ? '1' : '0';

                continue;
            }

            if ($field->is_required && ($val === null || $val === '')) {
                $errors["custom_fields.{$field->field_key}"] = "{$field->field_label} is required.";

                continue;
            }

            if ($val === null || $val === '') {
                $normalized[$field->id] = null;

                continue;
            }

            if ($field->field_type === 'number' && filter_var($val, FILTER_VALIDATE_INT) === false) {
                $errors["custom_fields.{$field->field_key}"] = "{$field->field_label} must be a whole number.";
            } elseif ($field->field_type === 'decimal' && ! is_numeric($val)) {
                $errors["custom_fields.{$field->field_key}"] = "{$field->field_label} must be a valid decimal number.";
            } elseif ($field->field_type === 'select' && is_array($field->options) && count($field->options) > 0 && ! in_array((string) $val, $field->options, true)) {
                $errors["custom_fields.{$field->field_key}"] = "Selected option for {$field->field_label} is invalid.";
            } else {
                $normalized[$field->id] = (string) $val;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($normalized as $fieldId => $value) {
            XCustomFieldValue::query()->updateOrCreate(
                ['custom_field_id' => $fieldId, 'entity_id' => $entityId],
                [
                    'company_id' => $companyId,
                    'entity_type' => $entityType,
                    'value' => $value,
                ]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createWidget(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XDashboardWidget
    {
        $reason = $this->requireReason($reason);
        $linkUrl = ! empty($data['link_url']) ? $this->resolver->sanitizeUrl((string) $data['link_url']) : null;
        $tone = in_array((string) ($data['tone'] ?? 'info'), XDashboardWidget::TONES, true) ? (string) $data['tone'] : 'info';

        return DB::transaction(function () use ($company, $data, $linkUrl, $tone, $actor, $reason, $ip): XDashboardWidget {
            $widget = XDashboardWidget::query()->create([
                'company_id' => $company->id,
                'title' => trim((string) $data['title']),
                'body' => $this->nullIfEmpty($data['body'] ?? null),
                'tone' => $tone,
                'link_label' => $this->nullIfEmpty($data['link_label'] ?? null),
                'link_url' => $linkUrl,
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 10)),
                'is_active' => true,
                'updated_by' => $actor->id,
            ]);

            $this->recordAudit($company->id, $actor->id, 'studio_widget', 'created', null, $widget->only(['title', 'tone', 'link_url']), $reason, $ip);
            $this->resolver->forget($company->id);

            return $widget;
        });
    }

    public function deleteWidget(Company $company, XDashboardWidget $widget, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = $this->requireReason($reason);
        if ((int) $widget->company_id !== (int) $company->id) {
            throw new SuperAdminException('Widget does not belong to this company.');
        }

        DB::transaction(function () use ($company, $widget, $actor, $reason, $ip): void {
            $before = $widget->only(['title', 'tone']);
            $widget->delete();

            $this->recordAudit($company->id, $actor->id, 'studio_widget', 'deleted', $before, ['deleted' => true], $reason, $ip);
            $this->resolver->forget($company->id);
        });
    }

    /**
     * Phase 29.4 — dashboard layout builder: reorder, hide/show, resize
     * (column_span) and move tiles between the KPI row and the widget grid
     * in one audited write. Rows are validated by the controller; every
     * widget must belong to THIS company or nothing is written.
     *
     * @param  array<int, array<string, mixed>>  $rows
     *
     * @throws SuperAdminException
     */
    public function updateWidgetLayout(Company $company, array $rows, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($company, $rows, $actor, $reason, $ip): void {
            $before = [];
            $after = [];

            foreach ($rows as $row) {
                $widget = XDashboardWidget::query()->find((int) ($row['id'] ?? 0));
                if ($widget === null || (int) $widget->company_id !== (int) $company->id) {
                    throw new SuperAdminException('Widget does not belong to this company.');
                }

                $before[$widget->id] = $widget->only(['sort_order', 'is_visible', 'column_span', 'area']);

                $widget->fill([
                    'sort_order' => max(0, (int) $row['sort_order']),
                    'is_visible' => (bool) ($row['is_visible'] ?? true),
                    'column_span' => min(3, max(1, (int) $row['column_span'])),
                    'area' => in_array(($row['area'] ?? 'widget'), ['kpi', 'widget'], true) ? (string) $row['area'] : 'widget',
                    'updated_by' => $actor->id,
                ]);
                $widget->save();

                $after[$widget->id] = $widget->only(['sort_order', 'is_visible', 'column_span', 'area']);
            }

            if ($before !== []) {
                $this->recordAudit($company->id, $actor->id, 'studio_widget', 'layout_updated', $before, $after, $reason, $ip);
            }

            $this->resolver->forget($company->id);
        });
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required for Super-Admin Studio updates.');
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(
        int $companyId,
        int $actorId,
        string $area,
        string $action,
        ?array $before,
        array $after,
        string $reason,
        ?string $ip,
    ): void {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => $area,
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
