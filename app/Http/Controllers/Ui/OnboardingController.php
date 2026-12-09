<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Support\CurrentCompany;
use App\Support\Ui\OnboardingChecklistService;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __invoke(OnboardingChecklistService $service): View
    {
        $companyId = app(CurrentCompany::class)->id();

        return view('onboarding.index', [
            'checklist' => $service->evaluate($companyId),
            'hasCompany' => $companyId !== null,
        ]);
    }
}
