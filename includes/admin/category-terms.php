<?php
/** Category-specific commercial notes; non-destructive frontend description extension. */
if (!defined('ABSPATH')) exit;
function ccds_terms_sanitize_rule($months,$text) {
    $months=is_scalar($months)?trim((string)$months):'';
    if ($months!=='' && (!ctype_digit($months) || (int)$months>1200)) return null;
    $text=is_string($text)?sanitize_textarea_field($text):'';
    return array('months'=>$months===''?'':(string)(int)$months,'text'=>function_exists('mb_substr')?mb_substr($text,0,4000):wp_html_excerpt($text,4000,''));
}
function ccds_terms_resolve(array $ids,array $rules,$override=null) {
    if (is_array($override)) return $override;
    $matches=array();
    foreach (array_unique($ids) as $id) if (isset($rules[$id]) && is_array($rules[$id])) $matches[]=$rules[$id];
    if (!$matches) return null;
    foreach ($matches as $rule) if ($rule!==$matches[0]) return null; // conflicting categories need explicit product override
    return $matches[0];
}
add_action('admin_menu',function(){add_submenu_page('compuciber-deltron-sync','Términos y ofertas','Términos y ofertas','manage_options','ccds-terms-offers','ccds_terms_page');});
add_action('admin_post_ccds_terms_save',function(){
    if (!current_user_can('manage_options')) wp_die('Acceso denegado.');
    check_admin_referer('ccds_terms_save');
    $id=absint($_POST['category'] ?? 0); $term=get_term($id,'product_cat');
    $rule=ccds_terms_sanitize_rule(wp_unslash($_POST['months'] ?? ''),wp_unslash($_POST['terms'] ?? ''));
    if (!$id || !$term || is_wp_error($term) || $rule===null) wp_die('Categoría o garantía no válida.');
    $rules=get_option('ccds_category_terms_v1',array()); if (!is_array($rules)) $rules=array();
    if ($rule['months']==='' && $rule['text']==='') unset($rules[$id]); else $rules[$id]=$rule;
    update_option('ccds_category_terms_v1',$rules,false);
    wp_safe_redirect(admin_url('admin.php?page=ccds-terms-offers&saved=1')); exit;
});
add_action('admin_post_ccds_offer_test_access_save',function(){
    if (!current_user_can('manage_options')) wp_die('Acceso denegado.');
    check_admin_referer('ccds_offer_test_access_save');
    $site=ccds_promo_installation_id();
    if (($_POST['enable']??'')==='1') {
        if ($site==='' || ($_POST['confirm']??'')!=='1' || (defined('CCDS_PROMO_ISOLATED_PILOT') && CCDS_PROMO_ISOLATED_PILOT!==true)) wp_die('Autorización no disponible: confirme esta instalación y compruebe que no exista un bloqueo del servidor.');
        update_option('ccds_promo_admin_grant_v2',array('site'=>$site,'user'=>(int)get_current_user_id(),'time'=>time()),false);
    } else {
        delete_option('ccds_promo_admin_grant_v2');
        // Revocation must not leave an automatically authorized list waiting for reactivation.
        update_option('ccds_cheapest_auto_skus',array(),false);
        update_option('ccds_cheapest_auto_discover','no',false);
    }
    wp_safe_redirect(admin_url('admin.php?page=ccds-terms-offers&saved=1')); exit;
});
add_action('admin_post_ccds_offer_auto_save',function(){
    if (!current_user_can('manage_options')) wp_die('Acceso denegado.');
    check_admin_referer('ccds_offer_auto_save');
    $raw=is_string($_POST['sku']??null)?trim(wp_unslash($_POST['sku'])):'';
    $skus=$raw===''?array():array_values(array_unique(preg_split('/[\s,;]+/',$raw,-1,PREG_SPLIT_NO_EMPTY)));
    $discover=($_POST['discover']??'')==='1';
    if (count($skus)>10 || (($skus||$discover) && (!ccds_promo_live_execution_available() || ($_POST['confirm']??'')!=='1'))) wp_die('Máximo diez SKU prioritarios; se requiere autorización administrativa explícita.');
    foreach ($skus as $sku) if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku) || empty(ccds_promo_woo_preflight($sku)['state'])) wp_die('Todos los SKU deben ser publicados y vinculados.');
    update_option('ccds_cheapest_auto_skus',$skus,false);
    update_option('ccds_cheapest_auto_discover',$discover?'yes':'no',false);
    wp_safe_redirect(admin_url('admin.php?page=ccds-terms-offers&saved=1')); exit;
});
add_action('admin_post_ccds_offer_cost_save',function(){
    if (!current_user_can('manage_options')) wp_die('Acceso denegado.');
    check_admin_referer('ccds_offer_cost_save');
    $mode=is_string($_POST['mode']??null)?wp_unslash($_POST['mode']):'';
    $limit=is_string($_POST['limit']??null)?wp_unslash($_POST['limit']):'';
    if (!in_array($mode,array('strict','max'),true)||!is_numeric($limit)||!is_finite((float)$limit)||(float)$limit<0||(float)$limit>20) wp_die('Política de costo no válida.');
    update_option('ccds_promo_cost_policy_v1',array('mode'=>$mode,'limit'=>(float)$limit),false);
    wp_safe_redirect(admin_url('admin.php?page=ccds-terms-offers&saved=1')); exit;
});
function ccds_terms_page(){
    if (!current_user_can('manage_options')) return;
    $rules=get_option('ccds_category_terms_v1',array()); if (!is_array($rules)) $rules=array();
    $cats=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false)); if (is_wp_error($cats)) $cats=array();
    $selected=absint($_GET['category'] ?? 0); $rule=$rules[$selected] ?? array();
    ?> <div class="wrap ccds-terms-page"><h1>Términos, garantías y ofertas</h1>
    <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p>Configuración guardada.</p></div><?php endif; ?>
    <section class="ccds-settings-section"><h2>Términos por categoría WooCommerce</h2><p>Solo se muestran en la descripción pública de productos Deltron publicados y vinculados. No se modifica el texto original. No se presume garantía si no se define; categorías con condiciones diferentes requieren una excepción por producto.</p>
    <form class="ccds-stacked-form" method="get"><input type="hidden" name="page" value="ccds-terms-offers"><label>Categoría <select name="category" required><option value="">Elegir categoría</option><?php foreach ($cats as $cat): ?><option value="<?php echo (int)$cat->term_id; ?>" <?php selected($selected,$cat->term_id); ?>><?php echo esc_html($cat->name); ?></option><?php endforeach; ?></select></label> <?php submit_button('Editar categoría','secondary','submit',false); ?></form>
    <?php if ($selected): ?><form class="ccds-stacked-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ccds_terms_save"><input type="hidden" name="category" value="<?php echo $selected; ?>"><?php wp_nonce_field('ccds_terms_save'); ?><p><label>Garantía en meses (vacío: no informar) <input type="number" name="months" min="0" max="1200" value="<?php echo esc_attr($rule['months'] ?? ''); ?>"></label></p><p><label>Términos y condiciones<br><textarea name="terms" rows="6" cols="75" maxlength="4000"><?php echo esc_textarea($rule['text'] ?? ''); ?></textarea></label></p><?php submit_button('Guardar condiciones'); ?><p>Para quitar la regla, dejar ambos campos vacíos.</p></form><?php endif; ?>
    <h3>Categorías configuradas</h3><table class="widefat striped"><thead><tr><th>Categoría</th><th>Garantía</th><th>Condiciones</th></tr></thead><tbody><?php foreach ($rules as $id=>$r): $t=get_term((int)$id,'product_cat'); if (!$t || is_wp_error($t)) continue; ?><tr><td><a href="<?php echo esc_url(admin_url('admin.php?page=ccds-terms-offers&category='.(int)$id)); ?>"><?php echo esc_html($t->name); ?></a></td><td><?php echo esc_html($r['months']===''?'No indicada':$r['months'].' meses'); ?></td><td><?php echo nl2br(esc_html($r['text'])); ?></td></tr><?php endforeach; ?></tbody></table>
    <?php $costpolicy=ccds_promo_cost_policy(); ?>
    </section><section class="ccds-settings-section"><h2>Política de costo de promociones</h2><p>Referencia provisional: entre catálogo y detalle del mismo ID usar el mayor costo si la diferencia está dentro del límite; después elegir la campaña individual elegible de menor costo. Precio normal: regular comercial del día; rebajado: menor costo válido con utilidad y redondeo. Las ofertas por cantidad se descartan. Los regalos gratuitos confirmados no se publican como productos ni se descuentan del costo del principal. No garantiza facturación. La escritura requiere autorización administrativa y validaciones comerciales.</p>
    <form class="ccds-stacked-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ccds_offer_cost_save"><?php wp_nonce_field('ccds_offer_cost_save'); ?>
    <p><label>Discrepancias del mismo ID <select name="mode"><option value="max" <?php selected($costpolicy['mode'],'max'); ?>>Mayor costo informado (provisional)</option><option value="strict" <?php selected($costpolicy['mode'],'strict'); ?>>Retener toda discrepancia</option></select></label></p>
    <p><label>Diferencia máxima (%) respecto al menor costo <input type="number" min="0" max="20" step="0.1" name="limit" value="<?php echo esc_attr($costpolicy['limit']); ?>"></label></p><?php submit_button('Guardar política de ofertas'); ?></form>
    </section><section class="ccds-settings-section"><h2>Autorización de ofertas en esta instalación</h2>
    <p>Permite aplicar ofertas desde WordPress en esta instalación, sin depender del dominio. Desactivada inicialmente; requiere confirmación del administrador. Conserva controles comerciales, copias internas y cuotas.</p>
    <p><strong>Estado:</strong> <?php echo ccds_promo_live_execution_available()?'Gestión de ofertas habilitada.':'Escritura real deshabilitada.'; ?></p>
    <?php if (ccds_promo_installation_id()!=='' && !(defined('CCDS_PROMO_ISOLATED_PILOT') && CCDS_PROMO_ISOLATED_PILOT!==true)): ?>
    <form class="ccds-stacked-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ccds_offer_test_access_save"><?php wp_nonce_field('ccds_offer_test_access_save'); ?>
    <p><label class="ccds-confirmation"><input type="checkbox" name="enable" value="1" <?php checked(ccds_promo_admin_enabled()); ?>> Habilitar gestión de ofertas en esta instalación</label></p>
    <p><label class="ccds-confirmation"><input type="checkbox" name="confirm" value="1"> Confirmo que autorizo cambios de ofertas de productos Deltron publicados y aprobados en esta instalación.</label></p>
    <p>Antes de desactivar, retirar las ofertas propias y detener la gestión diaria. La revocación vacía la lista automática y bloquea nuevas escrituras. Las ofertas propias pendientes pueden impedir compras hasta que se revisen.</p>
    <?php submit_button('Guardar autorización de ofertas'); ?></form>
    <?php else: ?><p>La autorización administrativa no está disponible en esta instalación. No modifica el tipo de entorno de WordPress.</p><?php endif; ?>
    </section><section class="ccds-settings-section"><h2>Gestión automática de ofertas</h2><p>Disponible con autorización administrativa de esta instalación. Requiere sincronización automática y actualización de precios activadas. Después de los lotes diarios se descubren todos los productos publicados y vinculados con campañas o con oferta propia, sin límite diario fijo de diez SKU. Un SKU por turno, separación mínima de dos minutos, espera por cuotas y hasta cinco campañas por SKU. El listado global se reutiliza durante una hora por captura. Sin autorización permanece bloqueado. Los cambios se aplican a la próxima captura; desactivar búsqueda automática revoca candidatos descubiertos; quitar un SKU explícito revoca su autorización si no era descubierto. El motor comprueba identidad y condiciones de nuevo antes de escribir.</p>
    <form class="ccds-stacked-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ccds_offer_auto_save"><?php wp_nonce_field('ccds_offer_auto_save'); ?><label>SKU prioritarios (opcional; hasta diez; dejar vacío para búsqueda automática)<br><textarea name="sku" rows="5" cols="45" maxlength="1210"><?php echo esc_textarea(implode("\n",ccds_cheapest_auto_skus())); ?></textarea></label><p><label class="ccds-confirmation"><input type="checkbox" name="discover" value="1" <?php checked(ccds_cheapest_discovery_enabled()); ?>> Buscar automáticamente todos los candidatos publicados y vinculados.</label></p><p><label class="ccds-confirmation"><input type="checkbox" name="confirm" value="1"> Autorizo la gestión automática diaria de ofertas en esta instalación.</label></p><?php submit_button('Guardar automatización de ofertas'); ?></form>
    <?php $previous=get_option('ccds_cheapest_previous_queue',array()); if (isset($previous['run'])): ?><p><strong>Captura anterior #<?php echo (int)$previous['run']; ?>:</strong> <?php echo (int)($previous['processed']??0); ?> de <?php echo (int)($previous['total']??0); ?> procesados. Estado: <?php echo esc_html($previous['status']??''); ?>.</p><?php endif; ?>
    <?php $queue=get_option('ccds_cheapest_queue',array()); if (isset($queue['status'])): ?><p><strong>Cola diaria (captura #<?php echo (int)($queue['run']??0); ?>):</strong> <?php echo esc_html($queue['status']); ?> — <?php echo (int)($queue['next']??0); ?> de <?php echo count($queue['skus']??array()); ?>. <?php echo esc_html($queue['waiting']??''); ?></p><?php foreach ($queue['results']??array() as $sku=>$r): ?><p><?php echo esc_html($sku.' — '.($r['message']??$r['status']??'')); ?></p><?php endforeach; endif; ?>
    <?php foreach (array('ccds_cheapest_last_auto'=>'Última ejecución automática','ccds_cheapest_last_expiry'=>'Última restauración por vencimiento') as $key=>$label): $r=get_option($key,array()); if (is_array($r) && isset($r['result'])): ?><p><strong><?php echo esc_html($label); ?>:</strong> <?php echo esc_html($r['sku'].' — '.$r['result']['message']); ?></p><?php endif; endforeach; ?></section></div><?php
}
add_action('woocommerce_product_options_general_product_data',function(){
    global $product_object;
    if (!current_user_can('manage_woocommerce') || !$product_object || $product_object->get_meta('_ccds_source',true)!=='deltron') return;
    $r=$product_object->get_meta('_ccds_terms_override_v1',true); $enabled=is_array($r); if (!$enabled) $r=array();
    echo '<div class="options_group">'; wp_nonce_field('ccds_product_terms','ccds_product_terms_nonce');
    woocommerce_wp_checkbox(array('id'=>'ccds_terms_override','label'=>'Condiciones propias del producto','value'=>$enabled?'yes':'no','description'=>'Sustituye las condiciones de la categoría; permite dejar ambas vacías.'));
    woocommerce_wp_text_input(array('id'=>'ccds_terms_months','label'=>'Garantía (meses)','type'=>'number','value'=>$r['months'] ?? '','custom_attributes'=>array('min'=>'0','max'=>'1200')));
    woocommerce_wp_textarea_input(array('id'=>'ccds_terms_text','label'=>'Términos propios','value'=>$r['text'] ?? '','custom_attributes'=>array('maxlength'=>'4000')));
    echo '</div>';
});
add_action('woocommerce_admin_process_product_object',function($p){
    if (!$p || $p->get_meta('_ccds_source',true)!=='deltron' || !current_user_can('manage_woocommerce') || !current_user_can('edit_post',$p->get_id()) || !isset($_POST['ccds_product_terms_nonce']) || !is_string($_POST['ccds_product_terms_nonce']) || !wp_verify_nonce(wp_unslash($_POST['ccds_product_terms_nonce']),'ccds_product_terms')) return;
    if (!isset($_POST['ccds_terms_override'])) {$p->delete_meta_data('_ccds_terms_override_v1');return;}
    $r=ccds_terms_sanitize_rule(wp_unslash($_POST['ccds_terms_months'] ?? ''),wp_unslash($_POST['ccds_terms_text'] ?? ''));
    if ($r!==null) $p->update_meta_data('_ccds_terms_override_v1',$r);
});
add_filter('the_content',function($content){
    if (is_admin() || !function_exists('is_product') || !is_product() || (int)get_the_ID()!==(int)get_queried_object_id() || strpos($content,'class="ccds-product-terms"')!==false || !function_exists('wc_get_product')) return $content;
    $id=(int)get_the_ID(); $p=wc_get_product($id); if (!$p || $p->get_status()!=='publish' || $p->get_meta('_ccds_source',true)!=='deltron') return $content;
    $sku=$p->get_meta('_ccds_deltron_sku',true); if (ccds_inspect_product_identity($id,$sku)!=='matched') return $content;
    $rules=get_option('ccds_category_terms_v1',array()); $rule=ccds_terms_resolve($p->get_category_ids(),is_array($rules)?$rules:array(),$p->get_meta('_ccds_terms_override_v1',true));
    if (!is_array($rule) || (($rule['months'] ?? '')==='' && ($rule['text'] ?? '')==='')) return $content;
    $html='<section class="ccds-product-terms"><h3>Términos y condiciones</h3>';
    if (($rule['months'] ?? '')!=='') $html.='<p>Garantía: '.esc_html($rule['months']).' meses.</p>';
    if (($rule['text'] ?? '')!=='') $html.='<p>'.nl2br(esc_html($rule['text'])).'</p>';
    return $content.$html.'</section>';
},20);

// An intentional manual price edit invalidates the previous pilot reference.
add_action('woocommerce_admin_process_product_object',function($p){
    if (!$p || $p->get_meta('_ccds_source',true)!=='deltron' || !current_user_can('manage_woocommerce') || !current_user_can('edit_post',$p->get_id())) return;
    if (array_intersect(array_keys($p->get_changes()),array('regular_price','sale_price','price','date_on_sale_from','date_on_sale_to'))) $p->delete_meta_data('_ccds_previous_promo_v1');
},99);
