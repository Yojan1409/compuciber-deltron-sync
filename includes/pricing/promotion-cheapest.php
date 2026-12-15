<?php
/** Selección comercial y referencia diaria; ejecución autorizada por instalación. */
if (!defined('ABSPATH')) { exit; }

/** Select only individually purchasable, reconciled campaigns covering the whole local stock. */
function ccds_cheapest_campaign($regular, array $rows, array $current) {
    if (!is_numeric($regular) || !is_finite((float)$regular) || (float)$regular<=0) return array('state'=>'hold','reason'=>'Costo regular no valido.');
    $best=null; $seen=array();
    foreach ($rows as $r) {
        $id=$r['id'] ?? null;
        if (!ccds_promo_id_valid($id) || isset($seen[ltrim($id,'#')])) return array('state'=>'hold','reason'=>'ID incompleto o duplicado.');
        $seen[ltrim($id,'#')]=true;
        if (($r['status'] ?? '')==='ineligible') continue;
        if (($r['status'] ?? '')!=='verified' || !is_numeric($r['price'] ?? null) || !is_finite((float)$r['price']) || (float)$r['price']<=0 || !is_int($r['quantity'] ?? null)) return array('state'=>'hold','reason'=>'Campaña sin verificar o precios contradictorios: no adivinar el menor costo.');
        if ((float)$r['price'] >= (float)$regular || !ccds_promo_stock_coverage($current,$r['quantity'])) continue;
        if ($best===null || (float)$r['price']<(float)$best['price'] || (ccds_promo_review_price_equal($r['price'],$best['price']) && strcmp($id,$best['id'])<0)) $best=$r;
    }
    return $best===null ? array('state'=>'regular','reason'=>'No hay descuento individual utilizable.') : array('state'=>'candidate','campaign'=>$best,'reason'=>'Menor costo individual verificado.');
}

/** No remote calls or writes. Normal price uses the current commercial regular, never yesterday’s sale. */
function ccds_cheapest_price_fields(array $current, $base, $sale, $threshold, $now, $campaign=null, $end=null) {
    $hold=static function($why){return array('action'=>'hold','reason'=>$why);};
    $owner=ccds_promo_ownership_state($current,$current['ownership'] ?? '');
    $expired=ccds_promo_native_expired($current,$now);
    if ((!$owner['intact'] && !$expired) || !empty($current['manual_price']) || !empty($current['manual_stock'])) return $hold('Oferta ajena, edición externa o protección manual.');
    $owned=$owner['owner']==='deltron_verified' || $expired;
    $oldbase=$owned ? ($current['ownership']['base_regular'] ?? $current['regular']) : ($current['regular'] ?? null);
    $previous=$expired ? (($now-(int)($current['ownership']['to'] ?? 0)<86400)?($current['ownership']['sale'] ?? $oldbase):$oldbase) : ($current['active'] ?? null);
    // After overnight restoration, retain only a verified offer from the immediately preceding commercial day.
    $prior=$current['prior_offer'] ?? null;
    if (!$owned && is_array($prior) && is_int($prior['expired_at'] ?? null) && $prior['expired_at']<=$now && $now-$prior['expired_at']<86400 && ccds_promo_review_price_equal($prior['base'] ?? null,$current['regular'] ?? null) && is_numeric($prior['sale'] ?? null) && (float)$prior['sale']>0 && (float)$prior['sale']<(float)$oldbase) $previous=$prior['sale'];
    foreach (array($base,$oldbase,$previous) as $n) if (!is_numeric($n) || !is_finite((float)$n) || (float)$n<=0) return $hold('Precio de referencia no verificable.');
    if (!$expired && !ccds_promo_review_price_equal($current['active'] ?? null,$owned ? $current['sale'] : $current['regular'])) return $hold('Precio activo modificado externamente.');
    $base=round((float)$base,2); $previous=round((float)$previous,2);
    if ($base<=0 || (ccds_review_price_change((string)$oldbase,(string)$base,$threshold)['status'] ?? '')!=='normal') return $hold('Variación del precio regular fuera del umbral.');
    $fmt=static function($v){return number_format((float)$v,2,'.','');};
    if ($sale===null || (is_numeric($sale) && is_finite((float)$sale) && round((float)$sale,2)>=$base)) {
        if (!$owned) return $hold('Sin oferta propia que retirar; precio normal a cargo de la sincronización habitual.');
        return array('action'=>'withdraw','reason'=>'Sin descuento válido: recuperar precio regular comercial.','after'=>array('regular'=>$fmt($base),'sale'=>'','active'=>$fmt($base),'from'=>null,'to'=>null,'ownership'=>'','prior_offer'=>''));
    }
    if (!is_numeric($sale) || !is_finite((float)$sale) || round((float)$sale,2)<=0 || !ccds_promo_id_valid($campaign) || !is_int($end) || $end<=$now) return $hold('Oferta inválida o vencida.');
    $sale=round((float)$sale,2);
    if ((ccds_review_price_change((string)$base,(string)$sale,$threshold)['status'] ?? '')!=='normal' || (ccds_review_price_change((string)$previous,(string)$sale,$threshold)['status'] ?? '')!=='normal') return $hold('Variación de la oferta fuera del umbral.');
    $reference=$base; // Cambio 116: mayor precio regular comparable del día, no rebaja histórica.
    $record=array('version'=>1,'product_id'=>$current['product_id'],'sku'=>$current['sku'],'campaign_id'=>$campaign,'regular'=>$fmt($reference),'base_regular'=>$fmt($base),'sale'=>$fmt($sale),'from'=>null,'to'=>$end);
    $after=array('regular'=>$record['regular'],'sale'=>$record['sale'],'active'=>$record['sale'],'from'=>null,'to'=>$end,'ownership'=>$record,'prior_offer'=>'');
    if ($owned && !$expired && $current['ownership']===$record) return $hold('Oferta propia ya aplicada sin cambios.');
    return array('action'=>'apply','reason'=>'Oferta verificada; precio regular comercial vigente y menor costo elegible.','after'=>$after);
}

