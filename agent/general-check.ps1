param(
    [switch]$Quick,
    [ValidateSet('full', 'ui', 'smoke', 'security', 'admin', 'stock', 'mill', 'db', 'changed', 'task', 'quick')]
    [string]$Mode = 'full',
    [string[]]$Task = @(),
    [string]$BaseRef = 'HEAD~1',
    [switch]$SkipConsole
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Push-Location $root

. "$PSScriptRoot\env.ps1"   # auto-locate PHP (PATH -> XAMPP -> registry)

if ($Quick) {
    $Mode = 'quick'
} elseif ($Task.Count -gt 0 -and $Mode -eq 'full') {
    $Mode = 'task'
}

$php = Get-PhpExe
if (-not $php) { $php = 'D:\xampp\php\php.exe' }  # falls through to the "FAIL: PHP not found" check below
$failures = @()

function Write-StepHeader([string]$title) {
    Write-Host ""
    Write-Host "=== $title ===" -ForegroundColor Cyan
}

# Fast TCP probe -- Test-NetConnection costs ~1s per attempt, and the browser
# sweep polls the dev server port while it boots.
function Test-Port([int]$port) {
    try {
        $client = New-Object System.Net.Sockets.TcpClient
        $opened = $client.ConnectAsync('127.0.0.1', $port).Wait(400)
        $client.Close()
        return [bool]$opened
    } catch {
        return $false
    }
}

# Module test & dependency map: each task area lists its own tests AND linked/connected suites
# so bugs across connected modules are caught while untouched modules stay skipped.
$moduleMap = [ordered]@{
    ui = @{
        tests = @('tests/Feature/Ui', 'tests/Feature/SuperAdmin/SoftwareStudioHubTest.php', 'tests/Feature/HumanError/HumanInteractionTest.php')
        links = @('tests/Feature/SuperAdmin/CompanyCrudSwitchTest.php')
    }
    superadmin = @{
        tests = @('tests/Feature/SuperAdmin')
        links = @('tests/Feature/Ui/MenuSearchTest.php', 'tests/Feature/Ui/ShellTest.php', 'tests/Feature/Auth/SessionSettingsTest.php', 'tests/Feature/Auth/MultiTabSessionVaultTest.php')
    }
    auth = @{
        tests = @('tests/Feature/Auth', 'tests/Feature/ProfileTest.php', 'tests/Feature/HumanError/HumanLoginMatrixTest.php')
        links = @('tests/Feature/RbacTest.php', 'tests/Feature/SuperAdmin/CompanyUserControlTest.php')
    }
    organisation = @{
        tests = @('tests/Feature/Organisation', 'tests/Feature/RbacTest.php', 'tests/Feature/Authz')
        links = @('tests/Feature/Staff')
    }
    masters = @{
        tests = @('tests/Feature/Masters')
        links = @('tests/Feature/Units', 'tests/Feature/Bom', 'tests/Feature/Purchase', 'tests/Feature/Sales', 'tests/Feature/Production')
    }
    units = @{
        tests = @('tests/Feature/Units')
        links = @('tests/Feature/Inventory', 'tests/Feature/Purchase', 'tests/Feature/Sales', 'tests/Feature/Production')
    }
    inventory = @{
        tests = @('tests/Feature/Inventory')
        links = @('tests/Feature/Purchase', 'tests/Feature/Quality', 'tests/Feature/Sales', 'tests/Feature/Production', 'tests/Feature/Wip', 'tests/Feature/Reports')
    }
    purchase = @{
        tests = @('tests/Feature/Purchase')
        links = @('tests/Feature/Inventory', 'tests/Feature/Quality', 'tests/Feature/Reports')
    }
    quality = @{
        tests = @('tests/Feature/Quality')
        links = @('tests/Feature/Inventory', 'tests/Feature/Purchase', 'tests/Feature/Production')
    }
    formulas = @{
        tests = @('tests/Feature/Formula', 'tests/Feature/Bom', 'tests/Unit/Formula')
        links = @('tests/Feature/Production')
    }
    sales = @{
        tests = @('tests/Feature/Sales')
        links = @('tests/Feature/Inventory', 'tests/Feature/Reports')
    }
    production = @{
        tests = @('tests/Feature/Production')
        links = @('tests/Feature/Inventory', 'tests/Feature/Wip', 'tests/Feature/Formula', 'tests/Feature/Bom', 'tests/Feature/Reports')
    }
    wip = @{
        tests = @('tests/Feature/Wip')
        links = @('tests/Feature/Production', 'tests/Feature/Reports')
    }
    reports = @{
        tests = @('tests/Feature/Reports', 'tests/Feature/Controls', 'tests/Feature/Audit')
        links = @('tests/Feature/Trash')
    }
    staff = @{
        tests = @('tests/Feature/Staff')
        links = @('tests/Feature/Authz', 'tests/Feature/Audit')
    }
    trash = @{
        tests = @('tests/Feature/Trash')
        links = @('tests/Feature/SuperAdmin/SuperAdminControlPlaneTest.php')
    }
    seeders = @{
        tests = @('tests/Feature/Seeding', 'tests/Feature/Masters/MasterSeederTest.php', 'tests/Feature/Units/UnitCatalogueSeederTest.php')
        links = @()
    }
}

$presetModes = @{
    smoke = @(
        'tests/Unit/ExampleTest.php',
        'tests/Feature/ExampleTest.php',
        'tests/Feature/Auth/AuthenticationTest.php',
        'tests/Feature/RbacTest.php',
        'tests/Feature/Ui/ShellTest.php',
        'tests/Feature/Units/UnitConverterTest.php'
    )
    security = @(
        'tests/Feature/Auth',
        'tests/Feature/RbacTest.php',
        'tests/Feature/Authz',
        'tests/Feature/Hardening',
        'tests/Feature/HumanError/HumanLoginMatrixTest.php',
        'tests/Feature/SuperAdmin/CompanyUserControlTest.php'
    )
    admin = @(
        'tests/Feature/SuperAdmin',
        'tests/Feature/Staff',
        'tests/Feature/Trash',
        'tests/Feature/Ui/MenuSearchTest.php',
        'tests/Feature/Auth/SessionSettingsTest.php'
    )
    stock = @(
        'tests/Feature/Units',
        'tests/Feature/Inventory',
        'tests/Feature/Purchase',
        'tests/Feature/Quality',
        'tests/Feature/Sales'
    )
    mill = @(
        'tests/Feature/Masters',
        'tests/Feature/Formula',
        'tests/Feature/Bom',
        'tests/Unit/Formula',
        'tests/Feature/Production',
        'tests/Feature/Wip',
        'tests/Feature/Reports'
    )
    db = @(
        'tests/Feature/Seeding',
        'tests/Feature/Masters/MasterSchemaTest.php',
        'tests/Feature/Masters/MasterSeederTest.php',
        'tests/Feature/Units/UnitSchemaTest.php',
        'tests/Feature/Units/UnitCatalogueSeederTest.php',
        'tests/Feature/Purchase/PurchaseSchemaTest.php',
        'tests/Feature/Quality/QualitySchemaTest.php',
        'tests/Feature/Sales/SalesSchemaTest.php',
        'tests/Feature/Production/ProductionSchemaTest.php',
        'tests/Feature/Wip/WipSchemaTest.php',
        'tests/Feature/Controls/ControlsSchemaAndServiceTest.php'
    )
}

function Resolve-TaskFromPath([string]$filePath) {
    $p = ($filePath -replace '\\', '/').Trim()
    if ($p -match '^(agent/|\.agents/|.*\.md$)') { return @() }
    if ($p -match '^(composer\.json|bootstrap/app\.php|app/Providers/|app/helpers\.php|config/superadmin\.php|config/audit\.php)') { return @('__FULL__') }
    if ($p -match '^(routes/web\.php)') { return @('ui', 'auth') }

    $matched = @()
    if ($p -match 'SuperAdmin|superadmin') { $matched += 'superadmin' }
    if ($p -match 'resources/views/layouts/|resources/views/components/|resources/css/|resources/js/|resources/views/dashboard|resources/views/welcome|tests/Feature/Ui/') { $matched += 'ui' }
    if ($p -match '/Auth/|/Profile|LoginRequest|Session|MultiTab|tests/Feature/Auth/|tests/Feature/ProfileTest') { $matched += 'auth' }
    if ($p -match 'Organisation|Rbac|Authz|RolePermission') { $matched += 'organisation' }
    if ($p -match 'Masters|Product|Category|Supplier|Customer|Variant|Attribute') { $matched += 'masters' }
    if ($p -match 'Unit|Package') { $matched += 'units' }
    if ($p -match 'Inventory|Stock|Godown|Reservation') { $matched += 'inventory' }
    if ($p -match 'Purchase|GoodsReceipt') { $matched += 'purchase' }
    if ($p -match 'Quality|Inspection') { $matched += 'quality' }
    if ($p -match 'Formula|Bom') { $matched += 'formulas' }
    if ($p -match 'Sales|Dispatch') { $matched += 'sales' }
    if ($p -match 'Production') { $matched += 'production' }
    if ($p -match 'Wip|Route') { $matched += 'wip' }
    if ($p -match 'Report|Controls|Audit|Approval|Notification|Sequence') { $matched += 'reports' }
    if ($p -match 'Staff|staff') { $matched += 'staff' }
    if ($p -match 'Trash|trash') { $matched += 'trash' }
    if ($p -match 'database/seeders/|tests/Feature/Seeding/') { $matched += 'seeders' }

    return ($matched | Select-Object -Unique)
}

function Get-ChangedFiles([string]$baseRef) {
    $dirtyFiles = @(& git status --porcelain | ForEach-Object {
        if ($_.Length -gt 3) { $_.Substring(3).Trim() -replace '^.* -> ', '' }
    })
    if ($dirtyFiles.Count -gt 0) {
        return ($dirtyFiles | Select-Object -Unique)
    }

    $hasBase = & git rev-parse --verify $baseRef 2>$null
    if ($LASTEXITCODE -eq 0) {
        return @(& git diff --name-only $baseRef HEAD | Where-Object { $_ -ne '' } | Select-Object -Unique)
    }
    return @()
}

function Expand-TestTargets([string[]]$tasks, [hashtable]$map) {
    $targets = New-Object System.Collections.Generic.List[string]
    foreach ($t in $tasks) {
        $key = $t.ToLowerInvariant()
        if (-not $map.ContainsKey($key)) {
            throw "Unknown task '$t'. Valid tasks: $($map.Keys -join ', ')"
        }
        foreach ($path in $map[$key].tests) {
            if ((Test-Path $path) -and -not $targets.Contains($path)) { $targets.Add($path) }
        }
        foreach ($link in $map[$key].links) {
            if ((Test-Path $link) -and -not $targets.Contains($link)) { $targets.Add($link) }
        }
    }
    return $targets.ToArray()
}

try {
    # 1. Git Status
    Write-StepHeader '1. Git Status'
    $branch = & git rev-parse --abbrev-ref HEAD
    $head = & git log -n 1 --oneline
    $dirty = & git status --short
    Write-Host "Branch: $branch | HEAD: $head | Mode: $Mode"
    if ($dirty) {
        Write-Host "Uncommitted files:" -ForegroundColor Yellow
        $dirty | ForEach-Object { Write-Host "  $_" }
    } else {
        Write-Host "Working tree: clean" -ForegroundColor Green
    }

    # 2. NPM & Frontend Build
    Write-StepHeader '2. NPM & Frontend Build'
    if (-not (Test-Path (Join-Path $root 'node_modules'))) {
        $failures += 'node_modules is missing -- run npm install'
        Write-Host 'FAIL: node_modules missing' -ForegroundColor Red
    } else {
        & npm ls --depth=0 | Out-Null
        if ($LASTEXITCODE -ne 0) {
            $failures += 'npm ls reported missing/invalid packages -- run npm install'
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
    Write-StepHeader '3. Database & Migrations'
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
        Write-StepHeader '3b. Seeder Git-Tracking Condition'
        $untrackedSeeders = & git status --porcelain -- database/seeders | Where-Object { $_ -match '^\?\?' }
        if ($untrackedSeeders) {
            $failures += 'Untracked files found in database/seeders -- stage them with git add before commit/push'
            Write-Host 'FAIL: Untracked seeder files detected:' -ForegroundColor Red
            $untrackedSeeders | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
        } else {
            Write-Host 'All database/seeders files are tracked in git: OK' -ForegroundColor Green
        }

        # 4. Artisan Route / Config Sanity
        Write-StepHeader '4. Laravel Route & Config Sanity'
        & $php artisan route:list --except-vendor | Out-Null
        if ($LASTEXITCODE -ne 0) {
            $failures += 'artisan route:list failed'
            Write-Host 'FAIL: route:list error' -ForegroundColor Red
        } else {
            Write-Host 'Routes & config: OK' -ForegroundColor Green
        }

        # 5. Code Style (Pint)
        Write-StepHeader '5. Code Style (Laravel Pint)'
        & $php vendor/bin/pint --test
        if ($LASTEXITCODE -ne 0) {
            $failures += 'Laravel Pint style check failed'
            Write-Host 'FAIL: Pint --test failed' -ForegroundColor Red
        } else {
            Write-Host 'Pint: ALL GREEN' -ForegroundColor Green
        }

        # 6. PHPUnit Test Suite (Full / Preset Short Modes / Changed / Task / Quick)
        Write-StepHeader "6. PHPUnit Test Suite (Mode: $Mode)"
        if ($Mode -eq 'quick') {
            Write-Host "[Quick mode] Skipped PHPUnit suite." -ForegroundColor Yellow
        } elseif ($Mode -eq 'ui') {
            $uiTargets = Expand-TestTargets @('ui') $moduleMap
            Write-Host "UI short test targets (plus linked UI switches):" -ForegroundColor Cyan
            $uiTargets | ForEach-Object { Write-Host "  - $_" }
            & $php artisan test @uiTargets
            if ($LASTEXITCODE -ne 0) {
                $failures += 'UI PHPUnit tests failed'
                Write-Host 'FAIL: UI tests failed' -ForegroundColor Red
            } else {
                Write-Host 'PHPUnit (UI): ALL GREEN' -ForegroundColor Green
            }
        } elseif ($presetModes.ContainsKey($Mode)) {
            $presetTargets = @($presetModes[$Mode] | Where-Object { Test-Path $_ })
            Write-Host "Preset short mode '$Mode' (untouched modules skipped):" -ForegroundColor Cyan
            $presetTargets | ForEach-Object { Write-Host "  - $_" }
            & $php artisan test @presetTargets
            if ($LASTEXITCODE -ne 0) {
                $failures += "PHPUnit '$Mode' tests failed"
                Write-Host "FAIL: $Mode tests failed" -ForegroundColor Red
            } else {
                Write-Host "PHPUnit ($Mode): ALL GREEN" -ForegroundColor Green
            }
        } elseif ($Mode -eq 'task') {
            $taskTargets = Expand-TestTargets $Task $moduleMap
            Write-Host "Task(s): $($Task -join ', ')" -ForegroundColor Cyan
            Write-Host "Running task + linked connected tests (untouched modules skipped):" -ForegroundColor Cyan
            $taskTargets | ForEach-Object { Write-Host "  - $_" }
            & $php artisan test @taskTargets
            if ($LASTEXITCODE -ne 0) {
                $failures += "Task PHPUnit tests failed ($($Task -join ', '))"
                Write-Host 'FAIL: Task tests failed' -ForegroundColor Red
            } else {
                Write-Host 'PHPUnit (Task + Linked): ALL GREEN' -ForegroundColor Green
            }
        } elseif ($Mode -eq 'changed') {
            $changedFiles = Get-ChangedFiles $BaseRef
            if ($changedFiles.Count -eq 0) {
                Write-Host "No changed files detected -- untouched suites skipped." -ForegroundColor Green
            } else {
                Write-Host "Changed files:" -ForegroundColor Yellow
                $changedFiles | ForEach-Object { Write-Host "  - $_" }

                $resolvedTasks = @()
                foreach ($cf in $changedFiles) {
                    $resolvedTasks += Resolve-TaskFromPath $cf
                }
                $resolvedTasks = @($resolvedTasks | Select-Object -Unique)

                if ($resolvedTasks -contains '__FULL__') {
                    Write-Host "Core/shared files changed -- escalating to FULL PHPUnit suite." -ForegroundColor Yellow
                    & $php artisan test
                    if ($LASTEXITCODE -ne 0) {
                        $failures += 'PHPUnit full test suite failed'
                        Write-Host 'FAIL: artisan test failed' -ForegroundColor Red
                    } else {
                        Write-Host 'PHPUnit (Full): ALL GREEN' -ForegroundColor Green
                    }
                } elseif ($resolvedTasks.Count -eq 0) {
                    Write-Host "Only docs/agent files changed -- untouched code suites skipped." -ForegroundColor Green
                } else {
                    $changedTargets = Expand-TestTargets $resolvedTasks $moduleMap
                    Write-Host "Matched tasks: $($resolvedTasks -join ', ')" -ForegroundColor Cyan
                    Write-Host "Running changed + linked connected tests (untouched modules skipped):" -ForegroundColor Cyan
                    $changedTargets | ForEach-Object { Write-Host "  - $_" }
                    & $php artisan test @changedTargets
                    if ($LASTEXITCODE -ne 0) {
                        $failures += "Changed/linked PHPUnit tests failed ($($resolvedTasks -join ', '))"
                        Write-Host 'FAIL: Changed/linked tests failed' -ForegroundColor Red
                    } else {
                        Write-Host 'PHPUnit (Changed + Linked): ALL GREEN' -ForegroundColor Green
                    }
                }
            }
        } else {
            & $php artisan test
            if ($LASTEXITCODE -ne 0) {
                $failures += 'PHPUnit test suite failed'
                Write-Host 'FAIL: artisan test failed' -ForegroundColor Red
            } else {
                Write-Host 'PHPUnit: ALL GREEN' -ForegroundColor Green
            }
        }
    }

    # 7. Browser Console Sweep (LAST TASK -- real headless Chrome over every page)
    #    Catches what PHPUnit cannot: Alpine/Blade expressions that only blow up
    #    in the browser, 404s, failed asset requests and uncaught exceptions.
    Write-StepHeader '7. Browser Console Sweep (last task)'
    if ($SkipConsole) {
        Write-Host '[Skipped] -SkipConsole was passed.' -ForegroundColor Yellow
    } elseif ($Mode -eq 'quick') {
        Write-Host '[Quick mode] Skipped the browser console sweep.' -ForegroundColor Yellow
    } elseif (-not (Get-Command node -ErrorAction SilentlyContinue)) {
        $failures += 'node is not on PATH -- the browser console sweep cannot run'
        Write-Host 'FAIL: node not found' -ForegroundColor Red
    } else {
        $sweepPort = 8000
        $startedServer = $null
        $sweepReady = $true

        if (-not (Test-Port $sweepPort)) {
            $startedServer = Start-Process -FilePath $php -ArgumentList @('artisan', 'serve', "--port=$sweepPort") -PassThru -WindowStyle Hidden
            $sweepReady = $false
            for ($i = 0; $i -lt 40; $i++) {
                if (Test-Port $sweepPort) { $sweepReady = $true; break }
                Start-Sleep -Milliseconds 500
            }
            if (-not $sweepReady) {
                $failures += "artisan serve did not come up on 127.0.0.1:$sweepPort"
                Write-Host "FAIL: no server on port $sweepPort" -ForegroundColor Red
            }
        }

        if ($sweepReady) {
            & npm run check:console
            if ($LASTEXITCODE -ne 0) {
                $failures += 'Browser console sweep reported errors (npm run check:console)'
                Write-Host 'FAIL: console sweep found page errors' -ForegroundColor Red
            } else {
                Write-Host 'Browser console sweep: NO ERRORS' -ForegroundColor Green
            }
        }

        if ($startedServer) {
            Stop-Process -Id $startedServer.Id -Force -ErrorAction SilentlyContinue
        }
    }

    Write-StepHeader 'Summary'
    if ($failures.Count -gt 0) {
        Write-Host "General check FAILED ($($failures.Count) issue(s)):" -ForegroundColor Red
        $failures | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
        exit 1
    } else {
        Write-Host 'ALL GENERAL CHECKS PASSED!' -ForegroundColor Green
        exit 0
    }
} finally {
    Pop-Location
}
