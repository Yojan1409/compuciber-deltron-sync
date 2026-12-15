<?php
/** Revision comercial y consulta de estructura de promociones: solo lectura. */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/promotion-review.php';

function ccds_classify_promo_price($regular, $promo) {
    if ($promo === null) { return 'absent'; }
    if (!is_numeric($regular) || !is_numeric($promo)
        || !is_finite((float) $regular) || !is_finite((float) $promo)
        || (float) $regular <= 0 || (float) $promo <= 0
        || (float) $promo >= (float) $regular) {
        return 'invalid';
    }
    return 'candidate';
}

function ccds_start_day_promo_summary() {
    global $wpdb;
    $run = ccds_start_day_latest_ready();
    $guard = ccds_start_day_ready_guard($run);
    if (is_wp_error($guard)) { return $guard; }

    $run_id = (int) $run['id'];
    $expected = (int) $run['item_count'];
    $table = ccds_start_day_items_table();
    if ($run_id < 1 || $expected > 10000) {
        return new WP_Error('promo_limit', 'Captura fuera del limite seguro de revision.');
    }
    $cursor = 0;
    $processed = 0;
    $counts = array('candidate' => 0, 'absent' => 0, 'invalid' => 0);
    $examples = array();
    do {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, deltron_sku, record_json FROM {$table}
             WHERE run_id = %d AND id > %d ORDER BY id ASC LIMIT 200",
            $run_id, $cursor
        ), ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) {
            return new WP_Error('promo_read', 'No se pudo leer la captura comercial.');
        }
        foreach ($rows as $row) {
            $next = (int) $row['id'];
            $processed++;
            $item = json_decode((string) $row['record_json'], true, 512, JSON_BIGINT_AS_STRING);
            if ($next <= $cursor || $processed > $expected
                || json_last_error() !== JSON_ERROR_NONE || !is_array($item)
                || ($item['sku'] ?? null) !== $row['deltron_sku']) {
                return new WP_Error('promo_integrity', 'Registro comercial inconsistente.');
            }
            $cursor = $next;
            $status = ccds_classify_promo_price($item['price'] ?? null, $item['price_promo'] ?? null);
            $counts[$status]++;
            if ($status === 'candidate' && count($examples) < 20) {
                $examples[] = array('sku' => $item['sku'], 'regular' => (float) $item['price'], 'promo' => (float) $item['price_promo']);
            }
        }
    } while (count($rows) === 200);

    $latest = ccds_start_day_latest_ready();
    if ($processed !== $expected || (int) ($latest['id'] ?? 0) !== $run_id
        || (int) ($latest['item_count'] ?? 0) !== $expected
        || is_wp_error(ccds_start_day_ready_guard($latest))) {
        return new WP_Error('promo_snapshot', 'La captura esta incompleta, cambio o perdio vigencia.');
    }
    return array('run_id' => $run_id, 'source_date' => $run['source_date'], 'total' => $processed, 'counts' => $counts, 'examples' => $examples);
}

/** Describe keys and types only; never include raw scalar values, credentials or tokens. */
function ccds_promo_shape($value, $depth = 0, &$budget = null) {
    if ($budget === null) { $budget = 150; }
    if ($budget-- <= 0 || $depth > 7) { return 'limite de muestra'; }
    if (is_object($value)) {
        $fields = array();
        foreach (get_object_vars($value) as $key => $child) {
            if (count($fields) >= 30 || $budget <= 0) { break; }
            // Non-field-like keys may be dynamic IDs or sensitive values.
            $safe = preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,59}$/D', (string) $key)
                && !preg_match('/token|secret|password|credential|authorization|api.?key/i', (string) $key);
            $fields[] = array('campo' => $safe ? $key : '[clave omitida]', 'tipo' => ccds_promo_shape($child, $depth + 1, $budget));
        }
        return array('tipo' => 'objeto', 'campos' => $fields, 'total_campos' => count(get_object_vars($value)));
    }
    if (is_array($value)) {
        $samples = array();
        foreach (array_slice($value, 0, 2) as $child) {
            $samples[] = ccds_promo_shape($child, $depth + 1, $budget);
        }
        return array('tipo' => 'lista', 'cantidad' => count($value), 'muestra' => $samples);
    }
    return gettype($value);
}

/** Validar un identificador para una consulta segura. */
function ccds_promo_id_valid($id) {

    return is_string($id)
        && strlen($id) <= 80
        && preg_match('/^#?[A-Za-z0-9_ -]{1,80}$/D', $id)
        && preg_match('/[A-Za-z0-9]/', $id);
}