function ccds_cheapest_read($id,$sku) {
    $state=ccds_promo_woo_read($id,$sku);
    if ($state===null) return null;
    $p=wc_get_product($id);
    if (!$p) return null;
    $state['prior_offer']=$p->get_meta('_ccds_previous_promo_v1',true);
    return $state;
}

function ccds_cheapest_reference($sku) {
    $ref=ccds_promo_daily_reference($sku);
    if (is_wp_error($ref)) return $ref;
    $catalog=ccds_promo_review_catalog($sku);
    if (($catalog['run_id'] ?? null)!==$ref['catalog_id'] || ($catalog['invalid'] ?? null)!==0 || ($catalog['total'] ?? null)!==count($catalog['rows'] ?? array()) || count($catalog['rows'] ?? array())>5) return new WP_Error('promo_catalog','Listado incompleto o más de cinco campañas; revisión manual.');
    $ref['rows']=$catalog['rows'];
    $margin=ccds_resolve_product_margin((string)(ccds_promo_woo_preflight($sku)['product_id'] ?? ''));
    $ref['fingerprint']=hash('sha256',serialize(array($ref,$margin,ccds_promo_cost_policy())));
    return $ref;
}
/** Administrator's explicit priority list, including the legacy single-SKU setting. */
function ccds_cheapest_auto_skus() {
    $list=get_option('ccds_cheapest_auto_skus',null);
    if ($list===null) $list=array(get_option('ccds_cheapest_auto_sku',''));
    if (!is_array($list)) return array();
    return array_slice(array_values(array_unique(array_filter($list,static function($sku){return is_string($sku)&&preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku);}))),0,10);
}
/** Explicitly enabled discovery, never authorizes unlinked products. */
function ccds_cheapest_discovery_enabled() { return get_option('ccds_cheapest_auto_discover','no')==='yes'; }
function ccds_cheapest_queue_sku_allowed($sku,array $state) {
    if (in_array($sku,ccds_cheapest_auto_skus(),true)) return true;
    return ccds_cheapest_discovery_enabled() && in_array($sku,$state['discovered']??array(),true) && in_array($sku,$state['skus']??array(),true);
}
function ccds_cheapest_discover($run,array $explicit) {
    if (!ccds_cheapest_auto_enabled() || !ccds_cheapest_discovery_enabled() || !ccds_link_registry_table_exists()) return array();
    global $wpdb;
    $cat=ccds_catalog_active_run(); $daily=ccds_start_day_latest_ready();
    if ((int)($daily['id']??0)!==(int)$run || empty($cat['id']) || is_wp_error(ccds_start_day_ready_guard($daily)) || is_wp_error(ccds_catalog_commercial_snapshot_guard((int)$cat['id']))) return array();
    $ct=ccds_catalog_items_table();$dt=ccds_start_day_items_table();$lt=ccds_link_registry_table_name();
    $cursor=0;$candidates=array();$seen=0;
    // Rotate among approved products using a durable last-attempted marker across days.
    do {
        $batch=$wpdb->get_results($wpdb->prepare("SELECT l.id,l.deltron_sku,l.wc_product_id,c.record_json,d.record_json AS daily_json FROM {$lt} l INNER JOIN {$wpdb->posts} p ON p.ID=l.wc_product_id AND p.post_status='publish' INNER JOIN {$ct} c ON c.run_id=%d AND BINARY c.deltron_sku=BINARY l.deltron_sku INNER JOIN {$dt} d ON d.run_id=%d AND BINARY d.deltron_sku=BINARY l.deltron_sku WHERE l.link_status='active' AND l.id>%d ORDER BY l.id LIMIT 100",(int)$cat['id'],(int)$run,$cursor),ARRAY_A);
        if (!is_array($batch)||$wpdb->last_error!=='') return array();
        foreach ($batch as $r) {
            $cursor=(int)$r['id'];$seen++;$sku=$r['deltron_sku'];
            if (in_array($sku,$explicit,true)) continue;
            $c=json_decode($r['record_json'],true);$d=json_decode($r['daily_json'],true);
            if (!is_array($c)||!is_array($d)||($c['sku']??null)!==$sku||($d['sku']??null)!==$sku) continue;
            $p=ccds_cheapest_read((int)$r['wc_product_id'],$sku);
            if (!$p || $p['manual_price'] || $p['manual_stock']) continue;
            $own=ccds_promo_ownership_state($p,$p['ownership']);
            if (!$own['intact'] && !ccds_promo_native_expired($p,time())) continue;
            $owned=$own['owner']==='deltron_verified'||ccds_promo_native_expired($p,time());
            $promos=$c['promociones']??null;
            if (!$owned && (!is_array($promos)||!$promos||!ccds_promo_stock_coverage($p,$p['stock']??null))) continue;
            // Local hints only reduce calls; live engine revalidates every campaign.
            if (!$owned && function_exists('ccds_explorer_campaign')) {
                $policy=get_option('ccds_live_stock_policy',array());$name=$policy['warehouse']??'';$stock=$d['stock']['almacenes']??array();if (!is_array($stock)||empty($policy['enabled'])) continue;
                $reserve=max(0,(int)($policy['reserve']??0));
                if(ccds_stock_combined_policy($policy)){$warehouse='lima_combined';$ordinary=ccds_explorer_stock($stock,$warehouse);$combined=ccds_combined_stock($stock,null,$reserve);if($combined===null||$combined['quantity']<$p['stock'])continue;}
                else{$matches=array_values(array_filter($stock,static function($v)use($name){return is_array($v)&&($v['almacen_name']??null)===$name;}));if(count($matches)!==1||!is_string($matches[0]['almacen_id']??null))continue;$warehouse=$matches[0]['almacen_id'];$ordinary=ccds_explorer_stock($stock,$warehouse);if($ordinary['kind']!=='exact'||$ordinary['qty']-$reserve<$p['stock'])continue;}
                $possible=false;
                foreach ($promos as $promo) {
                    if (!is_array($promo)||!ccds_promo_id_valid($promo['promocion_id']??null)) continue;
                    $cache=array(); // only current catalog hints, never cached detail as an exclusion
                    $row=ccds_explorer_campaign($promo,is_array($cache)?$cache:array(),$sku,$warehouse,$ordinary,(float)$d['price'],$reserve,$stock);
                    if (!in_array($row['type'],array('hint_volume','volume','combined','other','inconsistent','incomplete'),true)&&!in_array($row['state'],array('excluded','conflict'),true)) {$possible=true;break;}
                }
                if (!$possible) continue;
            }
            $candidates[]=array('id'=>$cursor,'sku'=>$sku,'owned'=>$owned);
        }
    } while(count($batch)===100 && $seen<10000);
    if (count($batch)===100 && $seen>=10000) return array(); // protective scan ceiling, not daily SKU cap
    if ((int)(ccds_start_day_latest_ready()['id']??0)!==(int)$run||(int)(ccds_catalog_active_run()['id']??0)!==(int)$cat['id']) return array();
    $last=(int)get_option('ccds_cheapest_discovery_cursor',0);
    usort($candidates,static function($a,$b)use($last){return ($b['owned']<=>$a['owned'])?:((int)($a['id']<=$last)<=>(int)($b['id']<=$last))?:($a['id']<=>$b['id']);});
    $chosen=$candidates;
    if ($chosen) update_option('ccds_cheapest_discovery_cursor',(int)end($chosen)['id'],false);
    return array_column($chosen,'sku');
}
function ccds_cheapest_auto_enabled() {
    return ccds_promo_live_execution_available() && get_option('ccds_auto_sync_enabled')==='yes'
        && get_option('ccds_live_price_updates')==='yes' && (int)get_option('ccds_sync_paused',1)===0;
}
function ccds_cheapest_auto_allowed($sku) {
    if (!function_exists('doing_action') || !doing_action('ccds_cheapest_daily_pilot') || !ccds_cheapest_auto_enabled() || ($GLOBALS['ccds_cheapest_worker_sku']??null)!==$sku) return false;
    $state=get_option('ccds_cheapest_queue',array());
    return ($state['status']??'')==='running' && ($state['skus'][$state['next']]??null)===$sku && ccds_cheapest_queue_sku_allowed($sku,$state);
}
function ccds_cheapest_execution_authorized($sku) {
    return doing_action('ccds_cheapest_daily_pilot') ? ccds_cheapest_auto_allowed($sku) : current_user_can('manage_options');
}
function ccds_cheapest_auto_detail_allowed($id) {
    $sku=$GLOBALS['ccds_cheapest_worker_sku']??null;
    return is_string($sku) && ccds_cheapest_auto_allowed($sku) && in_array($id,$GLOBALS['ccds_cheapest_worker_ids']??array(),true);
}
function ccds_cheapest_global_allowed() {
    $sku=$GLOBALS['ccds_cheapest_worker_sku']??null;
    return is_string($sku) && ccds_cheapest_auto_allowed($sku);
}
function ccds_cheapest_global_key(array $ref) { return 'ccds_promo_index_'.(int)$ref['capture_id'].'_'.(int)$ref['catalog_id']; }
function ccds_cheapest_global_matches(array $index,$sku,array $ids) {
    $live=$index[$sku]??array();
    if (!is_array($live)) return false;
    sort($live,SORT_STRING);sort($ids,SORT_STRING);
    return $live===$ids;
}
function ccds_cheapest_global_list(array $ref) {
    if (!ccds_cheapest_global_allowed()) return new WP_Error('forbidden','Cola no autorizada.');
    $key=ccds_cheapest_global_key($ref); $cached=get_transient($key);
    if (is_array($cached) && isset($cached['index']) && is_array($cached['index'])) return $cached['index'];
    if (is_array($cached) && !empty($cached['fallback'])) return new WP_Error('promo_global_invalid','Listado global no verificable; usar listado por SKU.');
    $list=ccds_promo_probe('list','','');
    if (is_wp_error($list)) return $list;
    $index=$list['global_index']??null;
    if (!is_array($index)) { set_transient($key,array('fallback'=>true),3600); return new WP_Error('promo_global_invalid','Listado global incompleto o inválido; usar listado por SKU.'); }
    set_transient($key,array('index'=>$index),3600);
    return $index;
}
function ccds_cheapest_api_failure($error) {
    $code=$error->get_error_code();
    return array('status'=>in_array($code,array('quota_limit','quota_cooldown','quota_busy','promo_http_429','point_http_429','http_429'),true)?'waiting_quota':'held','writes'=>0,'message'=>$error->get_error_message(),'error_code'=>$code);
}
function ccds_cheapest_run($sku) {
    $held=static function($msg){return array('status'=>'held','writes'=>0,'message'=>$msg);};
    if (!ccds_promo_live_execution_available() || !ccds_cheapest_execution_authorized($sku) || (int)get_option('ccds_sync_paused',1)!==0 || get_option('ccds_live_price_updates')!=='yes') return $held('Gestión de ofertas no autorizada o sincronización pausada.');
    $ref=ccds_cheapest_reference($sku);
    if (is_wp_error($ref)) return $held($ref->get_error_message());
    $pre=ccds_promo_woo_preflight($sku); $current=isset($pre['product_id'])?ccds_cheapest_read((int)$pre['product_id'],$sku):null;
    if (!is_array($current) || !empty($current['manual_price']) || !empty($current['manual_stock']) || get_option('ccds_promo_pilot_pending_'.$current['product_id'],false)!==false) return $held('Producto protegido, no vinculado o escritura previa pendiente.');
    $own=ccds_promo_ownership_state($current,$current['ownership']);
    if (!$own['intact'] && !ccds_promo_native_expired($current,time())) return $held('Oferta externa o propiedad no verificable.');
    if ($current['manage_stock']!==true || $current['backorders']!=='no' || !is_int($current['stock'])) return $held('Inventario WooCommerce no verificable o permite pedidos sin stock.');
    if (!$ref['rows'] && $ref['promo']===null && $own['owner']==='none') return $held('Sin promociones; sincronización habitual.');
    $ids=array_column($ref['rows'],'id');
    $use_filtered=true;
    if (ccds_cheapest_auto_allowed($sku)) {
        $index=ccds_cheapest_global_list($ref);
        if (is_wp_error($index)) { if ($index->get_error_code()!=='promo_global_invalid') return ccds_cheapest_api_failure($index); }
        else {
            if (!ccds_cheapest_global_matches($index,$sku,$ids)) return $held('Campañas del catálogo y listado global no coinciden; revisar.');
            $use_filtered=false;
        }
        $GLOBALS['ccds_cheapest_worker_ids']=$ids;
    }
    if ($use_filtered) {
        $list=ccds_promo_probe('list','',$sku);
        if (is_wp_error($list)) return ccds_cheapest_api_failure($list);
        $live=array_column($list['sample'] ?? array(),'id');
        foreach ($list['sample']??array() as $r) if (($r['sku']??null)!==$sku) return $held('El listado actual no acredita el SKU solicitado.');
        sort($ids,SORT_STRING); sort($live,SORT_STRING);
        if ($ids!==$live || count($ids)!==($list['list_diagnostic']['rows'] ?? null) || count($ids)!==($list['list_diagnostic']['valid_ids'] ?? null)) return $held('Campañas del catálogo y listado actual no coinciden; revisar.');
    }
    $p=ccds_point_probe('price',$sku,'sku');
    if (is_wp_error($p)) return ccds_cheapest_api_failure($p);
    $point=$p['price_values'] ?? array();
    if (($point['sku'] ?? null)!==$sku || ($point['comparable'] ?? false)!==true || !ccds_promo_review_price_equal($ref['regular'],$point['price'] ?? null) || !(($ref['promo']===null && array_key_exists('price_promo',$point) && $point['price_promo']===null) || ccds_promo_review_price_equal($ref['promo'],$point['price_promo'] ?? null))) return $held('Precio general puntual y captura no concilian.');
    foreach (array('currency'=>'USD','tax_included'=>false,'has_promo'=>$ref['promo']!==null) as $k=>$v) if (($point[$k] ?? null)!==$v && !(($point[$k] ?? null)===null && in_array($k.': no informado.',$point['warnings'] ?? array(),true))) return $held('Campos fiscales contradictorios.');
    foreach ($point['warnings'] ?? array() as $warning) {
        if (in_array($warning,array('currency: no informado.','tax_included: no informado.','has_promo: no informado.'),true)) continue;
        if ($warning==='Promoción inconsistente; no utilizar como oferta.' && is_numeric($ref['promo']) && is_numeric($ref['regular']) && (float)$ref['promo']>=(float)$ref['regular'] && (($point['has_promo'] ?? true)===true)) continue;
        return $held('Advertencia comercial puntual no conciliada.');
    }
    $now=time(); $rows=array(); $policy=ccds_promo_cost_policy(); $observed=array();
    foreach ($ref['rows'] as $row) {
        $d=ccds_promo_probe('detail',$row['id']);
        if (is_wp_error($d)) return ccds_cheapest_api_failure($d);
        $detail=$d['detail_diagnostic']['detail'] ?? array();
        if (($detail['promocion_id'] ?? null)!==$row['id'] || ($detail['principal']['sku'] ?? null)!==$sku) return $held('Detalle de campaña no verificable.');
        $observed[]=$row['price']; $observed[]=$detail['precio_promocion']??null;
        $type=ccds_promo_review_type($detail); $expiry=ccds_promo_review_expiry($detail['fecha_fin'] ?? null,$now);
        if (in_array($type,array('combined','volume','other'),true) || $expiry==='expired') { $rows[]=array('id'=>$row['id'],'status'=>'ineligible'); continue; }
        if (!in_array($type,array('individual','individual_gift'),true) || $expiry!=='future') return $held('Tipo o vigencia de campaña no verificable.');
        $review=ccds_promo_review_local($detail);
        $q=$review['stock']['quantity'] ?? null;
        if (($review['sources']['ready']['id'] ?? null)!==$ref['capture_id'] || ($review['catalog']['run_id'] ?? null)!==$ref['catalog_id'] || !is_int($q)) return $held('Stock o captura de campaña no verificable.');
        if (!ccds_promo_stock_coverage($current,$q)) { $rows[]=array('id'=>$row['id'],'status'=>'ineligible'); continue; }
        $cost=ccds_promo_cost_reference($row['price'],$detail['precio_promocion']??null,$policy);
        if (!$cost['ok']) return $held($cost['reason']);
        $end=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$detail['fecha_fin'],new DateTimeZone('America/Lima'));
        $rows[]=array('id'=>$row['id'],'status'=>'verified','price'=>$cost['cost'],'cost_evidence'=>$cost,'quantity'=>$q,'end'=>$end->getTimestamp());
    }
    $pick=ccds_cheapest_campaign($ref['regular'],$rows,$current);
    if ($pick['state']==='hold') return $held($pick['reason']);
    $best=$pick['campaign'] ?? null;
    // Strict mode retains the old rule; max policy requires the general price to be explained by a known campaign, not necessarily the winner.
    if ($best && (($policy['mode']==='strict' && !ccds_promo_review_price_equal($best['price'],$ref['promo'])) || ($policy['mode']==='max' && !ccds_promo_general_explained($ref['promo'],$observed)))) return $held('Precio promocional general no explicado por las campañas actuales.');
    $id=$current['product_id']; $margin=ccds_resolve_product_margin((string)$id); $settings=get_option('ccds_commercial_settings',array());
    if (empty($margin['ok'])) return $held('Margen no válido.');
    $origin=$margin['origin'] ?? ''; $args=array($settings,$origin==='categoria'?$margin['rule']:null,$origin==='producto'?$margin['rule']:null,$origin==='marca'?$margin['rule']:null);
    $base=ccds_calculate_price_preview($ref['regular'],...$args); $sale=$best?ccds_calculate_price_preview($best['price'],...$args):null;
    if (empty($base['ok']) || ($best && empty($sale['ok']))) return $held('No se pudo calcular el precio de venta.');
    $end=$best?min($best['end'],(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('America/Lima'))->modify('tomorrow')->setTime(0,0)->getTimestamp()):null;
    $intent=ccds_cheapest_price_fields($current,$base['net'],$sale['net'] ?? null,max(1,min(100,(float)get_option('ccds_live_price_threshold',20))),$now,$best['id'] ?? null,$end);
    $result=ccds_cheapest_commit($sku,$current,$intent,$ref['fingerprint']);
    $result['commercial']=array('policy'=>$policy,'campaign'=>$best['id']??null,'cost_evidence'=>$best['cost_evidence']??null,'general'=>$ref['promo'],'regular'=>$ref['regular']);
    return $result;
}

