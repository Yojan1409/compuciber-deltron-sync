<?php
/**
 * CompuCiber Deltron Sync.
 * Credenciales cifradas y autenticacion de solo lectura.
 */

if (!defined('ABSPATH')) {
    exit;
}

function ccds_api_crypt_key() {
    return hash(
        'sha256',
        wp_salt('auth') . '|ccds-deltron-v1',
        true
    );
}

function ccds_api_encrypt($plain) {

    if (!function_exists('openssl_encrypt')) {
        return false;
    }

    try {
        $iv = random_bytes(12);
    } catch (Throwable $e) {
        return false;
    }

    $tag = '';

    $cipher = openssl_encrypt(
        $plain,
        'aes-256-gcm',
        ccds_api_crypt_key(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($cipher === false || strlen($tag) !== 16) {
        return false;
    }

    return base64_encode($iv . $tag . $cipher);
}

function ccds_api_decrypt($sealed) {

    if (
        !is_string($sealed) ||
        !function_exists('openssl_decrypt')
    ) {
        return false;
    }

    $raw = base64_decode($sealed, true);

    if ($raw === false || strlen($raw) < 29) {
        return false;
    }

    return openssl_decrypt(
        substr($raw, 28),
        'aes-256-gcm',
        ccds_api_crypt_key(),
        OPENSSL_RAW_DATA,
        substr($raw, 0, 12),
        substr($raw, 12, 16)
    );
}

function ccds_api_credentials() {

    $plain = ccds_api_decrypt(
        get_option('ccds_deltron_credentials', '')
    );

    $data = $plain === false
        ? null
        : json_decode($plain, true);

    if (
        !is_array($data) ||
        empty($data['api_key']) ||
        empty($data['api_secret']) ||
        !is_string($data['api_key']) ||
        !is_string($data['api_secret'])
    ) {
        return null;
    }

    return $data;
}

function ccds_api_save_credentials($key, $secret) {

    $key = trim($key);
    $secret = trim($secret);

    if (
        !$key ||
        !$secret ||
        strlen($key) > 512 ||
        strlen($secret) > 512 ||
        preg_match('/[\r\n]/', $key . $secret)
    ) {
        return false;
    }

    $sealed = ccds_api_encrypt(
        wp_json_encode(array(
            'api_key' => $key,
            'api_secret' => $secret
        ))
    );

    if ($sealed === false) {
        return false;
    }

    if (!update_option(
        'ccds_deltron_credentials',
        $sealed,
        false
    )) {
        return false;
    }

    delete_transient('ccds_deltron_token');

    return true;
}

/**
 * Obtener o reutilizar token.
 *
 * Nunca modifica WooCommerce.
 * Nunca devuelve el token a la pantalla.
 */
function ccds_api_check_connection() {

    $cached = ccds_api_decrypt(
        get_transient('ccds_deltron_token')
    );

    $data = $cached === false
        ? null
        : json_decode($cached, true);

    if (
        is_array($data) &&
        !empty($data['token']) &&
        !empty($data['valid_until']) &&
        (int) $data['valid_until'] > time()
    ) {
        return array(
            'status' => 'cached',
            'ip' => $data['client_ip'] ?? ''
        );
    }

    $credentials = ccds_api_credentials();

    if (!$credentials) {
        return array('status' => 'missing');
    }

    $attempt = ccds_api_guard_start('auth_token');
    if (is_wp_error($attempt)) { return array('status' => '429'); }

    $response = null;

    try {

        $response = wp_safe_remote_post(
            'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/auth/token',
            array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json'
                ),
                'body' => wp_json_encode($credentials),
                'timeout' => 25,
                'redirection' => 0,
                'sslverify' => true,
                'limit_response_size' => 65536
            )
        );

    } finally {

        ccds_api_guard_finish(
            'auth_token',
            $attempt,
            $response
        );
    }

    if (is_wp_error($response)) {
        return array('status' => 'network');
    }

    $http = (int) wp_remote_retrieve_response_code(
        $response
    );

    if ($http !== 200) {

        $known = array(
            401 => '401',
            403 => '403',
            422 => '422',
            429 => '429'
        );

        return array(
            'status' => $known[$http] ?? 'http_error'
        );
    }

    $body = json_decode(
        wp_remote_retrieve_body($response),
        true
    );

    $result = is_array($body)
        ? ($body['result'] ?? null)
        : null;

    if (
        !is_array($result) ||
        ($body['status'] ?? '') !== 'ok' ||
        empty($result['token']) ||
        !is_string($result['token']) ||
        !isset($result['expires_in']) ||
        !is_numeric($result['expires_in'])
    ) {
        return array('status' => 'invalid_response');
    }

    $ttl = min(
        86400,
        (int) $result['expires_in']
    ) - 300;

    if ($ttl < 60) {
        return array('status' => 'invalid_response');
    }

    $ip = (
        isset($result['client_ip']) &&
        filter_var(
            $result['client_ip'],
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4
        )
    )
        ? $result['client_ip']
        : '';

    $sealed = ccds_api_encrypt(
        wp_json_encode(array(
            'token' => $result['token'],
            'client_ip' => $ip,
            'valid_until' => time() + $ttl
        ))
    );

    if (
        $sealed === false ||
        !set_transient(
            'ccds_deltron_token',
            $sealed,
            $ttl
        )
    ) {
        return array('status' => 'cache_error');
    }

    return array(
        'status' => 'success',
        'ip' => $ip
    );
}

