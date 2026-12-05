<?php

namespace App\Support\Inventory;

use RuntimeException;

/**
 * Operator-fixable inventory posting error (PLAN Phase 4).
 *
 * Raised for refused postings (negative stock, unknown address, company
 * mismatch, invariant breach). Controllers flash it, never render a 500.
 */
class InventoryException extends RuntimeException {}
