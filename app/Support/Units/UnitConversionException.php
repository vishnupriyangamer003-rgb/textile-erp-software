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

namespace App\Support\Units;

use RuntimeException;

/**
 * Raised by {@see UnitConverter} for conditions the user can actually fix
 * (wrong dimension, relationship never defined, inactive unit) — controllers
 * translate it into a validation message instead of a 500.
 */
class UnitConversionException extends RuntimeException {}
