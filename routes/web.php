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

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Bom\BomAttachmentController;
use App\Http\Controllers\Bom\BomController;
use App\Http\Controllers\Controls\ApprovalController;
use App\Http\Controllers\Controls\AuditLogController;
use App\Http\Controllers\Controls\NotificationController;
use App\Http\Controllers\Controls\SettingsController;
use App\Http\Controllers\DataTransferController;
use App\Http\Controllers\Finance\InvoiceController;
use App\Http\Controllers\Finance\PartyLedgerController;
use App\Http\Controllers\Finance\ProductionCostController;
use App\Http\Controllers\Formula\FormulaController;
use App\Http\Controllers\Inventory\GodownController;
use App\Http\Controllers\Inventory\ReservationController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Masters\CategoryController;
use App\Http\Controllers\Masters\CustomerController;
use App\Http\Controllers\Masters\ProductAttributeController;
use App\Http\Controllers\Masters\ProductController;
use App\Http\Controllers\Masters\ProductTypeController;
use App\Http\Controllers\Masters\SupplierController;
use App\Http\Controllers\Organisation\BranchController;
use App\Http\Controllers\Organisation\CompanyController;
use App\Http\Controllers\Organisation\DepartmentController;
use App\Http\Controllers\Organisation\SectionController;
use App\Http\Controllers\Production\ProductionAttachmentController;
use App\Http\Controllers\Production\ProductionMaterialController;
use App\Http\Controllers\Production\ProductionOrderController;
use App\Http\Controllers\Production\ProductionOutputController;
use App\Http\Controllers\Production\ProductionStageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Purchase\GoodsReceiptController;
use App\Http\Controllers\Purchase\PurchaseOrderController;
use App\Http\Controllers\Quality\HoldController;
use App\Http\Controllers\Quality\InspectionController;
use App\Http\Controllers\Quality\QualityAttachmentController;
use App\Http\Controllers\Quality\QualityStandardController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\DispatchController;
use App\Http\Controllers\Sales\SalesAllocationController;
use App\Http\Controllers\Sales\SalesOrderController;
use App\Http\Controllers\Sales\SalesProductionRequirementController;
use App\Http\Controllers\Staff\StaffController;
use App\Http\Controllers\Staff\StaffExpenseController;
use App\Http\Controllers\Staff\StaffSalaryController;
use App\Http\Controllers\SuperAdmin\ActivityController;
use App\Http\Controllers\SuperAdmin\CompanyConnectionController;
use App\Http\Controllers\SuperAdmin\CompanyUserController;
use App\Http\Controllers\SuperAdmin\ControlPlaneController;
use App\Http\Controllers\SuperAdmin\ImpersonationController;
use App\Http\Controllers\SuperAdmin\LifecycleController;
use App\Http\Controllers\SuperAdmin\LoginPolicyController;
use App\Http\Controllers\SuperAdmin\MaintenanceController;
use App\Http\Controllers\SuperAdmin\PlanController;
use App\Http\Controllers\SuperAdmin\ProvisionController;
use App\Http\Controllers\SuperAdmin\StudioController;
use App\Http\Controllers\SuperAdmin\TemplateController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\Ui\FloorConsoleController;
use App\Http\Controllers\Ui\GlobalSearchController;
use App\Http\Controllers\Ui\HandbookController;
use App\Http\Controllers\Ui\OnboardingController;
use App\Http\Controllers\Ui\TraceabilityController;
use App\Http\Controllers\Units\PackageController;
use App\Http\Controllers\Units\UnitController;
use App\Http\Controllers\Wip\WipAssignmentController;
use App\Http\Controllers\Wip\WipBoardController;
use App\Http\Controllers\Wip\WipMovementController;
use App\Http\Controllers\Wip\WipRejectionController;
use App\Http\Controllers\Wip\WipRouteController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockBalance;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthenticatedSessionController::class, 'create'])
    ->middleware('guest')
    ->name('home');

