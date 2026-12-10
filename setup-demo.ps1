# Try the BOCA SMS module on your own computer (Windows PowerShell).
# Needs PHP 8.3+ and Composer. The easiest way to get both is Laravel Herd: https://herd.laravel.com
#
# Run from this folder:   powershell -ExecutionPolicy Bypass -File .\setup-demo.ps1
# It creates a "demo" Laravel app next to this script, installs the module, loads sample data and starts the server.

$ErrorActionPreference = "Stop"
$here = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $here

function Need($cmd) {
    if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) {
        Write-Host "$cmd was not found. Install Laravel Herd (https://herd.laravel.com), reopen PowerShell, and run this again." -ForegroundColor Red
        exit 1
    }
}
Need php
Need composer

if (-not (Test-Path "demo\artisan")) {
    Write-Host "Creating a fresh Laravel app in .\demo (takes a minute)..." -ForegroundColor Cyan
    composer create-project laravel/laravel demo --no-interaction
}
Set-Location demo

Write-Host "Installing the SMS module..." -ForegroundColor Cyan
composer config repositories.boca-sms path ../packages/boca/sms
composer require "boca/sms:^1.0" --no-interaction

# .env: SQLite database, demo login, test mode (nothing is sent).
$envPath = Join-Path (Get-Location) ".env"
$lines = Get-Content $envPath | Where-Object { $_ -notmatch '^(DB_CONNECTION|SMS_DEMO_LOGIN|SMS_DRIVER|SMS_MANAGERS)=' }
$lines += "DB_CONNECTION=sqlite"
$lines += "SMS_DEMO_LOGIN=true"
$lines += "SMS_DRIVER=log"
[System.IO.File]::WriteAllLines($envPath, $lines, (New-Object System.Text.UTF8Encoding($false)))
if (-not (Test-Path "database\database.sqlite")) { New-Item "database\database.sqlite" -ItemType File | Out-Null }

php artisan config:clear
php artisan migrate --force
php artisan sms:seed-demo
php artisan sms:self-test

Write-Host ""
Write-Host "Open http://127.0.0.1:8000/sms and log in as  abdul  /  ph@rmacy01" -ForegroundColor Green
Write-Host "Press Ctrl+C to stop the server." -ForegroundColor Green
php artisan serve
