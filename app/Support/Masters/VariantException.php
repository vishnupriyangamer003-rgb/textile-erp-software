<?php

namespace App\Support\Masters;

use RuntimeException;

/**
 * Raised by the variant engine for conditions the user can actually fix
 * (SKU collision, unconfigured axis) — controllers translate this into a
 * validation message instead of a 500.
 */
class VariantException extends RuntimeException {}
