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

use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class TrackedTestCommand extends Command
{
    protected $signature = 'test:track
        {--sequential : Run test files sequentially in a single stream instead of parallel workers}
        {--workers=4 : Number of concurrent PHPUnit worker processes in parallel mode}
        {--stage=* : Run only specific stage numbers or keys (e.g. --stage=1 --stage=auth)}
        {--no-pint : Skip Laravel Pint style check at the end}
        {--stop-on-failure : Stop immediately when any test fails}';

    protected $description = 'Run PHPUnit in tracked stages with start/end timestamps and live 0% to 100% progress';

    /**
     * Ordered stage definitions covering tests/Unit and tests/Feature.
     *
     * @var array<int, array{key: string, label: string, paths: array<int, string>}>
     */
    private const STAGES = [
        1 => [
            'key' => 'unit',
            'label' => 'Unit & Core',
            'paths' => [
                'tests/Unit',
                'tests/Feature/ExampleTest.php',
                'tests/Feature/Audit',
                'tests/Feature/Formula',
            ],
        ],
        2 => [
            'key' => 'auth',
            'label' => 'Auth, RBAC & Hardening',
            'paths' => [
                'tests/Feature/Auth',
                'tests/Feature/Authz',
                'tests/Feature/RbacTest.php',
                'tests/Feature/ProfileTest.php',
                'tests/Feature/Hardening',
                'tests/Feature/HumanError',
            ],
        ],
        3 => [
            'key' => 'masters',
            'label' => 'Organisation & Masters',
            'paths' => [
                'tests/Feature/Organisation',
                'tests/Feature/Masters',
                'tests/Feature/Seeding',
                'tests/Feature/Trash',
            ],
        ],
        4 => [
            'key' => 'inventory',
            'label' => 'Units, Inventory & Transfer',
            'paths' => [
                'tests/Feature/Units',
                'tests/Feature/Inventory',
                'tests/Feature/DataTransfer',
            ],
        ],
        5 => [
            'key' => 'purchase',
            'label' => 'Purchase & Quality',
            'paths' => [
                'tests/Feature/Purchase',
                'tests/Feature/Quality',
            ],
        ],
        6 => [
            'key' => 'production',
            'label' => 'BOM, Production & WIP',
            'paths' => [
                'tests/Feature/Bom',
                'tests/Feature/Production',
                'tests/Feature/Wip',
            ],
        ],
        7 => [
            'key' => 'sales',
            'label' => 'Sales, Finance, Staff & Reports',
            'paths' => [
                'tests/Feature/Sales',
                'tests/Feature/Finance',
                'tests/Feature/Staff',
                'tests/Feature/Reports',
            ],
        ],
        8 => [
            'key' => 'superadmin',
            'label' => 'SuperAdmin, Controls & UI',
            'paths' => [
                'tests/Feature/SuperAdmin',
                'tests/Feature/Controls',
                'tests/Feature/Ui',
            ],
        ],
    ];

    public function handle(): int
    {
        $stages = $this->resolveSelectedStages();
        if ($stages === null) {
            return self::FAILURE;
        }

        $sequential = (bool) $this->option('sequential');
        $workers = $sequential ? 1 : max(1, min(16, (int) $this->option('workers')));
        $stopOnFailure = (bool) $this->option('stop-on-failure');
        $runPint = ! (bool) $this->option('no-pint');

        $classCounts = $this->discoverClassTestCounts();
        $totalExpectedTests = 0;
        foreach ($stages as &$stage) {
            $stage['expected_tests'] = $this->sumExpectedTests($stage['files'], $classCounts);
            $totalExpectedTests += $stage['expected_tests'];
        }
        unset($stage);

        $isTty = function_exists('stream_isatty') && @stream_isatty(STDOUT);
        $suiteStart = microtime(true);
        $suiteStartTime = date('H:i:s');

        $this->line('');
        $this->info(sprintf(
            'TextileERP Test Tracker | Mode: %s (%d worker%s) | Stages: %d | Tests: %d | Start: %s',
            $sequential ? 'sequential' : 'parallel',
            $workers,
            $workers === 1 ? '' : 's',
            count($stages),
            $totalExpectedTests,
            $suiteStartTime
        ));
        $this->line(str_repeat('-', 78));

        $completedTests = 0;
        $passedTests = 0;
        $failedTests = 0;
        $failures = [];
        $stageReports = [];
        $aborted = false;
        $lastNonTtyBucket = -1;

        $this->renderProgress($completedTests, $totalExpectedTests, 'Initializing', 0.0, $isTty, $lastNonTtyBucket, true);

        foreach ($stages as $index => $stage) {
            $stageStart = microtime(true);
            $stageStartClock = date('H:i:s');
            $stageNum = $index + 1;
            $stageTotal = count($stages);

            $this->clearProgressLine($isTty);
            $this->line(sprintf(
                '<fg=cyan>[STAGE %d/%d START]</> %s (%d files, %d tests) @ %s',
                $stageNum,
                $stageTotal,
                $stage['label'],
                count($stage['files']),
                $stage['expected_tests'],
                $stageStartClock
            ));

            $result = $this->runStage(
                $stage['files'],
                $workers,
                $stopOnFailure,
                function (bool $failed, ?array $failureInfo) use (
                    &$completedTests,
                    &$passedTests,
                    &$failedTests,
                    &$failures,
                    $totalExpectedTests,
                    $stage,
                    $stageNum,
                    $stageTotal,
                    $suiteStart,
                    $isTty,
                    &$lastNonTtyBucket
                ): void {
                    $completedTests++;
                    if ($failed) {
                        $failedTests++;
                        if ($failureInfo !== null) {
                            $failures[] = $failureInfo;
                        }
                    } else {
                        $passedTests++;
                    }

                    $elapsed = microtime(true) - $suiteStart;
                    $label = sprintf('Stage %d/%d: %s', $stageNum, $stageTotal, $stage['label']);
                    $this->renderProgress($completedTests, $totalExpectedTests, $label, $elapsed, $isTty, $lastNonTtyBucket);
                }
            );

            $stageElapsed = microtime(true) - $stageStart;
            $stageEndClock = date('H:i:s');

            foreach ($result['worker_failures'] as $workerFailure) {
                $failures[] = $workerFailure;
                $failedTests++;
            }

            $stageStatus = $result['failed'] === 0 ? '<fg=green>PASS</>' : '<fg=red>FAIL</>';
            $this->clearProgressLine($isTty);
            $this->line(sprintf(
                '<fg=cyan>[STAGE %d/%d END]</>   %s | %s | %d passed, %d failed | %.2fs @ %s',
                $stageNum,
                $stageTotal,
                $stage['label'],
                $stageStatus,
                $result['passed'],
                $result['failed'],
                $stageElapsed,
                $stageEndClock
            ));

            $stageReports[] = [
                'stage' => sprintf('%d. %s', $stage['number'], $stage['label']),
                'start' => $stageStartClock,
                'end' => $stageEndClock,
                'duration' => sprintf('%.2fs', $stageElapsed),
                'passed' => $result['passed'],
                'failed' => $result['failed'],
                'status' => $result['failed'] === 0 ? 'PASS' : 'FAIL',
            ];

            if ($stopOnFailure && $result['failed'] > 0) {
                $aborted = true;
                break;
            }
        }

        $pintPassed = true;
        $pintDuration = 0.0;
        if ($runPint && ! $aborted) {
            $pintStart = microtime(true);
            $this->line(sprintf('<fg=cyan>[STYLE CHECK START]</> Laravel Pint (--test) @ %s', date('H:i:s')));
            $pintExit = $this->runPintCheck();
            $pintDuration = microtime(true) - $pintStart;
            $pintPassed = $pintExit === 0;
            $pintStatus = $pintPassed ? '<fg=green>PASS</>' : '<fg=red>FAIL</>';
            $this->line(sprintf(
                '<fg=cyan>[STYLE CHECK END]</>   Laravel Pint | %s | %.2fs @ %s',
                $pintStatus,
                $pintDuration,
                date('H:i:s')
            ));
        }

        $totalElapsed = microtime(true) - $suiteStart;
        $finalPct = $totalExpectedTests > 0
            ? min(100.0, ($completedTests / $totalExpectedTests) * 100.0)
            : 100.0;

        $this->line('');
        $this->line(str_repeat('=', 78));
        $this->table(
            ['Stage', 'Start', 'End', 'Duration', 'Passed', 'Failed', 'Status'],
            $stageReports
        );

        if ($failures !== []) {
            $this->line('');
            $this->error(sprintf('Failures (%d):', count($failures)));
            foreach ($failures as $i => $failure) {
                $this->line(sprintf('  %d) %s', $i + 1, $failure['name']));
                if ($failure['message'] !== '') {
                    $this->line('     '.$failure['message']);
                }
            }
        }

        $allPassed = $failedTests === 0 && $pintPassed && ! $aborted;
        $this->line(sprintf(
            'Progress: %.1f%% (%d/%d tests) | Passed: %d | Failed: %d | Pint: %s | Total Time: %s',
            $finalPct,
            $completedTests,
            $totalExpectedTests,
            $passedTests,
            $failedTests,
            $runPint ? ($pintPassed ? 'PASS' : 'FAIL') : 'SKIPPED',
            $this->formatDuration($totalElapsed)
        ));
        $this->line(str_repeat('=', 78));

        return $allPassed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<int, array{number: int, key: string, label: string, files: array<int, string>, expected_tests: int}>|null
     */
    private function resolveSelectedStages(): ?array
    {
        $rawFilters = array_filter(
            array_map(static fn ($v): string => strtolower(trim((string) $v)), (array) $this->option('stage')),
            static fn (string $v): bool => $v !== ''
        );

        $allFiles = $this->discoverAllTestFiles();
        $assigned = [];
        $built = [];

        foreach (self::STAGES as $number => $def) {
            $files = [];
            foreach ($def['paths'] as $path) {
                foreach ($this->expandTestPath($path) as $file) {
                    if (! isset($assigned[$file])) {
                        $assigned[$file] = true;
                        $files[] = $file;
                    }
                }
            }
            sort($files);
            $built[$number] = [
                'number' => $number,
                'key' => $def['key'],
                'label' => $def['label'],
                'files' => $files,
                'expected_tests' => 0,
            ];
        }

        // Ensure any newly created test file outside predefined directories is still tracked in Stage 8.
        foreach ($allFiles as $file) {
            if (! isset($assigned[$file])) {
                $built[8]['files'][] = $file;
            }
        }
        sort($built[8]['files']);

        if ($rawFilters === []) {
            return array_values(array_filter($built, static fn (array $s): bool => $s['files'] !== []));
        }

        $selected = [];
        foreach ($built as $number => $stage) {
            if (in_array((string) $number, $rawFilters, true) || in_array($stage['key'], $rawFilters, true)) {
                $selected[] = $stage;
            }
        }

        if ($selected === []) {
            $valid = implode(', ', array_map(
                static fn (array $s): string => "{$s['number']}:{$s['key']}",
                $built
            ));
            $this->error("No matching stage found. Valid stages: {$valid}");

            return null;
        }

        return $selected;
    }

    /**
     * @return array<int, string>
     */
    private function discoverAllTestFiles(): array
    {
        $files = array_merge(
            $this->expandTestPath('tests/Unit'),
            $this->expandTestPath('tests/Feature')
        );
        $files = array_values(array_unique($files));
        sort($files);

        return $files;
    }

    /**
     * @return array<int, string>
     */
    private function expandTestPath(string $relativePath): array
    {
        $fullPath = base_path($relativePath);
        if (is_file($fullPath)) {
            return [$this->normalizePath($relativePath)];
        }
        if (! is_dir($fullPath)) {
            return [];
        }

        $found = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullPath));
        foreach ($iterator as $item) {
            if ($item->isFile() && str_ends_with($item->getFilename(), 'Test.php')) {
                $rel = ltrim(str_replace(base_path(), '', $item->getPathname()), '\\/');
                $found[] = $this->normalizePath($rel);
            }
        }
        sort($found);

        return $found;
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * @return array<string, int>
     */
    private function discoverClassTestCounts(): array
    {
        $phpunit = base_path('vendor/bin/phpunit');
        $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($phpunit).' --list-tests';
        $output = [];
        $exit = 0;
        @exec($cmd, $output, $exit);

        if ($exit !== 0 || $output === []) {
            return [];
        }

        $counts = [];
        foreach ($output as $line) {
            $trimmed = trim($line);
            if (! str_starts_with($trimmed, '- ')) {
                continue;
            }
            $entry = substr($trimmed, 2);
            $parts = explode('::', $entry, 2);
            $class = $parts[0] ?? '';
            if ($class !== '') {
                $counts[$class] = ($counts[$class] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, string>  $files
     * @param  array<string, int>  $classCounts
     */
    private function sumExpectedTests(array $files, array $classCounts): int
    {
        if ($classCounts === []) {
            return count($files);
        }

        $sum = 0;
        foreach ($files as $file) {
            $class = $this->fileToClassName($file);
            $sum += $classCounts[$class] ?? 1;
        }

        return $sum;
    }

    private function fileToClassName(string $relativeFile): string
    {
        $noExt = preg_replace('/\.php$/', '', $this->normalizePath($relativeFile)) ?? $relativeFile;
        $withoutTestsPrefix = preg_replace('/^tests\//', '', $noExt) ?? $noExt;

        return 'Tests\\'.str_replace('/', '\\', $withoutTestsPrefix);
    }

    /**
     * @param  array<int, string>  $files
     * @param  callable(bool, ?array{name: string, message: string}): void  $onTestDone
     * @return array{passed: int, failed: int, worker_failures: array<int, array{name: string, message: string}>}
     */
    private function runStage(array $files, int $workers, bool $stopOnFailure, callable $onTestDone): array
    {
        $queue = array_values($files);
        $active = [];
        $stagePassed = 0;
        $stageFailed = 0;
        $workerFailures = [];
        $phpunit = base_path('vendor/bin/phpunit');
        $tempDir = sys_get_temp_dir();
        $halted = false;
        $workerSeq = 0;

        while ($queue !== [] || $active !== []) {
            while (! $halted && count($active) < $workers && $queue !== []) {
                $file = array_shift($queue);
                $workerSeq++;
                $outPath = $tempDir.DIRECTORY_SEPARATOR.'erp_test_out_'.getmypid().'_'.$workerSeq.'.log';
                $errPath = $tempDir.DIRECTORY_SEPARATOR.'erp_test_err_'.getmypid().'_'.$workerSeq.'.log';

                $descriptors = [
                    0 => ['pipe', 'r'],
                    1 => ['file', $outPath, 'w'],
                    2 => ['file', $errPath, 'w'],
                ];

                $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($phpunit).' --teamcity '.escapeshellarg($file);
                $process = proc_open($cmd, $descriptors, $pipes, base_path(), $this->buildWorkerEnv());
                if (! is_resource($process)) {
                    $stageFailed++;
                    $workerFailures[] = [
                        'name' => $file,
                        'message' => 'Failed to spawn PHPUnit worker process.',
                    ];
                    @unlink($outPath);
                    @unlink($errPath);

                    continue;
                }

                fclose($pipes[0]);

                $active[] = [
                    'file' => $file,
                    'process' => $process,
                    'out_path' => $outPath,
                    'err_path' => $errPath,
                    'out_offset' => 0,
                    'buffer' => '',
                    'current_failed' => null,
                    'had_failure' => false,
                ];
            }

            if ($active !== []) {
                usleep(50000);
            }

            foreach ($active as $idx => &$worker) {
                clearstatcache(true, $worker['out_path']);
                $size = @filesize($worker['out_path']);
                if (is_int($size) && $size > $worker['out_offset']) {
                    $fh = @fopen($worker['out_path'], 'rb');
                    if (is_resource($fh)) {
                        fseek($fh, $worker['out_offset']);
                        $outChunk = fread($fh, $size - $worker['out_offset']);
                        fclose($fh);
                        if (is_string($outChunk) && $outChunk !== '') {
                            $worker['out_offset'] += strlen($outChunk);
                            $worker['buffer'] .= $outChunk;
                            $this->consumeTeamCityBuffer(
                                $worker,
                                $stagePassed,
                                $stageFailed,
                                $onTestDone
                            );
                        }
                    }
                }

                $status = proc_get_status($worker['process']);
                if (! $status['running']) {
                    clearstatcache(true, $worker['out_path']);
                    $finalSize = @filesize($worker['out_path']);
                    if (is_int($finalSize) && $finalSize > $worker['out_offset']) {
                        $fh = @fopen($worker['out_path'], 'rb');
                        if (is_resource($fh)) {
                            fseek($fh, $worker['out_offset']);
                            $tailOut = fread($fh, $finalSize - $worker['out_offset']);
                            fclose($fh);
                            if (is_string($tailOut) && $tailOut !== '') {
                                $worker['buffer'] .= $tailOut;
                            }
                        }
                    }

                    $this->consumeTeamCityBuffer(
                        $worker,
                        $stagePassed,
                        $stageFailed,
                        $onTestDone,
                        true
                    );

                    $stderrContent = is_file($worker['err_path']) ? trim((string) @file_get_contents($worker['err_path'])) : '';
                    $exitCode = proc_close($worker['process']);
                    $finalExit = $status['exitcode'] !== -1 ? $status['exitcode'] : $exitCode;

                    @unlink($worker['out_path']);
                    @unlink($worker['err_path']);

                    if ($finalExit !== 0 && ! $worker['had_failure']) {
                        $stageFailed++;
                        $workerFailures[] = [
                            'name' => $worker['file'],
                            'message' => $stderrContent !== ''
                                ? $stderrContent
                                : "Worker exited with code {$finalExit}.",
                        ];
                    }

                    unset($active[$idx]);
                }
            }
            unset($worker);

            if ($stopOnFailure && $stageFailed > 0) {
                $halted = true;
            }
        }

        return [
            'passed' => $stagePassed,
            'failed' => $stageFailed,
            'worker_failures' => $workerFailures,
        ];
    }

    /**
     * @param  array<string, mixed>  $worker
     * @param  callable(bool, ?array{name: string, message: string}): void  $onTestDone
     */
    private function consumeTeamCityBuffer(
        array &$worker,
        int &$stagePassed,
        int &$stageFailed,
        callable $onTestDone,
        bool $flush = false
    ): void {
        $lines = explode("\n", str_replace("\r\n", "\n", $worker['buffer']));
        $worker['buffer'] = $flush ? '' : (string) array_pop($lines);

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || ! str_starts_with($line, '##teamcity[')) {
                continue;
            }

            if (str_starts_with($line, '##teamcity[testFailed ')) {
                $worker['had_failure'] = true;
                $worker['current_failed'] = [
                    'name' => $worker['file'].' :: '.$this->extractTeamCityAttr($line, 'name'),
                    'message' => $this->extractTeamCityAttr($line, 'message'),
                ];
            } elseif (str_starts_with($line, '##teamcity[testFinished ')) {
                $isFailed = $worker['current_failed'] !== null;
                $failureInfo = $worker['current_failed'];
                $worker['current_failed'] = null;

                if ($isFailed) {
                    $stageFailed++;
                } else {
                    $stagePassed++;
                }

                $onTestDone($isFailed, $failureInfo);
            }
        }
    }

    private function extractTeamCityAttr(string $line, string $attr): string
    {
        if (! preg_match('/\b'.preg_quote($attr, '/')."='((?:[^'|]|\\|.)*)'/", $line, $matches)) {
            return '';
        }

        return str_replace(
            ['|n', '|r', "|'", '|[', '|]', '||'],
            ["\n", "\r", "'", '[', ']', '|'],
            $matches[1]
        );
    }

    private function renderProgress(
        int $completed,
        int $total,
        string $label,
        float $elapsedSeconds,
        bool $isTty,
        int &$lastNonTtyBucket,
        bool $force = false
    ): void {
        $pct = $total > 0 ? min(100.0, ($completed / $total) * 100.0) : 100.0;
        $barWidth = 24;
        $filled = (int) round(($pct / 100.0) * $barWidth);
        $bar = str_repeat('#', $filled).str_repeat('-', max(0, $barWidth - $filled));
        $line = sprintf(
            '[%s] %5.1f%% (%d/%d) | %s | %s',
            $bar,
            $pct,
            $completed,
            $total,
            $label,
            $this->formatDuration($elapsedSeconds)
        );

        if ($isTty) {
            fwrite(STDOUT, "\r".str_pad(substr($line, 0, 110), 110));

            return;
        }

        $bucket = (int) floor($pct / 10);
        if ($force || $bucket > $lastNonTtyBucket || ($completed === $total && $total > 0)) {
            $lastNonTtyBucket = $bucket;
            $this->line($line);
        }
    }

    private function clearProgressLine(bool $isTty): void
    {
        if ($isTty) {
            fwrite(STDOUT, "\r".str_repeat(' ', 112)."\r");
        }
    }

    private function runPintCheck(): int
    {
        $pint = base_path('vendor/bin/pint');
        $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($pint).' --test';
        $output = [];
        $exit = 0;
        @exec($cmd, $output, $exit);

        if ($exit !== 0 && $output !== []) {
            foreach ($output as $line) {
                $this->line('  '.$line);
            }
        }

        return $exit;
    }

    /**
     * Build an isolated testing environment so workers never inherit dev .env DB settings.
     *
     * @return array<string, string>
     */
    private function buildWorkerEnv(): array
    {
        $env = getenv();
        if (! is_array($env)) {
            $env = [];
        }

        foreach ([
            'APP_ENV',
            'APP_URL',
            'APP_MAINTENANCE_DRIVER',
            'BCRYPT_ROUNDS',
            'CACHE_STORE',
            'DB_CONNECTION',
            'DB_HOST',
            'DB_PORT',
            'DB_DATABASE',
            'DB_USERNAME',
            'DB_PASSWORD',
            'DB_SSL_MODE',
            'DATABASE_URL',
            'MAIL_MAILER',
            'PULSE_ENABLED',
            'QUEUE_CONNECTION',
            'SESSION_DRIVER',
            'TELESCOPE_ENABLED',
        ] as $key) {
            unset($env[$key]);
        }

        $env['APP_ENV'] = 'testing';
        $env['DB_CONNECTION'] = 'sqlite';
        $env['DB_DATABASE'] = ':memory:';
        $env['CACHE_STORE'] = 'array';
        $env['SESSION_DRIVER'] = 'array';
        $env['QUEUE_CONNECTION'] = 'sync';
        $env['MAIL_MAILER'] = 'array';
        $env['BCRYPT_ROUNDS'] = '4';

        return $env;
    }

    private function formatDuration(float $seconds): string
    {
        $whole = (int) floor($seconds);
        $mins = intdiv($whole, 60);
        $secs = $whole % 60;

        return sprintf('%02d:%02d', $mins, $secs);
    }
}
