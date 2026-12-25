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

namespace App\Services;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XRetentionSetting;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Manages unified Trash listing, restoration, permanent JSON backups, and retention purging
 * across all SoftDeletes models in a company.
 */
class TrashService
{
    public const BACKUP_DISK = 'local';

    public const BACKUP_ROOT = 'trash-backups';

    /**
     * Supported soft-deletable models mapped by URL/type key.
     *
     * @var array<string, array{class: class-string<Model>, label: string, relations: list<string>}>
     */
    public const TYPES = [
        'supplier' => [
            'class' => Supplier::class,
            'label' => 'Suppliers',
            'relations' => [],
        ],
        'customer' => [
            'class' => Customer::class,
            'label' => 'Customers',
            'relations' => [],
        ],
        'purchase_order' => [
            'class' => PurchaseOrder::class,
            'label' => 'Purchase orders',
            'relations' => ['items'],
        ],
        'sales_order' => [
            'class' => SalesOrder::class,
            'label' => 'Sales orders',
            'relations' => ['items'],
        ],
        'attachment' => [
            'class' => Attachment::class,
            'label' => 'Attachments',
            'relations' => [],
        ],
    ];

    public function retentionDays(int $companyId): int
    {
        return (int) (XRetentionSetting::query()
            ->where('company_id', $companyId)
            ->value('trash_days') ?? XRetentionSetting::DEFAULT_TRASH_DAYS);
    }

    /**
     * Update per-company trash retention days and write an immutable Super-Admin control audit row.
     */
    public function updateRetentionDays(
        Company $company,
        int $trashDays,
        User $actor,
        string $reason,
        ?string $ipAddress = null,
    ): XRetentionSetting {
        $days = max(XRetentionSetting::MIN_TRASH_DAYS, min(XRetentionSetting::MAX_TRASH_DAYS, $trashDays));
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new RuntimeException('A reason is required to change trash retention settings.');
        }

        return DB::transaction(function () use ($company, $days, $actor, $trimmedReason, $ipAddress): XRetentionSetting {
            $existing = XRetentionSetting::query()->where('company_id', $company->id)->first();
            $before = ['trash_days' => $existing?->trash_days ?? XRetentionSetting::DEFAULT_TRASH_DAYS];

            $setting = XRetentionSetting::query()->updateOrCreate(
                ['company_id' => $company->id],
                [
                    'trash_days' => $days,
                    'updated_by' => $actor->id,
                ],
            );

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => 'retention',
                'action' => 'retention.updated',
                'before_state' => $before,
                'after_state' => ['trash_days' => $days],
                'reason' => $trimmedReason,
                'ip_address' => $ipAddress,
            ]);

