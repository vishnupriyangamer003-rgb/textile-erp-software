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

namespace App\Support\Units;

use App\Models\InventoryPackage;
use App\Models\PackageMovement;
use App\Models\Unit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Every package operation from doc §6.4 — creation, receipt, partial issue,
 * return, split, offcut, transfer, merge, relabelling, closure, rejection.
 *
 * Guarantees (PLAN §2 invariants, doc §6.3):
 *  - each operation runs in ONE transaction and writes exactly one movement
 *    row whose (available_before → available_after) delta is the truth,
 *  - no negative availability: an over-issue is refused with a message that
 *    names both quantities,
 *  - lineage never breaks: children keep parent_package_id and the sum of a
 *    lineage always reconciles against the movement journal
 *    ({@see InventoryPackage::movementBalance()}),
 *  - merge only joins identical (product, variant, stock unit, package type)
 *    packages, and keeps Σ available == Σ original.
 *
 * Raised errors are {@see PackageException} (operator-fixable), never 500s.
 */
class PackageService
{
    /** Rounding shared with UnitConverter / decimal(20,6) columns. */
    private const PRECISION = 6;

    /**
     * Create a package (doc §6.3) and journal its birth.
     *
     * $attributes must carry company_id, package_type_id, product_id,
     * stock_unit_id and original_quantity; optional: package_code,
     * product_variant_id, quantity_type, standard_quantity, note,
     * parent_package_id, lineage, godown_id, location_id.
     *
     * @throws PackageException
     */
    public function create(array $attributes, ?int $userId = null, ?string $reference = null, ?string $movementType = null): InventoryPackage
    {
        return DB::transaction(function () use ($attributes, $userId, $reference, $movementType) {
            $original = round((float) ($attributes['original_quantity'] ?? -1), self::PRECISION);

            if ($original <= 0) {
                throw new PackageException('A package must be created with a quantity greater than zero.');
            }

            $this->assertUnitRoles(
                (int) $attributes['package_type_id'],
                (int) $attributes['stock_unit_id'],
            );

            $quantityType = $attributes['quantity_type'] ?? InventoryPackage::QUANTITY_ACTUAL;
            if (! in_array($quantityType, [InventoryPackage::QUANTITY_STANDARD, InventoryPackage::QUANTITY_ACTUAL], true)) {
                throw new PackageException("Quantity type must be '".InventoryPackage::QUANTITY_STANDARD."' or '".InventoryPackage::QUANTITY_ACTUAL."'.");
            }

            $isChild = isset($attributes['parent_package_id']) && $attributes['parent_package_id'] !== null;

            $package = InventoryPackage::create(array_merge($attributes, [
                'package_code' => $attributes['package_code'] ?? $this->nextCode(),
                'quantity_type' => $quantityType,
                'original_quantity' => $original,
                'available_quantity' => $original,
                'status' => InventoryPackage::STATUS_OPEN,
                'lineage' => $attributes['lineage'] ?? ($isChild ? 'split' : null),
            ]));

            $this->record(
                $package,
                $movementType
                    ?? (($attributes['lineage'] ?? null) === PackageMovement::TYPE_RECEIPT ? PackageMovement::TYPE_RECEIPT : PackageMovement::TYPE_CREATE),
                $original,
                0.0,
                $original,
                $userId,
                $reference,
            );

            return $package;
        });
    }

    /**
     * Issue part of a package's quantity (roll 45.5 m → issue 10 m).
     *
     * @throws PackageException when the package is not open or holds too little
     */
    public function partialIssue(
        InventoryPackage $package,
        float $quantity,
        ?int $userId = null,
        ?string $reference = null,
    ): InventoryPackage {
        return $this->changeAvailability($package, $quantity, PackageMovement::TYPE_PARTIAL_ISSUE, $userId, $reference, decrease: true);
    }

    /**
     * Give quantity back to a package (returned cloth/yarn re-enters it).
     *
     * @throws PackageException when the package is not open or would exceed its original quantity
     */
    public function returnQuantity(
        InventoryPackage $package,
        float $quantity,
        ?int $userId = null,
        ?string $reference = null,
    ): InventoryPackage {
        return $this->changeAvailability($package, $quantity, PackageMovement::TYPE_RETURN, $userId, $reference, decrease: false);
    }

