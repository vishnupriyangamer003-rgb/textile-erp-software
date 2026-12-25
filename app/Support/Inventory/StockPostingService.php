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

namespace App\Support\Inventory;

use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * THE single writer of stock (PLAN Phase 4 — "single posting service").
 *
 * Guarantees:
 *  - **atomic** — the ledger row and the balance row are written in ONE
 *    `DB::transaction()`: a failure anywhere rolls back both (no code path
 *    writes one without the other),
 *  - **never negative** — outward/transfer check BOTH on-hand and available
 *    (on-hand − reserved) before writing, and the balance row is fetched with
 *    `lockForUpdate()` inside the transaction, so two concurrent postings
 *    serialise and the second sees the first (double-issue cannot oversell),
 *  - **balanced** — every movement carries `balance_before/balance_after` and
 *    `violations()` recomputes each balance from the ledger
 *    (quantity ≡ Σ signed on-hand rows, reserved ≡ Σ reservation rows),
 *  - **scoped** — product and godown must belong to the movement's company.
 *
 * `StockMovement` is immutable, so history is fixed the moment it is written:
 * a mistake is corrected with a `correction` movement (mandatory reason),
 * never by editing a row.
 */
class StockPostingService
{
    /** Decimal places shared with decimal(20,6) columns and UnitConverter. */
    public const PRECISION = 6;

    /**
     * Post a single-row movement (inward / outward / correction / reserve /
     * unreserve).
     *
     * Required: company_id, movement_type, product_id, godown_id, quantity.
     * Optional: product_variant_id, package_id, location_id, department_id,
     * reference, reason (MANDATORY for correction), note, user_id.
     * `quantity` is a positive magnitude for every type except `correction`,
     * which carries the signed delta (+ found by hand count / − missing).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InventoryException
     */
    public function post(array $attributes): StockMovement
    {
        $type = (string) ($attributes['movement_type'] ?? '');

        if ($type === StockMovement::TYPE_TRANSFER) {
            throw new InventoryException('Transfers post two ledger rows — use transfer().');
        }

        if (! in_array($type, array_merge(StockMovement::ON_HAND_TYPES, StockMovement::RESERVED_TYPES), true)) {
            throw new InventoryException("Unknown movement type '{$type}'.");
        }

        if ($type === StockMovement::TYPE_CORRECTION) {
            if (trim((string) ($attributes['reason'] ?? '')) === '') {
                throw new InventoryException('A correction needs a reason — the ledger must explain itself.');
            }

            if (round((float) ($attributes['quantity'] ?? 0), self::PRECISION) === 0.0) {
                throw new InventoryException('A correction must change the quantity (+ found / − missing).');
            }
        }

        return DB::transaction(fn () => $this->writeSingle($attributes, $type));
    }

    /** Convenience wrapper: stock arrived. */
    public function receive(array $attributes): StockMovement
    {
        return $this->post(array_merge($attributes, ['movement_type' => StockMovement::TYPE_INWARD]));
    }

    /** Convenience wrapper: stock left. */
    public function issue(array $attributes): StockMovement
    {
        return $this->post(array_merge($attributes, ['movement_type' => StockMovement::TYPE_OUTWARD]));
    }

    /**
     * Reserve quantity for a sales order (available shrinks, on-hand does not).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InventoryException
     */
    public function reserve(array $attributes): StockMovement
    {
        return $this->post(array_merge($attributes, ['movement_type' => StockMovement::TYPE_RESERVE]));
    }

    /** Release a reservation that is no longer promised. */
    public function release(array $attributes): StockMovement
    {
        return $this->post(array_merge($attributes, ['movement_type' => StockMovement::TYPE_UNRESERVE]));
    }

