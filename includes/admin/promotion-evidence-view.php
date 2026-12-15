<?php
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/pricing/promotion-evidence.php';

add_action('admin_init',function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_GET['page'] ?? '') !== 'ccds-api-connection'
        || ($_POST['action'] ?? '') !== 'ccds_promo_evidence_inline') { return; }
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.'); }
    check_admin_referer('ccds_promo_evidence','ccds_evidence_nonce');
    if (!headers_sent()) { nocache_headers(); header('Cache-Control: private, no-store, max-age=0',true); }
    $sku = is_string($_POST['evidence_sku'] ?? null) ? wp_unslash($_POST['evidence_sku']) : '';
    $id = is_string($_POST['evidence_id'] ?? null) ? wp_unslash($_POST['evidence_id']) : '';
    $out = array('sku'=>$sku,'id'=>$id);
    if (empty($_POST['evidence_confirm']) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku) || !ccds_promo_id_valid($id)) {
        $out['error'] = 'Confirma la consulta e indica el SKU e ID de promoción válidos.';
    } else {
        $res = ccds_promo_probe('detail',$id);
        $detail = !is_wp_error($res) ? ($res['detail_diagnostic']['detail'] ?? null) : null;
        if (is_wp_error($res)) { $out['error']=$res->get_error_message(); }
        elseif (!is_array($detail) || ($detail['principal']['sku'] ?? null) !== $sku) { $out['error']='El detalle no corresponde al SKU solicitado o no se pudo validar. No se consulta el precio.'; }
        else {
            $out['detail']=$detail;
            if (function_exists('ccds_explorer_cache_detail')) ccds_explorer_cache_detail($detail);
            $price = ccds_point_probe('price',$sku,'sku');
            if (is_wp_error($price)) { $out['point_error']=$price->get_error_message(); }
            elseif (!isset($price['price_values'])) { $out['point_error']=$price['price_error'] ?? 'Precio puntual no verificable.'; }
            else { $out['point']=$price['price_values']; }
        }
    }
    $GLOBALS['ccds_promo_evidence_inline']=$out;
});

function ccds_render_promo_evidence_table($detail,$review,$point=null,$fresh=false) {
    $sku = $detail['principal']['sku'] ?? '';
    if (!is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)) { return; }
    $product = ccds_promo_evidence_product($sku,$review);
    $evidence = ccds_promo_evidence_state($detail,$review,$product,$point,$fresh);
    $labels = array('apply'=>'Aplicaría','keep'=>'Conservaría','withdraw'=>'Retiraría','hold'=>'Retenida / conservar sin cambios');
    $owner_labels = array('none'=>'Sin oferta existente','manual'=>'Oferta existente no atribuida al plugin','unknown'=>'No verificable','deltron_verified'=>'Registro de propiedad coincidente');
    echo '<section class="ccds-commercial-comparison"><h3>Diagnóstico técnico de una campaña (solo lectura)</h3>';
    echo '<p><strong>'.esc_html($labels[$evidence['plan']['action']]).'</strong> — '.esc_html($evidence['plan']['reason']).'</p>';
    echo '<p>SKU: <code>'.esc_html($sku).'</code> | Propiedad: '.esc_html($owner_labels[$evidence['state']['owner']]).'</p>';
    if (isset($product['product_id'])) { echo '<p>ID WooCommerce: '.(int)$product['product_id'].'</p>'; }
    if (is_array($point)) {
        echo '<p>Precio puntual: regular '.esc_html(ccds_point_display_amount($point['price'] ?? null)).' / promocional '.esc_html(ccds_point_display_amount($point['price_promo'] ?? null)).'. Comparación numérica; no confirma condiciones comerciales.</p>';
    }
    foreach (($review['catalog']['rows']??array()) as $r) { if (ltrim((string)($r['id']??''),'#')!==ltrim((string)($detail['promocion_id']??''),'#')) continue; $cost=ccds_promo_cost_reference($r['price']??null,$detail['precio_promocion']??null); echo '<p><strong>Política vigente por ID:</strong> '.esc_html($cost['ok']?'Referencia USD '.number_format_i18n($cost['cost'],2).' ('.$cost['mode'].'); falta validación comercial y de stock.':$cost['reason']).'</p>'; break; }
    echo '<div class="ccds-table-scroll"><table class="widefat striped ccds-evidence-table"><thead><tr><th>Control</th><th>Resultado</th></tr></thead><tbody>';
    foreach ($evidence['checks'] as $name=>$check) {
        $label=$check===true?'Cumple en el diagnóstico':($check===false?'No cumple':'Dato no disponible para este control');
        if ($name==='Promoción individual de una unidad' && ($review['type']??'')==='individual_gift') { $label='Compra individual con regalo gratuito; evaluar en el motor vigente'; }
        elseif ($name==='Una sola campaña en catálogo guardado') { $name='Número de campañas (el motor nuevo evalúa hasta cinco)'; $label=$evidence['state']['campaign_count']===null?'Listado no conciliable':(string)$evidence['state']['campaign_count'].' campaña(s); no es un bloqueo por sí solo'; }
        elseif ($name==='Detalle consultado en esta misma petición') { $name='Detalle recibido en esta consulta de diagnóstico'; $label=$check?'Detalle recibido':'No se consultó el detalle en esta operación'; }
        elseif ($name==='Precio puntual coincide con captura y detalle' && $point===null) $label='No consultado; usar Evaluar oferta con precio puntual si procede';
        elseif ($name==='Campos fiscales y promoción explícitos en precio puntual' && $point===null) $label='No consultado; no se presume que falten campos';
        elseif ($name==='Reglas comerciales y prioridad confirmadas por Deltron' || $name==='Zona horaria y vigencia confirmadas') $label='Pendiente de confirmación comercial externa';
        elseif ($name==='Ejecución y escritura habilitadas') $label=ccds_promo_live_execution_available()?'Gestión de ofertas habilitada; esta vista no escribe':'Escritura bloqueada; requiere autorización expresa';
        elseif ($name==='Stock exacto utilizable tras reserva') { $name='Stock utilizable según política activa'; $label=$review['stock']['message']??$label; }
        elseif ($name==='Inventario local cubierto por la cuota promocional' && $check===null) $label='No evaluable: falta inventario local o stock promocional utilizable';
        echo '<tr><td>'.esc_html($name).'</td><td>'.esc_html($label).'</td></tr>';
    }
    echo '</tbody></table></div><p class="description">Diagnóstico histórico de una campaña: no ejecuta el motor de selección múltiple ni escribe. La gestión de ofertas usa su propio motor, con verificación fresca de todas las campañas.</p></section>';
}

