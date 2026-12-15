<?php
/**
 * Cuotas conservadoras por instalacion, bloqueo temporal y trazabilidad.
 * No refleja consumos hechos desde otras instalaciones o desde el portal.
 */
if (!defined('ABSPATH')) { exit; }

function ccds_api_guard_table() {
    global $wpdb;
    return $wpdb->prefix . 'ccds_api_usage';
}

function ccds_api_guard_install() {
    if (!current_user_can('manage_options')) { return; }
    if (get_option('ccds_usage_schema') === '2' && ccds_api_guard_ready()) { return; }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = ccds_api_guard_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        endpoint varchar(40) NOT NULL,
        requested_at datetime NOT NULL,
        http_code smallint(5) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY endpoint_time (endpoint,requested_at)
    ) $charset;");
    if (ccds_api_guard_ready()) { update_option('ccds_usage_schema', '2', false); }
}
add_action('admin_init', 'ccds_api_guard_install');

function ccds_api_guard_ready() {
    global $wpdb;
    $table = ccds_api_guard_table();
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
}

function ccds_api_guard_windows() {
    return array('minute'=>60, 'hour'=>3600, 'four_hours'=>14400, 'day'=>86400);
}

/**
 * Preflight local; assumes no knowledge of other systems' API calls.
 * Records attempted calls BEFORE sending, to avoid exceeding after timeouts.
 */
function ccds_api_guard_check($endpoint) {
    if (!ccds_api_guard_ready()) { return new WP_Error('quota_store', 'No existe el registro de cuotas; solicitud cancelada.'); }
    $rules = ccds_quota_effective_rules();
    if (!isset($rules[$endpoint])) { return new WP_Error('quota_endpoint', 'Endpoint desconocido; solicitud cancelada.'); }
    $until = (int) get_option('ccds_api_cooldown_' . $endpoint, 0);
    if ($until > time()) {
        return new WP_Error('quota_cooldown', 'Deltron solicito una pausa. Reintenta despues de ' . wp_date('d/m H:i', $until) . '.');
    }
    global $wpdb;
    $table = ccds_api_guard_table();
    $now = time();
    foreach ($rules[$endpoint]['limits'] as $window => $maximum) {
        $seconds = ccds_api_guard_windows()[$window] ?? 0;
        if (!$seconds) { return new WP_Error('quota_rule', 'Ventana de cuota desconocida.'); }
        $cutoff = gmdate('Y-m-d H:i:s', $now - $seconds);
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE endpoint = %s AND requested_at > %s",
            $endpoint, $cutoff
        ));
        if ($wpdb->last_error !== '') { return new WP_Error('quota_query', 'Error al comprobar el historial de cuotas.'); }
        if ($count >= (int) $maximum) {
            return new WP_Error('quota_limit', sprintf('Límite local de %s (%d por %s) alcanzado. No repetir.', $rules[$endpoint]['label'], $maximum, $window));
        }
    }
    return true;
}

function ccds_api_guard_start($endpoint) {
    // One short-lived global lock for authorization and simultaneous API calls.
    $lock = 'ccds_api_request_mutex';
    if (!add_option($lock, (string) time(), '', false)) {
        $old = (int) get_option($lock);
        if ($old && $old < time() - 330) { delete_option($lock); }
        if (!add_option($lock, (string) time(), '', false)) {
            return new WP_Error('quota_busy', 'Hay otra consulta a Deltron en curso.');
        }
    }
    $checked = ccds_api_guard_check($endpoint);
    if (is_wp_error($checked)) {
        delete_option($lock);
        return $checked;
    }
    global $wpdb;
    $saved = $wpdb->insert(ccds_api_guard_table(), array(
        'endpoint'=>$endpoint,
        'requested_at'=>current_time('mysql', true),
        'http_code'=>0
    ), array('%s','%s','%d'));
    if ($saved !== 1) {
        delete_option($lock);
        return new WP_Error('quota_write', 'No se pudo registrar el intento; solicitud cancelada.');
    }
    return (int) $wpdb->insert_id;
}

/**
 * Interpretar Retry-After sin reducir la espera del proveedor.
 * Admite segundos y fechas HTTP.
 */
function ccds_api_retry_after_until($retry, $now = null) {

    $now = $now === null ? time() : (int) $now;

    $seconds = 3600;

    if (is_scalar($retry)) {

        $value = trim((string) $retry);

        if (preg_match('/^\d+$/D', $value)) {

            $digits = ltrim($value, '0');

            if ($digits === '') {
                $digits = '0';
            }

            $maximum = (string) (PHP_INT_MAX - $now);

            if (
                strlen($digits) > strlen($maximum)
                || (
                    strlen($digits) === strlen($maximum)
                    && strcmp($digits, $maximum) > 0
                )
            ) {
                return PHP_INT_MAX;
            }

            $seconds = (int) $digits;

        } elseif ($value !== '') {

            $date = DateTimeImmutable::createFromFormat(
                '!D, d M Y H:i:s \G\M\T',
                $value,
                new DateTimeZone('UTC')
            );

            if (
                $date instanceof DateTimeImmutable
                && $date->format('D, d M Y H:i:s \G\M\T')
                    === $value
            ) {

                $seconds = max(
                    0,
                    $date->getTimestamp() - $now
                );
            }
        }
    }

    $seconds = max(60, $seconds);

    if ($seconds > PHP_INT_MAX - $now) {
        return PHP_INT_MAX;
    }

    return $now + $seconds;
}

function ccds_api_guard_finish($endpoint, $attempt_id, $response = null) {
    global $wpdb;
    $http = !is_wp_error($response) && is_array($response)
        ? (int) wp_remote_retrieve_response_code($response) : 0;
    if ($attempt_id > 0) {
        $wpdb->update(ccds_api_guard_table(), array('http_code'=>$http), array('id'=>$attempt_id), array('%d'), array('%d'));
    }
    if ($http === 429) {

        $retry = is_array($response)
            ? wp_remote_retrieve_header(
                $response,
                'retry-after'
            )
            : '';

        $until = ccds_api_retry_after_until($retry);

        $option = 'ccds_api_cooldown_' . $endpoint;

        $previous = (int) get_option(
            $option,
            0
        );

        update_option(
            $option,
            max($previous, $until),
            false
        );
    }
    delete_option('ccds_api_request_mutex');
}

function ccds_api_usage_summary() {
    if (!ccds_api_guard_ready()) { return array(); }
    global $wpdb;
    $table = ccds_api_guard_table();
    $cutoff = gmdate('Y-m-d H:i:s', time() - 86400);
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT endpoint, COUNT(*) AS total FROM $table WHERE requested_at > %s GROUP BY endpoint",
        $cutoff
    ), ARRAY_A);
    $result = array();
    foreach ((array) $rows as $row) { $result[$row['endpoint']] = (int) $row['total']; }
    return $result;
}
