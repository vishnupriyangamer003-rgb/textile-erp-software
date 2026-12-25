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
use App\Support\CurrentCompany;
use App\Support\Ui\OnboardingChecklistService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __invoke(Request $request, OnboardingChecklistService $service): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $term = trim((string) $request->query('q', ''));

        return view('onboarding.index', [
            'checklist' => $service->evaluate($companyId),
            'hasCompany' => $companyId !== null,
            'term' => $term,
        ]);
    }
}
