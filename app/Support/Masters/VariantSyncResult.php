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
