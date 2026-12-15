<?php
/** Descarga escalonada del catalogo oficial: siempre solo lectura en Deltron. */
if (!defined('ABSPATH')) { exit; }

function ccds_catalog_get_token() {
    $auth = ccds_api_check_connection();
    if (!in_array($auth['status'] ?? '', array('cached','success'), true)) {
        return new WP_Error('auth', 'No fue posible obtener un token valido (' . sanitize_key($auth['status'] ?? 'unknown') . ').');
    }
    $encrypted = get_transient('ccds_deltron_token');
    $plain = is_string($encrypted) ? ccds_api_decrypt($encrypted) : false;
    $data = is_string($plain) ? json_decode($plain, true) : null;
    if (!is_array($data) || !is_string($data['token'] ?? null) || $data['token'] === '') {
        return new WP_Error('auth_cache', 'No se pudo recuperar el token sin exponerlo.');
    }
    return $data['token'];
}

/**
 * Consulta interna de /api/inicio-dia.
 * Solo lectura. No guarda datos ni modifica WooCommerce.
 */
function ccds_start_day_fetch_payload(
    $save = false,
    $retry_401 = true
) {

    $quota = ccds_api_guard_check('start_day');

    if (is_wp_error($quota)) {
        return $quota;
    }

    if ($save === true && (
        !function_exists('ccds_start_day_storage_ready')
        || !ccds_start_day_storage_ready()
    )) {
        return new WP_Error(
            'start_day_storage_missing',
            'Almacenamiento comercial no disponible. Consulta cancelada.'
        );
    }

    $token = ccds_catalog_get_token();

    if (is_wp_error($token)) {
        return $token;
    }

    $attempt = ccds_api_guard_start('start_day');

    if (is_wp_error($attempt)) {
        return $attempt;
    }

    $response = null;

    try {
        $response = wp_safe_remote_get(
            'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/inicio-dia',
            array(
                'headers' => array(
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                ),
                'timeout' => 120,
                'redirection' => 0,
                'sslverify' => true,
                'limit_response_size' => 8 * 1024 * 1024
            )
        );
    } finally {
        ccds_api_guard_finish(
            'start_day',
            $attempt,
            $response
        );
    }

    if (is_wp_error($response)) {
        return new WP_Error(
            'start_day_network',
            'No se pudo consultar inicio-dia por HTTPS.'
        );
    }

    $http = (int) wp_remote_retrieve_response_code($response);

    if ($http === 401) {

        delete_transient('ccds_deltron_token');

        if ($retry_401 === true) {

            $quota = ccds_api_guard_check('start_day');

            if (is_wp_error($quota)) {
                return $quota;
            }

            return ccds_start_day_fetch_payload(
                $save,
                false
            );
        }
    }

    if ($http !== 200) {

        $transient = in_array(
            $http,
            array(500, 502, 503, 504),
            true
        );

        return new WP_Error(
            $transient
                ? 'start_day_transient_http'
                : 'start_day_http_' . $http,
            'Deltron devolvio HTTP ' . $http . '.',
            array(
                'http_status' => $http,
                'retryable' => $transient
            )
        );
    }

    $raw = wp_remote_retrieve_body($response);

    if (
        !is_string($raw)
        || $raw === ''
        || strlen($raw) >= 8 * 1024 * 1024
    ) {
        return new WP_Error(
            'start_day_size',
            'Respuesta vacia o demasiado grande para el diagnostico seguro.'
        );
    }

    $data = json_decode(
        $raw,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    unset($raw);

    if (
        json_last_error() !== JSON_ERROR_NONE
        || !is_array($data)
    ) {
        return new WP_Error(
            'start_day_json',
            'Respuesta JSON invalida o incompleta.'
        );
    }

    return $data;
}

/**
 * Diagnostico de inicio-dia autorizado por el administrador.
 */
function ccds_start_day_probe($save = false, $test_only = false) {

    if (!current_user_can('manage_options')) {
        return new WP_Error(
            'start_day_forbidden',
            'Permiso insuficiente.'
        );
    }

    if ($save === true && $test_only !== true) {
        return new WP_Error(
            'start_day_activation_required',
            'La captura debe guardarse primero como ensayo y validarse antes de activarla.'
        );
    }

    $data = ccds_start_day_fetch_payload($save === true);

    if (is_wp_error($data)) {
        return $data;
    }

    /**
     * Modo de almacenamiento comercial.
     * Solo se activa cuando se solicita expresamente.
     */
    if ($save === true) {

        if (
            !function_exists('ccds_start_day_validate_payload')
            || !function_exists('ccds_start_day_save_validated')
        ) {
            return new WP_Error(
                'start_day_storage_missing',
                'La validacion o el almacenamiento comercial no estan disponibles.'
            );
        }

        if (
            !array_key_exists('status', $data)
            || !is_array($data['result'] ?? null)
        ) {
            return new WP_Error(
                'start_day_contract',
                'La respuesta no tiene la estructura esperada. No se guardaron datos.'
            );
        }

        $validated = ccds_start_day_validate_payload(
            $data,
            $test_only === true
        );

        if (is_wp_error($validated)) {
            return $validated;
        }

        $saved = ccds_start_day_save_validated(
            $validated,
            $test_only === true,
            $test_only === true
        );

        if (is_wp_error($saved)) {
            return $saved;
        }

        $saved['warning_count'] =
            (int) ($validated['warning_count'] ?? 0);

        $saved['warnings'] =
            $validated['warnings'] ?? array();

        return $saved;
    }

    $payload = array_key_exists('result', $data)
        ? $data['result']
        : $data;

    $first = is_array($payload) && $payload !== array()
        ? reset($payload)
        : null;

    $safe_keys = static function ($row) {
        if (!is_array($row)) {
            return array();
        }

        return array_map(
            static function ($key) {
                return substr(
                    preg_replace(
                        '/[^a-zA-Z0-9_-]/',
                        '_',
                        (string) $key
                    ),
                    0,
                    60
                );
            },
            array_slice(array_keys($row), 0, 20)
        );
    };
    $ccds_structure = array();

    if (is_array($payload)) {
        foreach (
            array_slice($payload, 0, 12, true)
            as $ccds_key => $ccds_value
        ) {
            $ccds_entry = array(
                'campo' => is_int($ccds_key)
                    ? '#' . $ccds_key
                    : substr(
                        preg_replace(
                            '/[^a-zA-Z0-9_-]/',
                            '_',
                            (string) $ccds_key
                        ),
                        0,
                        60
                    ),

                'tipo' => gettype($ccds_value),

                'cantidad' => is_array($ccds_value)
                    ? count($ccds_value)
                    : null,

                'campos_internos' => is_array($ccds_value)
                    ? $safe_keys($ccds_value)
                    : array(),

                'tipo_primer_elemento' => null,
                'campos_primer_elemento' => array()
            );

            if (is_array($ccds_value) && $ccds_value !== array()) {
                $ccds_child = reset($ccds_value);

                $ccds_entry['tipo_primer_elemento'] =
                    gettype($ccds_child);

                $ccds_entry['campos_primer_elemento'] =
                    $safe_keys($ccds_child);
            }

            $ccds_structure[] = $ccds_entry;
        }
    }

    /**
     * Examinar tipos de campos del primer producto.
     * No mostrar valores de precio, stock ni SKU.
     */
    $ccds_item_shape = array();

    $ccds_sample = (
        is_array($payload)
        && isset($payload['items'][0])
        && is_array($payload['items'][0])
    )
        ? $payload['items'][0]
        : array();

    foreach (
        array('sku', 'name', 'price', 'price_promo', 'stock')
        as $ccds_field
    ) {
        $ccds_present = array_key_exists(
            $ccds_field,
            $ccds_sample
        );

        $ccds_value = $ccds_present
            ? $ccds_sample[$ccds_field]
            : null;

        $ccds_info = array(
            'campo' => $ccds_field,
            'presente' => $ccds_present,
            'tipo' => $ccds_present
                ? gettype($ccds_value)
                : 'ausente',
            'cantidad' => is_array($ccds_value)
                ? count($ccds_value)
                : null,
            'subcampos' => is_array($ccds_value)
                ? $safe_keys($ccds_value)
                : array(),
            'tipo_primer_elemento' => null,
            'campos_primer_elemento' => array()
        );

        if (is_array($ccds_value) && $ccds_value !== array()) {
            $ccds_child = reset($ccds_value);

            $ccds_info['tipo_primer_elemento'] =
                gettype($ccds_child);

            $ccds_info['campos_primer_elemento'] =
                $safe_keys($ccds_child);
        }

        $ccds_item_shape[] = $ccds_info;
    }

    return array(
        'ok' => true,
        'root_keys' => $safe_keys($data),
        'result_type' => gettype($payload),
        'result_count' => is_array($payload)
            ? count($payload)
            : null,
        'first_record_type' => gettype($first),
        'first_record_keys' => $safe_keys($first),
        'result_structure' => $ccds_structure,
        'item_shape' => $ccds_item_shape
    );
}

/**
 * Valida la estructura comercial de /api/inicio-dia.
 * No guarda datos ni modifica WooCommerce.
 */
function ccds_start_day_validate_payload(
    $body,
    $diagnostic_only = false
) {

    if (!is_array($body)) {
        return new WP_Error(
            'start_day_format',
            'Respuesta comercial invalida.'
        );
    }

    $status = $body['status'] ?? null;

    if ($status !== 'ok') {

        $status_info = gettype($status);

        if (
            is_string($status)
            && preg_match('/^[A-Za-z0-9_-]{1,30}$/D', $status)
        ) {
            $status_info .= ': ' . $status;
        }

        return new WP_Error(
            'start_day_status',
            'Respuesta no confirmada como exitosa. '
            . 'Status recibido: ' . $status_info
            . '. No se guardaron datos.'
        );
    }

    if (!is_array($body['result'] ?? null)) {
        return new WP_Error(
            'start_day_result',
            'La respuesta no contiene un resultado comercial valido.'
        );
    }

    $result = $body['result'];
    $fecha = $result['fecha'] ?? null;
    $items = $result['items'] ?? null;

    if (
        !is_string($fecha)
        || trim($fecha) === ''
        || strlen($fecha) > 100
        || !is_array($items)
        || count($items) < 1
        || count($items) > 100000
    ) {
        return new WP_Error(
            'start_day_structure',
            'Fecha o cantidad de productos invalida.'
        );
    }

$seen = array();
    $without_stock = 0;
    $without_promo = 0;
    $warning_count = 0;
    $warnings = array();

    foreach ($items as $index => $item) {

        if (!is_array($item)) {
            return new WP_Error(
                'start_day_item',
                'Registro invalido en posicion ' . $index
            );
        }

        $sku = $item['sku'] ?? null;

        if (
            !is_string($sku)
            || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)
            || isset($seen[strtolower($sku)])
        ) {
            return new WP_Error(
                'start_day_sku',
                'SKU invalido o duplicado en posicion ' . $index
            );
        }

        $seen[strtolower($sku)] = true;

        $issues = array();

        $price = $item['price'] ?? null;

        if (
            !is_numeric($price)
            || !is_finite((float) $price)
            || (float) $price < 0
        ) {
            $issues['price'] = gettype($price);
        }

        $promo = $item['price_promo'] ?? null;

        if ($promo === null) {
            $without_promo++;
        } elseif (
            !is_numeric($promo)
            || !is_finite((float) $promo)
            || (float) $promo < 0
        ) {
            $issues['price_promo'] = gettype($promo);
        }

        $stock = $item['stock'] ?? null;

        if ($stock === null) {
            $without_stock++;
        } elseif (
            !is_array($stock)
            || !is_array($stock['almacenes'] ?? null)
        ) {
            $issues['stock'] = gettype($stock);
        }

        if (!empty($issues)) {

            if ($diagnostic_only !== true) {
                return new WP_Error(
                    'start_day_invalid_commercial',
                    'Datos comerciales invalidos para SKU '
                    . $sku . '. Campos: '
                    . implode(', ', array_keys($issues))
                );
            }

            $warning_count++;

            if (count($warnings) < 20) {
                $warnings[] = array(
                    'position' => $index,
                    'sku' => $sku,
                    'issues' => $issues
                );
            }
        }
    }

    return array(
        'ok' => true,
        'fecha' => $fecha,
        'count' => count($items),
        'without_promo' => $without_promo,
        'without_stock' => $without_stock,
        'warning_count' => $warning_count,
        'warnings' => $warnings,
        'diagnostic_only' => $diagnostic_only === true,
        'items' => $items
    );
}

