<?php

namespace App\Support\Units;

use RuntimeException;

/**
 * Raised by {@see PackageService} for conditions the operator can fix
 * (over-issue, incompatible merge, closed package) — controllers translate
 * it into a validation message instead of a 500.
 */
class PackageException extends RuntimeException {}
