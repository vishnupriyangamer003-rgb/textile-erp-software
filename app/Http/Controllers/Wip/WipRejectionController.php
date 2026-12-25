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
use App\Http\Requests\Wip\WipRejectionDisposeRequest;
use App\Http\Requests\Wip\WipRejectionRequest;
use App\Models\ProductionOrder;
use App\Models\ProductionStageRejection;
use App\Support\CurrentCompany;
use App\Support\Wip\WipException;
use App\Support\Wip\WipPostingService;
use Illuminate\Http\RedirectResponse;

/**
 * Rejected / reworked / scrapped lots (PLAN Phase 10, §10.4
 * `wip.rejections.store`, §10.5 `wip.rejections.dispose`).
 *
 * Recording a decision and disposing it are BOTH `WipPostingService`
 * calls: the first moves quantity out of good WIP into its own bucket
 * with a mandatory reason (doc §12.4 — rejections tracked independently
 * from good WIP), the second runs the rework loop (`rework` → back to
 * `good` at a chosen stage) or confirms a scrap off the floor. This
 * controller only validates shape, enforces company scope and flashes
 * the service's plain-language refusals — nothing is written when a
 * refusal fires (invariant I1 stays true).
 */
class WipRejectionController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** POST /wip/orders/{production_order}/rejections */
    public function store(WipRejectionRequest $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validated();
        $stage = $productionOrder->stages()->whereKey($data['stage_id'])->firstOrFail();

        $attributes = ['user_id' => auth()->id()];

        if (! empty($data['inspection_id'])) {
            $attributes['inspection_id'] = (int) $data['inspection_id'];
        }

        if (! empty($data['notes'])) {
            $attributes['notes'] = (string) $data['notes'];
        }

        $wip = app(WipPostingService::class);

        try {
            $rejection = match ($data['disposition']) {
                ProductionStageRejection::DISPOSITION_REWORK => $wip->rework(
                    $productionOrder,
                    $stage,
                    (float) $data['quantity'],
                    (string) $data['reason'],
                    $attributes,
                ),
                ProductionStageRejection::DISPOSITION_SCRAP => $wip->scrap(
                    $productionOrder,
                    $stage,
                    (float) $data['quantity'],
                    (string) $data['reason'],
                    $attributes,
                ),
                default => $wip->reject(
                    $productionOrder,
                    $stage,
                    (float) $data['quantity'],
                    (string) $data['reason'],
                    $attributes,
                ),
            };
        } catch (WipException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            sprintf(
                'Recorded %s %s as %s at %s.',
                $this->fmt($rejection->quantity),
                $productionOrder->stockUnit?->code ?? 'unit',
                $rejection->disposition,
                $stage->name,
            ),
        );
    }

    /** POST /wip/rejections/{production_stage_rejection}/dispose */
    public function dispose(WipRejectionDisposeRequest $request, ProductionStageRejection $productionStageRejection): RedirectResponse
    {
        $order = $productionStageRejection->productionOrder;

        abort_unless(
            $productionStageRejection->company_id === $this->scope()->id()
                && $order !== null
                && $order->company_id === $this->scope()->id(),
            403,
            'This rejection belongs to another company.',
        );

        $data = $request->validated();
        $wip = app(WipPostingService::class);
        $unit = $order->stockUnit?->code ?? 'unit';
        $attributes = ['user_id' => auth()->id()];

        if (! empty($data['notes'])) {
            $attributes['notes'] = (string) $data['notes'];
        }

        try {
            if ($data['action'] === WipRejectionDisposeRequest::ACTION_REWORK_BACK) {
                $target = $order->stages()->whereKey((int) $data['target_stage_id'])->firstOrFail();

                $wip->sendReworkBack($order, $productionStageRejection, $target, $attributes);

                return back()->with(
                    'success',
                    sprintf(
                        'Sent %s %s back to good at %s — it is on the floor again.',
                        $this->fmt((float) $productionStageRejection->quantity),
                        $unit,
                        $target->name,
                    ),
                );
            }

            $wip->confirmScrap($order, $productionStageRejection, $attributes);
        } catch (WipException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            sprintf(
                'Scrap confirmed: %s %s left the floor for good.',
                $this->fmt((float) $productionStageRejection->quantity),
                $unit,
            ),
        );
    }

    // ----------------------------------------------------------- helpers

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
