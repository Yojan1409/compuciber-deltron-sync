<?php
/**
 * CompuCiber Deltron Sync
 * Reglas comerciales por categoria y producto.
 *
 * No modifica precios ni productos.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Obtener las reglas comerciales guardadas.
 */
function ccds_get_margin_rules() {

    $stored = get_option(
        'ccds_margin_rules_v1',
        array()
    );

    if (!is_array($stored)) {
        $stored = array();
    }

    return array(
        'categories' => isset($stored['categories'])
            && is_array($stored['categories'])
            ? $stored['categories']
            : array(),

        'brands' => is_array($stored['brands'] ?? null) ? $stored['brands'] : array(),

        'products' => isset($stored['products'])
            && is_array($stored['products'])
            ? $stored['products']
            : array()
    );
}

/**
 * Obtener la regla de una categoria o producto.
 */
function ccds_get_specific_margin_rule($scope, $object_id) {

    $key = $scope === 'category'
        ? 'categories'
        : ($scope === 'product' ? 'products' : ($scope === 'brand' ? 'brands' : ''));

    if ($key === '' || absint($object_id) < 1) {
        return null;
    }

    $rules = ccds_get_margin_rules();

    $rule = $rules[$key][absint($object_id)] ?? null;

    return is_array($rule) ? $rule : null;
}

/**
 * Validar tipo y valor del margen.
 */
function ccds_validate_specific_margin($type, $value) {

    if (
        !is_string($type) ||
        !in_array(
            $type,
            array('percentage', 'fixed'),
            true
        )
    ) {
        return new WP_Error(
            'invalid_type',
            'Selecciona porcentaje o monto fijo.'
        );
    }

    if (!is_scalar($value)) {
        return new WP_Error(
            'invalid_value',
            'El margen debe ser numerico.'
        );
    }

    $value = trim(
        str_replace(',', '.', (string) $value)
    );

    if (
        !preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) ||
        !is_finite((float) $value)
    ) {
        return new WP_Error(
            'invalid_value',
            'Introduce un numero positivo con hasta dos decimales.'
        );
    }

    $number = (float) $value;

    // Limites provisionales de seguridad.
    $max = $type === 'percentage' ? 1000 : 1000000;

    if ($number > $max) {
        return new WP_Error(
            'too_large',
            'El margen supera el limite provisional.'
        );
    }

    return array(
        'type' => $type,
        'value' => number_format(
            $number,
            2,
            '.',
            ''
        )
    );
}

/**
 * Comprobar si existe la categoria o producto.
 */
function ccds_margin_target_exists($scope, $object_id) {

    $object_id = absint($object_id);

    if ($object_id < 1) {
        return false;
    }

    if ($scope === 'brand') {
        if (!taxonomy_exists('product_brand')) { return false; }
        $term = get_term($object_id, 'product_brand');
        return $term && !is_wp_error($term) && $term->taxonomy === 'product_brand';
    }

    if ($scope === 'category') {

        $term = get_term(
            $object_id,
            'product_cat'
        );

        return $term &&
            !is_wp_error($term) &&
            $term->taxonomy === 'product_cat';
    }

    if (
        $scope === 'product' &&
        function_exists('wc_get_product')
    ) {
        return (bool) wc_get_product($object_id);
    }

    return false;
}

/**
 * Guardar o eliminar una regla comercial.
 *
 * Solo modifica las opciones del plugin.
 */
function ccds_change_specific_margin_rule(
    $scope,
    $object_id,
    $operation,
    $type = '',
    $value = ''
) {

    if (
        !in_array(
            $scope,
            array('category', 'product', 'brand'),
            true
        ) ||
        !ccds_margin_target_exists(
            $scope,
            $object_id
        )
    ) {
        return new WP_Error(
            'invalid_target',
            'No existe la categoría, marca o producto.'
        );
    }

    $key = $scope === 'category'
        ? 'categories'
        : ($scope === 'brand' ? 'brands' : 'products');

    $id = absint($object_id);

    $rules = ccds_get_margin_rules();

    if ($operation === 'delete') {

        if (!isset($rules[$key][$id])) {
            return 'unchanged';
        }

        unset($rules[$key][$id]);

    } elseif ($operation === 'save') {

        $rule = ccds_validate_specific_margin(
            $type,
            $value
        );

        if (is_wp_error($rule)) {
            return $rule;
        }

        if (($rules[$key][$id] ?? null) === $rule) {
            return 'unchanged';
        }

        $rules[$key][$id] = $rule;

    } else {

        return new WP_Error(
            'invalid_operation',
            'Operacion no valida.'
        );
    }

    if (
        !update_option(
            'ccds_margin_rules_v1',
            $rules,
            false
        )
    ) {
        return new WP_Error(
            'save_failed',
            'No se pudieron guardar los cambios.'
        );
    }

    return $operation === 'delete'
        ? 'deleted'
        : 'saved';
}