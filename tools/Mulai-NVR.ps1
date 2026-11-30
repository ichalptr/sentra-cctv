$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$localPhp = 'C:/laragon/bin/php/php-8.3.26-Win32-vs16-x64/php.exe'
$phpCommand = Get-Command php -ErrorAction SilentlyContinue
if ($phpCommand) { $runtime = $phpCommand.Source }
elseif (Test-Path -LiteralPath $localPhp) { $runtime = $localPhp }
else { throw 'PHP tidak ditemukan. Jalankan dari Terminal Laragon dengan PHP 8.3 atau lebih baru.' }
Push-Location -LiteralPath $projectRoot
try {
    & $runtime artisan sentra:nvr-gateway
    if ($LASTEXITCODE -ne 0) { throw 'Gateway berhenti. Periksa pesan di atas.' }
} finally { Pop-Location }
