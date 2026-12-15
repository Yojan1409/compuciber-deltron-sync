<?php
/** Ejecutor de ofertas con autorización administrativa por instalación. */
if (!defined('ABSPATH')) { exit; }

/** Plan de escritura, sin aceptar precios de formularios ni alterar inventario. */
function ccds_promo_write_intent(array $state, array $current, $record, array $terms, $now) {
    $deny = static function ($reason) { return array('action'=>'hold','reason'=>$reason); };
    $ownership = ccds_promo_ownership_state($current,$record);
    $state['owner']=$ownership['owner']; $state['ownership_intact']=$ownership['intact'];
    $plan=ccds_promo_lifecycle_plan($state);
    if ($plan['action']==='keep' && !ccds_promo_stock_coverage($current,$state['quantity'] ?? null)) {
        return $deny('Oferta propia con cobertura de inventario no verificada: requiere revisión.');
    }
    if (!in_array($plan['action'],array('apply','withdraw'),true)) { return $plan; }
    if (($terms['execution_confirmed'] ?? null) !== true) { return $deny('Ejecución no autorizada.'); }
    if ($plan['action']==='withdraw') {
        if (!ccds_promo_review_price_equal($current['active'] ?? null,$current['sale'] ?? null)
            && !ccds_promo_review_price_equal($current['active'] ?? null,$current['regular'] ?? null)) {
            return $deny('Precio activo modificado externamente; revisar antes de retirar.');
        }
        return array('action'=>'withdraw','reason'=>$plan['reason'],'after'=>array('sale'=>'','from'=>null,'to'=>null,'active'=>(string)$current['regular'],'ownership'=>''));
    }
    $end=$terms['expires_at'] ?? null;
    $campaign=$terms['campaign_id'] ?? null;
    if (!is_int($now) || !is_int($end) || $end <= $now || !ccds_promo_id_valid($campaign)
        || !is_int($current['product_id'] ?? null) || $current['product_id'] < 1
        || !is_string($current['sku'] ?? null) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$current['sku'])
        || !ccds_promo_review_price_equal($current['regular'] ?? null,$state['regular_net'] ?? null)
        || !ccds_promo_review_price_equal($current['active'] ?? null,$current['regular'] ?? null)) {
        return $deny('Identidad, precio actual o vencimiento no verificable.');
    }
    // Una oferta WooCommerce afecta todas las unidades, no solo una cuota promocional.
    if (!ccds_promo_stock_coverage($current,$state['quantity'] ?? null)) {
        return $deny('Inventario local no cubierto por la promoción; no reducir stock ni vender unidades sin descuento del proveedor.');
    }
    $sale=number_format((float)$state['sale_net'],2,'.','');
    $record=array('version'=>1,'product_id'=>$current['product_id'],'sku'=>$current['sku'],'campaign_id'=>$campaign,
        'regular'=>(string)$current['regular'],'sale'=>$sale,'from'=>null,'to'=>$end);
    return array('action'=>'apply','reason'=>$plan['reason'],'after'=>array('sale'=>$sale,'from'=>null,'to'=>$end,'active'=>$sale,'ownership'=>$record));
}