/** Own expiry cleanup never touches a manually changed offer. No API. */
function ccds_cheapest_expire($id,$sku,$end,$retry=0) {
    if (!ccds_promo_live_execution_available() || !doing_action('ccds_cheapest_expiry')) return;
    $current=ccds_cheapest_read((int)$id,$sku); $r=$current['ownership'] ?? null;
    if (!$current || !is_array($r) || ($r['to'] ?? null)!==(int)$end || (int)$end>time() || !isset($r['base_regular']) || $current['manual_price'] || $current['manual_stock']) return;
    $owner=ccds_promo_ownership_state($current,$r);
    if ($owner['owner']!=='deltron_verified' && !ccds_promo_native_expired($current,time())) return;
    if (!ccds_promo_review_price_equal($current['active'],$current['regular']) && !ccds_promo_review_price_equal($current['active'],$current['sale'])) return;
    if (!is_numeric($r['base_regular']) || !is_finite((float)$r['base_regular']) || (float)$r['base_regular']<(float)$r['regular']) return;
    $base=number_format((float)$r['base_regular'],2,'.','');
    $intent=array('action'=>'withdraw','reason'=>'Vencimiento: restituir última referencia regular validada.','after'=>array('regular'=>$base,'sale'=>'','active'=>$base,'from'=>null,'to'=>null,'ownership'=>'','prior_offer'=>array('sale'=>$r['sale'],'base'=>$base,'expired_at'=>(int)$end)));
    $result=ccds_cheapest_commit($sku,$current,$intent,null,true);
    update_option('ccds_cheapest_last_expiry',array('sku'=>$sku,'at'=>time(),'result'=>$result),false);
    if (($result['message'] ?? '')==='Sincronización concurrente; revisar.' && (int)$retry<2) wp_schedule_single_event(time()+60,'ccds_cheapest_expiry',array((int)$id,$sku,(int)$end,(int)$retry+1));
}

