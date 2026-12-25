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

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wip\WipAdjustmentRequest;
use App\Http\Requests\Wip\WipEntryRequest;
use App\Http\Requests\Wip\WipTransferRequest;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderStage;
use App\Support\CurrentCompany;
use App\Support\Wip\WipException;
use App\Support\Wip\WipPostingService;
use Illuminate\Http\RedirectResponse;

/**
 * Stage → stage / department → department moves, floor entries and
 * signed corrections (PLAN Phase 10, §10.4).
 *
 * The controller only validates shape, enforces company scope and
 * flashes the service's plain-language refusals — every number is
 * written by `WipPostingService` under the row lock, so an over-move,
 * an unknown position or a missing reason is refused with NOTHING
 * written (invariant I1 can never drift from the ledger).
 */
class WipMovementController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** POST /wip/orders/{production_order}/transfers — the partial move. */
    public function transfers(WipTransferRequest $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validated();
        $from = $this->stage($productionOrder, $data['from_stage_id']);
        $to = $this->stage($productionOrder, $data['to_stage_id']);

        try {
            $transfer = app(WipPostingService::class)->transfer(
                $productionOrder,
                $from,
                $to,
                (float) $data['quantity'],
                $this->attributes($data, [
                    'source_department_id' => 'from_department_id',
                    'destination_department_id' => 'to_department_id',
                ]),
            );
        } catch (WipException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            sprintf(
                'Moved %s %s: %s → %s.',
                $this->fmt($transfer->quantity),
                $productionOrder->stockUnit?->code ?? 'unit',
                $from->name,
                $to->name,
            ),
        );
    }

    /** POST /wip/orders/{production_order}/entries — batch onto / back onto the floor. */
    public function entries(WipEntryRequest $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validated();
        $stage = $this->stage($productionOrder, $data['stage_id']);

        try {
            $entry = $data['type'] === WipEntryRequest::TYPE_RETURN
                ? app(WipPostingService::class)->returnToStage(
                    $productionOrder,
                    $stage,
                    (float) $data['quantity'],
                    $this->attributes($data, ['department_id' => 'department_id']),
                )
                : app(WipPostingService::class)->enter(
                    $productionOrder,
                    $stage,
                    (float) $data['quantity'],
                    $this->attributes($data, ['department_id' => 'department_id']),
                );
        } catch (WipException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            sprintf(
                '%s %s %s at %s.',
                $data['type'] === WipEntryRequest::TYPE_RETURN ? 'Returned' : 'Put',
                $this->fmt($entry->quantity),
                $productionOrder->stockUnit?->code ?? 'unit',
                $stage->name,
            ),
        );
    }

    /** POST /wip/orders/{production_order}/adjustments — signed correction, reason mandatory. */
    public function adjustments(WipAdjustmentRequest $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validated();
        $stage = $this->stage($productionOrder, $data['stage_id']);

        try {
            $entry = app(WipPostingService::class)->adjust(
                $productionOrder,
                $stage,
                (string) $data['bucket'],
                (float) $data['delta'],
                (string) $data['reason'],
                $this->attributes($data, ['department_id' => 'department_id']),
            );
        } catch (WipException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            sprintf(
                'Adjusted %s at %s: %s%s %s.',
                $data['bucket'],
                $stage->name,
                $entry->quantity >= 0 ? '+' : '−',
                $this->fmt(abs($entry->quantity)),
                $productionOrder->stockUnit?->code ?? 'unit',
            ),
        );
    }

    // ----------------------------------------------------------- helpers

    private function stage(ProductionOrder $order, int $stageId): ProductionOrderStage
    {
        return $order->stages()->whereKey($stageId)->firstOrFail();
    }

    /**
     * Only EXPLICIT picks become attributes: an empty department select
     * must fall back to the stage's snapshotted team inside the service
     * (`departmentOf` checks `array_key_exists`), and an empty godown /
     * location simply stays null on the ledger row.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $departmentMap  attribute key => form field
     * @return array<string, mixed>
     */
    private function attributes(array $data, array $departmentMap): array
    {
        $attributes = ['user_id' => auth()->id()];

        foreach ($departmentMap as $attributeKey => $field) {
            if (! empty($data[$field])) {
                $attributes[$attributeKey] = (int) $data[$field];
            }
        }

        foreach (['godown_id', 'location_id'] as $field) {
            if (! empty($data[$field])) {
                $attributes[$field] = (int) $data[$field];
            }
        }

        foreach (['reason', 'notes'] as $field) {
            if (! empty($data[$field])) {
                $attributes[$field] = (string) $data[$field];
            }
        }

        return $attributes;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }

    private function denyUnlessInScope(?ProductionOrder $order): void
    {
        abort_unless(
            $order !== null && $order->company_id === $this->scope()->id(),
            403,
            'This production order belongs to another company.',
        );
    }
}
