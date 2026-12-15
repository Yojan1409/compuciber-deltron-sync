<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Diagnosticar la identidad de un producto.
 *
 * Solo lectura: nunca modifica productos.
 */
function ccds_inspect_product_identity($product_id, $deltron_sku) {

    if (
        !function_exists('wc_get_product') ||
        !function_exists('wc_get_product_id_by_sku')
    ) {
        return 'woocommerce_unavailable';
    }

    $product_id = absint($product_id);

    if (
        $product_id === 0 ||
        !is_string($deltron_sku) ||
        $deltron_sku === ''
    ) {
        return 'invalid_input';
    }

    $product = wc_get_product($product_id);

    if (!$product) {
        return 'product_not_found';
    }

    // Proteger productos de otros proveedores.
    $source = $product->get_meta('_ccds_source', true);

    if ($source !== 'deltron') {
        return 'protected_product';
    }

    // Consultar el SKU original de Deltron.
    $saved_sku = $product->get_meta(
        '_ccds_deltron_sku',
        true
    );

    if (!is_string($saved_sku) || $saved_sku === '') {
        return 'missing_deltron_sku';
    }

    // Detectar cambios de identificador.
    if (!hash_equals($saved_sku, $deltron_sku)) {
        return 'sku_mismatch';
    }

    // Buscar otras vinculaciones con el mismo SKU Deltron.
    $linked_ids = ccds_find_deltron_linked_product_ids(
        $deltron_sku
    );

    // Dos o mas productos vinculados son un conflicto.
    if (count($linked_ids) > 1) {
        return 'duplicate_deltron_link';
    }

    // El SKU aparece vinculado a otro producto.
    if (
        count($linked_ids) === 1 &&
        (int) $linked_ids[0] !== $product_id
    ) {
        return 'deltron_link_owned_elsewhere';
    }

    // No se pudo confirmar la vinculacion en el catalogo.
    if (count($linked_ids) === 0) {
        return 'deltron_link_unverified';
    }
    
    // Comprobar si el SKU global pertenece a otro producto.
    $sku_owner = wc_get_product_id_by_sku($deltron_sku);

    if (
        $sku_owner &&
        (int) $sku_owner !== $product_id
    ) {
        return 'sku_conflict';
    }

    // Verificar tambien el registro central de Deltron.
    if (
        !function_exists('ccds_link_registry_table_exists') ||
        !ccds_link_registry_table_exists()
    ) {
        return 'registry_unavailable';
    }

    global $wpdb;

    $table = ccds_link_registry_table_name();

    // Buscar coincidencias por producto o por SKU.
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT wc_product_id, deltron_sku, link_status
             FROM {$table}
             WHERE wc_product_id = %d
                OR deltron_sku = %s
             LIMIT 3",
            $product_id,
            $deltron_sku
        ),
        ARRAY_A
    );

    if ($wpdb->last_error !== '') {
        return 'registry_unavailable';
    }

    // Una vinculacion ausente no es una autorizacion.
    if (empty($rows)) {
        return 'deltron_link_unverified';
    }

    // Debe existir exactamente una relacion coherente.
    if (
        count($rows) !== 1 ||
        (int) $rows[0]['wc_product_id'] !== $product_id ||
        $rows[0]['deltron_sku'] !== $deltron_sku
    ) {
        return 'registry_conflict';
    }

    // Solo las vinculaciones activas seran aceptadas.
    if ($rows[0]['link_status'] !== 'active') {
        return 'registry_pending';
    }

    return 'matched';
}

/**
 * Mantener compatibilidad con la funcion
 * de comprobacion utilizada anteriormente.
 */
function ccds_product_matches_deltron($product_id, $deltron_sku) {

    return ccds_inspect_product_identity(
        $product_id,
        $deltron_sku
    ) === 'matched';
}