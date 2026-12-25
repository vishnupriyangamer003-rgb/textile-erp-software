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

namespace App\Support\Bom;

final readonly class BomExplosionResult
{
    /**
     * @param  array<int, array<string, mixed>>  $tree
     * @param  array<int, array<string, mixed>>  $consolidatedLeaves
     * @param  array<int, int>  $snapshotIds
     */
    public function __construct(
        public int $bomHeaderId,
        public int $bomVersionId,
        public int $versionNo,
        public int $productId,
        public ?int $productVariantId,
        public string $productCode,
        public string $productName,
        public float $targetQuantity,
        public int $yieldUnitId,
        public string $yieldUnitCode,
        public string $asOf,
        public array $tree,
        public array $consolidatedLeaves,
        public array $snapshotIds = [],
    ) {}
}
