<?php
/** Evaluacion comercial de solo lectura. Nunca autoriza ni aplica ofertas. */
if (!defined('ABSPATH')) { exit; }

require_once dirname(__DIR__).'/catalog/stock-commercial.php';
function ccds_promo_review_price_equal($a, $b) {
    return is_numeric($a) && is_numeric($b)
        && is_finite((float) $a) && is_finite((float) $b)
        && abs((float) $a - (float) $b) < 0.000001;
}

/** Commercial cost policy. A reference is not a supplier billing confirmation. */
function ccds_promo_cost_policy() {
    $raw=function_exists('get_option') ? get_option('ccds_promo_cost_policy_v1',array('mode'=>'max','limit'=>5)) : array('mode'=>'strict','limit'=>5);
    $mode=is_array($raw)?($raw['mode']??'strict'):'strict';
    $limit=is_array($raw)?($raw['limit']??5):5;
    if (!in_array($mode,array('strict','max'),true) || !is_numeric($limit) || !is_finite((float)$limit) || (float)$limit<0 || (float)$limit>20) return array('mode'=>'strict','limit'=>5.0);
    return array('mode'=>$mode,'limit'=>(float)$limit);
}
function ccds_promo_cost_reference($catalog,$detail,$policy=null) {
    $policy=$policy??ccds_promo_cost_policy();
    foreach (array($catalog,$detail) as $n) if (!is_numeric($n)||!is_finite((float)$n)||(float)$n<=0) return array('ok'=>false,'reason'=>'Costo ausente o inválido.');
    $a=(float)$catalog;$b=(float)$detail;$pct=100*abs($a-$b)/min($a,$b);
    if (ccds_promo_review_price_equal($a,$b)) return array('ok'=>true,'cost'=>max($a,$b),'difference_pct'=>$pct,'mode'=>'match','catalog'=>$a,'detail'=>$b);
    if (($policy['mode']??'')!=='max' || !is_numeric($policy['limit']??null) || !is_finite((float)$policy['limit']) || (float)$policy['limit']<0 || (float)$policy['limit']>20 || $pct>(float)$policy['limit']) return array('ok'=>false,'difference_pct'=>$pct,'reason'=>'Diferencia entre costos fuera de política; revisar.');
    return array('ok'=>true,'cost'=>max($a,$b),'difference_pct'=>$pct,'mode'=>'max','catalog'=>$a,'detail'=>$b);
}
/** General price is SKU-level, not campaign-specific. Only use it as corroboration of an observed amount. */
function ccds_promo_general_explained($general,array $amounts) {
    if (!is_numeric($general)||!is_finite((float)$general)||(float)$general<=0) return false;
    foreach ($amounts as $amount) if (ccds_promo_review_price_equal($general,$amount)) return true;
    return false;
}

/** Solo se reconoce la estructura individual documentada. */
function ccds_promo_review_type($detail) {
    $main = $detail['principal'] ?? null;
    $items = $detail['items'] ?? null;
    if (!is_array($main) || !is_array($items)
        || !is_int($detail['items_total'] ?? null)
        || $detail['items_total'] !== count($items)
        || !$items || !is_string($main['sku'] ?? null)
        || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $main['sku'])
        || !is_numeric($main['cantidad'] ?? null)
        || !is_finite((float) $main['cantidad'])
        || (float) $main['cantidad'] <= 0) {
        return 'incomplete';
    }
    if (count($items) !== 1) {
        if ((float)$main['cantidad']!==1.0) return 'volume';
        $principal=array(); $gifts=0;
        foreach($items as $line){
            if(!is_array($line))return 'combined';
            if(($line['tipo_item']??null)==='MPIT000001'&&($line['tipo_item_descripcion']??null)==='PRINCIPAL'){$principal[]=$line;continue;}
            if(!in_array(strtoupper(trim((string)($line['tipo_item_descripcion']??''))),array('REGALO','OBSEQUIO'),true)||!is_string($line['sku']??null)||$line['sku']===''||$line['sku']===$main['sku']||!is_numeric($line['cantidad']??null)||(float)$line['cantidad']<=0||floor((float)$line['cantidad'])!==(float)$line['cantidad']||!ccds_promo_review_price_equal($line['precio_unitario']??null,0))return 'combined';
            $gifts++;
        }
        if(count($principal)!==1||!$gifts)return 'combined';
        $only=$detail;$only['items']=$principal;$only['items_total']=1;
        return ccds_promo_review_type($only)==='individual'?'individual_gift':'combined';
    }
    $line = reset($items);
    if (!is_array($line) || !is_numeric($line['cantidad'] ?? null)
        || !is_finite((float) $line['cantidad'])
        || (float) $line['cantidad'] <= 0) { return 'incomplete'; }
    if ((float) $main['cantidad'] !== 1.0 || (float) $line['cantidad'] !== 1.0) {
        return 'volume';
    }
    if (($line['sku'] ?? null) !== $main['sku']
        || ($line['tipo_item'] ?? null) !== 'MPIT000001'
        || ($line['tipo_item_descripcion'] ?? null) !== 'PRINCIPAL') {
        return 'other';
    }
    if (!is_numeric($detail['precio_promocion'] ?? null)
        || !is_finite((float) $detail['precio_promocion'])
        || (float) $detail['precio_promocion'] <= 0
        || !ccds_promo_review_price_equal($detail['precio_promocion'], $line['precio_unitario'] ?? null)) {
        return 'inconsistent';
    }
    return 'individual';
}