            return $setting;
        });
    }

    /**
     * List all soft-deleted rows for the given company, enriched with actor and expiry info.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listTrashed(int $companyId, ?string $filterType = null): Collection
    {
        $days = $this->retentionDays($companyId);
        $items = collect();

        foreach (self::TYPES as $typeKey => $meta) {
            if ($filterType !== null && $filterType !== '' && $filterType !== $typeKey) {
                continue;
            }

            /** @var class-string<Model> $modelClass */
            $modelClass = $meta['class'];
            $rows = $modelClass::onlyTrashed()
                ->where('company_id', $companyId)
                ->latest('deleted_at')
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $morphAlias = array_search($modelClass, config('audit.morph_map', []), true) ?: $modelClass;
            $ids = $rows->pluck('id')->all();

            $deleteAudits = AuditLog::query()
                ->with('user:id,name')
                ->where('company_id', $companyId)
                ->whereIn('auditable_type', [$modelClass, $morphAlias])
                ->whereIn('auditable_id', $ids)
                ->where('action', AuditLog::ACTION_DELETED)
                ->latest('id')
                ->get()
                ->groupBy('auditable_id');

            foreach ($rows as $row) {
                /** @var AuditLog|null $audit */
                $audit = $deleteAudits->get($row->id)?->first();
                $deletedAt = $row->deleted_at;
                $existingBackup = $this->findExistingBackupPath($companyId, $typeKey, (int) $row->id);

                $items->push([
                    'type' => $typeKey,
                    'type_label' => $meta['label'],
                    'id' => (int) $row->id,
                    'label' => $this->labelFor($typeKey, $row),
                    'deleted_at' => $deletedAt,
                    'deleted_by_name' => $audit?->user?->name ?? 'System',
                    'expires_at' => $deletedAt?->copy()->addDays($days),
                    'has_backup' => $existingBackup !== null,
                    'backup_path' => $existingBackup,
                ]);
            }
        }

        return $items->sortByDesc('deleted_at')->values();
    }

    /**
     * Restore a soft-deleted record for the given company.
     */
    public function restore(string $type, int $id, int $companyId, ?User $actor = null): Model
    {
        $meta = $this->resolveType($type);
        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['class'];

        return DB::transaction(function () use ($modelClass, $id, $companyId, $actor): Model {
            /** @var Model $model */
            $model = $modelClass::onlyTrashed()
                ->where('company_id', $companyId)
                ->findOrFail($id);

            $model->restore();

            AuditLog::query()->create([
                'company_id' => $companyId,
                'user_id' => $actor?->id,
                'auditable_type' => $model->getMorphClass(),
                'auditable_id' => $model->id,
                'action' => 'restored',
                'before' => ['deleted_at' => $model->getOriginal('deleted_at')],
                'after' => ['deleted_at' => null],
                'changed' => ['deleted_at'],
            ]);

            return $model;
        });
    }

    /**
     * Write a permanent JSON backup for a soft-deleted record onto the local backup disk.
     */
    public function createBackup(string $type, int $id, int $companyId, ?User $actor = null): string
    {
        $meta = $this->resolveType($type);
        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['class'];

        /** @var Model $model */
        $model = $modelClass::onlyTrashed()
            ->where('company_id', $companyId)
            ->with($meta['relations'])
            ->findOrFail($id);

        $timestamp = now()->format('YmdHisv');
        $path = self::BACKUP_ROOT."/{$companyId}/{$type}/{$id}-{$timestamp}.json";

        $children = [];
        foreach ($meta['relations'] as $relation) {
            if ($model->relationLoaded($relation)) {
                $children[$relation] = $model->getRelation($relation)->toArray();
            }
        }

        $payload = [
            'version' => 1,
            'type' => $type,
            'company_id' => $companyId,
            'record_id' => (int) $model->id,
            'backed_up_at' => now()->toIso8601String(),
            'backed_up_by' => $actor?->id,
            'record' => $model->attributesToArray(),
            'children' => $children,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $written = Storage::disk(self::BACKUP_DISK)->put($path, $json);

        if (! $written || ! Storage::disk(self::BACKUP_DISK)->exists($path)) {
            throw new RuntimeException('Trash backup failed — permanent deletion aborted.');
        }

        return $path;
    }

    /**
     * Permanently delete a soft-deleted record only after verifying a JSON backup exists on disk.
     */
    public function forceDeleteWithBackup(
        string $type,
        int $id,
        int $companyId,
        ?User $actor = null,
        ?string $verifiedBackupPath = null,
    ): string {
        $meta = $this->resolveType($type);
        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['class'];

        /** @var Model $model */
        $model = $modelClass::onlyTrashed()
            ->where('company_id', $companyId)
            ->findOrFail($id);

        $backupPath = $verifiedBackupPath ?? $this->createBackup($type, $id, $companyId, $actor);

        if ($backupPath === '' || ! Storage::disk(self::BACKUP_DISK)->exists($backupPath)) {
            throw new RuntimeException('Cannot permanently delete without an existing JSON backup file.');
        }

        DB::transaction(function () use ($model, $companyId, $actor, $backupPath): void {
            $snapshot = $model->attributesToArray();
            $modelId = $model->id;
            $morphClass = $model->getMorphClass();

            $model->forceDelete();

            AuditLog::query()->create([
                'company_id' => $companyId,
                'user_id' => $actor?->id,
                'auditable_type' => $morphClass,
                'auditable_id' => $modelId,
                'action' => AuditLog::ACTION_DELETED,
                'before' => $snapshot,
                'after' => [
                    'permanently_deleted' => true,
                    'backup_path' => $backupPath,
                ],
                'changed' => ['permanently_deleted'],
            ]);
        });

        return $backupPath;
    }

    /**
     * Purge soft-deleted records older than the company's retention window
     * only when a JSON backup already exists on disk.
     *
     * @return array{purged: int, skipped_missing_backup: int, details: list<array<string, mixed>>}
     */
    public function purgeExpired(?int $companyId = null, ?User $actor = null): array
    {
        $companyIds = $companyId !== null
            ? [$companyId]
            : Company::query()->pluck('id')->all();

        $purged = 0;
        $skippedMissingBackup = 0;
        $details = [];

        foreach ($companyIds as $cid) {
            $days = $this->retentionDays((int) $cid);
            $cutoff = now()->subDays($days);
            $companyPurged = 0;

            foreach (self::TYPES as $typeKey => $meta) {
                /** @var class-string<Model> $modelClass */
                $modelClass = $meta['class'];
                $expiredRows = $modelClass::onlyTrashed()
                    ->where('company_id', $cid)
                    ->where('deleted_at', '<=', $cutoff)
                    ->get();

                foreach ($expiredRows as $row) {
                    $backupPath = $this->findExistingBackupPath((int) $cid, $typeKey, (int) $row->id);
                    if ($backupPath === null) {
                        $skippedMissingBackup++;

                        continue;
                    }

                    $this->forceDeleteWithBackup($typeKey, (int) $row->id, (int) $cid, $actor, $backupPath);
                    $purged++;
                    $companyPurged++;
                    $details[] = [
                        'company_id' => (int) $cid,
                        'type' => $typeKey,
                        'id' => (int) $row->id,
                        'backup_path' => $backupPath,
                    ];
                }
            }

            if ($companyPurged > 0) {
                XControlAudit::query()->create([
                    'company_id' => (int) $cid,
                    'actor_id' => $actor?->id,
                    'control_area' => 'retention',
                    'action' => 'trash.purged',
                    'before_state' => ['trash_days' => $days],
                    'after_state' => ['purged_count' => $companyPurged],
                    'reason' => "Scheduled purge after {$days}-day retention window.",
                ]);
            }
        }

        return [
            'purged' => $purged,
            'skipped_missing_backup' => $skippedMissingBackup,
            'details' => $details,
        ];
    }

    /**
     * List permanent JSON backup files stored for a company.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listBackups(int $companyId): Collection
    {
        $disk = Storage::disk(self::BACKUP_DISK);
        $prefix = self::BACKUP_ROOT."/{$companyId}";
        if (! $disk->exists($prefix)) {
            return collect();
        }

        return collect($disk->allFiles($prefix))
            ->filter(fn (string $path): bool => str_ends_with($path, '.json'))
            ->map(function (string $path) use ($disk, $companyId): array {
                $relative = ltrim(str_replace(self::BACKUP_ROOT."/{$companyId}/", '', $path), '/');
                $parts = explode('/', $relative);
                $typeKey = $parts[0] ?? 'unknown';

                return [
                    'path' => $path,
                    'relative' => $relative,
                    'filename' => basename($path),
                    'type' => $typeKey,
                    'type_label' => self::TYPES[$typeKey]['label'] ?? ucfirst($typeKey),
                    'size_bytes' => $disk->size($path),
                    'last_modified' => date('Y-m-d H:i:s', $disk->lastModified($path)),
                ];
            })
            ->sortByDesc('last_modified')
            ->values();
    }

    public function findExistingBackupPath(int $companyId, string $type, int $id): ?string
    {
        $disk = Storage::disk(self::BACKUP_DISK);
        $dir = self::BACKUP_ROOT."/{$companyId}/{$type}";
        if (! $disk->exists($dir)) {
            return null;
        }

        $prefix = "{$id}-";
        foreach ($disk->files($dir) as $file) {
            $name = basename($file);
            if (str_starts_with($name, $prefix) && str_ends_with($name, '.json')) {
                return $file;
            }
        }

        return null;
    }

    /**
     * @return array{class: class-string<Model>, label: string, relations: list<string>}
     */
    private function resolveType(string $type): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new RuntimeException("Unsupported trash entity type [{$type}].");
        }

        return self::TYPES[$type];
    }

    private function labelFor(string $type, Model $row): string
    {
        return match ($type) {
            'supplier', 'customer' => trim(($row->code ?? '').' — '.($row->name ?? '')),
            'purchase_order' => (string) ($row->po_number ?? $row->order_number ?? "PO #{$row->id}"),
            'sales_order' => (string) ($row->so_number ?? $row->order_number ?? "SO #{$row->id}"),
            'attachment' => (string) ($row->original_name ?? "Attachment #{$row->id}"),
            default => "#{$row->id}",
        };
    }
}