/** Diagnostico limitado a los campos confirmados. */
function ccds_promo_list_diagnostic($data) {

    $status = is_object($data)
        ? ($data->status ?? null)
        : null;

    $rows = is_object($data)
        && is_array($data->result ?? null)
        ? $data->result
        : array();

    $diagnostic = array(
        'status' => is_string($status)
            && strlen($status) <= 80
            && !preg_match('/[\x00-\x1F\x7F]/', $status)
            ? $status
            : '[estado no mostrable]',
        'rows' => count($rows),
        'valid_ids' => 0,
        'ids' => array()
    );

    foreach ($rows as $row) {

        $id = is_object($row)
            ? ($row->promocion_id ?? null)
            : null;

        if (ccds_promo_id_valid($id)) {
            $diagnostic['valid_ids']++;
        }

        if (
            is_string($id)
            && strlen($id) <= 160
            && !preg_match('/[\x00-\x1F\x7F]/', $id)
            && count($diagnostic['ids']) < 5
            && !in_array($id, $diagnostic['ids'], true)
        ) {
            $diagnostic['ids'][] = $id;
        }
    }

    return $diagnostic;
}

/** Muestra de identificadores reales; no autoriza ofertas. */
function ccds_promo_list_sample($data) {

    $sample = array();
    $seen = array();

    if (
        !is_object($data)
        || !is_string($data->status ?? null)
        || !in_array(
            strtolower(trim($data->status)),
            array('ok', 'success'),
            true
        )
        || !is_array($data->result ?? null)
    ) {
        return $sample;
    }

    foreach ($data->result as $row) {

        if (!is_object($row)) {
            continue;
        }

        $id = $row->promocion_id ?? null;
        $sku = $row->sku ?? null;

        if (!ccds_promo_id_valid($id)
            || !is_string($sku)
            || $sku === ''
            || strlen($sku) > 160
            || preg_match('/[\x00-\x1F\x7F]/', $sku)
            || isset($seen['id:' . $id])) {
            continue;
        }

        $seen['id:' . $id] = true;

        $sample[] = array(
            'id' => $id,
            'sku' => $sku
        );

        if (count($sample) >= 20) {
            break;
        }
    }

    return $sample;
}

