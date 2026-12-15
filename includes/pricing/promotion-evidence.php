<?php
/** Cambio 107: contrato de propiedad y preflight comercial. Solo lectura. */
if (!defined('ABSPATH')) { exit; }

/** No reconoce una oferta como propia por SKU, precio o descripcion solamente.
 * El registro queda reservado a un futuro ejecutor; esta version no lo escribe.
 * Una fecha o precio editado externamente invalida la coincidencia.
 */
function ccds_promo_ownership_state(array $current, $record) {
    $sale = $current['sale'] ?? null;
    if ($sale === '' && ($current['from'] ?? null) === null && ($current['to'] ?? null) === null && $record === '') {
        return array('owner'=>'none','intact'=>true);
    }
    $manual = array('owner'=>'manual','intact'=>false);
    $unknown = array('owner'=>'unknown','intact'=>false);
    if ($record === '') { return $manual; }
    if (!is_array($record) || ($record['version'] ?? null) !== 1
        || !is_int($current['product_id'] ?? null) || $current['product_id'] < 1
        || ($record['product_id'] ?? null) !== $current['product_id']
        || !is_string($current['sku'] ?? null) || ($record['sku'] ?? null) !== $current['sku']
        || !ccds_promo_id_valid($record['campaign_id'] ?? null)
        || !is_int($record['to'] ?? null) || $record['to'] <= 0
        || !array_key_exists('from', $record) || ($record['from'] !== null && !is_int($record['from']))
        || !array_key_exists('from', $current) || !array_key_exists('to', $current)
        || $record['from'] !== $current['from'] || $record['to'] !== $current['to']
        || !is_numeric($record['regular'] ?? null) || !is_numeric($record['sale'] ?? null)
        || (float)$record['sale'] <= 0 || (float)$record['sale'] >= (float)$record['regular']
        || !ccds_promo_review_price_equal($record['regular'], $current['regular'] ?? null)
        || !ccds_promo_review_price_equal($record['sale'], $sale)) { return $unknown; }
    return array('owner'=>'deltron_verified','intact'=>true);
}

/** WooCommerce aplica el precio de oferta a todas las unidades disponibles. */
function ccds_promo_stock_coverage(array $current,$quantity) {
    return is_int($quantity) && $quantity>0 && ($current['manage_stock'] ?? null)===true
        && ($current['backorders'] ?? null)==='no' && is_int($current['stock'] ?? null)
        && $current['stock']>0 && $current['stock']<=$quantity;
}

function ccds_promo_evidence_state(array $detail, array $review, array $product, $point = null, $fresh = false) {
    $ready = $review['sources']['ready'] ?? null;
    $catalog = $review['catalog'] ?? null;
    $reconcile = ccds_promo_reconcile($ready['regular'] ?? null, $ready['promo'] ?? null, $catalog, $detail);
    $count = null; $same_id = null;
    if (!in_array($reconcile['state'], array('unverifiable','no_general_promo','invalid_general_price'), true)) {
        $count = count($reconcile['rows']);
        foreach ($reconcile['rows'] as $row) {
            if (ltrim($row['id'],'#') === ltrim((string)($detail['promocion_id'] ?? ''),'#') && array_key_exists('detail',$row)) {
                $same_id = ccds_promo_review_price_equal($row['price'], $row['detail']);
            }
        }
    }
    $point_match = null;
    if (is_array($point) && ($point['sku'] ?? null) === ($detail['principal']['sku'] ?? null) && ($point['comparable'] ?? null) === true) {
        $point_match = ccds_promo_review_price_equal($point['price'] ?? null, $ready['regular'] ?? null)
            && ccds_promo_review_price_equal($point['price_promo'] ?? null, $ready['promo'] ?? null)
            && ccds_promo_review_price_equal($point['price_promo'] ?? null, $detail['precio_promocion'] ?? null);
    }
    $point_fiscal = is_array($point) && ($point['currency'] ?? null) === 'USD' && ($point['tax_included'] ?? null) === false && ($point['has_promo'] ?? null) === true;
    $sim = $review['simulation'] ?? array();
    $coverage = isset($product['stock_state']) && is_array($product['stock_state']) && is_int($review['stock']['quantity'] ?? null)
        ? ccds_promo_stock_coverage($product['stock_state'],$review['stock']['quantity']) : null;
    $state = array(
        'identity'=>$product['identity'] ?? null, 'approved'=>$product['approved'] ?? null,
        'manual_price'=>$product['manual_price'] ?? null,'manual_stock'=>$product['manual_stock'] ?? null,
        'owner'=>$product['owner'] ?? 'unknown','ownership_intact'=>$product['intact'] ?? false,
        'capture_valid'=>is_array($ready) && ($product['capture_guard'] ?? null) === true,
        'details_fresh'=>$fresh === true,
        // Deltron must confirm the actual pricing contract and timezone; no admin switch can bypass this in 0.2.46.
        'rules_confirmed'=>false,'timezone_confirmed'=>false,'campaign_status'=>'unknown',
        'type'=>$review['type'] ?? null,'campaign_count'=>$count,'same_id_prices_match'=>$same_id,
        'point_price_match'=>$point_match,'quantity'=>$review['stock']['quantity'] ?? null,
        'sale_net'=>$sim['promo']['net'] ?? null,'regular_net'=>$sim['regular']['net'] ?? null,
        'commercial_controls'=>($product['commercial_controls'] ?? null) === true && $point_fiscal && $coverage===true,
        'same_campaign_and_terms'=>null
    );
    $plan = ccds_promo_lifecycle_plan($state);
    $checks = array(
        'Vínculo Deltron verificado'=>$state['identity'], 'Producto publicado y aprobado'=>$state['approved'],
        'Sin protección manual de precio'=>is_bool($state['manual_price']) ? !$state['manual_price'] : null,
        'Sin protección manual de inventario'=>is_bool($state['manual_stock']) ? !$state['manual_stock'] : null,
        'Oferta ausente o propiedad verificable'=>$state['ownership_intact'],
        'Captura comercial y catálogo vigentes'=>$state['capture_valid'], 'Detalle consultado en esta misma petición'=>$state['details_fresh'],
        'Promoción individual de una unidad'=>$state['type'] === 'individual',
        'Una sola campaña en catálogo guardado'=>$count === null ? null : $count === 1,
        'Mismo ID: precio de catálogo y detalle'=>$same_id,
        'Precio puntual coincide con captura y detalle'=>$point_match,
        'Campos fiscales y promoción explícitos en precio puntual'=>$point === null ? null : $point_fiscal,
        'Stock exacto utilizable tras reserva'=>is_int($state['quantity']) ? $state['quantity'] > 0 : null,
        'Inventario local cubierto por la cuota promocional'=>$coverage,
        'Controles comerciales WooCommerce'=>$product['commercial_controls'] ?? null,
        'Reglas comerciales y prioridad confirmadas por Deltron'=>false,
        'Zona horaria y vigencia confirmadas'=>false,
        'Ejecución y escritura habilitadas'=>false
    );
    return array('state'=>$state,'checks'=>$checks,'plan'=>$plan,'reconciliation'=>$reconcile,'point'=>$point);
}