/** Shared execution sequence: backup first, compare again, write once, verify. No blind rollback on uncertainty. */
function ccds_promo_execute_intent(array $intent, array $expected, callable $read, callable $backup, callable $write) {
    if (!in_array($intent['action'] ?? '',array('apply','withdraw'),true) || !isset($intent['after'])) {
        return array('status'=>'held','writes'=>0,'message'=>$intent['reason'] ?? 'No autorizado.');
    }
    $stage='read'; $attempted=0;
    try {
        if ($read() !== $expected) { return array('status'=>'held','writes'=>0,'message'=>'El producto cambió antes de ejecutar.'); }
        $stage='backup';
        if ($backup() !== true) { return array('status'=>'held','writes'=>0,'message'=>'No se confirmó copia previa.'); }
        $stage='recheck';
        if ($read() !== $expected) { return array('status'=>'held','writes'=>0,'message'=>'El producto cambió después de la copia.'); }
        $stage='write'; $attempted=1;
        if ($write($intent['after']) !== true) { throw new RuntimeException('Guardado no confirmado.'); }
        $stage='verify';
        $after=$read();
        $desired=array_replace($expected,$intent['after']);
        if (is_array($after)) { foreach (array('regular','sale','active') as $key) {
            if (ccds_promo_review_price_equal($after[$key] ?? null,$desired[$key] ?? null)) { $after[$key]=$desired[$key]; }
        } }
        if ($after !== $desired) { throw new RuntimeException('Lectura posterior diferente.'); }
        return array('status'=>'confirmed','writes'=>1,'message'=>'Escritura y lectura posterior coinciden.');
    } catch (Throwable $e) {
        return array('status'=>$attempted ? 'review' : 'held','writes'=>$attempted,
            'message'=>'Etapa '.$stage.': resultado no confirmado. No repetir automáticamente; conservar copia y revisar.');
    }
}

/** Explicit administrator authorization bound to this WordPress installation. */
function ccds_promo_installation_id() {
    if (!function_exists('home_url') || !function_exists('site_url') || !function_exists('get_current_blog_id')) return '';
    $home=rtrim(home_url('/'),'/'); $site=rtrim(site_url('/'),'/');
    $blog=(int)get_current_blog_id();
    if ($blog<1 || !in_array(parse_url($home,PHP_URL_SCHEME),array('http','https'),true) || !parse_url($home,PHP_URL_HOST)
        || !in_array(parse_url($site,PHP_URL_SCHEME),array('http','https'),true) || !parse_url($site,PHP_URL_HOST)) return '';
    return hash('sha256',$home.'|'.$site.'|'.$blog);
}
function ccds_promo_admin_enabled() {
    $site=ccds_promo_installation_id();
    if ($site==='' || !function_exists('get_option')) return false;
    $grant=get_option('ccds_promo_admin_grant_v2',array());
    return is_array($grant) && is_string($grant['site']??null) && hash_equals($site,$grant['site'])
        && is_int($grant['user']??null) && $grant['user']>0 && is_int($grant['time']??null) && $grant['time']>0;
}
/** All installations require a fresh local administrator grant; server veto remains supported. */
function ccds_promo_live_execution_available() {
    if (defined('CCDS_PROMO_ISOLATED_PILOT') && CCDS_PROMO_ISOLATED_PILOT !== true) return false;
    return ccds_promo_admin_enabled();
}
function ccds_promo_woo_read($id,$sku) {
    if (!function_exists('wc_get_product') || !function_exists('ccds_inspect_product_identity')
        || !is_int($id) || $id < 1 || !is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)) { return null; }
    $p=wc_get_product($id);
    if (!$p || !$p->is_type('simple') || $p->get_status() !== 'publish' || ccds_inspect_product_identity($id,$sku) !== 'matched') { return null; }
    $from=$p->get_date_on_sale_from('edit'); $to=$p->get_date_on_sale_to('edit');
    $stock=$p->get_stock_quantity('edit');
    return array('product_id'=>(int)$id,'sku'=>$sku,'regular'=>(string)$p->get_regular_price('edit'),
        'sale'=>(string)$p->get_sale_price('edit'),'active'=>(string)$p->get_price('edit'),
        'from'=>$from ? $from->getTimestamp() : null,'to'=>$to ? $to->getTimestamp() : null,
        'stock'=>is_numeric($stock) && is_finite((float)$stock) && (float)$stock >= 0 && floor((float)$stock)===(float)$stock ? (int)$stock : null,
        'manage_stock'=>$p->get_manage_stock('edit')===true,'backorders'=>$p->get_backorders('edit'),
        'manual_price'=>$p->get_meta('_ccds_keep_manual_price',true)==='yes',
        'manual_stock'=>$p->get_meta('_ccds_keep_manual_stock',true)==='yes',
        'ownership'=>$p->get_meta('_ccds_offer_ownership_v1',true));
}

