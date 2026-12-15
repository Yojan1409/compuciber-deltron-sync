<?php
if (!defined('ABSPATH')) { exit; }
add_action('admin_post_ccds_point_probe',function () {
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Acceso denegado.'); }
    check_admin_referer('ccds_point_probe','ccds_point_nonce');
    $get = static function($name) { return is_string($_POST[$name] ?? null) ? wp_unslash($_POST[$name]) : ''; };
    $result = !empty($_POST['ccds_point_confirm']) ? ccds_point_probe($get('endpoint'),$get('sku'),$get('sku_param'),$get('extra_param'),$get('extra_value')) : new WP_Error('confirm','Confirma los parámetros documentados.');
    // Legacy form: never persist the real price response.
    if (is_array($result)) { unset($result['price_values']); }
    set_transient('ccds_point_feedback_'.get_current_user_id(),is_wp_error($result) ? array('error'=>$result->get_error_message()) : array('result'=>$result),300);
    wp_safe_redirect(add_query_arg(array('page'=>'ccds-api-connection','ccds_point_done'=>'1'),admin_url('admin.php')).'#ccds-point-probe'); exit;
});
// The price endpoint specifies private, no-store. Process this form in the same
// request, without a transient, database record, or redirect carrying the response.
add_action('admin_init',function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_GET['page'] ?? '') !== 'ccds-api-connection'
        || ($_POST['action'] ?? '') !== 'ccds_point_probe_inline') { return; }
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.'); }
    check_admin_referer('ccds_point_probe','ccds_point_nonce');
    if (!headers_sent()) { nocache_headers(); header('Cache-Control: private, no-store, max-age=0',true); }
    $get = static function($name) { return is_string($_POST[$name] ?? null) ? wp_unslash($_POST[$name]) : ''; };
    $result = !empty($_POST['ccds_point_confirm']) ? ccds_point_probe($get('endpoint'),$get('sku'),$get('sku_param'),$get('extra_param'),$get('extra_value')) : new WP_Error('confirm','Confirma los parámetros documentados.');
    $GLOBALS['ccds_point_inline_feedback'] = is_wp_error($result) ? array('error'=>$result->get_error_message()) : array('result'=>$result);
});
function ccds_point_display_amount($value) {
    return is_int($value) || is_float($value) ? number_format($value,2,'.','') : 'No informado';
}
function ccds_render_point_price_values($v) {
    echo '<h3>Valores de precio puntual (solo lectura)</h3><p>SKU verificado: <code>'.esc_html($v['sku']).'</code> | Estructura: <code>'.esc_html($v['layout']).'</code></p>';
    echo '<table class="widefat striped"><tbody>';
    foreach (array('price'=>'Precio regular','price_promo'=>'Precio promocional','currency'=>'Moneda','tax_included'=>'Incluye impuesto','has_promo'=>'Tiene promoción') as $field=>$label) {
        $value=$v[$field];
        $display = in_array($field,array('price','price_promo'),true) ? ccds_point_display_amount($value) : ($value === null ? 'No informado / no verificable' : (is_bool($value) ? ($value ? 'Sí' : 'No') : $value));
        echo '<tr><th>'.esc_html($label).'</th><td>'.esc_html($display).'</td></tr>';
    }
    echo '</tbody></table>';
    foreach ($v['warnings'] as $warning) { echo '<p>'.esc_html($warning).'</p>'; }
    if ($v['currency'] === null || $v['tax_included'] === null) { echo '<p>La documentación describe USD sin IGV; si faltan los campos, esta comparación es solo numérica y no confirma fiscalidad.</p>'; }
    if (!$v['comparable']) { return; }
    echo '<h3>Comparación con datos locales (solo lectura)</h3>';
    $ready=ccds_start_day_get_ready_item($v['sku']);
    if (is_wp_error($ready)) { echo '<p>No hay captura comercial vigente verificable para este SKU.</p>'; }
    else {
        $item=$ready['item'];
        echo '<p>Captura comercial #'.(int)$ready['run_id'].' — '.esc_html($ready['source_date']).'</p><table class="widefat striped"><thead><tr><th>Fuente</th><th>Regular</th><th>Promocional</th></tr></thead><tbody>';
        echo '<tr><td>Precio puntual</td><td>'.esc_html(ccds_point_display_amount($v['price'])).'</td><td>'.esc_html(ccds_point_display_amount($v['price_promo'])).'</td></tr>';
        echo '<tr><td>Captura guardada</td><td>'.esc_html(ccds_point_display_amount($item['price'] ?? null)).'</td><td>'.esc_html(ccds_point_display_amount($item['price_promo'] ?? null)).'</td></tr></tbody></table>';
    }
    $catalog=ccds_promo_review_catalog($v['sku']);
    if (isset($catalog['rows'])) {
        echo '<p>Promociones del catálogo #'.(int)$catalog['run_id'].' (referencia guardada; hasta 100 registros)</p><table class="widefat striped"><thead><tr><th>ID de promoción</th><th>Precio de catálogo</th><th>Coincidencia numérica con precio puntual</th></tr></thead><tbody>';
        foreach ($catalog['rows'] as $row) {
            echo '<tr><td>'.esc_html($row['id']).'</td><td>'.esc_html(ccds_point_display_amount($row['price'])).'</td><td>'.esc_html(ccds_promo_review_price_equal($row['price'],$v['price_promo']) ? 'Coincide' : 'No coincide o no verificable').'</td></tr>';
        }
        echo '</tbody></table>';
    } else { echo '<p>'.esc_html($catalog['message'] ?? 'Catálogo no verificable.').'</p>'; }
    echo '<p>Coincidir en precio no confirma la prioridad, vigencia, condiciones ni disponibilidad de una promoción.</p>';
}
function ccds_render_point_probe() {
    if (!current_user_can('manage_options')) { return; }
    $feedback = $GLOBALS['ccds_point_inline_feedback'] ?? false;
    if (!$feedback && ($_GET['ccds_point_done'] ?? '') === '1') { $key='ccds_point_feedback_'.get_current_user_id(); $feedback=get_transient($key); delete_transient($key); }
    ?>
    <section class="card ccds-api-card" id="ccds-point-probe">
      <h2>Consulta puntual de precio y stock</h2>
      <details <?php if (is_array($feedback)) { echo 'open'; } ?>><summary>Diagnóstico de respuesta API (solo lectura)</summary>
        <p>Usa el nombre exacto del parámetro SKU que indica la documentación de Deltron y, si procede, un parámetro adicional confirmado. No incluyas datos de cuenta, credenciales ni código de cliente. La consulta consume cuota y no modifica WooCommerce.</p>
        <form id="ccds-point-probe-form" method="post" action="<?php echo esc_url(add_query_arg('page','ccds-api-connection',admin_url('admin.php')).'#ccds-point-probe'); ?>">
          <input type="hidden" name="action" value="ccds_point_probe_inline">
          <?php wp_nonce_field('ccds_point_probe','ccds_point_nonce'); ?>
          <div class="ccds-config-grid ccds-probe-grid">
            <label>Operación<select name="endpoint"><option value="stock" <?php selected($feedback['result']['endpoint'] ?? 'stock','stock'); ?>>Stock puntual</option><option value="price" <?php selected($feedback['result']['endpoint'] ?? 'stock','price'); ?>>Precio puntual</option></select></label>
            <label>SKU interno Deltron<input name="sku" required maxlength="120" autocomplete="off" value="<?php echo esc_attr($feedback['result']['sku'] ?? ''); ?>"></label>
            <label>Nombre de parámetro SKU confirmado<input name="sku_param" required maxlength="40" autocomplete="off"></label>
            <label>Parámetro adicional (opcional)<input name="extra_param" maxlength="40" autocomplete="off"></label>
            <label>Valor adicional no sensible<input name="extra_value" maxlength="120" autocomplete="off"></label>
          </div>
          <label class="ccds-confirmation"><input type="checkbox" name="ccds_point_confirm" value="1" required><span>Confirmo que los parámetros corresponden a la documentación de Deltron y autorizo una consulta real.</span></label>
          <div class="ccds-form-actions"><?php submit_button('Consultar diagnóstico','secondary','submit',false); ?></div>
        </form>
        <p class="description">Para precio puntual usa solo <code>sku</code>. Los importes se muestran en esta respuesta privada y no se guardan. No recargues una respuesta POST: vuelve al panel mediante el menú para evitar repetir la consulta.</p>
        <?php if (is_array($feedback)): ?>
          <?php if (isset($feedback['error'])): ?><div class="notice notice-warning inline"><p><?php echo esc_html($feedback['error']); ?></p></div>
          <?php elseif (isset($feedback['result'])): ?><p>HTTP <?php echo (int)$feedback['result']['http']; ?> · <?php echo (int)$feedback['result']['bytes']; ?> bytes. Operación: <?php echo esc_html($feedback['result']['endpoint']); ?>. No autoriza actualización.</p><?php if (isset($feedback['result']['price_values'])) { ccds_render_point_price_values($feedback['result']['price_values']); } elseif (isset($feedback['result']['price_error'])) { echo '<p>'.esc_html($feedback['result']['price_error']).'</p>'; } ?><details><summary>Ver estructura JSON (diagnóstico técnico)</summary><pre><?php echo esc_html(wp_json_encode($feedback['result']['shape'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre></details><?php endif; ?>
        <?php endif; ?>
      </details>
    </section>
    <?php
}