/**
 * Selecciona registros comerciales elegibles sin guardar datos.
 */
function ccds_start_day_prepare_commercial_payload($body) {

    $original = ccds_start_day_validate_payload($body, true);

    if (is_wp_error($original)) {
        return $original;
    }

    $accepted = array();
    $excluded_count = 0;
    $excluded_examples = array();

    foreach ($original['items'] as $item) {

        $validation = ccds_start_day_validate_payload(
            array(
                'status' => 'ok',
                'result' => array(
                    'fecha' => $original['fecha'],
                    'items' => array($item)
                )
            )
        );

        if (
            is_wp_error($validation)
            || (float) ($item['price'] ?? 0) <= 0
        ) {
            $excluded_count++;

            if (count($excluded_examples) < 20) {
                $excluded_examples[] = $item['sku'];
            }

            continue;
        }

        $accepted[] = $item;
    }

    if (!$accepted) {
        return new WP_Error(
            'start_day_no_eligible',
            'No existen registros comerciales elegibles.'
        );
    }

    $validated = ccds_start_day_validate_payload(
        array(
            'status' => 'ok',
            'result' => array(
                'fecha' => $original['fecha'],
                'items' => $accepted
            )
        )
    );

    if (is_wp_error($validated)) {
        return $validated;
    }

    $validated['received_count'] = $original['count'];
    $validated['excluded_count'] = $excluded_count;
    $validated['excluded_examples'] = $excluded_examples;

    return $validated;
}