/** Recognize a fully cleared native expiration; only explicit cleanup may remove the stale ownership marker. */
function ccds_promo_native_expired(array $current,$now) {
    $r=$current['ownership'] ?? null;
    if (!is_array($r) || !is_int($r['to'] ?? null) || $r['to']>$now || ($current['sale'] ?? null)!==''
        || ($current['from'] ?? null)!==null || ($current['to'] ?? null)!==null
        || !ccds_promo_review_price_equal($current['active'] ?? null,$current['regular'] ?? null)) {return false;}
    $prior=array_replace($current,array('sale'=>$r['sale'] ?? null,'from'=>$r['from'] ?? null,'to'=>$r['to']));
    return ccds_promo_ownership_state($prior,$r)['owner']==='deltron_verified';
}

/** Local adapter check: reads the same state a future writer would read. No API or writes. */
function ccds_promo_woo_preflight($sku) {
    $out=array('sku'=>$sku,'state'=>null,'checks'=>array(),'message'=>'SKU no válido o WooCommerce no disponible.');
    if (!is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)
        || !function_exists('wc_get_product') || !function_exists('ccds_find_deltron_linked_product_ids')) { return $out; }
    $ids=ccds_find_deltron_linked_product_ids($sku);
    if (!is_array($ids) || count($ids)!==1 || (int)reset($ids)<1) {
        $out['message']='No existe una vinculación única verificable.'; return $out;
    }
    $id=(int)reset($ids);
    $out['product_id']=$id;
    try { $current=ccds_promo_woo_read($id,$sku); }
    catch (Throwable $e) { $out['message']='No se pudo leer el producto de forma verificable.'; return $out; }
    if ($current===null) { $out['message']='Producto no publicado, no simple o vínculo sin aprobación activa.'; return $out; }
    $ownership=ccds_promo_ownership_state($current,$current['ownership']);
    $out['state']=$current;
    $out['owner']=$ownership['owner'];
    $out['checks']=array(
        'Producto simple, publicado y vínculo activo'=>true,
        'Precio regular positivo y verificable'=>is_numeric($current['regular']) && is_finite((float)$current['regular']) && (float)$current['regular']>0,
        'Oferta ausente o propiedad verificable'=>$ownership['intact'],
        'Sin protección manual de precio'=>!$current['manual_price'],
        'Sin protección manual de inventario'=>!$current['manual_stock'],
        'Gestión de inventario activa y sin permitir pedidos sin stock'=> $current['manage_stock'] && $current['backorders']==='no',
        'Cantidad local exacta y positiva'=>is_int($current['stock']) && $current['stock']>0,
        'Tabla de copias de precio disponible'=>function_exists('ccds_price_history_ready') && ccds_price_history_ready(),
        'Gestión de ofertas autorizada'=>ccds_promo_live_execution_available()
    );
    $out['message']='Lectura del adaptador confirmada. No se comprueba una campaña ni se autoriza una oferta.';
    return $out;
}

