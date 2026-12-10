# .\serve.ps1 — run the dev server regardless of how PHP is (or isn't) configured.
#
# Usage:
#     .\serve.ps1                     # http://127.0.0.1:8000
#     .\serve.ps1 --port=8080          # any artisan serve arguments pass through
#
# Auto-adapts this session to the project's PHP (agent/env.ps1) first, so it
# works even in a terminal opened before PHP was on PATH.

$ErrorActionPreference = 'Stop'

. "$PSScriptRoot\agent\env.ps1"
$php = Use-Php

Write-Host "PHP : $php" -ForegroundColor Cyan
Write-Host "App : $((Get-Content "$PSScriptRoot\.env" -ErrorAction SilentlyContinue | Where-Object { $_ -like 'APP_URL=*' }) -replace 'APP_URL=', '')" -ForegroundColor DarkGray
Write-Host "URL : http://127.0.0.1:8000  (Ctrl+C to stop)" -ForegroundColor Green

Set-Location $PSScriptRoot
& $php artisan serve @args
