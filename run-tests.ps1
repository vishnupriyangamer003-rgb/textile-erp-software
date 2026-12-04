# run-tests.ps1 — single command to run the whole test suite (R2: nothing is "done" without this)
# Usage:  .\run-tests.ps1
# Requires XAMPP PHP (not on PATH on this machine).

$ErrorActionPreference = 'Stop'
$php = 'D:\xampp\php\php.exe'

if (-not (Test-Path $php)) {
    Write-Error "PHP not found at $php - update run-tests.ps1"
}

Write-Host "== Artisan (config/route sanity) ==" -ForegroundColor Cyan
& $php artisan about --only=environment | Out-Null

Write-Host "== PHPUnit test suite ==" -ForegroundColor Cyan
& $php artisan test
$testExit = $LASTEXITCODE

Write-Host "== Code style (Pint --test) ==" -ForegroundColor Cyan
& $php vendor/bin/pint --test
$pintExit = $LASTEXITCODE

if ($testExit -ne 0) { exit $testExit }
if ($pintExit -ne 0) { exit $pintExit }
Write-Host "ALL GREEN" -ForegroundColor Green
