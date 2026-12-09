<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\Dispatch;
use App\Models\InventoryPackage;
use App\Models\ProductionOrder;
use App\Support\CurrentCompany;
use App\Support\Ui\TraceabilityService;
use Illuminate\View\View;

class TraceabilityController extends Controller
{
    public function __construct(private readonly TraceabilityService $traceability) {}

    public function package(InventoryPackage $package): View
    {
        $companyId = $this->assertCompany($package->company_id);

        return view('traceability.show', [
            'tree' => $this->traceability->tracePackage($companyId, $package),
        ]);
    }

    public function productionOrder(ProductionOrder $productionOrder): View
    {
        $companyId = $this->assertCompany($productionOrder->company_id);

        return view('traceability.show', [
            'tree' => $this->traceability->traceProductionOrder($companyId, $productionOrder),
        ]);
    }

    public function dispatch(Dispatch $dispatch): View
    {
        $companyId = $this->assertCompany($dispatch->company_id);

        return view('traceability.show', [
            'tree' => $this->traceability->traceDispatch($companyId, $dispatch),
        ]);
    }

    private function assertCompany(int $ownerCompanyId): int
    {
        $companyId = app(CurrentCompany::class)->id();
        abort_unless($companyId !== null && $companyId === $ownerCompanyId, 403);

        return $companyId;
    }
}