function ccds_catalog_request_page($mode, $offset = 0) {

    $result = ccds_catalog_request_page_once(
        $mode,
        $offset
    );

    if (
        is_wp_error($result)
        && $result->get_error_code() === 'catalog_401'
    ) {

        $quota = ccds_api_guard_check('catalog');

        if (is_wp_error($quota)) {
            return $quota;
        }

        return ccds_catalog_request_page_once(
            $mode,
            $offset
        );
    }

    return $result;
}

function ccds_catalog_request_page_once($mode, $offset = 0) {
    if (!in_array($mode, array('complete','paged'), true) || $offset < 0) {
        return new WP_Error('catalog_mode', 'Modo de descarga invalido.');
    }
    $quota = ccds_api_guard_check('catalog');

    if (is_wp_error($quota)) {
        return $quota;
    }

    $token = ccds_catalog_get_token();
    if (is_wp_error($token)) { return $token; }
    // Temp file: not in public uploads, never publish raw provider data.
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $temp = wp_tempnam('ccds-catalog.json');
    if (!$temp) { return new WP_Error('catalog_temp', 'No se pudo preparar archivo temporal.'); }
    $attempt = ccds_api_guard_start('catalog');
    if (is_wp_error($attempt)) { @unlink($temp); return $attempt; }
    $url = 'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/catalogo';
    if ($mode === 'paged') {
        $url = add_query_arg(array('limit'=>500,'offset'=>(int)$offset), $url);
    }
    $response = null;

    try {

        try {

            $response = wp_safe_remote_get(
                $url,
                array(
                    'timeout' => 180,
                    'redirection' => 0,
                    'sslverify' => true,
                    'decompress' => true,
                    'stream' => true,
                    'filename' => $temp,
                    'headers' => array(
                        'Accept' => 'application/json',
                        'Authorization' => 'Bearer ' . $token
                    )
                )
            );

        } finally {

            ccds_api_guard_finish(
                'catalog',
                $attempt,
                $response
            );
        }
        if (is_wp_error($response)) {

            return new WP_Error(
                'catalog_network',
                'Fallo HTTPS o tiempo de espera al descargar el catalogo.',
                array(
                    'retryable' => true
                )
            );
        }
        $http = (int) wp_remote_retrieve_response_code($response);
        if ($http === 401) {

            delete_transient('ccds_deltron_token');

            return new WP_Error(
                'catalog_401',
                'Deltron rechazo el token de autenticacion.'
            );
        }
        if ($http === 403) { return new WP_Error('catalog_403', 'Deltron rechazo el permiso o la IP de salida.'); }
        if ($http === 429) { return new WP_Error('catalog_429', 'Cuota agotada. El plugin puso el endpoint en pausa.'); }
        if ($http !== 200) {

            $transient = in_array(
                $http,
                array(500, 502, 503, 504),
                true
            );

            return new WP_Error(
                'catalog_http',
                'Deltron respondio HTTP ' . $http . '.',
                array(
                    'http_status' => $http,
                    'retryable' => $transient
                )
            );
        }
        clearstatcache(true, $temp);
        $size = (int) @filesize($temp);
        // Bounded in-memory parse: refuse rather than exhausting small Hostinger plans.
        $max_bytes = defined('CCDS_CATALOG_MAX_JSON_BYTES')
            ? max(1024*1024, min(64*1024*1024, (int) CCDS_CATALOG_MAX_JSON_BYTES)) : 32*1024*1024;
        if ($size < 10 || $size > $max_bytes) {
            return new WP_Error('catalog_size', 'Respuesta de ' . size_format($size) . ' fuera del limite de memoria seguro (' . size_format($max_bytes) . '). No se reemplazo el catalogo.');
        }
        $raw = @file_get_contents($temp);
        if (!is_string($raw)) { return new WP_Error('catalog_read', 'No se pudo leer la respuesta temporal.'); }
        $body = json_decode($raw, true, 512, JSON_BIGINT_AS_STRING);
        unset($raw);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
            return new WP_Error('catalog_json', 'Respuesta JSON incompleta o no valida. No se reemplazo el catalogo.');
        }
        return $body;
    } finally {
        @unlink($temp);
    }
}

