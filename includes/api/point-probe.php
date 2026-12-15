<?php
/** Consultas puntuales controladas; el esquema y parámetros los confirma Deltron. */
if (!defined('ABSPATH')) { exit; }
function ccds_point_parameter_allowed($name) {
    return is_string($name) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/D',$name)
        && !preg_match('/token|key|secret|pass|auth|credential|cliente|customer|email|user|login/i',$name);
}
/** Extract only documented commercial fields. This is a diagnostic, never an authorization. */
function ccds_point_price_values($data, $sku) {
    if (!is_object($data) || ($data->status ?? null) !== 'ok' || !is_object($data->result ?? null)) {
        return new WP_Error('point_price_status','Estado o estructura de precio no verificable.');
    }
    $row = $data->result;
    $layout = 'result';
    if (property_exists($row,'items') || property_exists($row,'total')) {
        if (property_exists($row,'sku') || property_exists($row,'price') || ($row->total ?? null) !== 1
            || !is_array($row->items ?? null) || count($row->items) !== 1 || !is_object($row->items[0])) {
            return new WP_Error('point_price_count','Respuesta de precio ambigua: se exige un único producto.');
        }
        $row = $row->items[0]; $layout = 'result.items[0]';
    }
    if (($row->sku ?? null) !== $sku) { return new WP_Error('point_price_sku','El SKU devuelto no coincide con el solicitado.'); }
    foreach (array('price','price_promo') as $field) {
        if (!property_exists($row,$field) || ($row->$field !== null && ((!is_int($row->$field) && !is_float($row->$field)) || !is_finite((float)$row->$field) || $row->$field <= 0))) {
            return new WP_Error('point_price_amount','Importe ausente o incompatible: '.$field.'.');
        }
    }
    $values = array('sku'=>$sku,'layout'=>$layout,'price'=>$row->price,'price_promo'=>$row->price_promo,'authorized'=>false,'warnings'=>array(),'comparable'=>true);
    foreach (array('currency','tax_included','has_promo') as $field) {
        $present = property_exists($row,$field);
        $v = $present ? $row->$field : null;
        $valid = $field === 'currency' ? is_string($v) && preg_match('/^[A-Z]{3}$/D',$v) : is_bool($v);
        $values[$field] = $valid ? $v : null;
        if (!$valid) {
            $values['warnings'][] = $field.': '.($present ? 'valor incompatible' : 'no informado').'.';
            if ($present && $field !== 'has_promo') { $values['comparable']=false; }
        }
    }
    if (($values['currency'] !== null && $values['currency'] !== 'USD') || $values['tax_included'] === true) {
        $values['warnings'][] = 'Moneda o impuestos diferentes de USD sin IGV; comparación bloqueada.'; $values['comparable']=false;
    }
    if (($values['has_promo'] !== null && $values['has_promo'] !== ($values['price_promo'] !== null))
        || ($values['price_promo'] !== null && ($values['price'] === null || $values['price_promo'] >= $values['price']))) {
        $values['warnings'][] = 'Promoción inconsistente; no utilizar como oferta.';
    }
    return $values;
}

function ccds_point_probe($endpoint,$sku,$sku_param,$extra_param='',$extra_value='') {
    if ((function_exists('doing_action') && doing_action('ccds_cheapest_daily_pilot')) ? !($endpoint==='price' && function_exists('ccds_cheapest_auto_allowed') && ccds_cheapest_auto_allowed($sku)) : !current_user_can('manage_options')) { return new WP_Error('forbidden','Permiso insuficiente.'); }
    if (!in_array($endpoint,array('price','stock'),true) || !is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$sku)
        || !ccds_point_parameter_allowed($sku_param)) { return new WP_Error('point_input','SKU o parámetro oficial no válido.'); }
    if ($endpoint === 'price' && ($sku_param !== 'sku' || $extra_param !== '' || $extra_value !== '')) { return new WP_Error('point_input','Precio puntual requiere únicamente el parámetro oficial sku.'); }
    $query = array($sku_param=>$sku);
    if ($extra_param !== '' || $extra_value !== '') {
        if (!ccds_point_parameter_allowed($extra_param) || strcasecmp($extra_param,$sku_param) === 0 || !is_string($extra_value)
            || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$extra_value)) { return new WP_Error('point_input','Parámetro adicional no válido.'); }
        $query[$extra_param] = $extra_value;
    }
    $path = $endpoint === 'price' ? 'precio' : 'stock';
    $url = add_query_arg($query,'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/'.$path);
    for ($i=0;$i<2;$i++) {
        $guard = ccds_api_guard_check($endpoint);
        if (is_wp_error($guard)) { return $guard; }
        $token = ccds_catalog_get_token();
        if (is_wp_error($token)) { return $token; }
        $attempt = ccds_api_guard_start($endpoint);
        if (is_wp_error($attempt)) { return $attempt; }
        $response = null;
        try {
            $response = wp_safe_remote_get($url,array('headers'=>array('Accept'=>'application/json','Authorization'=>'Bearer '.$token),'timeout'=>30,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>1024*1024));
        } finally { ccds_api_guard_finish($endpoint,$attempt,$response); }
        if (is_wp_error($response)) { return new WP_Error('point_network','No se pudo consultar el endpoint por HTTPS.'); }
        $http = (int)wp_remote_retrieve_response_code($response);
        if ($http === 401) { delete_transient('ccds_deltron_token'); if ($i===0) { continue; } }
        if ($http !== 200) { return new WP_Error('point_http_'.$http,'Deltron devolvió HTTP '.$http.'. Revisa los parámetros o permisos.'); }
        $raw = wp_remote_retrieve_body($response);
        if (!is_string($raw) || $raw === '' || strlen($raw) >= 1024*1024) { return new WP_Error('point_size','Respuesta fuera del límite seguro.'); }
        $data = json_decode($raw,false,64,JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE || (!is_object($data) && !is_array($data))) { return new WP_Error('point_json','Respuesta JSON no válida.'); }
        $out = array('endpoint'=>$endpoint,'sku'=>$sku,'http'=>$http,'bytes'=>strlen($raw),'shape'=>ccds_promo_shape($data));
        if ($endpoint === 'price') {
            $values = ccds_point_price_values($data,$sku);
            if (is_wp_error($values)) { $out['price_error'] = $values->get_error_message(); }
            else { $out['price_values'] = $values; }
        }
        return $out;
    }
    return new WP_Error('point_auth','Autenticación rechazada.');
}