    /**
     * Move quantity between two addresses — written as TWO ledger rows (one
     * per side, linked by `related_movement_id`) so each address's ledger sums
     * directly to its own balance.
     *
     * Required: company_id, product_id, from_godown_id, to_godown_id,
     * quantity (+ optional variant/package/location/department/reference/note/user).
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: StockMovement, 1: StockMovement}
     *
     * @throws InventoryException
     */
    public function transfer(array $attributes): array
    {
        return DB::transaction(function () use ($attributes) {
            $companyId = (int) ($attributes['company_id'] ?? 0);
            $productId = (int) ($attributes['product_id'] ?? 0);
            $variantId = $this->intOrNull($attributes['product_variant_id'] ?? null);
            $quantity = $this->magnitude($attributes['quantity'] ?? null, 'transfer');

            $fromGodown = (int) ($attributes['from_godown_id'] ?? 0);
            $toGodown = (int) ($attributes['to_godown_id'] ?? 0);
            $fromLocation = $this->intOrNull($attributes['from_location_id'] ?? null);
            $toLocation = $this->intOrNull($attributes['to_location_id'] ?? null);

            $this->assertAddressExists($companyId, $fromGodown, $fromLocation);
            $this->assertAddressExists($companyId, $toGodown, $toLocation);
            $this->assertCompanyOwnsProduct($companyId, $productId);

            if ($fromGodown === $toGodown && $fromLocation === $toLocation) {
                throw new InventoryException('A transfer needs two different addresses.');
            }

            // Lock BOTH sides in a deterministic order (godown, location) so
            // two opposite transfers can never deadlock.
            $addresses = [[$fromGodown, $fromLocation], [$toGodown, $toLocation]];
            usort($addresses, static fn (array $a, array $b) => [$a[0], $a[1] ?: 0] <=> [$b[0], $b[1] ?: 0]);

            $locks = [];
            foreach ($addresses as [$godownId, $locationId]) {
                $locks[$godownId.':'.($locationId ?? 0)] = $this->lockBalance($companyId, $productId, $variantId, $godownId, $locationId);
            }

            $source = $locks[$fromGodown.':'.($fromLocation ?? 0)];
            $target = $locks[$toGodown.':'.($toLocation ?? 0)];

            $sourceBefore = (float) $source->quantity;
            $this->assertCapacity($source, $quantity, 'transfer');
            $sourceAfter = round($sourceBefore - $quantity, self::PRECISION);

            $targetBefore = (float) $target->quantity;
            $targetAfter = round($targetBefore + $quantity, self::PRECISION);

            $common = [
                'company_id' => $companyId,
                'movement_type' => StockMovement::TYPE_TRANSFER,
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'package_id' => $this->intOrNull($attributes['package_id'] ?? null),
                'department_id' => $this->intOrNull($attributes['department_id'] ?? null),
                'reference' => $attributes['reference'] ?? null,
                'note' => $attributes['note'] ?? null,
                'user_id' => $this->intOrNull($attributes['user_id'] ?? null),
            ];

            $sourceRow = StockMovement::create(array_merge($common, [
                'godown_id' => $fromGodown,
                'location_id' => $fromLocation,
                'quantity' => -$quantity,
                'balance_before' => $sourceBefore,
                'balance_after' => $sourceAfter,
            ]));

            $targetRow = StockMovement::create(array_merge($common, [
                'godown_id' => $toGodown,
                'location_id' => $toLocation,
                'quantity' => $quantity,
                'balance_before' => $targetBefore,
                'balance_after' => $targetAfter,
                'related_movement_id' => $sourceRow->id,
            ]));

            $source->forceFill(['quantity' => $sourceAfter])->save();
            $target->forceFill(['quantity' => $targetAfter])->save();

            return [$sourceRow, $targetRow];
        });
    }

    // ------------------------------------------------------------- reading

    /** On-hand quantity across addresses (or at one when $godownId is given). */
    public function onHand(int $companyId, int $productId, ?int $variantId = null, ?int $godownId = null, ?int $locationId = null): float
    {
        return round((float) $this->balanceQuery($companyId, $productId, $variantId, $godownId, $locationId)->sum('quantity'), self::PRECISION);
    }

    /** Reserved (promised to sales, still on the shelf) quantity. */
    public function reserved(int $companyId, int $productId, ?int $variantId = null, ?int $godownId = null, ?int $locationId = null): float
    {
        return round((float) $this->balanceQuery($companyId, $productId, $variantId, $godownId, $locationId)->sum('reserved'), self::PRECISION);
    }

    /** What may be issued: on-hand − reserved. */
    public function available(int $companyId, int $productId, ?int $variantId = null, ?int $godownId = null, ?int $locationId = null): float
    {
        return round(
            $this->onHand($companyId, $productId, $variantId, $godownId, $locationId)
            - $this->reserved($companyId, $productId, $variantId, $godownId, $locationId),
            self::PRECISION,
        );
    }

