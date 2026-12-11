param(
    [switch]$Quick
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Push-Location $root

. "$PSScriptRoot\env.ps1"   # auto-locate PHP (PATH → XAMPP → registry)

$php = Get-PhpExe
if (-not $php) { $php = 'D:\xampp\php\php.exe' }  # falls through to the "FAIL: PHP not found" check below
$failures = @()

function Step-Header([string]$title) {
    Write-Host ""
    Write-Host "=== $title ===" -ForegroundColor Cyan
}

try {
    # 1. Git Status
    Step-Header '1. Git Status'
    $branch = & git rev-parse --abbrev-ref HEAD
    $head = & git log -n 1 --oneline
    $dirty = & git status --short
    Write-Host "Branch: $branch | HEAD: $head"
    if ($dirty) {
        Write-Host "Uncommitted files:" -ForegroundColor Yellow
        $dirty | ForEach-Object { Write-Host "  $_" }
    } else {
        Write-Host "Working tree: clean" -ForegroundColor Green
    }

    # 2. NPM & Frontend Build
    Step-Header '2. NPM & Frontend Build'
    if (-not (Test-Path (Join-Path $root 'node_modules'))) {
        $failures += 'node_modules is missing — run npm install'
        Write-Host 'FAIL: node_modules missing' -ForegroundColor Red
    } else {
        & npm ls --depth=0 | Out-Null
        if ($LASTEXITCODE -ne 0) {
            $failures += 'npm ls reported missing/invalid packages — run npm install'
            Write-Host 'FAIL: npm ls failed' -ForegroundColor Red
        } else {
            Write-Host 'NPM dependencies: OK' -ForegroundColor Green
        }
    }

    & npm run build
    if ($LASTEXITCODE -ne 0) {
        $failures += 'npm run build failed'
        Write-Host 'FAIL: npm run build failed' -ForegroundColor Red
    } else {
        Write-Host 'Vite build: OK' -ForegroundColor Green
    }

    # 3. Database & Migrations
    Step-Header '3. Database & Migrations'
    if (-not (Test-Path $php)) {
        $failures += "PHP binary not found at $php"
        Write-Host "FAIL: PHP not found at $php" -ForegroundColor Red
    } else {
        $portCheck = Test-NetConnection -ComputerName 127.0.0.1 -Port 3306 -WarningAction SilentlyContinue
        if (-not $portCheck.TcpTestSucceeded) {
            $failures += 'MariaDB/MySQL is not listening on 127.0.0.1:3306'
            Write-Host 'FAIL: MySQL port 3306 unreachable' -ForegroundColor Red
        } else {
            $migOutput = & $php artisan migrate:status 2>&1
            if ($LASTEXITCODE -ne 0) {
                $failures += 'artisan migrate:status failed'
                $migOutput | ForEach-Object { Write-Host $_ }
            } else {
                $pending = $migOutput | Select-String -Pattern 'Pending'
                if ($pending) {
                    $failures += "Pending migrations detected ($($pending.Count))"
                    Write-Host "FAIL: Pending migrations detected:" -ForegroundColor Red
                    $pending | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
                } else {
                    Write-Host 'Database reachable & all migrations Ran' -ForegroundColor Green

                    # Run idempotent DB seeder so all tested phases have current demo data.
                    & $php artisan db:seed --no-interaction
                    if ($LASTEXITCODE -ne 0) {
                        $failures += 'artisan db:seed --no-interaction failed'
                        Write-Host 'FAIL: db:seed failed' -ForegroundColor Red
                    } else {
                        Write-Host 'Database seeder (all phases): OK' -ForegroundColor Green
                    }
                }
            }
        }

        # 3b. Seeder Git-Tracking Condition (commit/push readiness)
        Step-Header '3b. Seeder Git-Tracking Condition'
        $untrackedSeeders = & git status --porcelain -- database/seeders | Where-Object { $_ -match '^\?\?' }
        if ($untrackedSeeders) {
            $failures += 'Untracked files found in database/seeders — stage them with git add before commit/push'
            Write-Host 'FAIL: Untracked seeder files detected:' -ForegroundColor Red
            $untrackedSeeders | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
        } else {
            Write-Host 'All database/seeders files are tracked in git: OK' -ForegroundColor Green
        }

        # 4. Artisan Route / Config Sanity
        Step-Header '4. Laravel Route & Config Sanity'
        & $php artisan route:list --except-vendor | Out-Null
        if ($LASTEXITCODE -ne 0) {
            $failures += 'artisan route:list failed'
            Write-Host 'FAIL: route:list error' -ForegroundColor Red
        } else {
            Write-Host 'Routes & config: OK' -ForegroundColor Green
        }

        # 5. Code Style (Pint)
        Step-Header '5. Code Style (Laravel Pint)'
        & $php vendor/bin/pint --test
        if ($LASTEXITCODE -ne 0) {
            $failures += 'Laravel Pint style check failed'
            Write-Host 'FAIL: Pint --test failed' -ForegroundColor Red
        } else {
            Write-Host 'Pint: ALL GREEN' -ForegroundColor Green
        }

        # 6. PHPUnit Test Suite
        if (-not $Quick) {
            Step-Header '6. PHPUnit Test Suite'
            & $php artisan test
            if ($LASTEXITCODE -ne 0) {
                $failures += 'PHPUnit test suite failed'
                Write-Host 'FAIL: artisan test failed' -ForegroundColor Red
            } else {
                Write-Host 'PHPUnit: ALL GREEN' -ForegroundColor Green
            }
        } else {
            Write-Host "`n[Quick mode] Skipped full PHPUnit suite." -ForegroundColor Yellow
        }
    }

    Step-Header 'Summary'
    if ($failures.Count -gt 0) {
        Write-Host "General check FAILED ($($failures.Count) issue(s)):" -ForegroundColor Red
        $failures | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
        exit 1
    }

    Write-Host 'ALL GENERAL CHECKS PASSED!' -ForegroundColor Green
    exit 0
}
finally {
    Pop-Location
}
