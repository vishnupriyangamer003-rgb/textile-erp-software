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

namespace App\Support\Purchase;

use RuntimeException;

/**
 * Operator-fixable purchase / GRN workflow error (PLAN Phase 5).
 *
 * Raised for invalid PO state transitions, unit-drift violations, over-receipts,
 * allocation mismatches, or unauthorised destination overrides. Controllers catch
 * this and flash an actionable error instead of rendering a 500.
 */
class PurchaseException extends RuntimeException {}