function ccds_render_promo_evidence_form() {
    $out = $GLOBALS['ccds_promo_evidence_inline'] ?? null;
    ?>
    <details<?php if (is_array($out)) { echo ' open'; } ?> id="ccds-promo-evidence"><summary>Diagnóstico técnico: detalle y precio puntual</summary><div class="ccds-details-body">
    <p>Consulta el detalle de una promoción y el precio puntual del mismo SKU en una sola operación de diagnóstico. Introduce el ID exactamente como lo devuelve Deltron (incluido # si aparece). Consume cuota de ambos endpoints si el detalle es válido. No se guarda la respuesta de precio puntual ni se escribe en WooCommerce. Si navegas sin JavaScript, no recargues el POST: vuelve desde el menú.</p>
    <form id="ccds-promo-evidence-form" method="post" action="<?php echo esc_url(add_query_arg('page','ccds-api-connection',admin_url('admin.php')).'#ccds-promo-evidence'); ?>">
        <input type="hidden" name="action" value="ccds_promo_evidence_inline">
        <?php wp_nonce_field('ccds_promo_evidence','ccds_evidence_nonce'); ?>
        <div class="ccds-config-grid">
            <label>SKU interno Deltron<input name="evidence_sku" required maxlength="120" autocomplete="off" value="<?php echo esc_attr($out['sku'] ?? ''); ?>"></label>
            <label>ID de promoción<input name="evidence_id" required maxlength="80" autocomplete="off" value="<?php echo esc_attr($out['id'] ?? ''); ?>"></label>
        </div>
        <label class="ccds-confirmation"><input type="checkbox" name="evidence_confirm" value="1" required><span>Autorizo las consultas de solo lectura a Deltron.</span></label>
        <div class="ccds-form-actions"><?php submit_button('Evaluar evidencias reales','secondary','submit',false); ?></div>
    </form>
    <?php if (isset($out['error'])): ?><div class="notice notice-warning inline"><p><?php echo esc_html($out['error']); ?></p></div>
    <?php elseif (isset($out['detail'])): ?>
        <?php if (isset($out['point_error'])): ?><div class="notice notice-warning inline"><p><?php echo esc_html($out['point_error']); ?>. No se presume ausencia de promoción.</p></div><?php endif; ?>
        <?php ccds_render_promo_local_review($out['detail'],$out['point'] ?? null,true); ?>
    <?php endif; ?>
    </div></details>
    <?php
}