function ccds_cheapest_commit($sku,array $current,array $intent,$fingerprint,$expiry=false) {
    $held=static function($msg){return array('status'=>'held','writes'=>0,'message'=>$msg);};
    if (!in_array($intent['action'] ?? '',array('apply','withdraw'),true)) return $held($intent['reason'] ?? 'Sin cambio.');
    if (!ccds_promo_live_execution_available() || ($expiry ? !doing_action('ccds_cheapest_expiry') : !ccds_cheapest_execution_authorized($sku))) return $held('Sin autorización.');
    $id=$current['product_id']; $lock=ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) return $held('Sincronización concurrente; revisar.');
    try {
        $read=static function() use($id,$sku){clean_post_cache($id); wp_cache_delete($id,'post_meta'); return ccds_cheapest_read($id,$sku);};
        $journal='ccds_promo_pilot_pending_'.$id;
        if (get_option($journal,false)!==false) return $held('Escritura anterior incierta; revisar.');
        $valid=static function() use($sku,$fingerprint,$expiry,$id){
            if (!ccds_promo_live_execution_available()) return false;
            if (!$expiry) {
                if (!ccds_cheapest_execution_authorized($sku) || (int)get_option('ccds_sync_paused',1)!==0 || get_option('ccds_live_price_updates')!=='yes') return false;
                $ref=ccds_cheapest_reference($sku);
                if (is_wp_error($ref) || !hash_equals($ref['fingerprint'],(string)$fingerprint)) return false;
            }
            $p=wc_get_product($id);
            return $p && $p->get_tax_status('edit')==='taxable' && ccds_api_tax_matches_simulator_policy($p->get_tax_class('edit'));
        };
        if (!$valid() || $read()!==$current) return $held('Producto, fiscalidad o referencias cambiaron.');
        if ($intent['action']==='apply') {
            $end=$intent['after']['to']; $args=array($id,$sku,$end);
            if ($end<=time() || (!wp_next_scheduled('ccds_cheapest_expiry',$args) && !wp_schedule_single_event($end,'ccds_cheapest_expiry',$args))) return $held('No se pudo programar la restauración de precio.');
        }
        $backup=static function() use($id,$sku){$n=ccds_capture_price_snapshot($id,'before_sync',$sku); return is_int($n)&&$n>0;};
        $write=static function($after) use($valid,$read,$current,$id,$journal,$sku){
            if (!$valid() || $read()!==$current || ($after['to']!==null && $after['to']<=time())) return false;
            $p=wc_get_product($id);
            if (!$p || !add_option($journal,array('sku'=>$sku,'time'=>time(),'before'=>$current),'','no')) return false;
            $p->set_regular_price($after['regular']); $p->set_sale_price($after['sale']); $p->set_date_on_sale_from($after['from']); $p->set_date_on_sale_to($after['to']); $p->set_price($after['active']);
            if ($after['ownership']==='') $p->delete_meta_data('_ccds_offer_ownership_v1'); else $p->update_meta_data('_ccds_offer_ownership_v1',$after['ownership']);
            if (($after['prior_offer'] ?? '')==='') $p->delete_meta_data('_ccds_previous_promo_v1'); else $p->update_meta_data('_ccds_previous_promo_v1',$after['prior_offer']);
            if ((int)$p->save()!==$id) return false;
            clean_post_cache($id); wc_delete_product_transients($id); return true;
        };
        $result=ccds_promo_execute_intent($intent,$current,$read,$backup,$write);
        if ($result['status']==='confirmed') { delete_option($journal); $result['prices']=array('regular'=>$intent['after']['regular'],'sale'=>$intent['after']['sale'],'active'=>$intent['after']['active']); }
        return $result;
    } finally {ccds_catalog_release_sync_lock($lock);}
}
add_action('ccds_cheapest_expiry','ccds_cheapest_expire',10,4);
// A historical reference is not a fallback acquisition price. Block buying a stale plugin-owned offer.
add_filter('woocommerce_is_purchasable',function($allowed,$product){
    if (!$allowed || !is_object($product)) return $allowed;
    $r=$product->get_meta('_ccds_offer_ownership_v1',true);
    if (is_array($r) && isset($r['base_regular'],$r['to']) && (!ccds_promo_live_execution_available() || (int)$r['to']<=time())) return false;
    return $allowed;
},20,2);