/** Lectura actual de WooCommerce. No guarda metadatos ni altera stock. */
function ccds_promo_evidence_product($sku, array $review) {
    $out = array('identity'=>false,'approved'=>false,'capture_guard'=>false);
    $run_id = (int)($review['catalog']['run_id'] ?? 0);
    if ($run_id && function_exists('ccds_catalog_commercial_snapshot_guard')) {
        $out['capture_guard'] = !is_wp_error(ccds_catalog_commercial_snapshot_guard($run_id));
    }
    if (!function_exists('wc_get_product') || !function_exists('ccds_find_deltron_linked_product_ids')) { return $out; }
    $ids = ccds_find_deltron_linked_product_ids($sku);
    if (!is_array($ids) || count($ids) !== 1) { return $out; }
    $id = (int)reset($ids); $product = wc_get_product($id);
    if (!$product || !$product->is_type('simple')) { return $out; }
    $out['product_id'] = $id;
    $out['identity'] = ccds_inspect_product_identity($id,$sku) === 'matched';
    $out['approved'] = $out['identity'] && $product->get_status() === 'publish';
    $qty=$product->get_stock_quantity('edit');
    $out['stock_state']=array('stock'=>is_numeric($qty) && is_finite((float)$qty) && (float)$qty>=0 && floor((float)$qty)===(float)$qty ? (int)$qty : null,
        'manage_stock'=>$product->get_manage_stock('edit')===true,'backorders'=>$product->get_backorders('edit'));
    $out['manual_price'] = $product->get_meta('_ccds_keep_manual_price',true) === 'yes';
    $out['manual_stock'] = $product->get_meta('_ccds_keep_manual_stock',true) === 'yes';
    $from = $product->get_date_on_sale_from('edit'); $to = $product->get_date_on_sale_to('edit');
    $current = array('product_id'=>$id,'sku'=>$sku,'sale'=>$product->get_sale_price('edit'), 'regular'=>$product->get_regular_price('edit'),
        'from'=>$from ? $from->getTimestamp() : null,'to'=>$to ? $to->getTimestamp() : null);
    $out += ccds_promo_ownership_state($current,$product->get_meta('_ccds_offer_ownership_v1',true));
    $sim = $review['simulation'] ?? array();
    $regular = $sim['regular']['net'] ?? null; $sale = $sim['promo']['net'] ?? null;
    $out['commercial_controls'] = $out['approved'] && (int)get_option('ccds_sync_paused',1) === 0
        && get_option('ccds_live_price_updates') === 'yes'
        && $product->get_tax_status('edit') === 'taxable' && function_exists('ccds_api_tax_matches_simulator_policy')
        && ccds_api_tax_matches_simulator_policy($product->get_tax_class('edit'))
        && ccds_promo_review_price_equal($current['regular'],$regular)
        && is_numeric($sale) && is_numeric($regular) && (float)$sale > 0 && (float)$sale < (float)$regular
        && (ccds_review_price_change((string)$regular,(string)$sale,max(1,min(100,(float)get_option('ccds_live_price_threshold',20))))['status'] ?? '') === 'normal';
    return $out;
}
