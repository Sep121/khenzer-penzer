param([ValidateSet("inbox","worker","test")][string]$Task="inbox")
$ErrorActionPreference="Stop"
$root=Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$mamp=Split-Path $root -Parent
$php=Join-Path $mamp "bin/php/php8.5.12/php.exe"
$ini=Join-Path $mamp "conf/php8.5.12/php.ini"
& $php -c $ini (Join-Path $PSScriptRoot "$Task.php")
exit $LASTEXITCODE
