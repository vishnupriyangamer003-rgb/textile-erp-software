<?php

namespace App\Http\Controllers\Units;

use App\Http\Controllers\Controller;
use App\Http\Requests\Units\PackageRequest;
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Units\PackageException;
use App\Support\Units\PackageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Company-scoped package screens (doc §6.3/§6.4). Every operation runs through
 * {@see PackageService} so it stays transactional and journaled; the operator
 * sees a friendly message instead of a 500 whenever the service refuses.
 */
class PackageController extends Controller
{
    /** Active company for THIS request — resolved lazily (Laravel caches controllers on the route). */
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        $packages = InventoryPackage::query()
            ->forCompany($this->scope()->id())
            ->with(['product', 'packageType', 'stockUnit', 'variant'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('package_code', 'like', $term)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term)));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('packages.index', compact('packages'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first.');
        }

        return view('packages.create', $this->formData());
    }

    public function store(PackageRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $package = app(PackageService::class)->create(
                $data + ['company_id' => $this->scope()->id()],
                auth()->id(),
            );
        } catch (PackageException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('packages.show', $package)
            ->with('success', "Package {$package->package_code} created.");
    }

    public function show(InventoryPackage $package): View|RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $package->load(['product', 'variant', 'packageType', 'stockUnit', 'movements.user', 'movements.relatedPackage']);

        $siblingCodes = $this->siblingPackages($package);

        return view('packages.show', [
            'package' => $package,
            'siblings' => $siblingCodes,
            'godowns' => Godown::query()
                ->forCompany($package->company_id)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
            'aggregate' => app(PackageService::class)->aggregateAvailable(
                (int) $package->company_id,
                (int) $package->product_id,
                $package->product_variant_id ? (int) $package->product_variant_id : null,
            ),
        ]);
    }

    // ------------------------------------------------------------- operations

    public function issue(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'reference' => ['nullable', 'string', 'max:64'],
        ]);

        return $this->run($package, fn () => app(PackageService::class)->partialIssue(
            $package,
            (float) $data['quantity'],
            auth()->id(),
            $data['reference'] ?? null,
        ), 'Quantity issued.');
    }

    public function split(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $raw = (string) $request->input('quantities', '');
        $parts = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $quantities = array_values(array_map(fn ($part) => (float) str_replace(',', '.', $part), $parts));

        if ($quantities === []) {
            return back()->withInput()->with('error', 'A split needs at least one quantity.');
        }

        foreach ($quantities as $quantity) {
            if ($quantity <= 0) {
                return back()->withInput()->with('error', 'Every part of a split needs a quantity greater than zero.');
            }
        }

        return $this->run($package, function () use ($package, $quantities) {
            $children = app(PackageService::class)->split(
                $package,
                array_map(fn (float $quantity) => ['quantity' => $quantity], $quantities),
                auth()->id(),
            );

            return $children;
        }, 'Package split into '.count($quantities).' parts.');
    }

    public function relabel(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $data = $request->validate([
            'package_code' => [
                'required', 'string', 'max:64',
                'regex:/^[A-Za-z0-9_.-]+$/',
                Rule::unique('inventory_packages', 'package_code')
                    ->where('company_id', $package->company_id)
                    ->ignore($package->id),
            ],
        ]);

        return $this->run($package, fn () => app(PackageService::class)->relabel($package, $data['package_code'], auth()->id()), 'Package relabelled.');
    }

    public function merge(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:inventory_packages,id'],
        ]);

        $target = InventoryPackage::query()
            ->forCompany($this->scope()->id())
            ->find($data['target_id']);

        if ($target === null) {
            return back()->with('error', 'That package does not exist in this company.');
        }

        return $this->run($package, fn () => app(PackageService::class)->merge($target, $package, auth()->id()), 'Packages merged.');
    }

    public function close(InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        return $this->run($package, fn () => app(PackageService::class)->close($package, auth()->id()), 'Package closed.');
    }

    public function reject(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return $this->run($package, fn () => app(PackageService::class)->reject($package, $data['reason'], auth()->id()), 'Package rejected.');
    }

    /**
     * Move the package's stock to another godown/location (Phase 4).
     *
     * ONE operation writes TWO records inside one transaction: the package
     * journal entry ({@see PackageService::transfer}) and the stock ledger
     * ({@see StockPostingService} — transfer rows when the package already
     * sits at an address, a first `inward` when it was never addressed).
     * Any refusal (closed package, unknown address, insufficient balance)
     * rolls the whole thing back, so the package never points at an address
     * whose ledger disagrees.
     */
    public function transfer(Request $request, InventoryPackage $package): RedirectResponse
    {
        $this->denyUnlessInScope($package);

        $data = $request->validate([
            'godown_id' => ['required', 'integer', Rule::exists('godowns', 'id')
                ->where('company_id', $package->company_id)],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')
                ->where('company_id', $package->company_id)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($package->status !== InventoryPackage::STATUS_OPEN) {
            return back()->with('error', 'Only open packages can be transferred.');
        }

        $godownId = (int) $data['godown_id'];
        $locationId = $data['location_id'] ?? null;
        $locationId = $locationId !== null ? (int) $locationId : null;

        if ($locationId !== null) {
            $locationBelongs = Location::query()
                ->where('id', $locationId)
                ->where('godown_id', $godownId)
                ->exists();

            if (! $locationBelongs) {
                return back()->with('error', 'That location does not belong to the chosen godown.');
            }
        }

        if ((int) $package->godown_id === $godownId
            && (int) ($package->location_id ?? 0) === ($locationId ?? 0)
        ) {
            return back()->with('error', 'The package already sits at that address.');
        }

        $quantity = (float) $package->available_quantity;

        if ($quantity <= 0) {
            return back()->with('error', 'This package has no quantity left to move.');
        }

        try {
            DB::transaction(function () use ($package, $godownId, $locationId, $quantity) {
                $stock = app(StockPostingService::class);

                if ($package->godown_id === null) {
                    // First addressing: the package's stock only now enters
                    // the ledger — posted as an inward at the target address.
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
                        'user_id' => auth()->id(),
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
                        'user_id' => auth()->id(),
                    ]);
                }

                app(PackageService::class)->transfer($package, $godownId, $locationId, auth()->id(), $data['note'] ?? null);
            });
        } catch (InventoryException|PackageException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Package moved to the new address.');
    }

    // -------------------------------------------------------------- internals

    /**
     * Run one service operation, translating an operator-fixable refusal into
     * a flash message instead of an error page.
     *
     * @param  callable(): mixed  $operation
     */
    private function run(InventoryPackage $package, callable $operation, string $success): RedirectResponse
    {
        try {
            $operation();
        } catch (PackageException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', $success);
    }

    private function denyUnlessInScope(InventoryPackage $package): void
    {
        abort_unless($package->company_id === $this->scope()->id(), 403, 'This package belongs to another company.');
    }

    /** Open packages of the same product that this one may be merged into. */
    /** @return array<int, array{id: int, code: string}> */
    private function siblingPackages(InventoryPackage $package): array
    {
        return InventoryPackage::query()
            ->forCompany($package->company_id)
            ->where('product_id', $package->product_id)
            ->where('product_variant_id', $package->product_variant_id)
            ->where('id', '!=', $package->id)
            ->where('status', InventoryPackage::STATUS_OPEN)
            ->orderBy('package_code')
            ->get(['id', 'package_code'])
            ->map(fn (InventoryPackage $sibling) => ['id' => (int) $sibling->id, 'code' => $sibling->package_code])
            ->all();
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        $companyId = $this->scope()->id();

        return [
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)
                ->with('product:id,code,name')->orderBy('sku')->limit(100)->get(),
            'packageTypes' => Unit::query()
                ->whereHas('category', fn ($query) => $query->where('is_convertible', false))
                ->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'stockUnits' => Unit::query()
                ->whereHas('category', fn ($query) => $query->where('is_convertible', true))
                ->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
        ];
    }
}
