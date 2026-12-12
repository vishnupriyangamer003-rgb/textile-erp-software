param(
    [switch]$Deep
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Push-Location $root

. "$PSScriptRoot\env.ps1"
$php = Get-PhpExe
if (-not $php) { $php = 'E:\xampp\php\php.exe' }

function Get-DirSizeMB([string]$path) {
    if (-not (Test-Path $path)) { return 0 }
    $sum = (Get-ChildItem $path -Recurse -File -Force -ErrorAction SilentlyContinue | Measure-Object Length -Sum).Sum
    return [math]::Round(($sum / 1MB), 2)
}

try {
    $beforeStorage = Get-DirSizeMB (Join-Path $root 'storage')
    Write-Host "Before cleanup: storage = $beforeStorage MB" -ForegroundColor Cyan

    # 1. Clear Laravel log files (keep .gitignore)
    Get-ChildItem -Path (Join-Path $root 'storage\logs') -Filter '*.log' -File -ErrorAction SilentlyContinue | Remove-Item -Force

    # 2. Clear Laravel compiled views, config, route, event and app caches
    if (Test-Path $php) {
        & $php artisan optimize:clear | Out-Null
    }

    # 3. Remove transient PHPUnit & testing artifacts
    $phpunitCache = Join-Path $root '.phpunit.result.cache'
    if (Test-Path $phpunitCache) { Remove-Item $phpunitCache -Force }

    $testingDir = Join-Path $root 'storage\framework\testing'
    if (Test-Path $testingDir) {
        Get-ChildItem -Path $testingDir -Force -ErrorAction SilentlyContinue |
            Where-Object { $_.Name -ne '.gitignore' } |
            Remove-Item -Recurse -Force -ErrorAction SilentlyContinue
    }

    if ($Deep) {
        Write-Host "Running deep cleanup (npm prune + git gc)..." -ForegroundColor Yellow
        & npm prune | Out-Null
        & git gc --prune=now | Out-Null
    }

    $afterStorage = Get-DirSizeMB (Join-Path $root 'storage')
    $saved = [math]::Round(($beforeStorage - $afterStorage), 2)
    Write-Host "After cleanup:  storage = $afterStorage MB (saved $saved MB)" -ForegroundColor Green
} finally {
    Pop-Location
}