/** Lima is provisional for display only, never an authorization. */
function ccds_promo_review_expiry($value, $now = null) {
    if (!is_string($value)) { return 'invalid'; }
    $tz = new DateTimeZone('America/Lima');
    $end = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $tz);
    if (!$end || $end->format('Y-m-d H:i:s') !== $value) { return 'invalid'; }
    return $end->getTimestamp() > ($now ?? time()) ? 'future' : 'expired';
}

/** Match the configured warehouse via the daily warehouse ID, not a promo label. */
function ccds_promo_review_stock($detail, $item, $policy) {
    if (!is_array($policy) || empty($policy['enabled']) || empty($policy['warehouse'])) {
        return array('quantity'=>null, 'message'=>'Stock no autorizado o almacen no seleccionado.');
    }
    $ordinary = $item['stock']['almacenes'] ?? null;
    $promo = $detail['stock_promocion'] ?? null;
    if (!is_array($ordinary) || !is_array($promo)
        || ($detail['stock_promocion_total'] ?? null) !== count($promo)) {
        return array('quantity'=>null, 'message'=>'Lista de almacenes incompleta o ausente.');
    }
    if(ccds_stock_combined_policy($policy)){
        $v=ccds_combined_stock($ordinary,$promo,$policy['reserve']??10);
        return array('quantity'=>$v['quantity']??null,'message'=>$v===null?'Faltan datos verificables de Lima combinada':('Lima combinada: cobertura por almacén; reserva total '.(int)$policy['reserve'].($v['lower']?' (límite inferior conservador)':'').'. Solo campañas individuales compatibles.'));
    }
    $name = (string) $policy['warehouse'];
    $matches = array_values(array_filter($ordinary, static function ($row) use ($name) {
        return is_array($row) && ($row['almacen_name'] ?? null) === $name;
    }));
    if (count($matches) !== 1 || !is_string($matches[0]['almacen_id'] ?? null)
        || $matches[0]['almacen_id'] === '') {
        return array('quantity'=>null, 'message'=>'No se pudo identificar el almacen autorizado.');
    }
    $id = $matches[0]['almacen_id'];
    $matches_promo = array_values(array_filter($promo, static function ($row) use ($id) {
        return is_array($row) && ($row['almacen_id'] ?? null) === $id;
    }));
    if (count($matches_promo) !== 1) {
        return array('quantity'=>null, 'message'=>'Almacen promocional ausente o duplicado.');
    }
    $reserve = $policy['reserve'] ?? 0;
    if ((!is_int($reserve) && (!is_string($reserve) || !ctype_digit($reserve))) || (float)$reserve < 0 || (float)$reserve > 1000000) {
        return array('quantity'=>null, 'message'=>'Reserva de seguridad no valida.');
    }
    $quantities = array();
    foreach (array($matches[0], $matches_promo[0]) as $row) {
        if (($row['hay_mas'] ?? null) !== false || !is_int($row['cantidad'] ?? null) || $row['cantidad'] < 0) {
            return array('quantity'=>null, 'message'=>'Stock aproximado, ausente o incompatible; no utilizar como cantidad exacta.');
        }
        $quantities[] = $row['cantidad'];
    }
    $quantity = max(0, min($quantities) - (int)$reserve);
    return array('quantity'=>$quantity, 'message'=>$name . ' (ID ' . $id . '), reserva ' . (int)$reserve . '. Solo para promocion individual.');
}

