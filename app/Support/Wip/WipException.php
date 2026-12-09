<?php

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
