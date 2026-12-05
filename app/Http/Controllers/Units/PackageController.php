<?php

namespace App\Http\Controllers\Units;

use App\Http\Controllers\Controller;
use App\Http\Requests\Units\PackageRequest;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Units\PackageException;
use App\Support\Units\PackageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