/** Read the current stored catalog; do not infer that an old list is active. */
function ccds_promo_review_catalog($sku) {
    global $wpdb;
    $run = ccds_catalog_active_run();
    if (!is_array($run) || ($run['status'] ?? null) !== 'ready'
        || (int)($run['id'] ?? 0) < 1 || (int)($run['declared_count'] ?? 0) < 1
        || (int)$run['declared_count'] !== (int)($run['received_count'] ?? 0)) {
        return array('message'=>'No hay catalogo completo disponible.');
    }
    $table = ccds_catalog_items_table();
    $json = $wpdb->get_var($wpdb->prepare(
        "SELECT record_json FROM {$table} WHERE run_id=%d AND BINARY deltron_sku=%s LIMIT 1",
        (int)$run['id'], $sku
    ));
    if ($wpdb->last_error !== '' || !is_string($json) || $json === '') {
        return array('message'=>'SKU no disponible en el catalogo guardado.');
    }
    $item = json_decode($json, true, 512, JSON_BIGINT_AS_STRING);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($item) || ($item['sku'] ?? null) !== $sku
        || !is_array($item['promociones'] ?? null)) {
        return array('message'=>'El registro no contiene una lista verificable de promociones.');
    }
    $rows = array(); $invalid = 0;
    foreach (array_slice($item['promociones'], 0, 100) as $row) {
        if (!is_array($row) || !ccds_promo_id_valid($row['promocion_id'] ?? null)) { $invalid++; continue; }
        $price = $row['precio'] ?? null;
        $rows[] = array('id'=>$row['promocion_id'], 'price'=>is_numeric($price) && is_finite((float)$price) && (float)$price > 0 ? (float)$price : null);
    }
    $latest = ccds_catalog_active_run();
    if ((int)($latest['id'] ?? 0) !== (int)$run['id']) { return array('message'=>'El catalogo cambio durante la lectura.'); }
    return array('run_id'=>(int)$run['id'], 'completed_at'=>(string)($run['completed_at'] ?? ''),
        'total'=>count($item['promociones']), 'invalid'=>$invalid, 'rows'=>$rows);
}

/** All calculations are hypothetical. No product or option is written. */
function ccds_promo_review_simulation($sku, $regular, $promo) {
    if (ccds_classify_promo_price($regular, $promo) !== 'candidate') { return array('message'=>'El precio especifico no es menor que el regular o es invalido.'); }
    if (!function_exists('wc_get_products') || !function_exists('wc_get_product')) { return array('message'=>'WooCommerce no disponible.'); }
    $ids = ccds_find_deltron_linked_product_ids($sku);
    if (count($ids) > 1) { return array('message'=>'Vinculaciones multiples: simulacion bloqueada.'); }
    $id = count($ids) === 1 ? (int)$ids[0] : 0;
    if ($id) {
        $product = wc_get_product($id);
        if (!$product || !$product->is_type('simple') || ccds_inspect_product_identity($id, $sku) !== 'matched') {
            return array('message'=>'Identidad del producto no verificada.');
        }
    }
    $margin = ccds_resolve_product_margin($id ? (string)$id : '');
    if (empty($margin['ok'])) { return array('message'=>'Margen comercial no valido.'); }
    $settings = get_option('ccds_commercial_settings', array());
    $origin = $margin['origin'] ?? '';
    $args = array($settings, $origin === 'categoria' ? $margin['rule'] : null,
        $origin === 'producto' ? $margin['rule'] : null, $origin === 'marca' ? $margin['rule'] : null);
    $regular_calc = ccds_calculate_price_preview($regular, ...$args);
    $promo_calc = ccds_calculate_price_preview($promo, ...$args);
    if (empty($regular_calc['ok']) || empty($promo_calc['ok'])) { return array('message'=>'Configuracion comercial insuficiente para simular.'); }
    return array('product_id'=>$id, 'origin'=>$origin, 'regular'=>$regular_calc, 'promo'=>$promo_calc);
}

