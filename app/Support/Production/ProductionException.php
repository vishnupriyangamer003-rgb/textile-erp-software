<?php

namespace App\Support\Production;

use RuntimeException;

/**
 * Operator-fixable domain exception thrown by Production services
 * (PLAN Phase 9).
 */
class ProductionException extends RuntimeException {}
