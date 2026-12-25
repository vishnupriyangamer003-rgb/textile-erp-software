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

namespace App\Console\Commands;

use App\Services\TrashService;
use Illuminate\Console\Command;

class PurgeExpiredTrash extends Command
{
    protected $signature = 'trash:purge {--company= : Limit purge to a single company ID}';

    protected $description = 'Permanently delete soft-deleted records past the Super-Admin retention window when a JSON backup exists.';

    public function handle(TrashService $trashService): int
    {
        $companyOption = $this->option('company');
        $companyId = $companyOption !== null && $companyOption !== '' ? (int) $companyOption : null;

        $result = $trashService->purgeExpired($companyId);

        $this->info("Purged {$result['purged']} expired record(s); skipped {$result['skipped_missing_backup']} without backup.");

        return self::SUCCESS;
    }
}
