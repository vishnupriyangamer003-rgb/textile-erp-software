<?php

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Godown;
use App\Models\ProductionOrder;
use App\Models\ProductionStage;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Support\CurrentCompany;
use App\Support\Wip\WipPostingService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The WIP board and the per-order stage view (PLAN Phase 10, §10.4).
 *
 * Read-only screens: every number comes from `WipPostingService`'s reads
 * over the derived `production_stage_balances` — the board never writes,
 * so it can never disagree with the ledger (invariant I1).
 *
 * One row per (stage × department): those two key the balance (decision
 * D1); godown/location only annotate where the material physically sat
 * and never appear as board dimensions.
 */
class WipBoardController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** The board: "Where is the unfinished cloth right now?" */
    public function index(): View
    {
        $companyId = $this->scope()->id();

        $balances = ProductionStageBalance::query()
            ->where('company_id', $companyId)
            ->get();

        $stageNames = ProductionStage::query()
            ->where('company_id', $companyId)
            ->pluck('name', 'id');

        $departmentNames = Department::query()
            ->where('company_id', $companyId)
            ->pluck('name', 'id');

        $oldestByPosition = ProductionStageEntry::query()
            ->where('company_id', $companyId)
            ->groupBy('production_stage_id', 'department_id')
            ->selectRaw('production_stage_id, department_id, MIN(created_at) as oldest')
            ->get()
            ->keyBy(fn (ProductionStageEntry $row): string => $this->positionKey(
                $row->production_stage_id !== null ? (int) $row->production_stage_id : null,
                $row->department_id !== null ? (int) $row->department_id : null,
            ));

        $rows = $balances
            ->groupBy(fn (ProductionStageBalance $balance): string => $this->positionKey(
                $balance->production_stage_id !== null ? (int) $balance->production_stage_id : null,
                $balance->department_id !== null ? (int) $balance->department_id : null,
            ))
            ->map(function ($group, string $key) use ($stageNames, $departmentNames, $oldestByPosition): array {
                [$stageId, $departmentId] = $this->parsePositionKey($key);

                $oldest = $oldestByPosition->get($key)?->oldest;

                return [
                    'stage_id' => $stageId,
                    'stage' => $stageId === null
                        ? 'Production (default stage)'
                        : (string) ($stageNames[$stageId] ?? "Stage #{$stageId}"),
                    'department_id' => $departmentId,
                    'department' => $departmentId === null
                        ? 'Any team'
                        : (string) ($departmentNames[$departmentId] ?? "Department #{$departmentId}"),
                    'good' => round((float) $group->sum('good_quantity'), WipPostingService::PRECISION),
                    'rework' => round((float) $group->sum('rework_quantity'), WipPostingService::PRECISION),
                    'rejected' => round((float) $group->sum('rejected_quantity'), WipPostingService::PRECISION),
                    'scrap' => round((float) $group->sum('scrap_quantity'), WipPostingService::PRECISION),
                    'orders' => (int) $group->pluck('production_order_id')->unique()->count(),
                    'oldest_days' => $oldest === null
                        ? 0
                        : max(0, Carbon::parse($oldest)->copy()->startOfDay()->diffInDays(now()->startOfDay(), true)),
                ];
            })
            ->sortByDesc(fn (array $row): float => $row['good'] + $row['rework'] + $row['rejected'] + $row['scrap'])
            ->values()
            ->all();

        return view('wip.board.index', [
            'rows' => $rows,
            'totals' => [
                'good' => round(array_sum(array_column($rows, 'good')), WipPostingService::PRECISION),
                'rework' => round(array_sum(array_column($rows, 'rework')), WipPostingService::PRECISION),
                'rejected' => round(array_sum(array_column($rows, 'rejected')), WipPostingService::PRECISION),
                'scrap' => round(array_sum(array_column($rows, 'scrap')), WipPostingService::PRECISION),
                'orders' => (int) $balances->pluck('production_order_id')->unique()->count(),
            ],
        ]);
    }

    /** One order, stage by stage. */
    public function show(ProductionOrder $productionOrder): View
    {
        abort_unless(
            $productionOrder->company_id === $this->scope()->id(),
            403,
            'This production order belongs to another company.',
        );

        $wip = app(WipPostingService::class);
        $ageingDays = $wip->ageingDays($productionOrder);

        $stageNames = ProductionStage::query()
            ->where('company_id', $productionOrder->company_id)
            ->pluck('name', 'id');

        $departmentNames = Department::query()
            ->where('company_id', $productionOrder->company_id)
            ->pluck('name', 'id');

        $balances = $wip->stageBalances($productionOrder);

        $positions = $balances
            ->map(function (ProductionStageBalance $balance) use ($stageNames, $departmentNames, $ageingDays): array {
                $stageId = $balance->production_stage_id !== null ? (int) $balance->production_stage_id : null;
                $departmentId = $balance->department_id !== null ? (int) $balance->department_id : null;

                return [
                    'stage_id' => $stageId,
                    'department_id' => $departmentId,
                    'stage' => $stageId === null
                        ? 'Production (default stage)'
                        : (string) ($stageNames[$stageId] ?? "Stage #{$stageId}"),
                    'department' => $departmentId === null
                        ? 'Any team'
                        : (string) ($departmentNames[$departmentId] ?? "Department #{$departmentId}"),
                    'good' => round((float) $balance->good_quantity, WipPostingService::PRECISION),
                    'rework' => round((float) $balance->rework_quantity, WipPostingService::PRECISION),
                    'rejected' => round((float) $balance->rejected_quantity, WipPostingService::PRECISION),
                    'scrap' => round((float) $balance->scrap_quantity, WipPostingService::PRECISION),
                    'ageing_days' => $ageingDays,
                ];
            })
            ->values();

        // "before → change → after" preview: balances keyed exactly the way
        // WipPostingService resolves a position (stage|department, NULL-safe).
        $positionsJson = [];
        foreach ($positions as $position) {
            $positionsJson[$this->positionKey($position['stage_id'], $position['department_id'])] = [
                'good' => $position['good'],
                'rework' => $position['rework'],
                'rejected' => $position['rejected'],
                'scrap' => $position['scrap'],
            ];
        }

        $stageOptions = $productionOrder->stages()
            ->with(['stage', 'department'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('wip.orders.show', [
            'order' => $productionOrder,
            'summary' => $wip->stageSummary($productionOrder),
            'balances' => $positions,
            'ageingDays' => $ageingDays,
            'hasWip' => $productionOrder->hasWip(),
            // Floor actions disappear once the order is closed: the ledger
            // is history at that point, never reopened by a screen.
            'isOpen' => ! in_array($productionOrder->status, [
                ProductionOrder::STATUS_COMPLETED,
                ProductionOrder::STATUS_CANCELLED,
            ], true),
            'stageOptions' => $stageOptions,
            'departments' => Department::query()
                ->where('company_id', $productionOrder->company_id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'godowns' => Godown::query()
                ->where('company_id', $productionOrder->company_id)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('name')
                ->get(),
            'attachments' => $productionOrder->attachments()->latest()->get(),
            'positionsJson' => $positionsJson,
        ]);
    }

    private function positionKey(?int $stageId, ?int $departmentId): string
    {
        return ($stageId ?? 'x').':'.($departmentId ?? 'x');
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function parsePositionKey(string $key): array
    {
        [$stageId, $departmentId] = explode(':', $key);

        return [
            $stageId === 'x' ? null : (int) $stageId,
            $departmentId === 'x' ? null : (int) $departmentId,
        ];
    }
}