/** Full validated global index for the automatic worker only. No truncated sample. */
function ccds_promo_global_index($data) {
    if (!is_object($data) || !is_string($data->status ?? null) || !in_array(strtolower(trim($data->status)),array('ok','success'),true) || !is_array($data->result ?? null)) return null;
    $index=array(); $seen=array();
    foreach ($data->result as $r) {
        if (!is_object($r) || !ccds_promo_id_valid($r->promocion_id ?? null) || !is_string($r->sku ?? null) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D',$r->sku)) return null;
        $id=$r->promocion_id; $key=ltrim($id,'#');
        if (isset($seen[$key])) return null;
        $seen[$key]=true; $index[$r->sku][]=$id;
    }
    return $index;
}

/** Extract only known commercial fields for a read-only diagnostic. */
function ccds_promo_detail_fields($row, $schema) {

    if (!is_object($row)) {
        return null;
    }

    $out = array();

    foreach ($schema as $key => $type) {

        $value = $row->$key ?? null;

        if ($type === 'text') {

            $valid = is_string($value)
                && trim($value) !== ''
                && strlen($value) <= 500
                && !preg_match('/[\x00-\x1F\x7F]/', $value);

        } elseif ($type === 'number') {

            $valid = (is_int($value) || is_float($value))
                && is_finite((float) $value);

        } elseif ($type === 'integer') {

            $valid = is_int($value);

        } else {

            $valid = is_bool($value);
        }

        $out[$key] = $valid ? $value : null;
    }

    return $out;
}

function ccds_promo_detail_diagnostic($data, $requested_id) {

    $status = is_object($data)
        ? ($data->status ?? null)
        : null;

    if (!is_string($status)
        || !in_array(
            strtolower(trim($status)),
            array('ok', 'success'),
            true
        )) {

        return array(
            'error' => 'Deltron no confirmo un estado exitoso.'
        );
    }

    $result = $data->result ?? null;

    if (!is_object($result)
        || ($result->promocion_id ?? null) !== $requested_id) {

        return array(
            'error' => 'El detalle no coincide con el ID solicitado.'
        );
    }

    $detail = ccds_promo_detail_fields($result, array(
        'promocion_id' => 'text',
        'promocion_descripcion' => 'text',
        'fecha_fin' => 'text',
        'precio_promocion' => 'number'
    ));

    $detail['principal'] = ccds_promo_detail_fields(
        $result->principal ?? null,
        array(
            'sku' => 'text',
            'sku_descripcion' => 'text',
            'cantidad' => 'number'
        )
    );

    $schemas = array(
        'items' => array(
            'tipo_item' => 'text',
            'tipo_item_descripcion' => 'text',
            'sku' => 'text',
            'sku_descripcion' => 'text',
            'cantidad' => 'number',
            'precio_unitario' => 'number'
        ),
        'stock_promocion' => array(
            'almacen_id' => 'text',
            'almacen_nombre' => 'text',
            'cantidad' => 'integer',
            'hay_mas' => 'boolean'
        )
    );

    foreach ($schemas as $key => $schema) {

        $rows = $result->$key ?? null;

        $detail[$key . '_total'] = is_array($rows)
            ? count($rows)
            : null;

        $detail[$key] = is_array($rows)
            ? array_map(function ($row) use ($schema) {

                return ccds_promo_detail_fields($row, $schema);

            }, array_slice($rows, 0, 50))
            : null;
    }

    return array(
        'status' => strtolower(trim($status)),
        'detail' => $detail
    );
}

/** Real GET, triggered explicitly by admin, with the same quota and 401 guard. */
function ccds_promo_probe($mode, $promo_id = '', $sku = '') {
    if ((function_exists('doing_action') && doing_action('ccds_cheapest_daily_pilot')) ? !(function_exists('ccds_cheapest_auto_allowed') && ($mode==='list'?($sku===''?ccds_cheapest_global_allowed():ccds_cheapest_auto_allowed($sku)):ccds_cheapest_auto_detail_allowed($promo_id))) : !current_user_can('manage_options')) {
        return new WP_Error('forbidden', 'Permiso insuficiente.');
    }
    if (!in_array($mode, array('list', 'detail'), true)
        || ($mode === 'detail' && !ccds_promo_id_valid($promo_id))) {
        return new WP_Error('promo_input', 'Identificador de promocion no valido.');
    }
    if (!is_string($sku) || ($sku !== '' && ($mode !== 'list'
        || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)))) {
        return new WP_Error('promo_sku', 'SKU de filtro no valido.');
    }
    $endpoint = $mode === 'list' ? 'promotions' : 'promotion_detail';
    $url = 'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/promociones';
    if ($mode === 'detail') {
        $url .= '/' . rawurlencode($promo_id);
    } elseif ($sku !== '') {
        $url .= '?sku=' . rawurlencode($sku);
    }
    for ($i = 0; $i < 2; $i++) {
        $quota = ccds_api_guard_check($endpoint);
        if (is_wp_error($quota)) { return $quota; }
        $token = ccds_catalog_get_token();
        if (is_wp_error($token)) { return $token; }
        $attempt = ccds_api_guard_start($endpoint);
        if (is_wp_error($attempt)) { return $attempt; }
        $response = null;
        try {
            $response = wp_safe_remote_get($url, array(
                'headers' => array('Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token),
                'timeout' => 45, 'redirection' => 0, 'sslverify' => true,
                'limit_response_size' => 4 * 1024 * 1024
            ));
        } finally {
            ccds_api_guard_finish($endpoint, $attempt, $response);
        }
        if (is_wp_error($response)) { return new WP_Error('promo_network', 'Fallo HTTPS al consultar promociones.'); }
        $http = (int) wp_remote_retrieve_response_code($response);
        if ($http === 401) {
            delete_transient('ccds_deltron_token');
            if ($i === 0) { continue; }
        }
        if ($http !== 200) { return new WP_Error('promo_http_' . $http, 'Deltron devolvio HTTP ' . $http . '.'); }
        $raw = wp_remote_retrieve_body($response);
        if (!is_string($raw) || $raw === '' || strlen($raw) >= 4 * 1024 * 1024) {
            return new WP_Error('promo_size', 'Respuesta vacia o fuera del limite seguro.');
        }
        $data = json_decode($raw, false, 64, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE || (!is_object($data) && !is_array($data))) {
            return new WP_Error('promo_json', 'Respuesta JSON no valida.');
        }
        if ($mode === 'list' && $sku !== '') {
            if (!is_object($data) || !is_string($data->status ?? null)
                || !in_array(strtolower(trim($data->status)), array('ok', 'success'), true)
                || !is_array($data->result ?? null)) {
                return new WP_Error('promo_filter_response', 'Listado filtrado no verificable.');
            }
            foreach ($data->result as $row) {
                if (!is_object($row) || ($row->sku ?? null) !== $sku) {
                    return new WP_Error('promo_filter_mismatch', 'Deltron devolvio otro SKU en el listado filtrado.');
                }
            }
        }
        return array(
            'global_index' => $mode==='list' && $sku==='' && function_exists('ccds_cheapest_global_allowed') && ccds_cheapest_global_allowed() ? ccds_promo_global_index($data) : null,
            'requested_sku' => $sku,
            'endpoint' => $endpoint,
            'http' => $http,
            'bytes' => strlen($raw),
            'shape' => ccds_promo_shape($data),
            'detail_diagnostic' => $mode === 'detail'
                ? ccds_promo_detail_diagnostic($data, $promo_id)
                : array(),
            'list_diagnostic' => $mode === 'list'
                ? ccds_promo_list_diagnostic($data)
                : array(),
            'sample' => $mode === 'list'
                ? ccds_promo_list_sample($data)
                : array()
        );
    }
    return new WP_Error('promo_auth', 'No fue posible autenticar la consulta.');
}