    /**
     * Split quantity off $parent into NEW child packages (doc §6.4 "split").
     * Children inherit product / variant / unit / package type unless
     * overridden, and keep the lineage link for the audit trail.
     *
     * @param  array<int, array<string, mixed>>  $children  each with at least 'quantity'
     * @return array<int, InventoryPackage>
     *
     * @throws PackageException
     */
    public function split(InventoryPackage $parent, array $children, ?int $userId = null, ?string $reference = null, string $movementType = PackageMovement::TYPE_SPLIT): array
    {
        return DB::transaction(function () use ($parent, $children, $userId, $reference, $movementType) {
            $this->assertOpen($parent, 'split');

            if ($children === []) {
                throw new PackageException('A split needs at least one new package.');
            }

            $total = 0.0;
            foreach ($children as $child) {
                if (! isset($child['quantity']) || (float) $child['quantity'] <= 0) {
                    throw new PackageException('Every part of a split needs a quantity greater than zero.');
                }
                $total += (float) $child['quantity'];
            }

            $total = round($total, self::PRECISION);
            $this->assertCapacity($parent, $total);

            $lineage = $movementType === PackageMovement::TYPE_OFFCUT ? 'offcut' : 'split';
            $created = [];
            foreach ($children as $spec) {
                $attributes = array_merge([
                    'company_id' => $parent->company_id,
                    'package_type_id' => $parent->package_type_id,
                    'product_id' => $parent->product_id,
                    'product_variant_id' => $parent->product_variant_id,
                    'stock_unit_id' => $parent->stock_unit_id,
                    'quantity_type' => $parent->quantity_type === InventoryPackage::QUANTITY_ACTUAL
                        ? InventoryPackage::QUANTITY_ACTUAL
                        : InventoryPackage::QUANTITY_STANDARD,
                    'standard_quantity' => $parent->standard_quantity,
                    'parent_package_id' => $parent->id,
                    'lineage' => $lineage,
                    'original_quantity' => (float) ($spec['original_quantity'] ?? $spec['quantity']),
                ], $spec);

                // `quantity` is this operation's command, not a package column.
                // Mass assignment normally drops it — but seeders run with
                // models UNGUARDED, so it would reach the INSERT and fail
                // (sqlite: "table inventory_packages has no column named quantity").
                unset($attributes['quantity']);

                $created[] = $this->create($attributes, $userId, $reference, $movementType);
            }

            $before = $parent->available_quantity;
            $parent->available_quantity = round($before - $total, self::PRECISION);
            $parent->save();

            $this->record(
                $parent,
                $movementType,
                $total,
                $before,
                $parent->available_quantity,
                $userId,
                $reference,
                ucfirst($lineage).' into: '.implode(', ', array_map(fn (InventoryPackage $p) => $p->package_code, $created)),
                $created[array_key_last($created)]->id,
            );

            return $created;
        });
    }

    /**
     * Register the leftover of a package as a new one (doc §6.3 "an offcut
     * can optionally be registered as a new package").
     *
     * @throws PackageException
     */
    public function offcut(InventoryPackage $parent, float $quantity, ?int $userId = null, ?string $reference = null): InventoryPackage
    {
        return DB::transaction(function () use ($parent, $quantity, $userId, $reference) {
            $this->assertOpen($parent, 'offcut');
            $this->assertCapacity($parent, $quantity);

            $children = $this->split(
                $parent,
                [['quantity' => $quantity, 'note' => 'Offcut']],
                $userId,
                $reference,
                PackageMovement::TYPE_OFFCUT,
            );

            return $children[0];
        });
    }

    /**
     * Move a package to another godown/location (columns are Phase 4
     * placeholders today — the operation and its journal entry exist now).
     *
     * @throws PackageException
     */
    public function transfer(
        InventoryPackage $package,
        ?int $godownId,
        ?int $locationId,
        ?int $userId = null,
        ?string $note = null,
    ): InventoryPackage {
        return DB::transaction(function () use ($package, $godownId, $locationId, $userId, $note) {
            $this->assertOpen($package, 'transfer');

            $before = sprintf('godown %s / location %s', $package->godown_id ?? '-', $package->location_id ?? '-');
            $after = sprintf('godown %s / location %s', $godownId ?? '-', $locationId ?? '-');

            $package->forceFill(['godown_id' => $godownId, 'location_id' => $locationId])->save();

            $this->record(
                $package,
                PackageMovement::TYPE_TRANSFER,
                0.0,
                $package->available_quantity,
                $package->available_quantity,
                $userId,
                null,
                trim(($note !== null ? $note.' — ' : '')."{$before} → {$after}"),
            );

            return $package;
        });
    }

