<?php

namespace App\Support\Masters;

/**
 * Outcome of VariantEngine::sync() — counts are what the UI flashes, `skus`
 * is what tests and import jobs assert on.
 */
class VariantSyncResult
{
    /**
     * @param  array<int, string>  $skus
     */
    public function __construct(
        public readonly int $created,
        public readonly int $updated,
        public readonly int $deactivated,
        public readonly array $skus,
    ) {}

    public function total(): int
    {
        return count($this->skus);
    }
}
