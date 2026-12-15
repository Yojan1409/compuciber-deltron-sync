<?php
/** Disponibilidad conservadora, sin escribir en productos ni consultar al proveedor. */
if (!defined('ABSPATH')) { exit; }

/** Solo vínculos activos verificados. No interviene en productos propios o borradores. */
function ccds_availability_issue($product) {
    if (!is_object($product) || !method_exists($product, 'get_meta')
        || !$product->is_type('simple') || $product->get_status() !== 'publish'
        || $product->get_meta('_ccds_source', true) !== 'deltron') { return ''; }
    $id = (int)$product->get_id();
    $sku = $product->get_meta('_ccds_deltron_sku', true);
    if (!$id || !is_string($sku) || $sku === '') { return ''; }
    static $cache = array();
    $key = $id . ':' . $sku;
    if (array_key_exists($key, $cache)) { return $cache[$key]; }
    if (ccds_inspect_product_identity($id, $sku) !== 'matched') { return $cache[$key] = ''; }
    $catalog = ccds_catalog_active_run();
    if (!$catalog || is_wp_error(ccds_catalog_commercial_snapshot_guard((int)($catalog['id'] ?? 0)))) { return $cache[$key] = 'catalog_unavailable'; }
    global $wpdb;
    $table = ccds_catalog_items_table();
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT deltron_sku,wc_product_id FROM {$table} WHERE run_id=%d AND BINARY deltron_sku=%s LIMIT 1",
        (int)$catalog['id'], $sku
    ), ARRAY_A);
    if ($wpdb->last_error !== '') { return $cache[$key] = 'catalog_unavailable'; }
    if (!$row || (int)$row['wc_product_id'] !== $id || $row['deltron_sku'] !== $sku) { return $cache[$key] = 'catalog_missing'; }
    $daily = ccds_start_day_get_ready_item($sku);
    if (is_wp_error($daily)) { return $cache[$key] = 'commercial_unavailable'; }
    return $cache[$key] = '';
}

function ccds_availability_purchasable($purchasable, $product) {
    if (!$purchasable || get_option('ccds_availability_policy','retain') !== 'block') { return $purchasable; }
    return ccds_availability_issue($product) === '';
}
add_filter('woocommerce_is_purchasable','ccds_availability_purchasable', 20, 2);

/** También revisar carritos existentes antes de finalizar una compra. */
function ccds_availability_cart_check() {
    if (get_option('ccds_availability_policy','retain') !== 'block' || !function_exists('WC') || !WC()->cart) { return; }
    foreach (WC()->cart->get_cart() as $line) {
        if (ccds_availability_issue($line['data'] ?? null) !== '') {
            $message = 'Un producto Deltron de tu carrito requiere confirmar disponibilidad. Retíralo o consulta con la tienda antes de continuar.';
            if (!wc_has_notice($message, 'error')) { wc_add_notice($message, 'error'); }
            return;
        }
    }
}
add_action('woocommerce_check_cart_items','ccds_availability_cart_check');

/** Aviso referencial, sin mostrar detalles técnicos de la API al comprador. */
function ccds_availability_product_notice() {
    global $product;
    if (!is_object($product) || !method_exists($product, 'get_meta') || $product->get_meta('_ccds_source', true) !== 'deltron'
        || ccds_inspect_product_identity($product->get_id(), (string)$product->get_meta('_ccds_deltron_sku', true)) !== 'matched') { return; }
    $issue = ccds_availability_issue($product);
    if ($issue !== '') {
        $text = get_option('ccds_availability_policy','retain') === 'block'
            ? 'Disponibilidad pendiente de confirmación. La compra está temporalmente deshabilitada.'
            : 'Datos del proveedor pendientes de actualización. Confirma precio y disponibilidad con la tienda.';
    } else {
        $text = 'Stock referencial del proveedor. La disponibilidad final se confirma al realizar el pedido.';
    }
    echo '<p class="ccds-stock-reference">' . esc_html($text) . '</p>';
}
add_action('woocommerce_single_product_summary','ccds_availability_product_notice', 25);