/** Piloto manual, nunca desde cron ni con estado ficticio en WooCommerce. */
function ccds_promo_woo_execute($id,$sku,array $state,array $terms) {
    if (($terms['pilot'] ?? null)!==true || !ccds_promo_live_execution_available() || !current_user_can('manage_options')
        || (int)get_option('ccds_sync_paused',1)!==0 || get_option('ccds_live_price_updates')!=='yes') {
        return array('status'=>'held','writes'=>0,'message'=>'Escritura real bloqueada por política.');
    }
    $lock=ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { return array('status'=>'held','writes'=>0,'message'=>'Otra sincronización está en curso.'); }
    try {
        $withdraw=($terms['pilot_withdraw'] ?? null)===true;
        $ref=$withdraw?null:ccds_promo_daily_reference($sku);
        if (!$withdraw && (is_wp_error($ref) || !hash_equals($ref['fingerprint'],(string)($terms['reference_fingerprint'] ?? '')))) { return array('status'=>'held','writes'=>0,'message'=>'La captura o reglas comerciales cambiaron antes de escribir.'); }
        $read=static function () use ($id,$sku) {
            clean_post_cache($id); wp_cache_delete($id,'post_meta');
            return ccds_promo_woo_read($id,$sku);
        };
        $current=$read();
        if (!$current || $current['manual_price'] || $current['manual_stock']) { return array('status'=>'held','writes'=>0,'message'=>'Producto protegido o no verificable.'); }
        if ($withdraw) {
            $owned=ccds_promo_ownership_state($current,$current['ownership']);
            if (!ccds_promo_native_expired($current,time()) && ($owned['owner']!=='deltron_verified' || !$owned['intact'] || (!ccds_promo_review_price_equal($current['active'],$current['sale']) && !ccds_promo_review_price_equal($current['active'],$current['regular'])))) {
                return array('status'=>'held','writes'=>0,'message'=>'Oferta propia no verificable; no retirar.');
            }
            $terms['campaign_id']=$current['ownership']['campaign_id'];
            $base=$current['ownership']['base_regular'] ?? $current['regular'];
            if (!is_numeric($base) || !is_finite((float)$base) || (float)$base < (float)$current['regular']) return array('status'=>'held','writes'=>0,'message'=>'Referencia regular inválida.');
            $intent=array('action'=>'withdraw','reason'=>'Retirada manual del piloto propio o limpieza de marca tras vencimiento nativo.','after'=>array('regular'=>(string)$base,'sale'=>'','from'=>null,'to'=>null,'active'=>(string)$base,'ownership'=>''));
        } else {
            $p=wc_get_product($id);
            if (!$p || $p->get_tax_status('edit')!=='taxable' || !ccds_api_tax_matches_simulator_policy($p->get_tax_class('edit'))) {return array('status'=>'held','writes'=>0,'message'=>'Fiscalidad actual no compatible.');}
            // This route never withdraws or replaces an existing sale using stale upstream evidence.
            if (ccds_promo_ownership_state($current,$current['ownership'])['owner']!=='none') {return array('status'=>'held','writes'=>0,'message'=>'El producto adquirió una oferta; conservar.');}
            $intent=ccds_promo_write_intent($state,$current,$current['ownership'],$terms,time());
        }
        $journal='ccds_promo_pilot_pending_'.$id;
        if (get_option($journal,false)!==false) { return array('status'=>'review','writes'=>0,'message'=>'Existe una ejecución pendiente de revisión; no repetir.'); }
        $backup=static function () use ($id,$sku) { $copy=ccds_capture_price_snapshot($id,'before_sync',$sku); return is_int($copy) && $copy > 0; };
        $write=static function ($after) use ($id,$sku,$terms,$journal,$withdraw,$current,$read) {
            if (!ccds_promo_live_execution_available() || (int)get_option('ccds_sync_paused',1)!==0 || get_option('ccds_live_price_updates')!=='yes') { return false; }
             $ref=$withdraw?null:ccds_promo_daily_reference($sku);
            if (!$withdraw && (is_wp_error($ref) || !hash_equals($ref['fingerprint'],(string)$terms['reference_fingerprint']) || ($after['to']!==null && $after['to']<=time()))) { return false; }
            if ($read()!==$current) {return false;}
            $p=wc_get_product($id);
            if (!$p || (!$withdraw && ($p->get_tax_status('edit')!=='taxable' || !ccds_api_tax_matches_simulator_policy($p->get_tax_class('edit')))) || !add_option($journal,array('sku'=>$sku,'time'=>time(),'campaign'=>$terms['campaign_id']),'','no')) { return false; }
            if (isset($after['regular'])) $p->set_regular_price($after['regular']);
            $p->set_sale_price($after['sale']); $p->set_date_on_sale_from($after['from']); $p->set_date_on_sale_to($after['to']);
            $p->set_price($after['active']);
            if ($after['ownership']==='') { $p->delete_meta_data('_ccds_offer_ownership_v1'); }
            else { $p->update_meta_data('_ccds_offer_ownership_v1',$after['ownership']); }
            if ((int)$p->save()!==(int)$id) { return false; }
            clean_post_cache($id); wc_delete_product_transients($id);
            return true;
        };
        $result=ccds_promo_execute_intent($intent,$current,$read,$backup,$write);
        if ($result['status']==='confirmed') { delete_option($journal); }
        return $result;
    } finally { ccds_catalog_release_sync_lock($lock); }
}

