<?php
if (PHP_SAPI !== 'cli') { exit; }
/**
 * Prueba offline: el estado externo es informativo, no un filtro de importación.
 * Ejecutar: php tests/status-field-smoke.php
 */

define('ABSPATH', __DIR__ . '/');

function add_action($hook, $callback, $priority = 10, $arguments = 1) {
    // El hook de publicación manual no se ejecuta en esta prueba aislada.
}

require_once dirname(__DIR__) . '/includes/catalog/import-engine.php';

$cases = array(
    'Valor F' => array(array('sku' => 'PREPL15150-N', 'name' => 'Impresora', 'status' => 'F'), true),
    'Valor ACTIVO' => array(array('sku' => 'TEST-1', 'name' => 'Ejemplo', 'status' => 'ACTIVO'), true),
    'Sin estado' => array(array('sku' => 'TEST-2', 'name' => 'Ejemplo'), true),
    'Sin SKU' => array(array('sku' => '', 'name' => 'Ejemplo', 'status' => 'F'), false),
    'Sin nombre' => array(array('sku' => 'TEST-3', 'name' => '', 'status' => 'F'), false),
);

foreach ($cases as $name => $case) {
    $actual = ccds_catalog_item_has_core_fields($case[0]);
    if ($actual !== $case[1]) {
        fwrite(STDERR, "ERROR: {$name}\n");
        exit(1);
    }
    echo "OK: {$name}\n";
}

// La extracción conserva el JSON original, incluido status.
$item = array('sku' => 'TEST-4', 'name' => 'Ejemplo', 'status' => 'F');
$decoded = ccds_catalog_item_from_row(array('record_json' => json_encode($item)));
if ($decoded !== $item) {
    fwrite(STDERR, "ERROR: conservación del campo original\n");
    exit(1);
}

echo "OK: JSON sin reinterpretar\n";
foreach (array(
    array(5, false, 5),
    array(25, false, 25),
    array(50, false, 50),
    array(100, false, 50),
    array(50, true, 10),
    array(0, false, 1)
) as $case) {

    if (
        ccds_catalog_draft_batch_limit(
            $case[0],
            $case[1]
        ) !== $case[2]
    ) {

        fwrite(STDERR, "ERROR: limite de lote\n");

        exit(1);
    }
}

echo "OK: limites de lotes manuales y automaticos\n";