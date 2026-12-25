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
