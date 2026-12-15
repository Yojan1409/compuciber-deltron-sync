<?php
/** Cambio 110: referencia diaria y piloto manual aislado. No se ejecuta desde cron. */
if (!defined('ABSPATH')) { exit; }

/** Pure decision from the accepted daily capture and saved catalog. */
function ccds_promo_daily_reference_plan($regular,$promo,$catalog) {
    $result=array('state'=>'hold','id'=>null,'reason'=>'Datos promocionales no verificables.');
    $reconcile=ccds_promo_reconcile($regular,$promo,$catalog);
    if ($reconcile['state']==='no_general_promo') { $result['reason']='Sin precio promocional general informado; no publicar oferta.'; return $result; }
    if ($reconcile['state']!=='unique_numeric_match' || count($reconcile['rows'])!==1) {
        $result['reason']='Campañas múltiples, ausentes o precios sin conciliar; no elegir automáticamente.'; return $result;
    }
    $result['state']='candidate'; $result['id']=$reconcile['rows'][0]['id'];
    $result['reason']='Candidata de la captura diaria; falta validar detalle, disponibilidad y producto.';
    return $result;
}

/** No API. Pin the actual accepted day, never use the test capture. */
function ccds_promo_daily_reference($sku) {
    if (!is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)) { return new WP_Error('promo_sku','SKU no válido.'); }
    $day=ccds_start_day_get_ready_item($sku);
    if (is_wp_error($day)) { return $day; }
    $catalog=ccds_promo_review_catalog($sku);
    if (empty($catalog['run_id'])) { return new WP_Error('promo_catalog','Catálogo local no verificable para este SKU.'); }
    $guard=ccds_catalog_commercial_snapshot_guard($catalog['run_id']);
    if (is_wp_error($guard)) { return $guard; }
    $item=$day['item'];
    $plan=ccds_promo_daily_reference_plan($item['price'] ?? null,$item['price_promo'] ?? null,$catalog);
    $sim=($plan['state']==='candidate') ? ccds_promo_review_simulation($sku,$item['price'],$item['price_promo']) : array();
    $ref=array('sku'=>$sku,'capture_id'=>(int)$day['run_id'],'date'=>$day['source_date'],'catalog_id'=>(int)$catalog['run_id'],
        'regular'=>$item['price'] ?? null,'promo'=>$item['price_promo'] ?? null,'plan'=>$plan,'simulation'=>$sim);
    // Compare the actual stored day, catalog rows and resolved monetary/warehouse rules again under the write lock.
    $ref['fingerprint']=hash('sha256',serialize(array($ref,$catalog,$item,get_option('ccds_commercial_settings',array()),get_option('ccds_live_stock_policy',array()),get_option('ccds_live_price_threshold',20))));
    return $ref;
}

/** The real pilot accepts only exact agreement, not offsets or cheapest campaign selection. */
function ccds_promo_daily_pilot_terms(array $ref,array $detail,array $point,array $review,array $product,$now) {
    $hold=static function($reason){return array('error'=>$reason);};
    $sku=$ref['sku']; $campaign=$ref['plan']['id'] ?? null;
    if (($ref['plan']['state'] ?? '')!=='candidate' || ($detail['promocion_id'] ?? null)!==$campaign
        || ($detail['principal']['sku'] ?? null)!==$sku || ($point['sku'] ?? null)!==$sku
        || ($point['comparable'] ?? null)!==true || !ccds_promo_review_price_equal($ref['regular'],$point['price'] ?? null)
        || !ccds_promo_review_price_equal($ref['promo'],$point['price_promo'] ?? null)
        || !ccds_promo_review_price_equal($ref['promo'],$detail['precio_promocion'] ?? null)) {
        return $hold('Discrepancia de SKU, campaña o importes. No se modifica el costo diario.');
    }
    // Only in the isolated pilot: the documented USD/net convention may cover omitted fields,
    // never contradictory or malformed fields. The real response remains unchanged.
    foreach (array('currency'=>'USD','tax_included'=>false,'has_promo'=>true) as $key=>$expected) {
        if (($point[$key] ?? null)===$expected) {continue;}
        if (($point[$key] ?? null)!==null || !in_array($key.': no informado.', $point['warnings'] ?? array(),true)) {
            return $hold('Precio puntual con moneda, impuesto o indicador promocional incompatible.');
        }
    }
    foreach ($point['warnings'] ?? array() as $warning) {
        if (!in_array($warning,array('currency: no informado.','tax_included: no informado.','has_promo: no informado.'),true)) {return $hold('Advertencia de precio puntual no conciliada.');}
    }
    if (($review['sources']['ready']['id'] ?? null)!==$ref['capture_id'] || ($review['catalog']['run_id'] ?? null)!==$ref['catalog_id']
        || ($review['type'] ?? '')!=='individual' || ccds_promo_review_type($detail)!=='individual') {return $hold('Captura cambió o no es una promoción individual.');}
    $end=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($detail['fecha_fin'] ?? ''),new DateTimeZone('America/Lima'));
    if (!$end || $end->format('Y-m-d H:i:s')!==($detail['fecha_fin'] ?? null) || $end->getTimestamp()<=$now) {return $hold('Fecha de fin no válida o alcanzada.');}
    // Never let a pilot sale outlive the current commercial day, even if the campaign lasts longer.
    $midnight=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('America/Lima'))->modify('tomorrow')->setTime(0,0,0)->getTimestamp();
    $expiry=min($midnight,$end->getTimestamp());
    $evidence=ccds_promo_evidence_state($detail,$review,$product,$point,true);
    $state=$evidence['state'];
    // These two flags represent the expressly isolated pilot convention, not a claim of supplier confirmation.
    $state['rules_confirmed']=true; $state['timezone_confirmed']=true; $state['campaign_status']='active';
    $state['same_campaign_and_terms']=null;
    $state['commercial_controls']=($product['commercial_controls'] ?? null)===true
        && isset($product['stock_state']) && is_array($product['stock_state'])
        && ccds_promo_stock_coverage($product['stock_state'],$state['quantity']);
    if ($state['owner']!=='none') {return $hold('El piloto solo aplica a productos sin oferta previa; retirar la oferta propia antes de reevaluar.');}
    if (ccds_promo_lifecycle_plan($state)['action']!=='apply') {return $hold(ccds_promo_lifecycle_plan($state)['reason']);}
    return array('state'=>$state,'terms'=>array('execution_confirmed'=>true,'campaign_id'=>$campaign,'expires_at'=>$expiry,
        'reference_fingerprint'=>$ref['fingerprint'],'pilot'=>true));
}

