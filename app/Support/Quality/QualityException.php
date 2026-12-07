<?php

namespace App\Support\Quality;

use App\Support\Purchase\PurchaseException;
use RuntimeException;

/**
 * Operator-fixable quality workflow error (PLAN Phase 6, M6).
 *
 * Mirrors {@see PurchaseException}: controllers catch
 * this and flash an actionable message instead of rendering a 500.
 */
class QualityException extends RuntimeException {}
