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
$node = Get-Command node -ErrorAction SilentlyContinue
if ($node) {
    foreach ($js in Get-ChildItem (Join-Path $root 'assets/js') -Filter '*.js' -File) {
        & $node.Source --check $js.FullName
        if ($LASTEXITCODE -ne 0) { throw "Error de sintaxis JS: $($js.Name)" }
    }
    & $node.Source (Join-Path $PSScriptRoot 'help-search.test.js')
    if ($LASTEXITCODE -ne 0) { throw 'Prueba de búsqueda de ayuda fallida.' }
    & $node.Source (Join-Path $PSScriptRoot 'help-interaction.test.js')
    if ($LASTEXITCODE -ne 0) { throw 'Prueba de navegación de ayuda fallida.' }
    & $node.Source (Join-Path $PSScriptRoot 'full-live-monitor.test.js')
    if ($LASTEXITCODE -ne 0) { throw 'Prueba del monitor visual fallida.' }
} else { Write-Warning 'Node.js no disponible; pruebas JS omitidas.' }
Write-Host 'TODAS LAS PRUEBAS LOCALES CORRECTAS' -ForegroundColor Green