    /**
     * Merge $source into $target — only packages of the same product, variant,
     * stock unit and package type may be joined (doc §6.4 "merge where
     * permitted"). Quantities add up; the source is closed at zero.
     *
     * @throws PackageException
     */
    public function merge(InventoryPackage $target, InventoryPackage $source, ?int $userId = null): InventoryPackage
    {
        return DB::transaction(function () use ($target, $source, $userId) {
            if ($target->id === $source->id) {
                throw new PackageException('A package cannot be merged into itself.');
            }

            foreach (['company_id', 'product_id', 'product_variant_id', 'stock_unit_id', 'package_type_id'] as $key) {
                if ($target->{$key} !== $source->{$key}) {
                    throw new PackageException("Packages can only be merged when they share the same product, variant, stock unit and package type ({$key} differs).");
                }
            }

            $this->assertOpen($target, 'merge');
            $this->assertOpen($source, 'merge');

            $moved = $source->available_quantity;
            $targetBefore = $target->available_quantity;
            $sourceBefore = $source->available_quantity;

            $target->forceFill([
                'available_quantity' => round($targetBefore + $moved, self::PRECISION),
                // keep available <= original (DB CHECK) and Σ original intact
                'original_quantity' => round($target->original_quantity + $moved, self::PRECISION),
            ])->save();

            $source->forceFill([
                'available_quantity' => 0.0,
                'status' => InventoryPackage::STATUS_CLOSED,
            ])->save();

            $this->record($source, PackageMovement::TYPE_MERGE, $moved, $sourceBefore, 0.0, $userId, null, "Merged into {$target->package_code}", $target->id);
            $this->record($target, PackageMovement::TYPE_MERGE, $moved, $targetBefore, $target->available_quantity, $userId, null, "Merged from {$source->package_code}", $source->id);

            return $target;
        });
    }

    /**
     * Change a package's code (doc §6.4 relabelling).
     *
     * @throws PackageException
     */
    public function relabel(InventoryPackage $package, string $newCode, ?int $userId = null): InventoryPackage
    {
        return DB::transaction(function () use ($package, $newCode, $userId) {
            $newCode = trim($newCode);

            if ($newCode === '') {
                throw new PackageException('A package code cannot be empty.');
            }

            $oldCode = $package->package_code;

            if ($newCode === $oldCode) {
                return $package;
            }

            $clashes = InventoryPackage::query()
                ->where('company_id', $package->company_id)
                ->where('package_code', $newCode)
                ->where('id', '!=', $package->id)
                ->exists();

            if ($clashes) {
                throw new PackageException("Package code {$newCode} already exists in this company.");
            }

            try {
                $package->forceFill(['package_code' => $newCode])->save();
            } catch (QueryException) {
                throw new PackageException("Package code {$newCode} already exists in this company.");
            }

            $this->record(
                $package,
                PackageMovement::TYPE_RELABEL,
                0.0,
                $package->available_quantity,
                $package->available_quantity,
                $userId,
                null,
                "{$oldCode} → {$newCode}",
            );

            return $package;
        });
    }

    /** Close an open package (sealed / finished). */
    public function close(InventoryPackage $package, ?int $userId = null): InventoryPackage
    {
        return $this->changeStatus($package, InventoryPackage::STATUS_CLOSED, PackageMovement::TYPE_CLOSE, $userId);
    }

    /**
     * Reject a package (damage, quality refusal) — a reason is mandatory.
     *
     * @throws PackageException
     */
    public function reject(InventoryPackage $package, string $reason, ?int $userId = null): InventoryPackage
    {
        if (trim($reason) === '') {
            throw new PackageException('Rejecting a package requires a reason.');
        }

        return $this->changeStatus($package, InventoryPackage::STATUS_REJECTED, PackageMovement::TYPE_REJECT, $userId, $reason);
    }

    // ------------------------------------------------------------------ read

    /** Σ available quantity across every package of a product/variant (doc §6.3). */
    public function aggregateAvailable(int $companyId, int $productId, ?int $variantId = null): float
    {
        return round(
            (float) InventoryPackage::query()
                ->where('company_id', $companyId)
                ->where('product_id', $productId)
                ->when($variantId !== null, fn ($query) => $query->where('product_variant_id', $variantId))
                ->sum('available_quantity'),
            self::PRECISION,
        );
    }

    /** True when the movement journal reconciles with available_quantity. */
    public function reconciles(InventoryPackage $package): bool
    {
        return abs($package->movementBalance() - $package->available_quantity) < 0.000001;
    }

