<?php
/** Preparacion comercial diaria. Sin escrituras en WooCommerce. */
if (!defined('ABSPATH')) { exit; }

// Single clock for scheduling and its offline test.
if (!function_exists('ccds_daily_now')) {
    function ccds_daily_now() { return time(); }
}
function ccds_daily_lima_now() {
    return (new DateTimeImmutable('@'.ccds_daily_now()))->setTimezone(new DateTimeZone('America/Lima'));
}

function ccds_daily_commercial_allowed() {
    return doing_action('ccds_daily_catalog_download')
        && get_option('ccds_auto_catalog_enabled') === 'yes'
        && (int) get_option('ccds_sync_paused', 1) === 0;
}

function ccds_daily_schedule_commercial_retry(
    $error,
    $retry = 0
) {

    $retry = absint($retry);

    if (
        !is_wp_error($error)
        || !ccds_daily_commercial_allowed()
        || $retry >= 2
        || !function_exists('as_schedule_single_action')
    ) {
        return false;
    }

    if (!in_array(
        $error->get_error_code(),
        array(
            'start_day_network',
            'start_day_transient_http'
        ),
        true
    )) {
        return false;
    }

    $quota = ccds_api_guard_check('start_day');

    if (is_wp_error($quota)) {
        return false;
    }

    $now = ccds_daily_lima_now();

    $today = $now->format('Y-m-d');

    $delay = 300 * (2 ** $retry);
    $scheduled_at = ccds_daily_now() + $delay;

    $scheduled_date = (new DateTimeImmutable(
        '@' . $scheduled_at
    ))->setTimezone(
        new DateTimeZone('America/Lima')
    )->format('Y-m-d');

    if ($scheduled_date !== $today) {
        return false;
    }

    if (
        get_option(
            'ccds_daily_commercial_attempt_date',
            ''
        ) !== $today
    ) {
        return false;
    }

    $state = array(
        'date' => $today,
        'retry' => $retry + 1,
        'not_before' => $scheduled_at
    );

    update_option(
        'ccds_daily_commercial_retry_state',
        $state,
        false
    );

    if (
        get_option(
            'ccds_daily_commercial_retry_state'
        ) !== $state
    ) {
        return false;
    }

    try {

        $action_id = as_schedule_single_action(
            $scheduled_at,
            'ccds_daily_catalog_download',
            array($today, $retry + 1),
            'compuciber-deltron',
            true
        );

    } catch (Throwable $error) {

        $action_id = 0;
    }

    if (!$action_id) {

        delete_option(
            'ccds_daily_commercial_retry_state'
        );

        return false;
    }

    return true;
}

/** Llamar con el bloqueo comercial compartido ya adquirido. */
function ccds_daily_prepare_commercial(
    $retry_date = '',
    $retry = 0
) {

    if (!ccds_daily_commercial_allowed()) {
        return new WP_Error(
            'paused',
            'Descarga diaria no autorizada.'
        );
    }

    global $wpdb;

    $lock = hash(
        'sha256',
        DB_NAME . '|' . $wpdb->prefix . '|ccds_daily_activation'
    );

    $held = $wpdb->get_var($wpdb->prepare(
        'SELECT GET_LOCK(%s, 0)',
        $lock
    ));

    if ((string) $held !== '1') {
        return new WP_Error(
            'start_day_activation_locked',
            'Activacion comercial en curso.'
        );
    }

    try {

        if (!ccds_start_day_storage_ready()) {
            return new WP_Error(
                'start_day_storage',
                'Almacenamiento comercial no disponible.'
            );
        }

        $today = (ccds_daily_lima_now())->format('Y-m-d');
        $retry = absint($retry);

        if ($retry > 0) {

            $state = get_option(
                'ccds_daily_commercial_retry_state',
                array()
            );

            if (
                $retry > 2
                || $retry_date !== $today
                || ($state['date'] ?? '') !== $today
                || (int) ($state['retry'] ?? 0) !== $retry
                || (int) ($state['not_before'] ?? 0) > ccds_daily_now()
                || get_option(
                    'ccds_daily_commercial_attempt_date',
                    ''
                ) !== $today
            ) {
                return new WP_Error(
                    'start_day_retry_invalid',
                    'Reintento comercial vencido o no autorizado.'
                );
            }

            if (!delete_option(
                'ccds_daily_commercial_retry_state'
            )) {
                return new WP_Error(
                    'start_day_retry_state',
                    'No se pudo consumir la autorizacion de reintento.'
                );
            }
        }
        $latest = ccds_start_day_latest_ready();

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'start_day_ready_read',
                'No se pudo comprobar la captura anterior.'
            );
        }

        if (!is_wp_error(ccds_start_day_ready_guard($latest))) {

            return array(
                'run_id' => (int) $latest['id'],
                'count' => (int) $latest['item_count'],
                'reused' => true
            );
        }

        if (!ccds_daily_commercial_allowed()) {
            return new WP_Error(
                'paused',
                'Descarga diaria no autorizada.'
            );
        }

        $previous = (string) get_option(
            'ccds_daily_commercial_attempt_date',
            ''
        );

        if (
            $retry === 0
            && $previous !== ''
            && strcmp($previous, $today) >= 0
        ) {
            return new WP_Error(
                'start_day_attempted',
                'Ya se intento la descarga comercial de este dia. Revisar el resultado.'
            );
        }

        $quota = ccds_api_guard_check('start_day');

        if (is_wp_error($quota)) {
            return $quota;
        }

        // Registrar el intento antes de llamar a la API.
        update_option(
            'ccds_daily_commercial_attempt_date',
            $today,
            false
        );

        if (
            (string) get_option(
                'ccds_daily_commercial_attempt_date',
                ''
            ) !== $today
        ) {
            return new WP_Error(
                'start_day_attempt_write',
                'No se pudo registrar el intento diario.'
            );
        }

        $body = ccds_start_day_fetch_payload(true);

        if (is_wp_error($body)) {
            return $body;
        }

        $completed_at = current_time('mysql', true);

        $validated = ccds_start_day_prepare_commercial_payload(
            $body
        );

        unset($body);

        if (is_wp_error($validated)) {
            return $validated;
        }

        $guard = ccds_start_day_ready_guard(array(
            'status' => 'ready',
            'source_date' => $validated['fecha'],
            'item_count' => $validated['count'],
            'completed_at' => $completed_at
        ));

        if (is_wp_error($guard)) {
            return $guard;
        }

        if (!ccds_daily_commercial_allowed()) {
            return new WP_Error(
                'paused',
                'Descarga recibida, activacion cancelada por pausa.'
            );
        }

        $saved = ccds_start_day_save_validated(
            $validated,
            false,
            false,
            $completed_at
        );

        if (is_wp_error($saved)) {
            return $saved;
        }

        $saved['received_count'] = $validated['received_count'];
        $saved['excluded_count'] = $validated['excluded_count'];
        $saved['reused'] = false;

        return $saved;

    } finally {

        $wpdb->get_var($wpdb->prepare(
            'SELECT RELEASE_LOCK(%s)',
            $lock
        ));
    }
}