    /**
     * Every place where a balance no longer equals its ledger sum.
     *
     * @return array<int, string>
     */
    public function violations(): array
    {
        $violations = [];

        foreach (StockBalance::query()->get() as $balance) {
            $matches = fn (): Builder => StockMovement::query()
                ->where('company_id', $balance->company_id)
                ->where('product_id', $balance->product_id)
                ->where('godown_id', $balance->godown_id)
                ->where('product_variant_id', $balance->product_variant_id)
                ->where('location_id', $balance->location_id);

            $expectedOnHand = round((float) $matches()
                ->whereIn('movement_type', StockMovement::ON_HAND_TYPES)
                ->sum('quantity'), self::PRECISION);

            $expectedReserved = round((float) $matches()
                ->whereIn('movement_type', StockMovement::RESERVED_TYPES)
                ->sum('quantity'), self::PRECISION);

            if (abs((float) $balance->quantity - $expectedOnHand) >= 0.000001) {
                $violations[] = sprintf(
                    'balance#%d quantity %.6f ≠ ledger %.6f (product %d @ godown %d)',
                    $balance->id,
                    (float) $balance->quantity,
                    $expectedOnHand,
                    $balance->product_id,
                    $balance->godown_id,
                );
            }

            if (abs((float) $balance->reserved - $expectedReserved) >= 0.000001) {
                $violations[] = sprintf(
                    'balance#%d reserved %.6f ≠ ledger %.6f (product %d @ godown %d)',
                    $balance->id,
                    (float) $balance->reserved,
                    $expectedReserved,
                    $balance->product_id,
                    $balance->godown_id,
                );
            }
        }

        return $violations;
    }

    /** Throw when any balance disagrees with the ledger (tests + maintenance). */
    public function assertInvariants(): void
    {
        $violations = $this->violations();

        if ($violations !== []) {
            throw new InventoryException('Stock invariant breached: '.implode(' | ', $violations));
        }
    }

    // ------------------------------------------------------------- internals

    /** @param  array<string, mixed>  $attributes */
    private function writeSingle(array $attributes, string $type): StockMovement
    {
        $companyId = (int) ($attributes['company_id'] ?? 0);
        $productId = (int) ($attributes['product_id'] ?? 0);
        $variantId = $this->intOrNull($attributes['product_variant_id'] ?? null);
        $godownId = (int) ($attributes['godown_id'] ?? 0);
        $locationId = $this->intOrNull($attributes['location_id'] ?? null);

        $this->assertCompanyOwnsProduct($companyId, $productId);
        $this->assertAddressExists($companyId, $godownId, $locationId);

        $reserves = $type === StockMovement::TYPE_RESERVE || $type === StockMovement::TYPE_UNRESERVE;
        $delta = $this->delta($attributes, $type);

        return (function () use ($attributes, $type, $companyId, $productId, $variantId, $godownId, $locationId, $reserves, $delta) {
            $balance = $this->lockBalance($companyId, $productId, $variantId, $godownId, $locationId);

            $before = (float) ($reserves ? $balance->reserved : $balance->quantity);
            $after = round($before + $delta, self::PRECISION);

            if ($after < 0) {
                throw new InventoryException($this->refusalMessage($type, $delta, $balance));
            }

            // Outward may never dip into promised stock: what leaves must fit
            // in (on-hand − reserved), not merely in on-hand.
            if ($type === StockMovement::TYPE_OUTWARD
                && $after < round((float) $balance->reserved, self::PRECISION)
            ) {
                throw new InventoryException($this->refusalMessage($type, $delta, $balance));
            }

            // A reservation must fit inside what is physically present.
            if ($type === StockMovement::TYPE_RESERVE && $after > round((float) $balance->quantity, self::PRECISION)) {
                throw new InventoryException(sprintf(
                    'Refused reservation of %s: only %s is on hand at this address.',
                    $this->fmt(abs($delta)),
                    $this->fmt((float) $balance->quantity),
                ));
            }

            $movement = StockMovement::create([
                'company_id' => $companyId,
                'movement_type' => $type,
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'package_id' => $this->intOrNull($attributes['package_id'] ?? null),
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'department_id' => $this->intOrNull($attributes['department_id'] ?? null),
                'quantity' => $delta,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference' => $attributes['reference'] ?? null,
                'reason' => $attributes['reason'] ?? null,
                'note' => $attributes['note'] ?? null,
                'user_id' => $this->intOrNull($attributes['user_id'] ?? null),
            ]);

            if ($reserves) {
                $balance->forceFill(['reserved' => $after])->save();
            } else {
                $balance->forceFill(['quantity' => $after])->save();
            }

            return $movement;
        })();
    }

