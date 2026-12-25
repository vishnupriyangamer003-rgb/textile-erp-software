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

use App\Models\InventoryPackage;
use App\Support\Units\PackageException;
use App\Support\Units\PackageService;
use Illuminate\Support\Facades\DB;

/**
 * One package move = ledger rows + package journal entry, in ONE transaction
 * (PLAN Phase 4 task 4.3/4.4).
 *
 * WHY THIS CLASS EXISTS: `packages/{package}/transfer` (the screen) and the
 * demo seeder must both tell exactly the same truth. Sharing this bridge
 * means there is no second, slightly different copy of the ordering
 * (stock ledger first, package journal second) — which is the whole reason a
 * refused ledger transfer rolls the package journal back with it.
 */
class PackageStockBridge
{
    /**
     * Move a package's stock to a new address.
     *
     * First addressing of a never-located package posts one `inward`
     * ({@see StockPostingService::receive}); an already-addressed package posts
     * the usual two linked `transfer` legs. The package's own journal row is
     * written inside the same transaction, after the ledger succeeded.
     *
     * @throws InventoryException when the ledger refuses (insufficient balance, bad address)
     * @throws PackageException when the package journal refuses (closed, empty)
     */
    public function address(
        InventoryPackage $package,
        int $godownId,
        ?int $locationId = null,
        ?int $userId = null,
        ?string $note = null,
    ): void {
        DB::transaction(function () use ($package, $godownId, $locationId, $userId, $note) {
            $stock = app(StockPostingService::class);
            $quantity = (float) $package->available_quantity;

            if ($package->godown_id === null) {
                // First addressing: the package's stock only now enters the
                // ledger — posted as an inward at the target address.
                $stock->receive([
                    'company_id' => $package->company_id,
                    'product_id' => $package->product_id,
                    'product_variant_id' => $package->product_variant_id,
                    'godown_id' => $godownId,
                    'location_id' => $locationId,
                    'quantity' => $quantity,
                    'package_id' => $package->id,
                    'reference' => 'PKG '.$package->package_code,
                    'note' => 'Package first addressed',
                    'user_id' => $userId,
                ]);
            } else {
                $stock->transfer([
                    'company_id' => $package->company_id,
                    'product_id' => $package->product_id,
                    'product_variant_id' => $package->product_variant_id,
                    'package_id' => $package->id,
                    'from_godown_id' => (int) $package->godown_id,
                    'from_location_id' => $package->location_id,
                    'to_godown_id' => $godownId,
                    'to_location_id' => $locationId,
                    'quantity' => $quantity,
                    'reference' => 'PKG '.$package->package_code,
                    'user_id' => $userId,
                ]);
            }

            app(PackageService::class)->transfer($package, $godownId, $locationId, $userId, $note);
        });
    }
}
