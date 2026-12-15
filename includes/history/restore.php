<?php
/** Restauracion manual y auditable, solo de snapshots before_sync Deltron. */
if (!defined('ABSPATH')) { exit; }

function ccds_restore_price_snapshot($snapshot_id, $product_id) {
    if (!current_user_can('manage_options') || !ccds_price_history_ready()) {
        return new WP_Error('forbidden', 'Permiso o historial no disponible.');
    }
    $product = wc_get_product(absint($product_id));
    if (!$product || !$product->is_type('simple')) { return new WP_Error('product', 'Producto no valido.'); }
    if ($product->get_meta('_ccds_offer_ownership_v1',true)!=='' || get_option('ccds_promo_pilot_pending_'.absint($product_id),false)!==false) return new WP_Error('promo_owned','Retirar o revisar la oferta propia antes de restaurar una copia de precio.');
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM '.ccds_price_history_table().' WHERE id=%d AND wc_product_id=%d AND snapshot_type=%s LIMIT 1',
        absint($snapshot_id),absint($product_id),'before_sync'
    ),ARRAY_A);
    if (!$row || empty($row['deltron_sku']) || !ccds_product_matches_deltron($product_id,$row['deltron_sku'])) {
        return new WP_Error('identity', 'Copia o identidad Deltron no verificadas.');
    }
    $data = json_decode((string)$row['snapshot_json'],true);
    if (!is_array($data) || ($data['currency'] ?? '') !== get_woocommerce_currency()) {
        return new WP_Error('currency', 'La moneda ha cambiado o la copia es invalida.');
    }
    foreach (array('regular_price','sale_price','active_price') as $key) {
        if (!isset($data[$key]) || !is_string($data[$key]) ||
            ($data[$key] !== '' && (!is_numeric($data[$key]) || (float)$data[$key] < 0))) {
            return new WP_Error('amount', 'Importe no valido en copia.');
        }
    }
    if ((string)($data['tax_status'] ?? '') !== (string)$product->get_tax_status('edit') ||
        (string)($data['tax_class'] ?? '') !== (string)$product->get_tax_class('edit')) {
        return new WP_Error('tax', 'El tratamiento fiscal del producto ha cambiado; se requiere revision.');
    }
    $backup = ccds_capture_price_snapshot($product_id,'before_sync',$row['deltron_sku']);
    if (is_wp_error($backup)) { return new WP_Error('backup', 'No se pudo guardar una copia del precio actual; cancelado.'); }
    $stage = 'validar fechas';
    try {
        $dates = array();
        foreach (array('sale_from_utc', 'sale_to_utc') as $field) {
            $saved_date = (string) ($data[$field] ?? '');
            if ($saved_date === '') {
                $dates[$field] = null;
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $saved_date)) {
                throw new RuntimeException('Fecha historica no valida.');
            }
            $timestamp = strtotime($saved_date . ' UTC');
            if ($timestamp === false) {
                throw new RuntimeException('Fecha historica ilegible.');
            }
            $dates[$field] = $timestamp;
        }

        $stage = 'restaurar precio normal';
        $product->set_regular_price($data['regular_price']);
        $product->delete_meta_data('_ccds_previous_promo_v1');
        $stage = 'restaurar oferta';
        $product->set_sale_price($data['sale_price']);
        $stage = 'restaurar fechas de oferta';
        $product->set_date_on_sale_from($dates['sale_from_utc']);
        $product->set_date_on_sale_to($dates['sale_to_utc']);
        $stage = 'restaurar precio activo';
        $product->set_price($data['active_price']);
        $stage = 'guardar producto';
        $saved_id = $product->save();
        if ((int) $saved_id !== (int) $product_id) {
            throw new RuntimeException('Guardado no confirmado.');
        }

        $stage = 'verificar importes guardados';
        clean_post_cache($product_id);
        wc_delete_product_transients($product_id);
        $fields = array(
            'regular_price' => '_regular_price',
            'sale_price' => '_sale_price',
            'active_price' => '_price'
        );
        foreach ($fields as $key => $meta_key) {
            $expected = (string) $data[$key];
            $actual = (string) get_post_meta($product_id, $meta_key, true);
            $matches = $expected === '' || $actual === ''
                ? $expected === $actual
                : is_numeric($actual) && wc_format_decimal($expected) === wc_format_decimal($actual);
            if (!$matches) {
                return new WP_Error(
                    'restore_not_confirmed',
                    'Restauracion no confirmada. Campo: ' . $key
                    . '. Esperado: ' . ($expected === '' ? '(vacio)' : $expected)
                    . '. Guardado: ' . ($actual === '' ? '(vacio)' : $actual)
                    . '. La copia de seguridad se conserva.'
                );
            }
        }
    } catch (Throwable $error) {
        return new WP_Error(
            'restore_failed',
            'Error durante la restauracion. Etapa: ' . $stage
            . '. Detalle: ' . sanitize_text_field($error->getMessage())
        );
    }
    return true;
}

add_action('admin_post_ccds_restore_price', function () {
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.',403); }
    $snapshot_id = absint($_POST['ccds_snapshot_id'] ?? 0);
    $product_id = absint($_POST['ccds_product_id'] ?? 0);
    check_admin_referer('ccds_restore_price_'.$snapshot_id,'ccds_restore_nonce');
    $result = empty($_POST['ccds_confirm_restore']) ? new WP_Error('confirm','Confirmacion requerida.')
        : ccds_restore_price_snapshot($snapshot_id,$product_id);
    set_transient('ccds_restore_feedback_'.get_current_user_id(),
        is_wp_error($result) ? array('ok'=>false,'message'=>$result->get_error_message())
            : array('ok'=>true,'message'=>'Precio restaurado desde copia validada. Se guardo una nueva copia del precio anterior.'),
        4*MINUTE_IN_SECONDS);
    wp_safe_redirect(add_query_arg(array('page'=>'ccds-price-history','product_id'=>$product_id,'ccds_restore_done'=>'1'),admin_url('admin.php')));
    exit;
});
