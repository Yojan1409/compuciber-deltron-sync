<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Permitir buscar productos por su SKU de Deltron.
 *
 * Se utiliza la consulta de productos de WooCommerce.
 * No se modifican productos ni metadatos.
 */
add_filter(
    'woocommerce_product_data_store_cpt_get_products_query',
    'ccds_filter_deltron_link_query',
    10,
    2
);

function ccds_filter_deltron_link_query($query, $query_vars) {

    if (
        !isset($query_vars['ccds_link_sku']) ||
        !is_string($query_vars['ccds_link_sku']) ||
        $query_vars['ccds_link_sku'] === ''
    ) {
        return $query;
    }

    $sku = $query_vars['ccds_link_sku'];

    if (
        !isset($query['meta_query']) ||
        !is_array($query['meta_query'])
    ) {
        $query['meta_query'] = array();
    }

    // Buscar exclusivamente vinculaciones de Deltron.
    $query['meta_query'][] = array(
        'key'     => '_ccds_source',
        'value'   => 'deltron',
        'compare' => '='
    );

    $query['meta_query'][] = array(
        'key'     => '_ccds_deltron_sku',
        'value'   => $sku,
        'compare' => '='
    );

    return $query;
}

/**
 * Encontrar productos vinculados a un SKU Deltron.
 *
 * Se consultan como maximo tres coincidencias.
 * Dos coincidencias ya son suficientes para
 * identificar una vinculacion duplicada.
 */
function ccds_find_deltron_linked_product_ids($sku) {

    if (
        !function_exists('wc_get_products') ||
        !is_string($sku) ||
        trim($sku) === ''
    ) {
        return array();
    }

    $ids = wc_get_products(array(
        'ccds_link_sku' => $sku,
        'limit'         => 3,
        'return'        => 'ids',
        'status'        => array(
            'publish',
            'private',
            'draft',
            'pending',
            'future',
            'trash',
            'inherit'
        )
    ));

    if (!is_array($ids)) {
        return array();
    }

    return array_values(
        array_unique(
            array_map('absint', $ids)
        )
    );
}

/**
 * Describir las vinculaciones encontradas
 * para un SKU de Deltron.
 *
 * Solo lectura.
 *
 * La consulta actual devuelve hasta tres IDs.
 * No modifica ni autoriza vinculaciones.
 */
function ccds_describe_deltron_sku_links($sku) {

    if (!function_exists('wc_get_products')) {
        return 'No se puede auditar: WooCommerce no esta disponible.';
    }

    if (!is_string($sku) || trim($sku) === '') {
        return 'No se puede auditar un SKU vacio.';
    }

    $ids = ccds_find_deltron_linked_product_ids($sku);

    $count = count($ids);

    if ($count === 0) {
        return 'Vinculaciones encontradas: 0. No se encontraron productos asociados en la consulta actual. Esto no autoriza una vinculacion automatica.';
    }

    if ($count === 1) {
        return 'Vinculaciones encontradas: 1. Producto WooCommerce ID '
            . absint($ids[0])
            . '. Resultado informativo; no se ha modificado nada.';
    }

    if ($count === 2) {
        return 'Conflicto: se encontraron dos productos vinculados al mismo SKU Deltron. Requiere revision.';
    }

    return 'Conflicto: se encontraron al menos tres productos vinculados al mismo SKU Deltron. Requiere revision.';
}