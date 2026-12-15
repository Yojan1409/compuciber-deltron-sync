<?php
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__).'/pricing/promotion-daily.php';
require_once dirname(__DIR__).'/pricing/promotion-cheapest.php';
add_action('admin_init',function(){
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || ($_GET['page'] ?? '')!=='ccds-api-connection' || ($_POST['action'] ?? '')!=='ccds_promo_daily_pilot_inline') {return;}
    if (!current_user_can('manage_options')) {wp_die('Acceso denegado.');}
    check_admin_referer('ccds_promo_daily_pilot','ccds_daily_pilot_nonce');
    nocache_headers();
    $sku=is_string($_POST['daily_promo_sku'] ?? null)?wp_unslash($_POST['daily_promo_sku']):'';
    $mode=is_string($_POST['daily_promo_mode'] ?? null)?wp_unslash($_POST['daily_promo_mode']):'';
    $out=array('status'=>'held','writes'=>0,'message'=>'Confirma el SKU y la operación de ofertas.');
    if (($_POST['daily_promo_confirm'] ?? '')==='1' && preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)) {
        if ($mode==='apply') {$out=ccds_cheapest_run($sku);}
        elseif ($mode==='withdraw') {$out=ccds_promo_daily_pilot_withdraw($sku);}
    }
    $GLOBALS['ccds_promo_daily_pilot_result']=array('sku'=>$sku,'result'=>$out);
});
function ccds_render_promo_daily_view(){
    $out=$GLOBALS['ccds_promo_daily_pilot_result'] ?? null;
    $sku=is_string($_GET['ccds_daily_promo_sku'] ?? null)?wp_unslash($_GET['ccds_daily_promo_sku']):($out['sku'] ?? '');
    $enabled=ccds_promo_live_execution_available();
    ?>
    <details id="ccds-promo-daily"<?php if ($sku!=='') {echo ' open';} ?>><summary>Gestión de ofertas — referencia comercial diaria</summary><div class="ccds-details-body">
    <p>El motor de ofertas compara el costo regular y hasta cinco campañas individuales o con regalo gratuito comprobado. Selecciona la menor elegible y conciliada; utiliza el precio regular comercial vigente como referencia y el menor costo elegible como oferta; no usa el precio de ayer. Aplica la política configurable de costo por ID (mayor costo provisional dentro del límite o retención estricta). La consulta general debe estar explicada por las campañas; nunca se presume facturación. La vista previa de captura no consume API ni modifica productos.</p>
    <form id="ccds-promo-daily-reference-form" class="ccds-stacked-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
      <input type="hidden" name="page" value="ccds-api-connection"><label>SKU interno Deltron <input name="ccds_daily_promo_sku" required maxlength="120" value="<?php echo esc_attr($sku); ?>"></label>
      <div class="ccds-form-actions"><?php submit_button('Revisar oferta del día','secondary','submit',false); ?></div>
    </form>
    <?php if ($sku!==''): $ref=ccds_promo_daily_reference($sku); ?>
      <?php if (is_wp_error($ref)): ?><p><?php echo esc_html($ref->get_error_message()); ?></p><?php else: ?>
        <p>Captura comercial #<?php echo (int)$ref['capture_id']; ?> — <?php echo esc_html($ref['date']); ?> | Catálogo #<?php echo (int)$ref['catalog_id']; ?></p>
        <div class="ccds-table-scroll"><table class="widefat striped"><tbody>
        <tr><th>Regular de referencia (USD)</th><td><?php echo esc_html(is_numeric($ref['regular'])?number_format_i18n((float)$ref['regular'],2):'No informado'); ?></td></tr>
        <tr><th>Promocional de referencia (USD)</th><td><?php echo esc_html(is_numeric($ref['promo'])?number_format_i18n((float)$ref['promo'],2):'No informado'); ?></td></tr>
        <tr><th>Campaña candidata</th><td><?php echo esc_html($ref['plan']['id'] ?? 'Ninguna verificada'); ?></td></tr>
        <tr><th>Decisión preliminar de referencia original</th><td><?php echo esc_html($ref['plan']['reason']); ?> Referencia histórica, no decisión del motor actual. Usa el explorador para comparar campañas guardadas y la gestión de ofertas para validarlas en vivo.</td></tr>
        <?php $catalog=ccds_promo_review_catalog($sku); foreach (($catalog['rows'] ?? array()) as $r): ?><tr><th><?php echo esc_html($r['id']); ?></th><td><?php echo esc_html(is_numeric($r['price'])?number_format_i18n((float)$r['price'],2):'No informado'); ?> USD (catálogo, sin validar)</td></tr><?php endforeach; ?>
        <?php if (isset($ref['simulation']['promo']['net'],$ref['simulation']['promo']['gross'])): ?>
        <tr><th>Oferta simulada (PEN sin IGV / con IGV)</th><td><?php echo esc_html(number_format_i18n((float)$ref['simulation']['promo']['net'],2).' / '.number_format_i18n((float)$ref['simulation']['promo']['gross'],2)); ?></td></tr><?php endif; ?>
        </tbody></table></div>
      <?php endif; ?>
    <?php endif; ?>
    <p><strong><?php echo $enabled?'Gestión de ofertas habilitada.':'Escritura real deshabilitada. Habilite la autorización desde Términos y ofertas.'; ?></strong> Gestión automática de todos los candidatos desde Términos y ofertas; sin autorización permanece bloqueado. La vigencia Lima es provisional y se limita al corte diario. Para el cálculo comercial, los campos fiscales omitidos en precio puntual se interpretan conforme a la documentación USD sin IGV; una contradicción bloquea.</p>
    <?php if ($enabled): ?>
    <form id="ccds-promo-daily-pilot-form" class="ccds-stacked-form" method="post" action="<?php echo esc_url(add_query_arg('page','ccds-api-connection',admin_url('admin.php')).'#ccds-promo-daily'); ?>">
      <input type="hidden" name="action" value="ccds_promo_daily_pilot_inline"><?php wp_nonce_field('ccds_promo_daily_pilot','ccds_daily_pilot_nonce'); ?>
      <label>SKU interno Deltron <input name="daily_promo_sku" required maxlength="120" value="<?php echo esc_attr($sku); ?>"></label>
      <label>Operación <select name="daily_promo_mode"><option value="apply">Validar y aplicar/actualizar la oferta más económica</option><option value="withdraw">Retirar oferta propia de Deltron</option></select></label>
      <label class="ccds-confirmation"><input type="checkbox" name="daily_promo_confirm" value="1" required><span>Confirmo la revisión del producto y autorizo hasta siete consultas comerciales (más autenticación o renovación) y una modificación real de oferta de este SKU.</span></label>
      <div class="ccds-form-actions"><?php submit_button('Ejecutar gestión de oferta','secondary','submit',false); ?></div>
    </form><?php endif; ?>
    <?php if (is_array($out)): ?><div class="notice <?php echo $out['result']['status']==='confirmed'?'notice-success':'notice-warning'; ?> inline"><p><?php echo esc_html($out['result']['message']); ?> | Intentos de escritura: <?php echo (int)$out['result']['writes']; ?>.</p><?php if (isset($out['result']['commercial']['cost_evidence'])): $ev=$out['result']['commercial']['cost_evidence']; ?><p>Campaña elegida: <?php echo esc_html($out['result']['commercial']['campaign']); ?> | Catálogo / detalle / referencia USD: <?php echo esc_html(number_format_i18n($ev['catalog'],2).' / '.number_format_i18n($ev['detail'],2).' / '.number_format_i18n($ev['cost'],2)); ?> (<?php echo esc_html($ev['mode']); ?>, referencia no garantizada).</p><?php endif; ?><?php if (isset($out['result']['prices'])): $prices=$out['result']['prices']; ?><p>WooCommerce confirmado — precio normal: S/ <?php echo esc_html($prices['regular']); ?> | rebajado: <?php echo esc_html($prices['sale']===''?'Vacío':'S/ '.$prices['sale']); ?> | activo: S/ <?php echo esc_html($prices['active']); ?> (sin IGV).</p><?php endif; ?></div><?php endif; ?>
    </div></details>
    <?php
}
