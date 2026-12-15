# Ejecutar desde cualquier directorio con PHP CLI configurado (NO usar php -n).
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$php = (Get-Command php -ErrorAction Stop).Source
& $php -r "exit(extension_loaded('openssl') ? 0 : 1);"
if ($LASTEXITCODE -ne 0) {
    & $php --ini
    throw 'OpenSSL no disponible en PHP CLI. Habilita extension=openssl en el php.ini cargado y repite. No se omite la prueba de seguridad.'
}
foreach ($file in Get-ChildItem $root -Recurse -Filter '*.php' -File) {
    & $php -l $file.FullName
    if ($LASTEXITCODE -ne 0) { throw "Error de sintaxis: $($file.Name)" }
}
foreach ($test in Get-ChildItem $PSScriptRoot -Filter '*-smoke.php' -File) {
    & $php $test.FullName
    if ($LASTEXITCODE -ne 0) { throw "Prueba fallida: $($test.Name)" }
}
& $php (Join-Path $PSScriptRoot 'smoke.php')
if ($LASTEXITCODE -ne 0) { throw 'Prueba smoke.php fallida' }
Write-Host 'TODAS LAS PRUEBAS LOCALES CORRECTAS' -ForegroundColor Green