    // -------------------------------------------------------------- internals

    private function changeAvailability(
        InventoryPackage $package,
        float $quantity,
        string $type,
        ?int $userId,
        ?string $reference,
        bool $decrease,
    ): InventoryPackage {
        return DB::transaction(function () use ($package, $quantity, $type, $userId, $reference, $decrease) {
            if (round($quantity, self::PRECISION) <= 0) {
                throw new PackageException('Quantity must be greater than zero.');
            }

            $this->assertOpen($package, $type);

            $before = $package->available_quantity;
            $delta = round($quantity, self::PRECISION);
            $after = round($decrease ? $before - $delta : $before + $delta, self::PRECISION);

            if ($decrease) {
                if ($after < 0) {
                    throw new PackageException(
                        sprintf('Package %s has %s available, cannot issue %s.', $package->package_code, $this->fmt($before), $this->fmt($delta))
                    );
                }
            } else {
                $limit = $package->original_quantity;
                if ($after > $limit) {
                    throw new PackageException(
                        sprintf('Package %s would reach %s but its original quantity is %s.', $package->package_code, $this->fmt($after), $this->fmt($limit))
                    );
                }
            }

            $package->forceFill(['available_quantity' => $after])->save();

            $this->record($package, $type, $delta, $before, $after, $userId, $reference);

            return $package;
        });
    }

    private function changeStatus(InventoryPackage $package, string $status, string $type, ?int $userId, ?string $note = null): InventoryPackage
    {
        return DB::transaction(function () use ($package, $status, $type, $userId, $note) {
            $this->assertOpen($package, $type);

            $package->forceFill(['status' => $status])->save();

            $this->record(
                $package,
                $type,
                0.0,
                $package->available_quantity,
                $package->available_quantity,
                $userId,
                null,
                $note,
            );

            return $package;
        });
    }

    /** @throws PackageException */
    private function assertOpen(InventoryPackage $package, string $operation): void
    {
        if ($package->status !== InventoryPackage::STATUS_OPEN) {
            throw new PackageException(
                "Package {$package->package_code} is {$package->status} — only open packages can be {$operation}."
            );
        }
    }

    /** @throws PackageException */
    private function assertCapacity(InventoryPackage $package, float $quantity): void
    {
        if (round($quantity, self::PRECISION) <= 0) {
            throw new PackageException('Quantity must be greater than zero.');
        }

        if ($quantity > $package->available_quantity) {
            throw new PackageException(
                sprintf('Package %s has %s available, cannot take %s.', $package->package_code, $this->fmt($package->available_quantity), $this->fmt($quantity))
            );
        }
    }

    /**
     * A package type must come from the packaging category and the stock unit
     * must be a real measurement (doc §6.1).
     *
     * @throws PackageException
     */
    private function assertUnitRoles(int $packageTypeId, int $stockUnitId): void
    {
        $packageType = Unit::find($packageTypeId);
        $stockUnit = Unit::find($stockUnitId);

        if ($packageType === null || $stockUnit === null) {
            throw new PackageException('Package type and stock unit must both exist.');
        }

        if ($packageType->category?->is_convertible !== false) {
            throw new PackageException("{$packageType->code} is not a package type.");
        }

        if ($stockUnit->category?->is_convertible !== true) {
            throw new PackageException("{$stockUnit->code} is not a measurement unit — stock units must be physical measurements.");
        }
    }

    private function record(
        InventoryPackage $package,
        string $type,
        float $quantity,
        float $before,
        float $after,
        ?int $userId = null,
        ?string $reference = null,
        ?string $note = null,
        ?int $relatedId = null,
    ): PackageMovement {
        return PackageMovement::create([
            'company_id' => $package->company_id,
            'package_id' => $package->id,
            'movement_type' => $type,
            'quantity' => round($quantity, self::PRECISION),
            'available_before' => round($before, self::PRECISION),
            'available_after' => round($after, self::PRECISION),
            'related_package_id' => $relatedId,
            'reference' => $reference,
            'note' => $note,
            'user_id' => $userId,
        ]);
    }

    /** Globally unique (therefore per-company unique) sequential code. */
    private function nextCode(): string
    {
        $next = (int) InventoryPackage::query()->max('id') + 1;

        do {
            $candidate = 'PKG-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            InventoryPackage::query()
                ->where('package_code', $candidate)
                ->exists()
        );

        return $candidate;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }
}
