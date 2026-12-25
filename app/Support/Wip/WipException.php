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

namespace App\Support\Wip;

use App\Support\Production\ProductionException;

/**
 * Operator-fixable WIP / route domain error (PLAN Phase 10).
 *
 * Extends {@see ProductionException} on purpose: every controller that
 * guards a production action already catches `ProductionException` and
 * flashes its plain-language message, so WIP refusals ("only 40 m left at
 * Dyeing") reach the operator as a readable toast instead of a 500 —
 * without adding a second catch clause anywhere.
 */
class WipException extends ProductionException {}
