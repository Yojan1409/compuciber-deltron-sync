<?php
/** Cambios 106–107: planificador puro. No autoriza, persiste ni ejecuta operaciones. */
if (!defined('ABSPATH')) { exit; }

function ccds_promo_lifecycle_plan(array $state) {
    $result = static function ($action, $reason) {
        return array('action'=>$action, 'reason'=>$reason, 'authorized'=>false);
    };
    // Unknown ownership or a manual alteration must never be overwritten.
    if (($state['identity'] ?? null) !== true || ($state['approved'] ?? null) !== true) {
        return $result('hold', 'Identidad o aprobacion no verificada.');
    }
    if (($state['manual_price'] ?? null) !== false || ($state['manual_stock'] ?? null) !== false) {
        return $result('hold', 'Proteccion manual de precio o inventario activa o desconocida.');
    }
    $owner = $state['owner'] ?? 'unknown';
    if (!in_array($owner, array('none','deltron_verified'), true)
        || ($state['ownership_intact'] ?? null) !== true) {
        return $result('hold', 'Oferta manual, propiedad no verificable o cambio externo; conservar.');
    }
    // An offer may be withdrawn only if it is proven to belong to this integration.
    $block = static function ($reason) use ($owner, $result) {
        return $result($owner === 'deltron_verified' ? 'withdraw' : 'hold', $reason);
    };
    if (($state['capture_valid'] ?? null) !== true || ($state['details_fresh'] ?? null) !== true) {
        return $result('hold', 'Datos ausentes, caducados o no verificables; no confundir un fallo con una retirada confirmada.');
    }
    if (($state['rules_confirmed'] ?? null) !== true || ($state['timezone_confirmed'] ?? null) !== true) {
        return $result('hold', 'Reglas comerciales o zona horaria sin confirmar.');
    }
    if (in_array($state['campaign_status'] ?? null, array('expired','missing'), true)) {
        return $block('Campana vencida o desaparicion confirmada.');
    }
    if (($state['campaign_status'] ?? null) !== 'active') {
        return $result('hold', 'Estado de campana no confirmado.');
    }
    if (!in_array($state['type'] ?? null, array('individual','volume','combined','other'), true)) {
        return $result('hold', 'Tipo de promoción desconocido o incompleto.');
    }
    if (($state['type'] ?? null) !== 'individual') {
        return $block('No es una promocion individual de una unidad.');
    }
    if (!is_int($state['campaign_count'] ?? null) || $state['campaign_count'] < 0
        || !is_bool($state['same_id_prices_match'] ?? null) || !is_bool($state['point_price_match'] ?? null)) {
        return $result('hold', 'Conciliación incompleta; no se presume contradicción.');
    }
    if (($state['campaign_count'] ?? null) !== 1 || ($state['same_id_prices_match'] ?? null) !== true
        || ($state['point_price_match'] ?? null) !== true) {
        return $block('Campanas multiples o precios entre fuentes sin conciliar.');
    }
    $quantity = $state['quantity'] ?? null;
    $sale = $state['sale_net'] ?? null;
    $regular = $state['regular_net'] ?? null;
    if (!is_int($quantity) || $quantity < 0) {
        return $result('hold', 'Stock aproximado o no verificable; no se presume agotado.');
    }
    if ($quantity === 0) {
        return $block('Sin stock exacto utilizable en el almacen autorizado despues de reserva.');
    }
    if (($state['commercial_controls'] ?? null) !== true || !is_numeric($sale) || !is_numeric($regular)
        || !is_finite((float)$sale) || !is_finite((float)$regular)
        || (float)$sale <= 0 || round((float)$sale, 2) <= 0 || round((float)$sale, 2) >= round((float)$regular, 2)) {
        return $result('hold', 'Fiscalidad, margen, umbral o precio final no verificado.');
    }
    if ($owner === 'deltron_verified') {
        if (($state['same_campaign_and_terms'] ?? null) === true) {
            return $result('keep', 'Oferta Deltron propia sin cambios.');
        }
        if (($state['same_campaign_and_terms'] ?? null) === false) {
            return $result('withdraw', 'Cambian las condiciones de la oferta propia; retirar antes de reevaluar.');
        }
        return $result('hold', 'No se pudo confirmar si cambiaron las condiciones.');
    }
    return $result('apply', 'Candidata hipotetica: cumple los controles del escenario.');
}

/** Fixtures ficticios, no se derivan de productos ni autorizan ninguna accion. */
function ccds_promo_lifecycle_examples() {
    $base = array('identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,
        'owner'=>'none','ownership_intact'=>true,'capture_valid'=>true,'details_fresh'=>true,
        'rules_confirmed'=>true,'timezone_confirmed'=>true,'campaign_status'=>'active','type'=>'individual',
        'campaign_count'=>1,'same_id_prices_match'=>true,'point_price_match'=>true,'quantity'=>2,
        'sale_net'=>90.0,'regular_net'=>100.0,'commercial_controls'=>true,'same_campaign_and_terms'=>true);
    $own = array('owner'=>'deltron_verified');
    $cases = array(
        'Oferta individual conciliada'=>array(),
        'Oferta propia sin cambios'=>$own,
        'Oferta propia vencida'=>array('campaign_status'=>'expired')+$own,
        'Oferta propia desaparecida'=>array('campaign_status'=>'missing')+$own,
        'Oferta propia sin stock'=>array('quantity'=>0)+$own,
        'Oferta propia con precios contradictorios'=>array('same_id_prices_match'=>false)+$own,
        'Dos promociones para el mismo SKU'=>array('campaign_count'=>2),
        'Oferta manual existente'=>array('owner'=>'manual'),
        'Oferta propia editada manualmente'=>array('ownership_intact'=>false)+$own,
        'Proteccion manual activa'=>array('manual_price'=>true)+$own,
        'Captura no vigente'=>array('capture_valid'=>false),
        'Stock aproximado o desconocido'=>array('quantity'=>null),
        'Reglas Deltron sin confirmar'=>array('rules_confirmed'=>false),
        'Promocion de varias unidades'=>array('type'=>'volume'),
        'Oferta propia con condiciones cambiadas'=>array('same_campaign_and_terms'=>false)+$own,
        'Producto sin aprobacion'=>array('approved'=>false),
        'Oferta propia con captura no vigente'=>array('capture_valid'=>false)+$own,
        'Oferta propia con fallo de API'=>array('details_fresh'=>false)+$own,
        'Oferta propia con estado desconocido'=>array('campaign_status'=>'unknown')+$own,
        'Oferta propia con stock aproximado'=>array('quantity'=>null)+$own,
        'Oferta propia con reglas sin confirmar'=>array('rules_confirmed'=>false)+$own,
    );
    $rows = array();
    foreach ($cases as $name=>$overrides) { $rows[$name] = ccds_promo_lifecycle_plan($overrides+$base); }
    return $rows;
}
