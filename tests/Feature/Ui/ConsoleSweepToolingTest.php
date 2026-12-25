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

use Tests\TestCase;

/**
 * The browser console sweep is the LAST task of agent/general-check.ps1 (PLAN rule R8).
 * These assertions keep the gate itself wired: if somebody drops the npm script, the
 * dependency or the sweep step, the health check silently stops covering the browser.
 */
class ConsoleSweepToolingTest extends TestCase
{
    private function read(string $relative): string
    {
        $path = base_path($relative);

        $this->assertFileExists($path, "Missing tooling file: {$relative}");

        return (string) file_get_contents($path);
    }

    public function test_the_sweep_script_is_installed_and_fails_on_any_page_error(): void
    {
        $script = $this->read('scripts/console-check.mjs');

        // Every parameterless GET route + Studio tabs; parameterised URIs are skipped.
        $this->assertStringContainsString("if (uri.includes('{')) continue;", $script);

        // Alpine swallows SyntaxError into console.error, so the source is re-printed.
        $this->assertStringContainsString('[alpine-compile-fail]', $script);

        // Exit code 1 on any failure so it drops straight into CI / general-check.
        $this->assertStringContainsString('process.exit(failures ? 1 : 0);', $script);

        // Non-2xx statuses, console errors, uncaught exceptions and failed requests count.
        $this->assertStringContainsString('entry.status < 200 || entry.status >= 400', $script);
        $this->assertStringContainsString('page.on(\'pageerror\'', $script);
        $this->assertStringContainsString('page.on(\'requestfailed\'', $script);
    }

    public function test_the_npm_script_and_dependency_are_declared(): void
    {
        $package = json_decode($this->read('package.json'), true);

        $this->assertSame(
            'node scripts/console-check.mjs',
            $package['scripts']['check:console'] ?? null,
            'package.json must expose `npm run check:console`'
        );

        $this->assertArrayHasKey(
            'puppeteer-core',
            $package['devDependencies'] ?? [],
            'the sweep drives Chrome through puppeteer-core'
        );
    }

    public function test_general_check_runs_the_sweep_as_its_last_task_and_can_skip_it(): void
    {
        $check = $this->read('agent/general-check.ps1');

        $this->assertStringContainsString('[switch]$SkipConsole', $check);
        $this->assertStringContainsString('7. Browser Console Sweep (last task)', $check);
        $this->assertStringContainsString('& npm run check:console', $check);

        // The sweep owns its dev server: it boots one only when nothing listens on :8000.
        $this->assertStringContainsString('Start-Process -FilePath $php -ArgumentList @(', $check);
        $this->assertStringContainsString("'artisan', 'serve'", $check);

        // Rule R8 and the runbook must describe the same gate.
        $this->assertStringContainsString('Browser Console Sweep', $this->read('.agents/rules/general-check-rule.md'));
        $this->assertStringContainsString('npm run check:console', $this->read('README.md'));
        $this->assertStringContainsString('npm run check:console', $this->read('agent/TESTPLAN.md'));
    }
}
