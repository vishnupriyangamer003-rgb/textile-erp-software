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

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Godown;
use App\Models\Product;
use App\Models\SalesAllocation;
use App\Models\StockBalance;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reservations — the promised-but-still-on-the-shelf half of the ledger
 * (PLAN Phase 4: movement types `reserve` / `unreserve`).
 *
 * A reservation shrinks **available** (on-hand − reserved) without touching
 * on-hand, so sales can promise stock that production may not have issued
 * yet. Like every other write here it goes through
 * {@see StockPostingService} — this controller never edits a balance —
 * and the ledger row it appends is what `violations()` later reconciles.
 *
 * READ (`inventory.view`): the open reservations per address.
 * WRITE (`inventory.adjust`): reserve and release, same gate as a
 * correction — both change what may be issued.
 */
class ReservationController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** Addresses currently holding a reservation, plus the promised total. */
    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = $request->string('q')->toString();

        $reservations = StockBalance::query()
            ->forCompany($companyId)
            ->where('reserved', '>', 0)
            ->with(['product:id,code,name', 'variant:id,sku,name', 'godown:id,code,name', 'location:id,code,name'])
            ->when($term !== '', fn ($query) => $query->whereHas('product', fn ($q) => $q
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->when($request->filled('godown_id'), fn ($query) => $query->where('godown_id', $request->integer('godown_id')))
            ->orderBy('product_id')
            ->orderBy('godown_id')
            ->paginate(25)
            ->withQueryString();

        $totals = StockBalance::query()
            ->forCompany($companyId)
            ->where('reserved', '>', 0)
            ->selectRaw('COALESCE(SUM(reserved), 0) AS promised, COUNT(*) AS addresses')
            ->first();

        return view('inventory.reservations.index', [
            'reservations' => $reservations,
            'promised' => (float) ($totals->promised ?? 0),
            'addresses' => (int) ($totals->addresses ?? 0),
            'term' => $term,
            'godowns' => Godown::query()->forCompany($companyId)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /** The reserve form (`inventory.adjust`), same shape as a correction. */
    public function create(): View|RedirectResponse
    {
        $companyId = $this->scope()->id();

        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('inventory.reservations.create', [
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)
                ->orderBy('code')->get(['id', 'code', 'name']),
            'godowns' => Godown::query()->forCompany($companyId)->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')->get(),
        ]);
    }

    /**
     * Promise quantity at an address: available shrinks, on-hand does not.
     *
     * The service refuses a reservation larger than what is on hand at that
     * exact address, so this is safe to call directly — nothing is written
     * when it says no.
     */
    public function store(Request $request): RedirectResponse
    {
        $companyId = $this->scope()->id();

        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('company_id', $companyId)],
            'godown_id' => ['required', 'integer', Rule::exists('godowns', 'id')->where('company_id', $companyId)],
            'location_id' => [
                'nullable', 'integer',
                // A bin belongs to exactly one godown — never post to (godown A, bin of B).
                Rule::exists('locations', 'id')
                    ->where('company_id', $companyId)
                    ->where('godown_id', $request->input('godown_id')),
            ],
            'quantity' => ['required', 'numeric', 'gt:0', 'lt:1000000000'],
            'reference' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            app(StockPostingService::class)->reserve([
                'company_id' => $companyId,
                'product_id' => (int) $data['product_id'],
                'godown_id' => (int) $data['godown_id'],
                'location_id' => isset($data['location_id']) ? (int) $data['location_id'] : null,
                'quantity' => (float) $data['quantity'],
                'reference' => $data['reference'],
                'note' => $data['note'] ?? null,
                'user_id' => auth()->id(),
            ]);
        } catch (InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('inventory.reservations.index')
            ->with('success', sprintf('Reserved %s against %s.', $data['quantity'], $data['reference']));
    }

    /**
     * Give a reservation back (`unreserve`) — the promise is cancelled, so
     * available climbs again. Capped by the service: you can never release
     * more than the address currently holds as reserved.
     */
    public function release(Request $request, StockBalance $balance): RedirectResponse
    {
        abort_unless($balance->company_id === $this->scope()->id(), 403, 'This reservation belongs to another company.');

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($balance, $data): void {
                $lockedBalance = StockBalance::query()
                    ->whereKey($balance->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $activeSalesPromised = SalesAllocation::query()
                    ->forCompany($lockedBalance->company_id)
                    ->where('product_id', $lockedBalance->product_id)
                    ->where('product_variant_id', $lockedBalance->product_variant_id)
                    ->where('godown_id', $lockedBalance->godown_id)
                    ->where('location_id', $lockedBalance->location_id)
                    ->whereIn('status', [
                        SalesAllocation::STATUS_ACTIVE,
                        SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
                    ])
                    ->get()
                    ->sum(fn (SalesAllocation $allocation): float => $allocation->remainingQuantity());

                $afterRelease = round((float) $lockedBalance->reserved - (float) $data['quantity'], 6);

                if ($afterRelease < round($activeSalesPromised - 0.000001, 6)) {
                    throw new InventoryException(sprintf(
                        'Cannot release %s: %s is allocated to active Sales Orders — release the Sales Allocation on the Sales Order instead.',
                        rtrim(rtrim(number_format((float) $data['quantity'], 6, '.', ''), '0'), '.'),
                        rtrim(rtrim(number_format($activeSalesPromised, 6, '.', ''), '0'), '.'),
                    ));
                }

                app(StockPostingService::class)->release([
                    'company_id' => $lockedBalance->company_id,
                    'product_id' => $lockedBalance->product_id,
                    'product_variant_id' => $lockedBalance->product_variant_id,
                    'godown_id' => $lockedBalance->godown_id,
                    'location_id' => $lockedBalance->location_id,
                    'quantity' => (float) $data['quantity'],
                    'note' => $data['note'] ?? null,
                    'user_id' => auth()->id(),
                ]);
            });
        } catch (InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('inventory.reservations.index')
            ->with('success', sprintf('Released %s — it is available again.', $data['quantity']));
    }
}
