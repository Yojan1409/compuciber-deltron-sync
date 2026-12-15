<?php
/** Aprobación explícita de un precio regular retenido; no altera inventario. */
if (!defined('ABSPATH')) { exit; }

function ccds_price_approval_candidate($product_id, $sku) {
    if (!current_user_can('manage_options') || (int)get_option('ccds_sync_paused',1) !== 0 || get_option('ccds_live_price_updates') !== 'yes') {
        return new WP_Error('price_permission','Habilita los precios y desactiva la pausa antes de aprobar.');
    }
    $catalog = ccds_catalog_active_run();
    $guard = ccds_catalog_commercial_snapshot_guard((int)($catalog['id'] ?? 0));
    if (is_wp_error($guard)) { return $guard; }
    global $wpdb;
    $table = ccds_catalog_items_table();
    $row = $wpdb->get_row($wpdb->prepare("SELECT id,deltron_sku,wc_product_id,import_status FROM {$table} WHERE run_id=%d AND BINARY deltron_sku=%s AND wc_product_id=%d LIMIT 1", (int)$catalog['id'], $sku, $product_id), ARRAY_A);
    if (!$row || $wpdb->last_error !== '' || $row['deltron_sku'] !== $sku) { return new WP_Error('price_catalog','Producto ausente del catálogo activo.'); }
    $result = ccds_catalog_preview_daily_for_product($product_id,$sku,false);
    if (is_wp_error($result)) { return $result; }
    $product = wc_get_product($product_id);
    if (!$product || empty($result['approved']) || empty($result['tax_compatible']) || $product->get_meta('_ccds_keep_manual_price',true) === 'yes' || $product->get_sale_price('edit') !== '') {
        return new WP_Error('price_protected','Requiere vínculo activo, fiscalidad compatible y ausencia de precio protegido u oferta existente.');
    }
    $old = (string)$product->get_regular_price('edit');
    $new = number_format((float)$result['price_calculation']['net'],2,'.','');
    $review = ccds_review_price_change($old,$new,max(1,min(100,(float)get_option('ccds_live_price_threshold',20))));
    if (($review['status'] ?? '') !== 'review') { return new WP_Error('price_not_review','No hay un cambio inusual pendiente de aprobación.'); }
    return array('product'=>$product,'old'=>$old,'new'=>$new,'change'=>$review['change_percent'],'daily_run_id'=>(int)$result['run_id'],'catalog_run_id'=>(int)$catalog['id'],'row'=>$row);
}

add_action('admin_post_ccds_approve_price', function () {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Acceso denegado.'); }
    check_admin_referer('ccds_approve_price','ccds_approve_price_nonce');
    $id = absint($_POST['product_id'] ?? 0);
    $sku = is_string($_POST['sku'] ?? null) ? wp_unslash($_POST['sku']) : '';
    $result = new WP_Error('confirm','Confirma expresamente el precio revisado.');
    if ($id && preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku) && !empty($_POST['confirm_price'])) {
        $lock = ccds_catalog_acquire_sync_lock();
        if (is_wp_error($lock)) { $result = $lock; }
        else {
            try {
                $candidate = ccds_price_approval_candidate($id,$sku);
                if (is_wp_error($candidate)) { $result = $candidate; }
                elseif ((string)$candidate['daily_run_id'] !== ($_POST['daily_run_id'] ?? null)
                    || (string)$candidate['catalog_run_id'] !== ($_POST['catalog_run_id'] ?? null)
                    || $candidate['old'] !== ($_POST['old_price'] ?? null)
                    || $candidate['new'] !== ($_POST['new_price'] ?? null)) {
                    $result = new WP_Error('price_changed','La captura, configuración o precio cambió. Calcula una nueva vista previa.');
                } else {
                    $saved = ccds_capture_price_snapshot($id,'before_sync',$sku);
                    if (is_wp_error($saved)) { $result = $saved; }
                    else {
                        $candidate['product']->set_regular_price($candidate['new']);
                        $candidate['product']->save();
                        // Conserva el checkpoint comercial; vuelve a habilitar la fila para el siguiente corte.
                        $result = true;
                        if ($candidate['row']['import_status'] === 'review' && ccds_catalog_mark_row((int)$candidate['row']['id'],'linked',$id,'Precio regular aprobado manualmente; checkpoint conservado') !== 1) {
                            $result = new WP_Error('price_review_checkpoint','El precio se guardó y tiene copia previa, pero no se pudo actualizar la fila de revisión.');
                        }
                    }
                }
            } catch (Throwable $e) { $result = new WP_Error('price_save','No se pudo guardar el precio aprobado. Revisa el historial.'); }
            finally { ccds_catalog_release_sync_lock($lock); }
        }
    }
    set_transient('ccds_price_approval_feedback_'.get_current_user_id(),is_wp_error($result) ? array('ok'=>false,'text'=>$result->get_error_message()) : array('ok'=>true,'text'=>'Precio regular aprobado y guardado con copia previa. No se modificó inventario.'),300);
    wp_safe_redirect(add_query_arg(array('page'=>'ccds-api-connection','ccds_daily_preview'=>'1','ccds_daily_product_id'=>$id,'ccds_daily_sku'=>$sku),admin_url('admin.php')).'#ccds-daily-preview');
    exit;
});

function ccds_render_price_approval($id,$sku,$preview) {
    if (!empty($preview['test_only'])) { return; }
    $key = 'ccds_price_approval_feedback_'.get_current_user_id();
    $notice = get_transient($key);
    if (is_array($notice)) {
        delete_transient($key);
        echo '<div class="notice notice-'.(!empty($notice['ok']) ? 'success' : 'warning').' inline"><p>'.esc_html($notice['text']).'</p></div>';
    }
    $candidate = ccds_price_approval_candidate($id,$sku);
    if (is_wp_error($candidate)) { return; }
    ?>
    <section class="ccds-commercial-comparison">
      <h3>Revisión de precio inusual</h3>
      <p>Precio regular sin IGV: S/ <?php echo esc_html($candidate['old']); ?> → <strong>S/ <?php echo esc_html($candidate['new']); ?></strong> (<?php echo esc_html((string)$candidate['change']); ?> %). Se conserva una copia previa.</p>
      <form id="ccds-price-approval-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="ccds_approve_price">
        <?php wp_nonce_field('ccds_approve_price','ccds_approve_price_nonce'); ?>
        <?php foreach (array('product_id'=>$id,'sku'=>$sku,'daily_run_id'=>$candidate['daily_run_id'],'catalog_run_id'=>$candidate['catalog_run_id'],'old_price'=>$candidate['old'],'new_price'=>$candidate['new']) as $name=>$value): ?>
        <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string)$value); ?>">
        <?php endforeach; ?>
        <label><input type="checkbox" name="confirm_price" value="1" required> Autorizo exclusivamente este precio regular, sin cambiar stock ni ofertas.</label>
        <?php submit_button('Aprobar precio revisado','secondary','submit',false); ?>
      </form>
    </section>
    <?php
}