/** Fixture de memoria: mismo intent y secuencia, sin API, WP ni datos comerciales reales. */
function ccds_promo_executor_examples() {
    $now=1700000000; $base=array('identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,
        'capture_valid'=>true,'details_fresh'=>true,'rules_confirmed'=>true,'timezone_confirmed'=>true,'campaign_status'=>'active',
        'type'=>'individual','campaign_count'=>1,'same_id_prices_match'=>true,'point_price_match'=>true,'quantity'=>3,
        'sale_net'=>90,'regular_net'=>100,'commercial_controls'=>true,'same_campaign_and_terms'=>true);
    $original=array('product_id'=>1,'sku'=>'TEST1','regular'=>'100.00','sale'=>'','from'=>null,'to'=>null,'active'=>'100.00','stock'=>2,'manage_stock'=>true,'backorders'=>'no','ownership'=>'');
    $terms=array('campaign_id'=>'#TEST1','expires_at'=>$now+3600,'execution_confirmed'=>true);
    $first=ccds_promo_write_intent($base,$original,'',$terms,$now);
    $owned=array_replace($original,$first['after']);
    $cases=array(
        'Aplicación individual'=>array($base,$original,$terms,true,false,false),
        'Oferta propia vigente'=>array($base,$owned,$terms,true,false,false),
        'Retirada por vencimiento confirmado'=>array(array_replace($base,array('campaign_status'=>'expired')),$owned,$terms,true,false,false),
        'Retirada por stock cero confirmado'=>array(array_replace($base,array('quantity'=>0)),$owned,$terms,true,false,false),
        'Oferta manual'=>array($base,array_replace($original,array('sale'=>'95.00','active'=>'95.00')),$terms,true,false,false),
        'Edición externa'=>array($base,array_replace($owned,array('sale'=>'91.00')),$terms,true,false,false),
        'Diferencia de precios'=>array(array_replace($base,array('same_id_prices_match'=>false)),$original,$terms,true,false,false),
        'Campañas múltiples'=>array(array_replace($base,array('campaign_count'=>2)),$original,$terms,true,false,false),
        'Stock local supera cuota promocional'=>array($base,array_replace($original,array('stock'=>4)),$terms,true,false,false),
        'Contrato no confirmado'=>array(array_replace($base,array('rules_confirmed'=>false)),$original,$terms,true,false,false),
        'Sin autorización'=>array($base,$original,array_replace($terms,array('execution_confirmed'=>false)),true,false,false),
        'Copia previa fallida'=>array($base,$original,$terms,false,false,false),
        'Cambio concurrente antes de escribir'=>array($base,$original,$terms,true,true,false),
        'Guardado incierto'=>array($base,$original,$terms,true,false,true),
        'Respuesta API no verificable'=>array(array_replace($base,array('details_fresh'=>false)),$owned,$terms,true,false,false),
    );
    $rows=array();
    foreach ($cases as $name=>$case) {
        [$state,$current,$t,$backup_ok,$race,$fail]=$case;
        $intent=ccds_promo_write_intent($state,$current,$current['ownership'],$t,$now);
        $memory=$current; $copies=0; $writes=0;
        $result=ccds_promo_execute_intent($intent,$current,
            static function () use (&$memory) { return $memory; },
            static function () use (&$copies,&$memory,$backup_ok,$race) { if (!$backup_ok) return false; $copies++; if ($race) $memory['stock']--; return true; },
            static function ($after) use (&$memory,&$writes,$fail) { $writes++; if ($fail) return false; $memory=array_replace($memory,$after); return true; });
        $rows[$name]=array('action'=>$intent['action'],'status'=>$result['status'],'copies'=>$copies,'writes'=>$writes,
            'sale'=>$memory['sale'],'ownership'=>is_array($memory['ownership']),'message'=>$result['message']);
    }
    return $rows;
}