    /**
     * Signed delta for a single-row type (also enforces every capacity rule).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function delta(array $attributes, string $type): float
    {
        if ($type === StockMovement::TYPE_CORRECTION) {
            // signed delta — validated in post() (reason + non-zero)
            return round((float) ($attributes['quantity'] ?? 0), self::PRECISION);
        }

        $quantity = $this->magnitude($attributes['quantity'] ?? null, $type);

        return match ($type) {
            StockMovement::TYPE_OUTWARD, StockMovement::TYPE_UNRESERVE => -$quantity,
            default => $quantity,
        };
    }

    /** Positive magnitude validator (correction is signed and checked apart). */
    private function magnitude(mixed $value, string $type): float
    {
        $quantity = round((float) ($value ?? 0), self::PRECISION);

        if ($quantity <= 0) {
            throw new InventoryException(ucfirst(str_replace('_', ' ', $type)).' needs a quantity greater than zero.');
        }

        return $quantity;
    }

    /**
     * Fetch (and lock) the balance row for an address inside the transaction.
     *
     * @throws InventoryException when product/company/godown disagree
     */
    private function lockBalance(int $companyId, int $productId, ?int $variantId, int $godownId, ?int $locationId): StockBalance
    {
        $existing = StockBalance::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->where('godown_id', $godownId)
            ->where('location_id', $locationId)
            ->lockForUpdate()
            ->first();

        return $existing ?? StockBalance::create([
            'company_id' => $companyId,
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'godown_id' => $godownId,
            'location_id' => $locationId,
            'quantity' => 0,
            'reserved' => 0,
        ]);
    }

    /** Capacity rules: nothing may ever go negative (on-hand AND reserved). */
    private function assertCapacity(StockBalance $balance, float $quantity, string $operation): void
    {
        $onHand = (float) $balance->quantity;
        $available = $balance->available();

        if ($operation === 'transfer' || $operation === 'outward') {
            if ($quantity > $available) {
                throw new InventoryException(
                    "Cannot {$operation} {$this->fmt($quantity)}: only {$this->fmt($available)} available here"
                    ." (on-hand {$this->fmt($onHand)}, reserved {$this->fmt((float) $balance->reserved)}).",
                );
            }
        }
    }

    /** @param  array<string, mixed>  $attributes */
    private function assertCompanyOwnsProduct(int $companyId, int $productId): void
    {
        $owns = Product::query()->where('id', $productId)->where('company_id', $companyId)->exists();

        if (! $owns) {
            throw new InventoryException('The product does not belong to this company (or does not exist).');
        }
    }

    private function assertAddressExists(int $companyId, int $godownId, ?int $locationId): void
    {
        $godownExists = Godown::query()
            ->where('id', $godownId)
            ->where('company_id', $companyId)
            ->exists();

        if (! $godownExists) {
            throw new InventoryException('The godown does not belong to this company (or does not exist).');
        }

        if ($locationId !== null) {
            $locationExists = Location::query()
                ->where('id', $locationId)
                ->where('company_id', $companyId)
                ->exists();

            if (! $locationExists) {
                throw new InventoryException('The location does not belong to this company (or does not exist).');
            }
        }
    }

    private function refusalMessage(string $type, float $delta, StockBalance $balance): string
    {
        $wanted = abs($delta);
        $available = $balance->available();

        return sprintf(
            'Refused %s of %s: %s available at this address (on-hand %s, reserved %s).',
            str_replace('_', ' ', $type),
            $this->fmt($wanted),
            $this->fmt($available),
            $this->fmt((float) $balance->quantity),
            $this->fmt((float) $balance->reserved),
        );
    }

    private function balanceQuery(int $companyId, int $productId, ?int $variantId, ?int $godownId, ?int $locationId): Builder
    {
        return StockBalance::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->when($godownId !== null, fn (Builder $query) => $query->where('godown_id', $godownId))
            ->when($locationId !== null, fn (Builder $query) => $query->where('location_id', $locationId));
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, self::PRECISION, '.', ''), '0'), '.');
    }
}
