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

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class TrackedTestCommandTest extends TestCase
{
    public function test_tracked_test_command_runs_stage_one_with_start_end_and_progress(): void
    {
        $exitCode = Artisan::call('test:track', [
            '--stage' => ['1'],
            '--no-pint' => true,
            '--workers' => '2',
        ]);

        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('[STAGE 1/1 START]', $output);
        $this->assertStringContainsString('[STAGE 1/1 END]', $output);
        $this->assertStringContainsString('100.0%', $output);
        $this->assertStringContainsString('Unit & Core', $output);
    }

    public function test_tracked_test_command_rejects_unknown_stage(): void
    {
        $exitCode = Artisan::call('test:track', [
            '--stage' => ['unknown-stage'],
            '--no-pint' => true,
        ]);

        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('No matching stage found', $output);
    }
}