/**
 * PASO 60 - Consulta real por SKU Deltron.
 *
 * SOLO LECTURA.
 * No crea ni modifica productos WooCommerce.
 */
function ccds_api_preview_sku($raw_sku) {

    $result = ccds_api_preview_sku_once($raw_sku);

    if (
        is_array($result)
        && empty($result['ok'])
        && ($result['code'] ?? '') === '401'
    ) {

        $quota = ccds_api_guard_check('catalog_sku');

        if (is_wp_error($quota)) {

            return array(
                'ok' => false,
                'code' => $quota->get_error_code(),
                'message' => $quota->get_error_message()
            );
        }

        return ccds_api_preview_sku_once($raw_sku);
    }

    return $result;
}

function ccds_api_preview_sku_once($raw_sku) {

    $fail = static function ($code, $message) {
        return array(
            'ok' => false,
            'code' => $code,
            'message' => $message
        );
    };

    if (!current_user_can('manage_options')) {
        return $fail(
            'forbidden',
            'Sin permiso para consultar la API.'
        );
    }

    $sku = is_string($raw_sku)
        ? trim($raw_sku)
        : '';

    if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)) {
        return $fail(
            'invalid_sku',
            'SKU invalido. Usa letras, numeros, puntos o guiones.'
        );
    }

    $quota = ccds_api_guard_check('catalog_sku');

    if (is_wp_error($quota)) {

        return $fail(
            $quota->get_error_code(),
            $quota->get_error_message()
        );
    }

    // Reutilizar el token del paso anterior.
    $auth = ccds_api_check_connection();

    if (!in_array(
        $auth['status'] ?? '',
        array('success', 'cached'),
        true
    )) {
        return $fail(
            'auth',
            'No se pudo obtener el token. Revisa Conexion API.'
        );
    }

    $sealed = get_transient('ccds_deltron_token');

    $plain = is_string($sealed)
        ? ccds_api_decrypt($sealed)
        : false;

    $token_data = is_string($plain)
        ? json_decode($plain, true)
        : null;

    $token = is_array($token_data)
        ? ($token_data['token'] ?? null)
        : null;

    if (!is_string($token) || $token === '') {
        return $fail(
            'auth',
            'No se pudo recuperar el token guardado.'
        );
    }

    // Endpoint oficial de producto individual.
    $url =
        'https://api.deltron.com.pe/vadhsgytGn/partner-service/api/catalogo/sku/'
        . rawurlencode($sku);

    $attempt = ccds_api_guard_start('catalog_sku');
    if (is_wp_error($attempt)) {
        return $fail($attempt->get_error_code(), $attempt->get_error_message());
    }

    $response = null;

    try {

        $response = wp_safe_remote_get(
            $url,
            array(
                'headers' => array(
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $token
                ),
                'timeout' => 30,
                'redirection' => 0,
                'sslverify' => true,
                'limit_response_size' => 1048576
            )
        );

    } finally {

        ccds_api_guard_finish(
            'catalog_sku',
            $attempt,
            $response
        );
    }

    if (is_wp_error($response)) {
        return $fail(
            'network',
            'Error de conexion HTTPS con Deltron.'
        );
    }

    $http = (int) wp_remote_retrieve_response_code(
        $response
    );

    if ($http === 401) {
        delete_transient('ccds_deltron_token');

        return $fail(
            '401',
            'Deltron rechazo la autenticacion. Revisa la conexion API.'
        );
    }

    if ($http === 403) {
        return $fail(
            '403',
            'Acceso rechazado. Revisa permisos e IP autorizada.'
        );
    }

    if ($http === 404) {
        return $fail(
            '404',
            'Deltron no encontro un producto con ese SKU.'
        );
    }

    if ($http === 422) {
        return $fail(
            '422',
            'Deltron rechazo el formato del SKU.'
        );
    }

    if ($http === 429) {
        return $fail(
            '429',
            'Limite de solicitudes alcanzado. No repitas la consulta.'
        );
    }

    if ($http !== 200) {
        return $fail(
            'http',
            'Deltron devolvio HTTP ' . $http . '.'
        );
    }

    $body = json_decode(
        wp_remote_retrieve_body($response),
        true
    );

    $item = is_array($body)
        ? ($body['result'] ?? null)
        : null;

    if (
        ($body['status'] ?? '') !== 'ok' ||
        !is_array($item)
    ) {
        return $fail(
            'format',
            'La respuesta no tiene el formato esperado.'
        );
    }

    $returned_sku = is_string($item['sku'] ?? null)
        ? $item['sku']
        : '';

    if (
        $returned_sku === '' ||
        strcasecmp($returned_sku, $sku) !== 0
    ) {
        return $fail(
            'mismatch',
            'El SKU devuelto no coincide con el solicitado.'
        );
    }

    $string_field = static function ($key) use ($item) {
        return is_string($item[$key] ?? null)
            ? sanitize_text_field($item[$key])
            : '';
    };

    $money = static function ($key) use ($item) {

        $value = $item[$key] ?? null;

        if (
            !is_numeric($value) ||
            !is_finite((float) $value) ||
            (float) $value < 0
        ) {
            return null;
        }

        return round((float) $value, 2);
    };

    // Conservar el stock separado por almacen.
    $warehouses = array();

    $stock = $item['stock'] ?? null;

    $raw_warehouses = is_array($stock)
        ? ($stock['almacenes'] ?? array())
        : array();

    if (is_array($raw_warehouses)) {

        foreach (
            array_slice($raw_warehouses, 0, 25)
            as $warehouse
        ) {

            if (!is_array($warehouse)) {
                continue;
            }

            $name = $warehouse['almacen_name'] ?? null;
            $quantity = $warehouse['cantidad'] ?? null;

            $warehouses[] = array(
                'name' => is_string($name)
                    ? sanitize_text_field($name)
                    : 'Almacen',

                'quantity' => (
                    is_numeric($quantity) &&
                    (float) $quantity >= 0
                )
                    ? (int) $quantity
                    : null,

                'more' => !empty($warehouse['hay_mas'])
            );
        }
    }

    // Solo devolver los campos necesarios para la prueba.
    return array(
        'ok' => true,
        'code' => 'ok',
        'message' =>
            'Consulta real completada. WooCommerce no fue modificado.',

        'product' => array(
            'sku' => $returned_sku,
            'name' => $string_field('name'),
            'part_number' => $string_field('part_number'),
            'brand' => $string_field('brand_name'),
            'category' => $string_field('category_name'),
            'supplier_status' => $string_field('status'),
            'price' => $money('price'),
            'promo_price' => $money('price_promo'),
            'warehouses' => $warehouses
        )
    );
}