/** Manual pilot only. No recurring API requests, no mass writes. */
function ccds_promo_daily_pilot($sku) {
    $held=static function($message){return array('status'=>'held','writes'=>0,'message'=>$message);};
    if (!ccds_promo_live_execution_available() || !current_user_can('manage_options') || (int)get_option('ccds_sync_paused',1)!==0
        || get_option('ccds_live_price_updates')!=='yes') {return $held('Gestión de ofertas no habilitada o sincronización pausada.');}
    $ref=ccds_promo_daily_reference($sku);
    if (is_wp_error($ref)) {return $held($ref->get_error_message());}
    if ($ref['plan']['state']!=='candidate') {return $held($ref['plan']['reason']);}
    $pre=ccds_promo_woo_preflight($sku);
    if (empty($pre['state']) || in_array(false,$pre['checks'],true) || ($pre['owner'] ?? '')!=='none') {return $held('El producto no supera los controles locales o ya tiene una oferta.');}
    $list=ccds_promo_probe('list','',$sku);
    if (is_wp_error($list)) {return $held($list->get_error_message());}
    if (($list['list_diagnostic']['rows'] ?? null)!==1 || ($list['list_diagnostic']['valid_ids'] ?? null)!==1
        || ($list['sample'][0]['id'] ?? null)!==$ref['plan']['id'] || ($list['sample'][0]['sku'] ?? null)!==$sku) {return $held('Listado actual no acredita una única campaña coincidente.');}
    $res=ccds_promo_probe('detail',$ref['plan']['id']);
    if (is_wp_error($res)) {return $held($res->get_error_message());}
    $detail=$res['detail_diagnostic']['detail'] ?? null;
    if (!is_array($detail) || ($detail['principal']['sku'] ?? null)!==$sku || !ccds_promo_review_price_equal($ref['promo'],$detail['precio_promocion'] ?? null)) {return $held('Detalle no coincide con la referencia diaria. Oferta retenida.');}
    $point=ccds_point_probe('price',$sku,'sku');
    if (is_wp_error($point)) {return $held($point->get_error_message());}
    if (!is_array($point['price_values'] ?? null)) {return $held('Precio puntual no verificable.');}
    $review=ccds_promo_review_local($detail);
    $product=ccds_promo_evidence_product($sku,$review);
    $prepared=ccds_promo_daily_pilot_terms($ref,$detail,$point['price_values'],$review,$product,time());
    if (isset($prepared['error'])) {return $held($prepared['error']);}
    return ccds_promo_woo_execute((int)$pre['product_id'],$sku,$prepared['state'],$prepared['terms']);
}

/** Explicitly withdraw only a verified plugin-owned offer, with the same backup and journal. */
function ccds_promo_daily_pilot_withdraw($sku) {
    if (!ccds_promo_live_execution_available() || !current_user_can('manage_options')) {return array('status'=>'held','writes'=>0,'message'=>'Gestión de ofertas no habilitada.');}
    $pre=ccds_promo_woo_preflight($sku);
    if (empty($pre['product_id']) || !is_array($pre['state']) || (($pre['owner'] ?? '')!=='deltron_verified' && !ccds_promo_native_expired($pre['state'],time()))) {return array('status'=>'held','writes'=>0,'message'=>'No hay oferta propia verificable.');}
    return ccds_promo_woo_execute((int)$pre['product_id'],$sku,array(),array('pilot'=>true,'pilot_withdraw'=>true));
}
