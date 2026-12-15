<?php
if (PHP_SAPI !== 'cli') { exit; }
/**
 * Pruebas locales de /api/inicio-dia.
 * No requiere WordPress, API ni base de datos.
 */

define('ABSPATH', dirname(__DIR__) . '/');

class WP_Error {
    private $code;
    private $message;

    public function __construct($code, $message) {
        $this->code = $code;
        $this->message = $message;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_message() {
        return $this->message;
    }
}

function is_wp_error($value) {
    return $value instanceof WP_Error;
}

require_once dirname(__DIR__)
    . '/includes/api/catalog-client.php';

function ccds_test_assert($condition, $label) {
    if (!$condition) {
        fwrite(STDERR, "ERROR: $label\n");
        exit(1);
    }

    echo "OK: $label\n";
}

$sample = array(
    'status' => 'ok',
    'result' => array(
        'fecha' => '2026-11-30',
        'items' => array(
            array(
                'sku' => 'CCDS-TEST-001',
                'name' => 'Producto de prueba',
                'price' => 100.50,
                'price_promo' => null,
                'stock' => array(
                    'almacenes' => array()
                )
            )
        )
    )
);

// Respuesta correcta.
$result = ccds_start_day_validate_payload($sample);

ccds_test_assert(
    !is_wp_error($result)
    && $result['count'] === 1,
    'Acepta estructura valida'
);

// Respuesta no exitosa.
$invalid = $sample;
$invalid['status'] = 'error';

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Rechaza respuesta no exitosa'
);

// SKU repetido.
$invalid = $sample;
$invalid['result']['items'][] =
    $invalid['result']['items'][0];

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Rechaza SKU duplicado'
);

// Precio negativo.
$invalid = $sample;
$invalid['result']['items'][0]['price'] = -10;

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Rechaza precio negativo'
);

// Promocion invalida.
$invalid = $sample;
$invalid['result']['items'][0]['price_promo']
    = 'precio-desconocido';

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Rechaza promocion invalida'
);

// Estructura incorrecta de almacenes.
$invalid = $sample;
$invalid['result']['items'][0]['stock'] =
    array('almacenes' => 'dato-invalido');

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Rechaza inventario mal formado'
);

// Precio nulo en modo comercial.
$invalid = $sample;
$invalid['result']['items'][0]['price'] = null;

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid)
    ),
    'Modo comercial rechaza precio nulo'
);

// Precio nulo en modo de diagnostico.
$result = ccds_start_day_validate_payload(
    $invalid,
    true
);

ccds_test_assert(
    !is_wp_error($result)
    && $result['warning_count'] === 1
    && $result['diagnostic_only'] === true
    && $result['items'][0]['price'] === null,
    'Diagnostico conserva precio nulo sin convertirlo en cero'
);

// Precio negativo en modo de diagnostico.
$invalid = $sample;
$invalid['result']['items'][0]['price'] = -10;

$result = ccds_start_day_validate_payload(
    $invalid,
    true
);

ccds_test_assert(
    !is_wp_error($result)
    && $result['warning_count'] === 1,
    'Diagnostico detecta precio negativo'
);

// SKU duplicado incluso en modo de diagnostico.
$invalid = $sample;
$invalid['result']['items'][] =
    $invalid['result']['items'][0];

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid, true)
    ),
    'Diagnostico mantiene bloqueo de SKU duplicados'
);

// SKU duplicado con diferencias de mayusculas.
$invalid['result']['items'][1]['sku'] =
    strtolower($invalid['result']['items'][0]['sku']);

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid, true)
    ),
    'Detecta duplicados sin distinguir mayusculas'
);

// Respuesta fallida en modo de diagnostico.
$invalid = $sample;
$invalid['status'] = 'error';

ccds_test_assert(
    is_wp_error(
        ccds_start_day_validate_payload($invalid, true)
    ),
    'Diagnostico rechaza respuestas fallidas'
);

$commercial = $sample;

$commercial['result']['items'][] = array_merge(
    $sample['result']['items'][0],
    array(
        'sku' => 'CCDS-TEST-002',
        'price' => null
    )
);

$commercial['result']['items'][] = array_merge(
    $sample['result']['items'][0],
    array(
        'sku' => 'CCDS-TEST-003',
        'price' => 0
    )
);

$result = ccds_start_day_prepare_commercial_payload(
    $commercial
);

ccds_test_assert(
    !is_wp_error($result)
    && $result['received_count'] === 3
    && $result['count'] === 1
    && $result['excluded_count'] === 2,
    'Excluye registros comerciales con precios nulos o cero'
);

$commercial['result']['items'][0]['price'] = null;

ccds_test_assert(
    is_wp_error(
        ccds_start_day_prepare_commercial_payload($commercial)
    ),
    'Rechaza captura sin registros comerciales elegibles'
);

echo "\nPRUEBAS LOCALES CORRECTAS\n";