function ccds_promo_review_local($detail) {
    $type = ccds_promo_review_type($detail);
    $result = array('type'=>$type, 'expiry'=>ccds_promo_review_expiry($detail['fecha_fin'] ?? null),
        'source'=>'none', 'authorized'=>false);
    $sku = $detail['principal']['sku'] ?? null;
    if (!is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)) { return $result; }
    $result['catalog'] = ccds_promo_review_catalog($sku);
    $sources = array();
    $ready = ccds_start_day_get_ready_item($sku);
    if (!is_wp_error($ready)) { $sources['ready'] = array('id'=>$ready['run_id'], 'date'=>$ready['source_date'], 'item'=>$ready['item']); }
    $test = ccds_start_day_get_real_test_item($sku);
    if (!is_wp_error($test)) { $sources['test'] = array('id'=>$test['run']['id'], 'date'=>$test['run']['source_date'], 'item'=>$test['item']); }
    $result['sources'] = array();
    foreach ($sources as $key=>$source) {
        $item = $source['item'];
        $regular = $item['price'] ?? null; $promo = $item['price_promo'] ?? null;
        $result['sources'][$key] = array('id'=>(int)$source['id'], 'date'=>(string)$source['date'],
            'regular'=>is_numeric($regular) && is_finite((float)$regular) ? (float)$regular : null,
            'promo'=>is_numeric($promo) && is_finite((float)$promo) ? (float)$promo : null,
            'match'=>ccds_classify_promo_price($regular, $promo) === 'candidate' && ccds_promo_review_price_equal($promo, $detail['precio_promocion'] ?? null));
    }
    $key = isset($sources['ready']) ? 'ready' : (isset($sources['test']) ? 'test' : 'none');
    $result['source'] = $key;
    if ($key !== 'none' && in_array($type,array('individual','individual_gift'),true)) {
        $item = $sources[$key]['item'];
        $result['stock'] = ccds_promo_review_stock($detail, $item, get_option('ccds_live_stock_policy', array()));
        $result['simulation'] = ccds_promo_review_simulation($sku, $item['price'] ?? null, $detail['precio_promocion'] ?? null);
    }
    return $result;
}

/** Compare the saved SKU-level price and campaign IDs without choosing an offer. */
function ccds_promo_reconcile($regular, $promo, $catalog, $detail = null) {
    $out = array('state'=>'unverifiable', 'rows'=>array(), 'matches'=>0, 'detail_delta'=>null, 'authorized'=>false);
    $general_state = ccds_classify_promo_price($regular, $promo);
    if ($general_state !== 'candidate') {
        $out['state'] = $general_state === 'absent' ? 'no_general_promo' : 'invalid_general_price';
    }
    $general_numeric = is_numeric($promo) && is_finite((float)$promo) && (float)$promo > 0;
    if (!is_array($catalog) || !is_array($catalog['rows'] ?? null)
        || !is_int($catalog['total'] ?? null) || $catalog['total'] !== count($catalog['rows'])
        || ($catalog['invalid'] ?? null) !== 0) { return $out; }
    $seen = array();
    foreach ($catalog['rows'] as $row) {
        if (!is_array($row) || !ccds_promo_id_valid($row['id'] ?? null)
            || !is_numeric($row['price'] ?? null) || !is_finite((float)$row['price']) || (float)$row['price'] <= 0) { return $out; }
        $id = ltrim($row['id'], '#');
        if (isset($seen[$id])) { return $out; }
        $seen[$id] = true;
    }
    foreach ($catalog['rows'] as $row) {
        $match = $general_numeric && ccds_promo_review_price_equal($row['price'], $promo);
        $out['matches'] += (int)$match;
        $entry = array('id'=>$row['id'], 'price'=>(float)$row['price'], 'match'=>$match,
            'delta_general'=>$general_numeric ? round((float)$row['price'] - (float)$promo, 2) : null);
        if (is_array($detail) && ccds_promo_id_valid($detail['promocion_id'] ?? null)
            && ltrim($row['id'], '#') === ltrim($detail['promocion_id'], '#')
            && is_numeric($detail['precio_promocion'] ?? null) && is_finite((float)$detail['precio_promocion']) && (float)$detail['precio_promocion'] > 0) {
            $entry['detail'] = (float)$detail['precio_promocion'];
            $entry['delta_detail'] = round($entry['detail'] - $entry['price'], 2);
            $out['detail_delta'] = $entry['delta_detail'];
        }
        $out['rows'][] = $entry;
    }
    if ($general_state === 'candidate') $out['state'] = $out['matches'] === 1 ? 'unique_numeric_match' : ($out['matches'] > 1 ? 'multiple_numeric_matches' : 'no_numeric_match');
    return $out;
}