Route::get('/dashboard', function () {
    $companyId = app(CurrentCompany::class)->id();

    // Derived read-only KPIs — never mutate ledger or order tables from the dashboard.
    // A null company (first-run install) displays placeholders until setup begins.
    $stock = $companyId === null ? null : StockBalance::query()
        ->forCompany($companyId)
        ->selectRaw('COALESCE(SUM(quantity), 0) AS on_hand, COALESCE(SUM(reserved), 0) AS promised, COUNT(*) AS addresses')
        ->first();

    $pendingReceipts = $companyId === null ? null : PurchaseOrder::query()
        ->forCompany($companyId)
        ->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
        ->count();

    $workInProgress = $companyId === null ? null : ProductionOrder::query()
        ->forCompany($companyId)
        ->whereIn('status', [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS])
        ->count();

    $openSalesOrders = $companyId === null ? null : SalesOrder::query()
        ->forCompany($companyId)
        ->whereIn('status', [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED])
        ->count();

    return view('dashboard', [
        'onHand' => $stock === null ? null : round((float) $stock->on_hand, 6),
        'promised' => $stock === null ? null : round((float) $stock->promised, 6),
        'stockAddresses' => $stock === null ? 0 : (int) $stock->addresses,
        'pendingReceipts' => $pendingReceipts,
        'workInProgress' => $workInProgress,
        'openSalesOrders' => $openSalesOrders,
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

/*
|--------------------------------------------------------------------------
| Units & packaging (PLAN Phase 3)
|--------------------------------------------------------------------------
| Two URI prefixes, two route-name namespaces (`units.` = the global
| catalogue at /units, `packages.` = the company-scoped journal at
| /packages), both gated by the same `units.*` abilities so the route-derived
| authz matrix (tests/Feature/Authz) pins them under two entries.
*/
Route::middleware(['auth', 'verified'])->group(function () {

    // ---- global unit catalogue -----------------------------------------
    Route::prefix('units')->name('units.')->group(function () {

        Route::middleware('permission:units.view')->group(function () {
            Route::get('/', [UnitController::class, 'index'])->name('index');
        });

        Route::middleware('permission:units.create')->group(function () {
            Route::get('create', [UnitController::class, 'create'])->name('create');
            Route::post('/', [UnitController::class, 'store'])->name('store');
            Route::post('conversions', [UnitController::class, 'storeConversion'])->name('conversions.store');
        });

        Route::middleware('permission:units.update')->group(function () {
            Route::get('{unit}/edit', [UnitController::class, 'edit'])->name('edit');
            Route::put('{unit}', [UnitController::class, 'update'])->name('update');
        });

        Route::middleware('permission:units.delete')->group(function () {
            Route::delete('{unit}', [UnitController::class, 'destroy'])->name('destroy');
            Route::delete('conversions/{conversion}', [UnitController::class, 'destroyConversion'])->name('conversions.destroy');
        });
    });

    // ---- company-scoped package operations -------------------------------
    Route::prefix('packages')->name('packages.')->group(function () {

        Route::middleware('permission:units.view')->group(function () {
            Route::get('/', [PackageController::class, 'index'])->name('index');
            Route::get('create', [PackageController::class, 'create'])->name('create');
            Route::get('{package}/slip', [FloorConsoleController::class, 'packageSlip'])->name('slip');
            Route::get('{package}/trace', [TraceabilityController::class, 'package'])->name('trace');
            Route::get('{package}', [PackageController::class, 'show'])->name('show');
        });

        Route::middleware('permission:units.create')->group(function () {
            Route::post('/', [PackageController::class, 'store'])->name('store');
        });

        Route::middleware('permission:units.update')->group(function () {
            Route::post('{package}/issue', [PackageController::class, 'issue'])->name('issue');
            Route::post('{package}/split', [PackageController::class, 'split'])->name('split');
            Route::post('{package}/relabel', [PackageController::class, 'relabel'])->name('relabel');
            Route::post('{package}/merge', [PackageController::class, 'merge'])->name('merge');
            Route::post('{package}/close', [PackageController::class, 'close'])->name('close');
            Route::post('{package}/reject', [PackageController::class, 'reject'])->name('reject');
            // Phase 4: the address transfer the package journal always had —
            // now also posting the stock ledger through StockPostingService.
            Route::post('{package}/transfer', [PackageController::class, 'transfer'])->name('transfer');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Inventory — godowns & locations (PLAN Phase 4, task 4.2)
    |--------------------------------------------------------------------------
    | The stock ADDRESS master: `/inventory/godowns` inside the `inventory.`
    | route-name namespace, gated by the four `inventory.*` abilities
    | (view / create / update / adjust — deletion is an `adjust`, matching
    | RolePermissionSeeder's action list). Pinned in AuthzMatrixTest.
    */
    Route::prefix('inventory')->name('inventory.')->group(function () {

        Route::middleware('permission:inventory.view')->group(function () {
            Route::get('godowns', [GodownController::class, 'index'])->name('godowns.index');
            Route::get('stock', [StockController::class, 'balances'])->name('stock.index');
            Route::get('movements', [StockController::class, 'movements'])->name('movements.index');
            Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
        });

        Route::middleware('permission:inventory.create')->group(function () {
            Route::get('godowns/create', [GodownController::class, 'create'])->name('godowns.create');
            Route::post('godowns', [GodownController::class, 'store'])->name('godowns.store');
            Route::post('godowns/{godown}/locations', [GodownController::class, 'storeLocation'])
                ->name('godowns.locations.store');
        });

        Route::middleware('permission:inventory.update')->group(function () {
            Route::get('godowns/{godown}/edit', [GodownController::class, 'edit'])->name('godowns.edit');
            Route::put('godowns/{godown}', [GodownController::class, 'update'])->name('godowns.update');
            Route::put('locations/{location}', [GodownController::class, 'updateLocation'])->name('locations.update');
        });

        Route::middleware('permission:inventory.adjust')->group(function () {
            Route::get('adjustments/create', [StockController::class, 'createAdjustment'])->name('adjustments.create');
            Route::post('adjustments', [StockController::class, 'storeAdjustment'])->name('adjustments.store');
            // Reservations shrink/grow AVAILABLE only — same gate as a
            // correction, because both decide what may be issued.
            Route::get('reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
            Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
            Route::post('reservations/{balance}/release', [ReservationController::class, 'release'])->name('reservations.release');
            Route::delete('godowns/{godown}', [GodownController::class, 'destroy'])->name('godowns.destroy');
            Route::delete('locations/{location}', [GodownController::class, 'destroyLocation'])->name('locations.destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Purchase & Goods Receipt (PLAN Phase 5, doc §7)
    |--------------------------------------------------------------------------
    | Static `/create` routes are registered before `{purchase_order}` and
    | `{goods_receipt}` so route matching never shadows them.
    */
    Route::prefix('purchase')->name('purchase.')->group(function () {

        Route::middleware('permission:purchase.view')->group(function () {
            Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
            Route::get('grns', [GoodsReceiptController::class, 'index'])->name('grns.index');
        });

        Route::middleware('permission:purchase.create')->group(function () {
            Route::get('orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
            Route::post('orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
            Route::get('grns/create', [GoodsReceiptController::class, 'create'])->name('grns.create');
            Route::post('grns', [GoodsReceiptController::class, 'store'])->name('grns.store');
        });

        Route::middleware('permission:purchase.view')->group(function () {
            Route::get('orders/{purchase_order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
            Route::get('grns/{goods_receipt}', [GoodsReceiptController::class, 'show'])->name('grns.show');
            // Phase 18 — 4-preset printable document views (Super-Admin template per company).
            Route::get('orders/{purchase_order}/print', [PurchaseOrderController::class, 'print'])->name('orders.print');
            Route::get('grns/{goods_receipt}/print', [GoodsReceiptController::class, 'print'])->name('grns.print');
        });

        Route::middleware('permission:purchase.update')->group(function () {
            Route::get('orders/{purchase_order}/edit', [PurchaseOrderController::class, 'edit'])->name('orders.edit');
            Route::put('orders/{purchase_order}', [PurchaseOrderController::class, 'update'])->name('orders.update');
            Route::post('orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->name('orders.submit');
            Route::post('orders/{purchase_order}/close', [PurchaseOrderController::class, 'close'])->name('orders.close');
            Route::post('orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('grns/{goods_receipt}/post', [GoodsReceiptController::class, 'post'])->name('grns.post');
        });

        Route::middleware('permission:purchase.approve')->group(function () {
            Route::post('orders/{purchase_order}/approve', [PurchaseOrderController::class, 'approve'])->name('orders.approve');
        });

        Route::middleware('permission:purchase.delete')->group(function () {
            Route::delete('orders/{purchase_order}', [PurchaseOrderController::class, 'destroy'])->name('orders.destroy');
            Route::delete('grns/{goods_receipt}', [GoodsReceiptController::class, 'destroy'])->name('grns.destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Quality — standards, inspections & hold disposition (PLAN Phase 6, M6)
    |--------------------------------------------------------------------------
    | Static `/create` paths are registered before `{standard}` / `{inspection}`
    | so they can never be swallowed by route-model binding. Four permission
    | gates mirror the seeded `quality.*` abilities: view / create / update /
    | approve — where `approve` is the verdict sign-off AND anything that moves
    | held stock (a release posts through StockPostingService).
    */
    Route::prefix('quality')->name('quality.')->group(function () {

        Route::middleware('permission:quality.create')->group(function () {
            Route::get('standards/create', [QualityStandardController::class, 'create'])->name('standards.create');
            Route::post('standards', [QualityStandardController::class, 'store'])->name('standards.store');
            Route::get('inspections/create', [InspectionController::class, 'create'])->name('inspections.create');
            Route::post('inspections', [InspectionController::class, 'store'])->name('inspections.store');
        });

        Route::middleware('permission:quality.view')->group(function () {
            Route::get('standards', [QualityStandardController::class, 'index'])->name('standards.index');
            Route::get('inspections', [InspectionController::class, 'index'])->name('inspections.index');
            Route::get('holds', [HoldController::class, 'index'])->name('holds.index');
            Route::get('standards/{standard}', [QualityStandardController::class, 'show'])->name('standards.show');
            Route::get('inspections/{inspection}', [InspectionController::class, 'show'])->name('inspections.show');
            Route::get('attachments/{attachment}/download', [QualityAttachmentController::class, 'download'])->name('attachments.download');
        });

        Route::middleware('permission:quality.update')->group(function () {
            Route::get('standards/{standard}/edit', [QualityStandardController::class, 'edit'])->name('standards.edit');
            Route::put('standards/{standard}', [QualityStandardController::class, 'update'])->name('standards.update');
            Route::post('inspections/{inspection}/results', [InspectionController::class, 'storeResults'])->name('inspections.results.store');
            Route::post('attachments', [QualityAttachmentController::class, 'store'])
                ->middleware('throttle:uploads')
                ->name('attachments.store');
            Route::delete('attachments/{attachment}', [QualityAttachmentController::class, 'destroy'])->name('attachments.destroy');
        });

        Route::middleware('permission:quality.approve')->group(function () {
            Route::post('inspections/{inspection}/complete', [InspectionController::class, 'complete'])->name('inspections.complete');
            Route::post('holds/{goods_receipt_item}/dispose', [HoldController::class, 'store'])->name('holds.dispose');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Formula engine (PLAN Phase 7, M7)
    |--------------------------------------------------------------------------
    | A formula is a versioned, unit-aware calculation. `formulas.*` gates the
    | same four seeded abilities: view / create / update / approve. Drafts are
    | editable, an approved version is immutable, and approval refuses a version
    | whose stored test cases fail — all enforced by FormulaService, never here.
    */
    Route::prefix('formulas')->name('formulas.')->group(function () {

        Route::middleware('permission:formulas.create')->group(function () {
            Route::get('create', [FormulaController::class, 'create'])->name('create');
            Route::post('/', [FormulaController::class, 'store'])->name('store');
        });

        Route::middleware('permission:formulas.view')->group(function () {
            Route::get('/', [FormulaController::class, 'index'])->name('index');
            Route::get('{formula}', [FormulaController::class, 'show'])->name('show');
            Route::post('{formula}/versions/{version}/preview', [FormulaController::class, 'preview'])->name('versions.preview');
        });

        Route::middleware('permission:formulas.update')->group(function () {
            Route::get('{formula}/versions/{version}/edit', [FormulaController::class, 'edit'])->name('versions.edit');
            Route::put('{formula}/versions/{version}', [FormulaController::class, 'update'])->name('versions.update');
            Route::post('{formula}/versions', [FormulaController::class, 'storeVersion'])->name('versions.store');
            Route::post('{formula}/versions/{version}/test', [FormulaController::class, 'runTests'])->name('versions.test');
        });

        Route::middleware('permission:formulas.approve')->group(function () {
            Route::post('{formula}/versions/{version}/approve', [FormulaController::class, 'approve'])->name('versions.approve');
            Route::post('{formula}/versions/{version}/retire', [FormulaController::class, 'retire'])->name('versions.retire');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Bill of materials (PLAN Phase 7, M7)
    |--------------------------------------------------------------------------
    | `bom.*` mirrors `formulas.*` (view / create / update / approve). Explosion
    | runs through BomExplosionService; attachments reuse the shared
    | AttachmentService so spec sheets follow the same MIME/size/audit rules.
    */
    Route::prefix('bom')->name('bom.')->group(function () {

        Route::middleware('permission:bom.create')->group(function () {
            Route::get('create', [BomController::class, 'create'])->name('create');
            Route::post('/', [BomController::class, 'store'])->name('store');
        });

        Route::middleware('permission:bom.view')->group(function () {
            Route::get('/', [BomController::class, 'index'])->name('index');
            Route::get('{bom}', [BomController::class, 'show'])->name('show');
            Route::post('{bom}/explode', [BomController::class, 'explode'])->name('explode');
            Route::get('attachments/{attachment}/download', [BomAttachmentController::class, 'download'])->name('attachments.download');
        });

        Route::middleware('permission:bom.update')->group(function () {
            Route::get('{bom}/versions/{version}/edit', [BomController::class, 'edit'])->name('versions.edit');
            Route::put('{bom}/versions/{version}', [BomController::class, 'update'])->name('versions.update');
            Route::post('{bom}/versions', [BomController::class, 'storeVersion'])->name('versions.store');
            Route::post('attachments', [BomAttachmentController::class, 'store'])
                ->middleware('throttle:uploads')
                ->name('attachments.store');
            Route::delete('attachments/{attachment}', [BomAttachmentController::class, 'destroy'])->name('attachments.destroy');
        });

        Route::middleware('permission:bom.approve')->group(function () {
            Route::post('{bom}/versions/{version}/approve', [BomController::class, 'approve'])->name('versions.approve');
            Route::post('{bom}/versions/{version}/retire', [BomController::class, 'retire'])->name('versions.retire');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Sales (PLAN Phase 8, doc §10.1)
    |--------------------------------------------------------------------------
    | Quantity-only customer orders, stock allocations, production shortfalls
    | and dispatches. Static `/create` routes are registered before
    | `{sales_order}` / `{dispatch}` so route-model binding never swallows them.
    |
    | Gate map (seeded `sales.*` abilities):
    |   view    — read screens + the live availability preview,
    |   create  — draft an order or a dispatch,
    |   update  — edit, allocate, release, request production, post a dispatch,
    |   approve — confirm an order (the commitment that makes lines allocatable),
    |   delete  — remove a draft order or a draft dispatch.
    */
    Route::prefix('sales')->name('sales.')->group(function () {

        Route::middleware('permission:sales.create')->group(function () {
            Route::get('orders/create', [SalesOrderController::class, 'create'])->name('orders.create');
            Route::post('orders', [SalesOrderController::class, 'store'])->name('orders.store');
            Route::get('dispatches/create', [DispatchController::class, 'create'])->name('dispatches.create');
            Route::post('dispatches', [DispatchController::class, 'store'])->name('dispatches.store');
        });

        Route::middleware('permission:sales.view')->group(function () {
            Route::get('orders', [SalesOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{sales_order}', [SalesOrderController::class, 'show'])->name('orders.show');
            Route::get('orders/{sales_order}/allocations', [SalesAllocationController::class, 'index'])->name('allocations.index');
            Route::get('orders/{sales_order}/requirements', [SalesProductionRequirementController::class, 'index'])->name('requirements.index');
            Route::get('availability', [SalesOrderController::class, 'availability'])->name('availability');
            Route::get('dispatches', [DispatchController::class, 'index'])->name('dispatches.index');
            Route::get('dispatches/{dispatch}/trace', [TraceabilityController::class, 'dispatch'])->name('dispatches.trace');
            Route::get('dispatches/{dispatch}', [DispatchController::class, 'show'])->name('dispatches.show');
            // Phase 18 — 4-preset printable dispatch bill/challan.
            Route::get('dispatches/{dispatch}/print', [DispatchController::class, 'print'])->name('dispatches.print');
        });

        Route::middleware('permission:sales.approve')->group(function () {
            Route::post('orders/{sales_order}/confirm', [SalesOrderController::class, 'confirm'])->name('orders.confirm');
        });

        Route::middleware('permission:sales.update')->group(function () {
            Route::get('orders/{sales_order}/edit', [SalesOrderController::class, 'edit'])->name('orders.edit');
            Route::put('orders/{sales_order}', [SalesOrderController::class, 'update'])->name('orders.update');
            Route::post('orders/{sales_order}/close', [SalesOrderController::class, 'close'])->name('orders.close');
            Route::post('orders/{sales_order}/cancel', [SalesOrderController::class, 'cancel'])->name('orders.cancel');

            Route::post('orders/{sales_order}/items/{sales_order_item}/allocations', [SalesAllocationController::class, 'store'])->name('allocations.store');
            Route::post('allocations/{allocation}/release', [SalesAllocationController::class, 'release'])->name('allocations.release');

            Route::post('orders/{sales_order}/items/{sales_order_item}/requirements', [SalesProductionRequirementController::class, 'store'])->name('requirements.store');
            Route::post('requirements/{requirement}/cancel', [SalesProductionRequirementController::class, 'cancel'])->name('requirements.cancel');

            Route::post('dispatches/{dispatch}/post', [DispatchController::class, 'post'])->name('dispatches.post');
        });

        Route::middleware('permission:sales.delete')->group(function () {
            Route::delete('orders/{sales_order}', [SalesOrderController::class, 'destroy'])->name('orders.destroy');
            Route::delete('dispatches/{dispatch}', [DispatchController::class, 'destroy'])->name('dispatches.destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Manufacturing (PLAN Phase 9, doc 11)
    |--------------------------------------------------------------------------
    | Quantity-only production orders: method policy, stage snapshots,
    | material issue/return/consumption and output with excess allocation.
    | Static `/create` routes register before `{production_order}` so route
    | model binding never swallows them.
    |
    | Gate map (seeded `production.*` abilities):
    |   view    - order list/detail, stage config, download a job card,
    |   create  - new order, issue/return/consume material, add a manual
    |             requirement, record output, add a stage,
    |   update  - start/complete/cancel an order, mark a stage done, edit or
    |             upload/attach a job card,
    |   delete  - remove a draft order or a stage row.
    */
    Route::prefix('production')->name('production.')->group(function () {

        Route::middleware('permission:production.create')->group(function () {
            Route::get('orders/create', [ProductionOrderController::class, 'create'])->name('orders.create');
            Route::post('orders', [ProductionOrderController::class, 'store'])->name('orders.store');
            Route::post('orders/{production_order}/issues', [ProductionMaterialController::class, 'store'])->name('materials.store');
            Route::post('orders/{production_order}/returns', [ProductionMaterialController::class, 'returns'])->name('materials.returns');
            Route::post('orders/{production_order}/consumptions', [ProductionMaterialController::class, 'consume'])->name('materials.consume');
            Route::post('orders/{production_order}/requirements', [ProductionMaterialController::class, 'requirement'])->name('materials.requirement');
            Route::post('orders/{production_order}/outputs', [ProductionOutputController::class, 'store'])->name('outputs.store');
            Route::post('stages', [ProductionStageController::class, 'store'])->name('stages.store');
        });

        Route::middleware('permission:production.view')->group(function () {
            Route::get('orders', [ProductionOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{production_order}/slip', [FloorConsoleController::class, 'jobCardSlip'])->name('orders.slip');
            Route::get('orders/{production_order}/trace', [TraceabilityController::class, 'productionOrder'])->name('orders.trace');
            Route::get('orders/{production_order}', [ProductionOrderController::class, 'show'])->name('orders.show');
            Route::get('stages', [ProductionStageController::class, 'index'])->name('stages.index');
            Route::get('attachments/{attachment}/download', [ProductionAttachmentController::class, 'download'])->name('attachments.download');
        });

        Route::middleware('permission:production.update')->group(function () {
            Route::post('orders/{production_order}/start', [ProductionOrderController::class, 'start'])->name('orders.start');
            Route::post('orders/{production_order}/complete', [ProductionOrderController::class, 'complete'])->name('orders.complete');
            Route::post('orders/{production_order}/cancel', [ProductionOrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('orders/{production_order}/stages/{production_order_stage}/complete', [ProductionOrderController::class, 'completeStage'])->name('orders.stages.complete');
            Route::put('stages/{production_stage}', [ProductionStageController::class, 'update'])->name('stages.update');
            Route::post('attachments', [ProductionAttachmentController::class, 'store'])
                ->middleware('throttle:uploads')
                ->name('attachments.store');
            Route::delete('attachments/{attachment}', [ProductionAttachmentController::class, 'destroy'])->name('attachments.destroy');
        });

        Route::middleware('permission:production.delete')->group(function () {
            Route::delete('orders/{production_order}', [ProductionOrderController::class, 'destroy'])->name('orders.destroy');
            Route::delete('stages/{production_stage}', [ProductionStageController::class, 'destroy'])->name('stages.destroy');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Routes & WIP (PLAN Phase 10, doc 12)
    |--------------------------------------------------------------------------
    | Configurable production routes — the stage sequence an order snapshots
    | at creation (decision D6) — plus the WIP board: where the unfinished
    | cloth sits right now, one row per stage × department.
    |
    | Static `routes/create` registers BEFORE `routes/{production_route}` so
    | route model binding never swallows it. All 18 routes live in one
    | `wip.*` namespace over the already-seeded `wip.view/create/update`
    | abilities (decision D7 — no new permission, no seeder edit).
    |
    | Gate map (seeded `wip.*` abilities):
    |   view    - WIP board, one order stage by stage, route list/detail
    |   create  - new route, add a stage row, move WIP, put a batch on the
    |             floor, record a rejected/reworked/scrapped lot
    |   update  - edit/delete a route, edit/remove a stage row, adjust a
    |             balance with a reason, assign a stage, dispose a rejection
    */
    Route::prefix('wip')->name('wip.')->group(function () {

        // ---- create -------------------------------------------------------
        Route::middleware('permission:wip.create')->group(function () {
            Route::get('routes/create', [WipRouteController::class, 'create'])->name('routes.create');
            Route::post('routes', [WipRouteController::class, 'store'])->name('routes.store');
            Route::post('routes/{production_route}/stages', [WipRouteController::class, 'stagesStore'])->name('routes.stages.store');
            Route::post('orders/{production_order}/transfers', [WipMovementController::class, 'transfers'])->name('transfers.store');
            Route::post('orders/{production_order}/entries', [WipMovementController::class, 'entries'])->name('entries.store');
            Route::post('orders/{production_order}/rejections', [WipRejectionController::class, 'store'])->name('rejections.store');
        });

        // ---- read ---------------------------------------------------------
        Route::middleware('permission:wip.view')->group(function () {
            Route::get('/', [WipBoardController::class, 'index'])->name('board.index');
            Route::get('orders/{production_order}', [WipBoardController::class, 'show'])->name('orders.show');
            Route::get('routes', [WipRouteController::class, 'index'])->name('routes.index');
            Route::get('routes/{production_route}', [WipRouteController::class, 'show'])->name('routes.show');
        });

        // ---- update -------------------------------------------------------
        Route::middleware('permission:wip.update')->group(function () {
            Route::get('routes/{production_route}/edit', [WipRouteController::class, 'edit'])->name('routes.edit');
            Route::put('routes/{production_route}', [WipRouteController::class, 'update'])->name('routes.update');
            Route::delete('routes/{production_route}', [WipRouteController::class, 'destroy'])->name('routes.destroy');
            Route::put('routes/{production_route}/stages/{production_route_stage}', [WipRouteController::class, 'stagesUpdate'])->name('routes.stages.update');
            Route::delete('routes/{production_route}/stages/{production_route_stage}', [WipRouteController::class, 'stagesDestroy'])->name('routes.stages.destroy');
            Route::post('orders/{production_order}/adjustments', [WipMovementController::class, 'adjustments'])->name('adjustments.store');
            Route::post('orders/{production_order}/assignments', [WipAssignmentController::class, 'store'])->name('assignments.store');
            Route::post('rejections/{production_stage_rejection}/dispose', [WipRejectionController::class, 'dispose'])->name('rejections.dispose');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Controls & Reports (PLAN Phase 11, M11/M12)
    |--------------------------------------------------------------------------
    */
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::middleware('permission:approvals.view')->group(function () {
            Route::get('/', [ApprovalController::class, 'index'])->name('index');
        });

        Route::middleware('permission:approvals.approve')->group(function () {
            Route::post('{approval}/approve', [ApprovalController::class, 'approve'])->name('approve');
            Route::post('{approval}/reject', [ApprovalController::class, 'reject'])->name('reject');
            Route::post('{approval}/cancel', [ApprovalController::class, 'cancel'])->name('cancel');
        });
    });

    Route::prefix('audit')->name('audit.')->middleware('permission:audit.view')->group(function () {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::middleware('permission:settings.view')->group(function () {
            Route::get('roles', [SettingsController::class, 'roles'])->name('roles');
        });

        Route::middleware('permission:settings.update')->group(function () {
            Route::put('sequences/{sequence}', [SettingsController::class, 'updateSequence'])->name('sequences.update');
            Route::post('attachments/{attachmentId}/restore', [SettingsController::class, 'restoreAttachment'])->name('attachments.restore');
            Route::delete('attachments/{attachment}', [SettingsController::class, 'destroyAttachment'])->name('attachments.destroy');
        });
    });

    // Phase 22 — Staff: people, payroll and HR expenses (company-scoped).
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::middleware('permission:staff.view')->group(function () {
            Route::get('/', [StaffController::class, 'index'])->name('index');
            Route::get('salaries', [StaffSalaryController::class, 'index'])->name('salaries.index');
        });

        Route::middleware('permission:staff.create')->group(function () {
            Route::get('create', [StaffController::class, 'create'])->name('create');
            Route::post('/', [StaffController::class, 'store'])->name('store');
            Route::post('salaries/generate', [StaffSalaryController::class, 'generate'])->name('salaries.generate');
            Route::post('{staff}/salaries', [StaffSalaryController::class, 'store'])->name('salaries.store');
            Route::post('{staff}/expenses', [StaffExpenseController::class, 'store'])->name('expenses.store');
        });

        // Registered after `create` and `salaries` so /staff/create and /staff/salaries never bind as {staff}.
        Route::middleware('permission:staff.view')->group(function () {
            Route::get('{staff}', [StaffController::class, 'show'])->name('show');
            Route::get('{staff}/salaries/{salary}/payslip', [StaffSalaryController::class, 'payslip'])->name('salaries.payslip');
        });

        Route::middleware('permission:staff.update')->group(function () {
            Route::get('{staff}/edit', [StaffController::class, 'edit'])->name('edit');
            Route::put('{staff}', [StaffController::class, 'update'])->name('update');
            Route::post('{staff}/role', [StaffController::class, 'assignRole'])->name('role.update');
            Route::put('{staff}/salaries/{salary}', [StaffSalaryController::class, 'update'])->name('salaries.update');
            Route::post('{staff}/salaries/{salary}/mark-paid', [StaffSalaryController::class, 'markPaid'])->name('salaries.mark-paid');
        });

        Route::middleware('permission:staff.delete')->group(function () {
            Route::delete('{staff}', [StaffController::class, 'destroy'])->name('destroy');
            Route::delete('{staff}/salaries/{salary}', [StaffSalaryController::class, 'destroy'])->name('salaries.destroy');
        });
    });

    // Finance: GST Invoicing, Party Ledgers & Batch Costing (company-scoped).
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::middleware('permission:finance.view')->group(function () {
            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('ledgers', [PartyLedgerController::class, 'index'])->name('ledgers.index');
            Route::get('costing', [ProductionCostController::class, 'index'])->name('costing.index');
        });

        Route::middleware('permission:finance.create')->group(function () {
            Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
            Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
            Route::post('ledgers/payments', [PartyLedgerController::class, 'storePayment'])->name('ledgers.payments.store');
        });

        Route::middleware('permission:finance.view')->group(function () {
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
            Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        });

        Route::middleware('permission:finance.update')->group(function () {
            Route::post('costing/{production_order}', [ProductionCostController::class, 'store'])->name('costing.store');
        });

        Route::middleware('permission:finance.approve')->group(function () {
            Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        });

        Route::middleware('permission:finance.delete')->group(function () {
            Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        });
    });

    Route::prefix('trash')->name('trash.')->group(function () {
        Route::middleware('permission:settings.view')->group(function () {
            Route::get('/', [TrashController::class, 'index'])->name('index');
        });

        Route::middleware('permission:settings.update')->group(function () {
            Route::post('{type}/{id}/restore', [TrashController::class, 'restore'])->name('restore');
            Route::delete('{type}/{id}', [TrashController::class, 'forceDelete'])->name('force-delete');
        });
    });

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('{reportKey}', [ReportController::class, 'show'])->name('show');
        });

        Route::middleware('permission:reports.export')->group(function () {
            Route::post('{reportKey}/export', [ReportController::class, 'export'])
                ->middleware('throttle:exports')
                ->name('export');
            Route::get('exports/{export_job}/download', [ReportController::class, 'download'])->name('exports.download');
        });
    });

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('{notification}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('read_all');
    });

    Route::get('search', GlobalSearchController::class)->name('search');

    Route::prefix('floor')->name('floor.')->group(function () {
        Route::get('/', [FloorConsoleController::class, 'index'])->name('index');
        Route::get('lookup', [FloorConsoleController::class, 'lookup'])->name('lookup');
    });

    Route::get('onboarding', OnboardingController::class)->name('onboarding.index');
    Route::get('handbooks', HandbookController::class)->name('handbooks.index');
});

/*
|--------------------------------------------------------------------------
| Organisation masters (PLAN Phase 1.3)
|--------------------------------------------------------------------------
| Permission middleware is registered per action group, so every route is
| unreachable without its ability: view / create / update / delete.
*/
Route::middleware(['auth', 'verified'])->prefix('organisation')->name('organisation.')->group(function () {

    // ---- read -------------------------------------------------------------
    Route::middleware('permission:organisation.view')->group(function () {
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
        Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('sections', [SectionController::class, 'index'])->name('sections.index');
        Route::post('switch-company', [CompanyController::class, 'switchCompany'])->name('switch-company');
    });

    // ---- create -----------------------------------------------------------
    Route::middleware('permission:organisation.create')->group(function () {
        Route::get('companies/create', [CompanyController::class, 'create'])->name('companies.create');
        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');

        Route::get('branches/create', [BranchController::class, 'create'])->name('branches.create');
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');

        Route::get('departments/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');

        Route::get('sections/create', [SectionController::class, 'create'])->name('sections.create');
        Route::post('sections', [SectionController::class, 'store'])->name('sections.store');
    });

    // ---- update -----------------------------------------------------------
    Route::middleware('permission:organisation.update')->group(function () {
        Route::get('companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
        Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');

        Route::get('branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');

        Route::get('departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        Route::get('sections/{section}/edit', [SectionController::class, 'edit'])->name('sections.edit');
        Route::put('sections/{section}', [SectionController::class, 'update'])->name('sections.update');
    });

    // ---- delete -----------------------------------------------------------
    Route::middleware('permission:organisation.delete')->group(function () {
        Route::delete('companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
        Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
        Route::delete('sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');
    });
});

/*
|--------------------------------------------------------------------------
| Phase 37 — Bulk Import & Export (Excel .xlsx & CSV)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified'])->prefix('data-transfer')->name('data-transfer.')->group(function () {
    Route::middleware('permission:masters.view')->group(function () {
        Route::get('/', [DataTransferController::class, 'index'])->name('index');
        Route::get('{entity}/template', [DataTransferController::class, 'template'])->name('template');
        Route::get('{entity}/export', [DataTransferController::class, 'export'])->name('export');
    });
    Route::post('{entity}/import', [DataTransferController::class, 'import'])
        ->middleware('permission:masters.create')
        ->name('import');
});

/*
|--------------------------------------------------------------------------
| Dynamic masters — party records (PLAN Phase 2, task 2.5)
|--------------------------------------------------------------------------
| Same permission-gating pattern as organisation, so the route-derived authz
| matrix (tests/Feature/Authz) covers these routes automatically.
*/
Route::middleware(['auth', 'verified'])->prefix('masters')->name('masters.')->group(function () {

    Route::middleware('permission:masters.view')->group(function () {
        Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('product-types', [ProductTypeController::class, 'index'])->name('product-types.index');
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('attributes', [ProductAttributeController::class, 'index'])->name('attributes.index');
    });

    Route::middleware('permission:masters.create')->group(function () {
        Route::get('suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');

        Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');

        Route::get('product-types/create', [ProductTypeController::class, 'create'])->name('product-types.create');
        Route::post('product-types', [ProductTypeController::class, 'store'])->name('product-types.store');

        Route::get('categories/create', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');

        Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');

        Route::get('attributes/create', [ProductAttributeController::class, 'create'])->name('attributes.create');
        Route::post('attributes', [ProductAttributeController::class, 'store'])->name('attributes.store');
    });

    Route::middleware('permission:masters.update')->group(function () {
        Route::get('suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');

        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');

        Route::get('product-types/{product_type}/edit', [ProductTypeController::class, 'edit'])->name('product-types.edit');
        Route::put('product-types/{product_type}', [ProductTypeController::class, 'update'])->name('product-types.update');

        Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');

        Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('products/{product}/variants', [ProductController::class, 'syncVariants'])->name('products.variants.sync');
        Route::post('products/{product}/variants/manual', [ProductController::class, 'storeVariant'])->name('products.variants.store');
        Route::put('products/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])->name('products.variants.update');

        Route::get('attributes/{attribute}/edit', [ProductAttributeController::class, 'edit'])->name('attributes.edit');
        Route::put('attributes/{attribute}', [ProductAttributeController::class, 'update'])->name('attributes.update');
    });

    Route::middleware('permission:masters.delete')->group(function () {
        Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

        Route::delete('product-types/{product_type}', [ProductTypeController::class, 'destroy'])->name('product-types.destroy');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::delete('attributes/{attribute}', [ProductAttributeController::class, 'destroy'])->name('attributes.destroy');
    });
});

/*
|--------------------------------------------------------------------------
| Super-Admin Control Plane (PLAN Phase 16, x_* tables)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', EnsureSuperAdmin::class])
    ->prefix('superadmin')
    ->name('superadmin.')
    ->group(function () {
        Route::get('/', [ControlPlaneController::class, 'index'])->name('index');
        Route::post('companies/provision', [ProvisionController::class, 'store'])->name('companies.provision');
        Route::get('companies/{company}', [ControlPlaneController::class, 'show'])->name('show');
        Route::put('companies/{company}/profile', [ControlPlaneController::class, 'updateProfile'])->name('profile.update');
        Route::put('companies/{company}/modules', [ControlPlaneController::class, 'updateModules'])->name('modules.update');
        Route::put('companies/{company}/limits', [ControlPlaneController::class, 'updateLimits'])->name('limits.update');
        Route::put('companies/{company}/rules', [ControlPlaneController::class, 'updateRules'])->name('rules.update');
        Route::put('companies/{company}/retention', [ControlPlaneController::class, 'updateRetention'])->name('retention.update');
        Route::get('companies/{company}/trash-backups/download', [ControlPlaneController::class, 'downloadTrashBackup'])->name('backups.download');

        // Phase 26.4 — per-company login & session policy (card 7).
        Route::put('companies/{company}/login-policy', [LoginPolicyController::class, 'update'])->name('login-policy.update');

        // Phase 28.4 — plan, trial & usage (card 8) + the global plan catalogue.
        Route::put('companies/{company}/plan', [PlanController::class, 'update'])->name('plan.update');
        Route::put('companies/{company}/plan/trial/extend', [PlanController::class, 'extendTrial'])->name('plan.trial.extend');
        Route::put('companies/{company}/plan/trial/convert', [PlanController::class, 'convertTrial'])->name('plan.trial.convert');
        Route::post('plans', [PlanController::class, 'storePlan'])->name('plans.store');

        // Phase 30.3/30.4 — company suspension, resumption, and offboarding JSON export.
        Route::put('companies/{company}/suspend', [LifecycleController::class, 'suspend'])->name('suspend');
        Route::put('companies/{company}/unsuspend', [LifecycleController::class, 'unsuspend'])->name('unsuspend');
        Route::get('companies/{company}/offboard-export', [LifecycleController::class, 'export'])->name('offboard.export');

        Route::get('companies/{company}/studio', [StudioController::class, 'show'])->name('studio.show');
        Route::put('companies/{company}/studio/branding', [StudioController::class, 'updateBranding'])->name('studio.branding.update');
        Route::post('companies/{company}/studio/menus', [StudioController::class, 'storeMenu'])->name('studio.menus.store');
        Route::delete('companies/{company}/studio/menus/{menu}', [StudioController::class, 'destroyMenu'])->name('studio.menus.destroy');
        Route::post('companies/{company}/studio/fields', [StudioController::class, 'storeField'])->name('studio.fields.store');
        Route::delete('companies/{company}/studio/fields/{field}', [StudioController::class, 'destroyField'])->name('studio.fields.destroy');
        Route::post('companies/{company}/studio/widgets', [StudioController::class, 'storeWidget'])->name('studio.widgets.store');
        Route::delete('companies/{company}/studio/widgets/{widget}', [StudioController::class, 'destroyWidget'])->name('studio.widgets.destroy');

        // Phase 29 — Custom UI Studio II: per-company presentation bundle +
        // dashboard layout builder (super-admin only, audited with a reason).
        Route::put('companies/{company}/studio/theme', [StudioController::class, 'updateTheme'])->name('studio.theme.update');
        Route::put('companies/{company}/studio/widgets/layout', [StudioController::class, 'updateWidgetLayout'])->name('studio.widgets.layout.update');
        Route::put('companies/{company}/studio/products/controls', [StudioController::class, 'updateProductControls'])->name('studio.products.controls.update');
        Route::post('companies/{company}/studio/products', [StudioController::class, 'storeCustomProduct'])->name('studio.products.store');
        Route::patch('companies/{company}/studio/products/{product}/toggle', [StudioController::class, 'toggleCompanyProduct'])->name('studio.products.toggle');

        // Phase 18 — printable document templates (4 presets + split-screen live preview).
        Route::get('companies/{company}/templates', [TemplateController::class, 'show'])->name('templates.show');
        Route::get('companies/{company}/templates/preview', [TemplateController::class, 'preview'])->name('templates.preview');
        Route::put('companies/{company}/templates', [TemplateController::class, 'update'])->name('templates.update');

        // Phase 20 — manual per-company database config + read-only test.
        Route::post('companies/{company}/connection', [CompanyConnectionController::class, 'update'])->name('connection.update');
        Route::post('companies/{company}/connection/test', [CompanyConnectionController::class, 'test'])->name('connection.test');

        // Phase 20 — one-click cache clear (sessions and queues stay intact).
        Route::post('cache/clear', [MaintenanceController::class, 'clearCache'])->name('cache.clear');

        // Phase 21 — 3-month Super-Admin activity diary (both audit trails).
        Route::get('activity', [ActivityController::class, 'index'])->name('activity');

        // Phase 31.3 — Super-Admin live system health & environment status.
        Route::get('system-status', [SystemController::class, 'systemStatus'])->name('system-status');

        // Phase 25 — Company Login Detail Control Center (per-company logins).
        Route::get('companies/{company}/users', [CompanyUserController::class, 'index'])->name('users.index');
        Route::post('companies/{company}/users', [CompanyUserController::class, 'store'])->name('users.store');
        Route::put('companies/{company}/users/{user}', [CompanyUserController::class, 'update'])->name('users.update');
        Route::post('companies/{company}/users/{user}/password', [CompanyUserController::class, 'resetPassword'])->name('users.password');
        Route::post('companies/{company}/users/{user}/role', [CompanyUserController::class, 'updateRole'])->name('users.role');
        Route::post('companies/{company}/users/{user}/block', [CompanyUserController::class, 'block'])->name('users.block');
        Route::post('companies/{company}/users/{user}/unblock', [CompanyUserController::class, 'unblock'])->name('users.unblock');
        Route::post('companies/{company}/users/{user}/revoke-sessions', [CompanyUserController::class, 'revokeSessions'])->name('users.revoke-sessions');
        Route::post('companies/{company}/users/{user}/force-change', [CompanyUserController::class, 'forceChange'])->name('users.force-change');

        // Phase 27.2 — "Login As": land inside this company login and see
        // exactly what that person sees. Rails + audit live in the service.
        Route::post('companies/{company}/users/{user}/login-as', [ImpersonationController::class, 'store'])->name('users.login-as');
    });

// Phase 27.2 — exit a "Login As" visit. Deliberately OUTSIDE the superadmin
// group above: while a visit is open the operator is signed in as the target
// user, so this must be reachable with that identity — it is also the one
// route EndImpersonation deliberately does not deny while inside.
Route::post('impersonation/leave', [ImpersonationController::class, 'leave'])
    ->middleware('auth')
    ->name('impersonation.leave');

// Phase 31.2/31.3 — System utility pages (Coming Soon, Suspended & Maintenance notices).
Route::middleware(['auth'])->group(function () {
    Route::get('coming-soon/{feature?}', [SystemController::class, 'comingSoon'])->name('system.coming-soon');
    Route::get('system/suspended', [SystemController::class, 'suspended'])->name('system.suspended');
    Route::get('system/maintenance', [SystemController::class, 'maintenance'])->name('system.maintenance');
});
