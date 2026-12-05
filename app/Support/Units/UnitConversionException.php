<?php

namespace App\Support\Units;

use RuntimeException;

/**
 * Raised by {@see UnitConverter} for conditions the user can actually fix
 * (wrong dimension, relationship never defined, inactive unit) — controllers
 * translate it into a validation message instead of a 500.
 */
class UnitConversionException extends RuntimeException {}
