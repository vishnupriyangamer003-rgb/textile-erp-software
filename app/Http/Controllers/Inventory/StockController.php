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
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Stock enquiry + corrections (PLAN Phase 4 task 4.3, doc §7).
 *
 * READ screens (`inventory.view`): the derived balances per address and the
 * append-only ledger they are computed from — both scoped to the active
 * company. The WRITE screen (`inventory.adjust`) posts a **correction**
 * movement through {@see StockPostingService} — never by editing a balance,
 * because the balance is derived data and the ledger is immutable.
 */
class StockController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** On-hand / reserved / available per stock address. */
    public function balances(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = $request->string('q')->toString();

        $balances = StockBalance::query()
            ->forCompany($companyId)
            ->with(['product:id,code,name', 'variant:id,sku,name', 'godown:id,code,name', 'location:id,code,name'])
            ->when($term !== '', fn ($query) => $query->whereHas('product', fn ($q) => $q
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->when($request->filled('godown_id'), fn ($query) => $query->where('godown_id', $request->integer('godown_id')))
            ->orderBy('product_id')
            ->orderBy('godown_id')
            ->paginate(25)
            ->withQueryString();

        return view('inventory.stock', [
            'balances' => $balances,
            'term' => $term,
            'godowns' => Godown::query()->forCompany($companyId)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /** The append-only ledger, newest first. */
    public function movements(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = $request->string('q')->toString();
        $type = $request->string('type')->toString();

        $movements = StockMovement::query()
            ->forCompany($companyId)
            ->with(['product:id,code,name', 'variant:id,sku,name', 'godown:id,code,name', 'location:id,code,name', 'user:id,username,name'])
            ->when($term !== '', fn ($query) => $query->whereHas('product', fn ($q) => $q
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->when(
                $type !== '' && in_array($type, array_merge(StockMovement::ON_HAND_TYPES, StockMovement::RESERVED_TYPES), true),
                fn ($query) => $query->where('movement_type', $type),
            )
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('inventory.movements', [
            'movements' => $movements,
            'term' => $term,
            'type' => $type,
            'types' => array_merge(StockMovement::ON_HAND_TYPES, StockMovement::RESERVED_TYPES),
        ]);
    }

    /** The correction form (`inventory.adjust`). */
    public function createAdjustment(): View|RedirectResponse
    {
        $companyId = $this->scope()->id();

        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('inventory.adjustments.create', [
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)
                ->orderBy('code')->get(['id', 'code', 'name']),
            'godowns' => Godown::query()->forCompany($companyId)->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')->get(),
        ]);
    }

    /**
     * Post a signed correction: + found during a hand count, − missing/
     * damaged. The reason is mandatory (the service refuses without one).
     */
    public function storeAdjustment(Request $request): RedirectResponse
    {
        $companyId = $this->scope()->id();

        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('company_id', $companyId)],
            'godown_id' => ['required', 'integer', Rule::exists('godowns', 'id')->where('company_id', $companyId)],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('company_id', $companyId)],
            'quantity' => ['required', 'numeric', 'between:-1000000000,1000000000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $locationId = $data['location_id'] ?? null;

        try {
            app(StockPostingService::class)->post([
                'company_id' => $companyId,
                'movement_type' => StockMovement::TYPE_CORRECTION,
                'product_id' => (int) $data['product_id'],
                'godown_id' => (int) $data['godown_id'],
                'location_id' => $locationId !== null ? (int) $locationId : null,
                'quantity' => (float) $data['quantity'],
                'reason' => $data['reason'],
                'note' => $data['note'] ?? null,
                'user_id' => auth()->id(),
            ]);
        } catch (InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('inventory.stock.index')
            ->with('success', sprintf('Correction posted (%s%s) with reason.', $data['quantity'] > 0 ? '+' : '', $data['quantity']));
    }
}
