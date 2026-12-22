# agent/env.ps1 — shared PHP auto-locator for this project.
#
# Dot-source it from any script in the repo:
#     . "$PSScriptRoot\env.ps1"
#     $php = Use-Php
#
# It finds the PHP binary without any machine configuration (PATH first,
# then the usual XAMPP/WAMP locations, then the registry) and — via
# Use-Php — puts its folder on THIS session's PATH so `php`, `pint` and
# friends resolve immediately, even in a terminal window that was opened
# before PATH was configured. Nothing permanent is touched: the
# adaptation lives only as long as the session.

function Get-PhpExe {
    # 1. Already on PATH — but skip the WindowsApps Store stub, which is a
    #    zero-byte alias that would pop the Store instead of running PHP.
    $onPath = Get-Command php -ErrorAction SilentlyContinue |
        Where-Object { $_.Source -and $_.Source -notlike '*WindowsApps*' -and (Test-Path $_.Source) } |
        Select-Object -First 1
    if ($onPath) { return $onPath.Source }

    # 2. Common install locations on this machine (XAMPP is the standard here).
    foreach ($candidate in @(
            'E:\xampp\php\php.exe',
            'D:\xampp\php\php.exe',
            'C:\xampp\php\php.exe',
            'C:\wamp64\bin\php\php.exe',
            'C:\laragon\bin\php\php.exe',
            "$env:ProgramFiles\PHP\php.exe"
        )) {
        if (Test-Path $candidate) { return $candidate }
    }

    # 3. Registry — XAMPP records its install root there.
    foreach ($key in @(
            'HKLM:\SOFTWARE\xampp\Xampp',
            'HKLM:\SOFTWARE\WOW6432Node\xampp\Xampp'
        )) {
        $root = (Get-ItemProperty $key -ErrorAction SilentlyContinue).Install_Folder
        if ($root -and (Test-Path "$root\php\php.exe")) { return "$root\php\php.exe" }
    }

    return $null
}

# Resolve PHP and adapt the CURRENT session's PATH to it. Returns the
# full path of php.exe; throws with an actionable message when absent.
function Use-Php {
    $php = Get-PhpExe
    if (-not $php) {
        throw 'PHP not found. Install XAMPP (php.exe under <xampp>\php) or add any PHP 8.2+ install to PATH.'
    }

    $dir = Split-Path $php -Parent
    if (($env:Path -split ';') -notcontains $dir) {
        $env:Path = "$dir;$env:Path"
    }

    return $php
}
