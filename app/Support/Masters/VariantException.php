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

namespace App\Support\Masters;

use RuntimeException;

/**
 * Raised by the variant engine for conditions the user can actually fix
 * (SKU collision, unconfigured axis) — controllers translate this into a
 * validation message instead of a 500.
 */
class VariantException extends RuntimeException {}
