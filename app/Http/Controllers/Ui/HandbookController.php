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

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HandbookController extends Controller
{
    public function __invoke(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));

        $handbooks = [
            [
                'role' => 'Storekeeper',
                'tagline' => 'Receives yarn/fabric deliveries, addresses rolls, and keeps godown racks accurate.',
                'steps' => [
                    'Open Shop floor and scan any roll or GRN barcode to jump straight to its record.',
                    'Create a GRN against an approved Purchase Order and assign the Godown & Location.',
                    'Print roll/package slips from the Package view and stick them onto cones, bales, or rolls.',
                    'Use Reservations & Stock Transfers — never edit ledger rows directly.',
                ],
                'screens' => ['Floor console', 'Purchase & GRN', 'Packages', 'Stock enquiry'],
            ],
            [
                'role' => 'QA Checker',
                'tagline' => 'Inspects incoming yarn/grey lots and releases or rejects held stock.',
                'steps' => [
                    'Open Quality -> Inspections to record GSM, count, shade, or shrinkage readings.',
                    'Complete the inspection so held GRN quantities can be dispositioned.',
                    'Release passed stock into a Godown/Location, or mark Rework / Reject with a clear reason.',
                ],
                'screens' => ['Quality inspections', 'Hold workbench', 'Quality standards'],
            ],
            [
                'role' => 'Floor Supervisor',
                'tagline' => 'Runs weaving/dyeing/finishing job cards and tracks WIP stage balances.',
                'steps' => [
                    'Print the Manufacturing Job Card slip from Production Orders before starting a batch.',
                    'Issue yarn/grey fabric to the job card and record consumption, returns, and wastage.',
                    'Move batches cleanly across configured WIP stages and log good vs rejected output.',
                ],
                'screens' => ['Floor console', 'Production orders', 'WIP & routes'],
            ],
            [
                'role' => 'Sales Desk',
                'tagline' => 'Confirms buyer orders, reserves finished stock, and posts dispatches.',
                'steps' => [
                    'Check live Available = On-hand minus Reserved before confirming delivery dates.',
                    'Allocate finished goods or raise a Production Requirement for any shortfall.',
                    'Create and post Dispatches, and use Trace Yarn -> Buyer for customer lot certificates.',
                ],
                'screens' => ['Sales orders', 'Dispatches', 'Reservations'],
            ],
            [
                'role' => 'Mill Owner / Manager',
                'tagline' => 'Approves POs, overrides, and reviews KPIs, approvals, and audit trails.',
                'steps' => [
                    'Review pending items in the Approvals queue and Notifications bell.',
                    'Check Reports & KPI dashboards for stock, WIP ageing, and fulfilment.',
                    'Use Audit log and First-Mill Setup Wizard to verify team onboarding and controls.',
                ],
                'screens' => ['Dashboard', 'Approvals queue', 'Reports', 'Audit log'],
            ],
        ];

        if ($term !== '') {
            $needle = strtolower($term);
            $handbooks = array_values(array_filter(
                $handbooks,
                fn (array $card): bool => str_contains(
                    strtolower($card['role'].' '.$card['tagline'].' '.implode(' ', $card['steps']).' '.implode(' ', $card['screens'])),
                    $needle,
                ),
            ));
        }

        return view('handbooks.index', [
            'handbooks' => $handbooks,
            'term' => $term,
        ]);
    }
}
