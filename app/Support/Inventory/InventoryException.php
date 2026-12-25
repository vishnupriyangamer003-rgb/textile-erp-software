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

namespace App\Support\Inventory;

use RuntimeException;

/**
 * Operator-fixable inventory posting error (PLAN Phase 4).
 *
 * Raised for refused postings (negative stock, unknown address, company
 * mismatch, invariant breach). Controllers flash it, never render a 500.
 */
class InventoryException extends RuntimeException {}
