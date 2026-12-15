<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Limites de referencia observados
 * en el portal API de Deltron.
 *
 * No registra consumos reales.
 */
function ccds_quota_reference_rules() {

    return array(

        'catalog' => array(
            'label' => 'Catalogo completo',
            'limits' => array(
                'day' => 8,
                'four_hours' => 4
            )
        ),

        'start_day' => array(
            'label' => 'Inicio de dia (precio y stock)',
            'limits' => array(
                'day' => 3
            )
        ),

        'catalog_sku' => array(
            'label' => 'Detalle por SKU',
            'limits' => array(
                'day' => 300,
                'hour' => 60
            )
        ),

        'price' => array(
            'label' => 'Precio puntual',
            'limits' => array(
                'hour' => 60
            )
        ),

        'stock' => array(
            'label' => 'Stock puntual',
            'limits' => array(
                'hour' => 120,
                'minute' => 60
            )
        ),

        'promotions' => array(
            'label' => 'Listado de promociones',
            'limits' => array(
                'hour' => 4
            )
        ),

        'promotion_detail' => array(
            'label' => 'Detalle de promocion',
            'limits' => array(
                'hour' => 30
            )
        ),

        'auth_token' => array(
            'label' => 'Generacion de token',
            'limits' => array(
                'day' => 50,
                'hour' => 10
            )
        )

    );
}

/**
 * Comprobar un consumo hipotetico.
 *
 * Esta funcion no consulta la API,
 * no guarda datos y no bloquea
 * solicitudes reales todavia.
 */
function ccds_quota_evaluate_preview(
    $api,
    $used,
    $requests
) {

    $rules = ccds_quota_effective_rules();

    if (
        !isset($rules[$api]) ||
        !is_array($used) ||
        !is_int($requests) ||
        $requests < 1 ||
        $requests > 100
    ) {
        return array(
            'valid' => false,
            'allowed' => false,
            'rows' => array()
        );
    }

    $allowed = true;
    $rows = array();

    foreach (
        $rules[$api]['limits'] as $window => $limit
    ) {

        if (
            !isset($used[$window]) ||
            !is_int($used[$window]) ||
            $used[$window] < 0 ||
            $used[$window] > 1000000
        ) {
            return array(
                'valid' => false,
                'allowed' => false,
                'rows' => array()
            );
        }

        $remaining = max(
            0,
            $limit - $used[$window]
        );

        $passes = $requests <= $remaining;

        if (!$passes) {
            $allowed = false;
        }

        $rows[] = array(
            'window' => $window,
            'limit' => $limit,
            'used' => $used[$window],
            'remaining' => $remaining,
            'passes' => $passes
        );
    }

    return array(
        'valid' => true,
        'allowed' => $allowed,
        'rows' => $rows
    );
}

/** Límites efectivos por instalación. Los valores de referencia se mantienen si no hay ajuste. */
function ccds_quota_effective_rules() {
    $rules = ccds_quota_reference_rules();
    $custom = function_exists('get_option') ? get_option('ccds_quota_limits', array()) : array();
    foreach ($rules as $endpoint => &$rule) {
        foreach ($rule['limits'] as $window => &$limit) {
            $value = $custom[$endpoint][$window] ?? null;
            if (is_scalar($value) && preg_match('/^\d{1,6}$/D', (string)$value)) { $limit = (int)$value; }
        }
        unset($limit);
    }
    unset($rule);
    return $rules;
}

function ccds_validate_quota_limits($input) {
    $previous = get_option('ccds_quota_limits', array());
    if (!is_array($input)) { return $previous; }
    $result = array();
    foreach (ccds_quota_reference_rules() as $endpoint => $rule) {
        foreach ($rule['limits'] as $window => $default) {
            $value = $input[$endpoint][$window] ?? null;
            if (!is_scalar($value) || !preg_match('/^\d{1,6}$/D', (string)$value)) {
                add_settings_error('ccds_quota_limits','invalid_limit','Cuota no válida. Se conservan los límites anteriores.','error');
                return $previous;
            }
            $result[$endpoint][$window] = (int)$value;
        }
    }
    return $result;
}