/** Fetch one API page per admin action, respecting quota and saved offsets. */
function ccds_catalog_download_step(
    $mode,
    $new = false,
    $background = false,
    $expected_run_id = 0
) {
    $scheduled = $background && doing_action('ccds_daily_catalog_download') &&
        get_option('ccds_auto_catalog_enabled') === 'yes' && (int)get_option('ccds_sync_paused',1) === 0;
    if (
        ($background && !$scheduled)
        || (!$scheduled && !current_user_can('manage_options'))
    ) {
        return new WP_Error(
            'forbidden',
            'Permiso insuficiente o descarga programada no autorizada.'
        );
    }
    if (!ccds_catalog_storage_ready()) { return new WP_Error('storage', 'Tablas de catalogo no disponibles.'); }
    if (!in_array($mode, array('complete','paged'), true)) { return new WP_Error('mode', 'Modo desconocido.'); }
    $run = $new ? null : ccds_catalog_pending_run();
    if ($expected_run_id > 0 && (
        $new
        || !$run
        || (int) $run['id'] !== (int) $expected_run_id
        || ($run['status'] ?? '') !== 'collecting'
    )) {
        return new WP_Error(
            'catalog_retry_run',
            'La captura pendiente ya no corresponde a la descarga autorizada.'
        );
    }

    if ($run && $run['mode'] !== $mode) { return new WP_Error('mode_mismatch', 'Hay una descarga pendiente con otro modo. Inicia una nueva version conscientemente.'); }
    if (!$run) {
        $id = ccds_catalog_new_run($mode);
        if (is_wp_error($id)) { return $id; }
        $run = ccds_catalog_get_run($id);
    }

    if (!$run || ($run['status'] ?? '') !== 'collecting') {
        return new WP_Error(
            'catalog_run',
            'No se pudo verificar la captura pendiente.'
        );
    }

    $body = ccds_catalog_request_page($mode, (int) $run['next_offset']);
    if (is_wp_error($body)) {
        // Leave collecting on rate-limit/network problems, enabling manual resume.
        return $body;
    }
    $saved = ccds_catalog_save_page((int) $run['id'], $body);
    if (is_wp_error($saved)) {
        // Inconsistent data means the staged version must not be resumed or promoted.
        global $wpdb;
        $wpdb->update(ccds_catalog_runs_table(), array('status'=>'failed','error_code'=>sanitize_key($saved->get_error_code())), array('id'=>(int)$run['id']), array('%s','%s'), array('%d'));
        return $saved;
    }
    if (!empty($saved['done']) && function_exists('ccds_catalog_schedule_processing')) {
        ccds_catalog_schedule_processing((int)$saved['run_id']);
    }
    return $saved;
}