/** General daily queue in authorized installation. Never treats a local candidate as an approved supplier offer. */
function ccds_cheapest_queue_next($state,$delay=60) {
    if (!ccds_cheapest_auto_enabled() || ($state['status']??'')!=='queued') return;
    $sku=$state['skus'][$state['next']]??null;
    if (!$sku) return;
    $args=array($sku,(int)$state['run']);
    $when=max(time()+$delay,(int)($state['not_before']??0));
    if (!wp_next_scheduled('ccds_cheapest_daily_pilot',$args)) wp_schedule_single_event($when,'ccds_cheapest_daily_pilot',$args);
}
function ccds_cheapest_schedule_daily($daily_run_id) {
    if (!ccds_cheapest_auto_enabled() || (!ccds_cheapest_auto_skus() && !ccds_cheapest_discovery_enabled())) return;
    $daily=ccds_start_day_latest_ready();
    if ((int)($daily['id']??0)!==(int)$daily_run_id || is_wp_error(ccds_start_day_ready_guard($daily))) return;
    $lock=ccds_catalog_acquire_sync_lock(); if (is_wp_error($lock)) return;
    try {
        $state=get_option('ccds_cheapest_queue',array());
        if ((int)($state['run']??0)!==(int)$daily_run_id) {
            if (isset($state['run'])) {
                update_option('ccds_cheapest_previous_queue',array('run'=>(int)$state['run'],'status'=>$state['status']??'unknown','total'=>count($state['skus']??array()),'processed'=>(int)($state['next']??0),'waiting'=>$state['waiting']??''),false);
            }
            $skus=ccds_cheapest_auto_skus();
            // Do not replay the old single-SKU pilot when upgrading during the same capture.
            if ((int)get_option('ccds_cheapest_last_run',0)===(int)$daily_run_id) $skus=array_values(array_diff($skus,array(get_option('ccds_cheapest_auto_sku',''))));
            $discovered=ccds_cheapest_discover($daily_run_id,$skus);
            $skus=array_values(array_unique(array_merge($skus,$discovered)));
            $state=array('run'=>(int)$daily_run_id,'skus'=>$skus,'discovered'=>$discovered,'next'=>0,'status'=>$skus?'queued':'completed','not_before'=>time()+60,'results'=>array());
            update_option('ccds_cheapest_queue',$state,false);
            if (get_option('ccds_cheapest_queue')!==$state) return;
        }
        ccds_cheapest_queue_next($state);
    } finally { ccds_catalog_release_sync_lock($lock); }
}
function ccds_cheapest_resume_daily($daily_run_id) { ccds_cheapest_schedule_daily($daily_run_id); }
add_action('ccds_cheapest_daily_pilot',function($sku,$run){
    if (!ccds_cheapest_auto_enabled()) return;
    $daily=ccds_start_day_latest_ready();
    if ((int)($daily['id']??0)!==(int)$run || is_wp_error(ccds_start_day_ready_guard($daily))) return;
    $lock=ccds_catalog_acquire_sync_lock(); if (is_wp_error($lock)) return; // Recovery requeues pending work.
    try {
        $state=get_option('ccds_cheapest_queue',array());
        if ((int)($state['run']??0)!==(int)$run || ($state['status']??'')!=='queued' || ($state['skus'][$state['next']]??null)!==$sku) return;
        if ((int)($state['not_before']??0)>time()) { ccds_cheapest_queue_next($state); return; }
        if (!ccds_cheapest_queue_sku_allowed($sku,$state)) {
            $state['results'][$sku]=array('status'=>'disabled','message'=>'Autorización retirada.'); $state['next']++;
            $state['status']=$state['next']>=count($state['skus'])?'completed':'queued';
            update_option('ccds_cheapest_queue',$state,false); ccds_cheapest_queue_next($state); return;
        }
        foreach (array('promotion_detail','price') as $endpoint) {
            $guard=ccds_api_guard_check($endpoint);
            if (is_wp_error($guard)) {
                $state['not_before']=time()+10*60; $state['waiting']=$guard->get_error_code();
                update_option('ccds_cheapest_queue',$state,false); ccds_cheapest_queue_next($state); return;
            }
        }
        // Reserve this SKU durably; an interrupted write must never be retried blindly.
        $state['status']='running'; unset($state['waiting']);
        update_option('ccds_cheapest_queue',$state,false);
        if (get_option('ccds_cheapest_queue')!==$state) return;
    } finally { ccds_catalog_release_sync_lock($lock); }
    $started=microtime(true); $GLOBALS['ccds_cheapest_worker_sku']=$sku;
    try { $result=ccds_cheapest_run($sku); }
    catch (Throwable $e) { $result=array('status'=>'uncertain','writes'=>0,'message'=>'Ejecución interrumpida; revisar producto, historial y diario antes de repetir.'); }
    finally { unset($GLOBALS['ccds_cheapest_worker_sku'],$GLOBALS['ccds_cheapest_worker_ids']); }
    $latest=get_option('ccds_cheapest_queue',array());
    if ($latest!==$state) return;
    if (($result['status']??'')==='waiting_quota') {
        $state['status']='queued'; $state['not_before']=time()+10*60; $state['waiting']=$result['message'];
        update_option('ccds_cheapest_queue',$state,false); ccds_cheapest_queue_next($state); return;
    }
    $state['results'][$sku]=$result; $state['next']++;
    $state['status']=$state['next']>=count($state['skus'])?'completed':'queued';
    $state['not_before']=time()+120;
    update_option('ccds_cheapest_queue',$state,false);
    update_option('ccds_cheapest_last_auto',array('sku'=>$sku,'run'=>(int)$run,'at'=>time(),'result'=>$result),false);
    $cat=ccds_catalog_active_run();
    ccds_catalog_record_auto_execution('promotions',(int)($cat['id']??0),($result['status']??'')==='confirmed'?'batch_processed':'held',$started,array('daily_run_id'=>(int)$run,'updated'=>(int)(($result['status']??'')==='confirmed'),'review'=>(int)(($result['status']??'')!=='confirmed')));
    ccds_cheapest_queue_next($state);
},10,2);
