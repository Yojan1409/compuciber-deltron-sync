<?php
/** Scheduled read-only catalog refresh; no automatic WooCommerce import. */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/daily-commercial.php';

function ccds_catalog_setup_schedule() {
    $enabled = get_option('ccds_auto_catalog_enabled') === 'yes';
    $event = wp_next_scheduled('ccds_daily_catalog_download');
    if (!$enabled) {
        if ($event) { wp_clear_scheduled_hook('ccds_daily_catalog_download'); }

        delete_option('ccds_daily_catalog_retry_state');
        delete_option('ccds_daily_commercial_retry_state');

        return;
    }
    if (!$event) {
        try {
            $full=function_exists('ccds_full_mode') && ccds_full_mode();
            $hour=$full?get_option('ccds_full_download_time','02:30'):'02:30';
            if (!is_string($hour) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$hour)) $hour='02:30';
            $zone=$full?new DateTimeZone('America/Lima'):wp_timezone();
            $local=new DateTimeImmutable(($full?'today ':'tomorrow ').$hour.':00',$zone);
            if ($full && $local->getTimestamp()<=time()) $local=$local->modify('+1 day');
            wp_schedule_event($local->getTimestamp(), 'daily', 'ccds_daily_catalog_download');
        } catch (Throwable $e) {
            // Leave scheduler disabled on timezone errors; no silent API calls.
            update_option('ccds_auto_catalog_enabled','no',false);
        }
    }
}
add_action('admin_init', 'ccds_catalog_setup_schedule');

/** Programar la recuperacion de una captura automatica identificada. */
function ccds_daily_schedule_catalog_retry(
    $error,
    $run_id,
    $daily_run_id,
    $previous_run_id,
    $today,
    $retry
) {
    if (
        !is_wp_error($error)
        || !in_array(
            $error->get_error_code(),
            array('catalog_network', 'catalog_http'),
            true
        )
        || empty($error->get_error_data()['retryable'])
        || $retry >= 2
        || !ccds_daily_commercial_allowed()
        || !function_exists('as_schedule_single_action')
        || is_wp_error(ccds_api_guard_check('catalog'))
    ) {
        return false;
    }

    $pending = ccds_catalog_pending_run();
    $active = ccds_catalog_active_run();

    if (
        !$pending
        || (int) ($pending['id'] ?? 0) !== $run_id
        || ($pending['status'] ?? '') !== 'collecting'
        || ($pending['mode'] ?? '') !== 'complete'
        || (int) ($active['id'] ?? 0) !== $previous_run_id
        || get_option('ccds_daily_catalog_attempt_date', '') !== $today
    ) {
        return false;
    }

    $scheduled_at = ccds_daily_now() + 300 * (2 ** $retry);

    $scheduled_date = (new DateTimeImmutable('@' . $scheduled_at))
        ->setTimezone(new DateTimeZone('America/Lima'))
        ->format('Y-m-d');

    if ($scheduled_date !== $today) {
        return false;
    }

    $state = array(
        'date' => $today,
        'run_id' => $run_id,
        'daily_run_id' => $daily_run_id,
        'previous_run_id' => $previous_run_id,
        'retry' => $retry + 1,
        'not_before' => $scheduled_at
    );

    update_option(
        'ccds_daily_catalog_retry_state',
        $state,
        false
    );

    if (get_option('ccds_daily_catalog_retry_state') !== $state) {
        return false;
    }

    try {

        $action_id = as_schedule_single_action(
            $scheduled_at,
            'ccds_daily_catalog_download',
            array($today, $retry + 1, $run_id),
            'compuciber-deltron',
            true
        );

    } catch (Throwable $error) {

        $action_id = 0;
    }

    if (!$action_id) {

        delete_option('ccds_daily_catalog_retry_state');

        return false;
    }

    return true;
}

/** Ejecutar una descarga bajo el bloqueo compartido. */
function ccds_daily_run_catalog_attempt(
    $run_id,
    $daily_run_id,
    $previous_run_id,
    $today,
    $retry,
    $started_at
) {

    $result = ccds_catalog_download_step(
        'complete',
        false,
        true,
        $run_id
    );

    $state = is_wp_error($result)
        ? $result->get_error_code()
        : (!empty($result['done']) ? 'ready' : 'incomplete');

    $retry_scheduled = is_wp_error($result)
        && ccds_daily_schedule_catalog_retry(
            $result,
            $run_id,
            $daily_run_id,
            $previous_run_id,
            $today,
            $retry
        );

    update_option(
        'ccds_catalog_last_scheduler_result',
        array(
            'status' => $retry_scheduled
                ? 'retry_scheduled'
                : sanitize_key($state),
            'at' => current_time('mysql', true)
        ),
        false
    );

    ccds_catalog_record_auto_execution(
        'catalog',
        $run_id,
        $retry_scheduled
            ? 'retry_scheduled'
            : (
                is_wp_error($result)
                    ? 'download_error'
                    : (
                        !empty($result['done'])
                            ? 'download_ready'
                            : 'download_incomplete'
                    )
            ),
        $started_at,
        array(
            'daily_run_id' => $daily_run_id,
            'error' => is_wp_error($result)
                ? $result->get_error_code()
                : ''
        )
    );
    if (!is_wp_error($result) && !empty($result['done']) && function_exists('ccds_daily_prepare_drafts_locked')) {
        ccds_daily_prepare_drafts_locked((int)$run_id);
    }
}

/** Recuperar exclusivamente el intento automatico autorizado. */
function ccds_daily_resume_catalog_retry(
    $retry_date,
    $retry,
    $run_id,
    $started_at
) {

    $today = (ccds_daily_lima_now())->format('Y-m-d');

    $state = get_option(
        'ccds_daily_catalog_retry_state',
        array()
    );

    $pending = ccds_catalog_pending_run();
    $active = ccds_catalog_active_run();
    $daily = ccds_start_day_latest_ready();

    $valid = $retry >= 1 && $retry <= 2
        && $retry_date === $today
        && ($state['date'] ?? '') === $today
        && (int) ($state['retry'] ?? 0) === $retry
        && (int) ($state['run_id'] ?? 0) === $run_id
        && (int) ($state['not_before'] ?? 0) > 0
        && (int) $state['not_before'] <= ccds_daily_now()
        && get_option('ccds_daily_catalog_attempt_date', '') === $today
        && $pending
        && (int) ($pending['id'] ?? 0) === $run_id
        && ($pending['status'] ?? '') === 'collecting'
        && ($pending['mode'] ?? '') === 'complete'
        && (int) ($active['id'] ?? 0) === (int) ($state['previous_run_id'] ?? -1)
        && (int) ($daily['id'] ?? 0) > 0
        && (int) $daily['id'] === (int) ($state['daily_run_id'] ?? 0)
        && !is_wp_error(ccds_start_day_ready_guard($daily));

    if (
        !$valid
        || !delete_option('ccds_daily_catalog_retry_state')
    ) {

        ccds_catalog_record_auto_execution(
            'catalog',
            $run_id,
            'blocked_environment',
            $started_at,
            array(
                'error' => 'catalog_retry_invalid'
            )
        );

        return;
    }

    $quota = ccds_api_guard_check('catalog');

    if (is_wp_error($quota)) {

        ccds_catalog_record_auto_execution(
            'catalog',
            $run_id,
            'download_error',
            $started_at,
            array(
                'daily_run_id' => $daily['id'],
                'error' => $quota->get_error_code()
            )
        );

        return;
    }

    ccds_daily_run_catalog_attempt(
        $run_id,
        (int) $daily['id'],
        (int) ($active['id'] ?? 0),
        $today,
        $retry,
        $started_at
    );
}

add_action('ccds_daily_catalog_download', function (
    $retry_date = '',
    $retry = 0,
    $catalog_retry_run_id = 0
) {
    if (!ccds_daily_commercial_allowed()) {
        if (get_option('ccds_auto_catalog_enabled')==='yes' && (int)get_option('ccds_sync_paused',1)!==0) {
            $date=ccds_daily_lima_now()->format('Y-m-d');
            if (!$retry_date || $retry_date===$date) update_option('ccds_daily_paused_job',array('date'=>$date,'args'=>array($retry_date,(int)$retry,(int)$catalog_retry_run_id)),false);
            ccds_catalog_record_auto_execution('catalog',0,'paused',microtime(true));
        }
        return;
    }

    if (get_option('ccds_catalog_mode', 'complete') !== 'complete') {
        return;
    }

    $started_at = microtime(true);
    $lock = ccds_catalog_acquire_sync_lock();

    if (is_wp_error($lock)) {
        if (function_exists('ccds_full_mode') && ccds_full_mode()) {
            $args=array($retry_date,(int)$retry,(int)$catalog_retry_run_id);
            $next=wp_next_scheduled('ccds_daily_catalog_download',$args);
            if (!$next || $next>time()+600) wp_schedule_single_event(time()+120,'ccds_daily_catalog_download',$args);
        }
        ccds_catalog_record_auto_execution(
            'commercial',
            0,
            'blocked_environment',
            $started_at,
            array('error' => $lock->get_error_code())
        );

        return;
    }

    try {
        if (absint($catalog_retry_run_id) > 0) {

            ccds_daily_resume_catalog_retry(
                $retry_date,
                absint($retry),
                absint($catalog_retry_run_id),
                $started_at
            );

            return;
        }
        $commercial = ccds_daily_prepare_commercial(
            $retry_date,
            $retry
        );

        if (is_wp_error($commercial)) {

            $retry_scheduled =
                ccds_daily_schedule_commercial_retry(
                    $commercial,
                    $retry
                );

            ccds_catalog_record_auto_execution(
                'commercial',
                0,
                $retry_scheduled
                    ? 'retry_scheduled'
                    : 'download_error',
                $started_at,
                array(
                    'error' => $commercial->get_error_code()
                )
            );

            return;
        }

        ccds_catalog_record_auto_execution(
            'commercial',
            0,
            !empty($commercial['reused'])
                ? 'download_reused'
                : 'download_ready',
            $started_at,
            array(
                'daily_run_id' => $commercial['run_id'],
                'accepted' => $commercial['count'],
                'received' => $commercial['received_count'] ?? 0,
                'excluded' => $commercial['excluded_count'] ?? 0
            )
        );

        if (!ccds_daily_commercial_allowed()) {
            return;
        }

        $catalog_started_at = microtime(true);
        $active = ccds_catalog_active_run();

        $today = (ccds_daily_lima_now())->format('Y-m-d');

        $completed = !empty($active['completed_at'])
            ? strtotime($active['completed_at'] . ' UTC')
            : false;

        $catalog_today = $completed !== false
            && (new DateTimeImmutable('@' . $completed))
                ->setTimezone(new DateTimeZone('America/Lima'))
                ->format('Y-m-d') === $today;

        if (
            $active
            && ($active['status'] ?? '') === 'ready'
            && (int) $active['declared_count'] > 0
            && (int) $active['declared_count'] === (int) $active['received_count']
            && ($catalog_today || (
                $completed !== false
                && $completed > ccds_daily_now() - 20 * HOUR_IN_SECONDS
            ))
        ) {

            ccds_catalog_record_auto_execution(
                'catalog',
                (int) $active['id'],
                'download_reused',
                $catalog_started_at,
                array('daily_run_id' => $commercial['run_id'])
            );

            ccds_catalog_schedule_processing(
                (int) $active['id']
            );
            if (function_exists('ccds_daily_prepare_drafts_locked')) { ccds_daily_prepare_drafts_locked((int)$active['id']); }

            return;
        }

        if (ccds_catalog_pending_run()) {

            ccds_catalog_record_auto_execution(
                'catalog',
                0,
                'download_incomplete',
                $catalog_started_at,
                array('error' => 'pending_catalog')
            );

            return;
        }

        $previous = (string) get_option(
            'ccds_daily_catalog_attempt_date',
            ''
        );

        if ($previous !== '' && strcmp($previous, $today) >= 0) {

            ccds_catalog_record_auto_execution(
                'catalog',
                0,
                'blocked_environment',
                $catalog_started_at,
                array('error' => 'catalog_already_attempted')
            );

            return;
        }

        update_option(
            'ccds_daily_catalog_attempt_date',
            $today,
            false
        );

        if (
            (string) get_option(
                'ccds_daily_catalog_attempt_date',
                ''
            ) !== $today
        ) {

            ccds_catalog_record_auto_execution(
                'catalog',
                0,
                'db_error',
                $catalog_started_at,
                array('error' => 'catalog_attempt_write')
            );

            return;
        }

        $quota = ccds_api_guard_check('catalog');

        $run_id = is_wp_error($quota)
            ? $quota
            : ccds_catalog_new_run('complete');

        if (is_wp_error($run_id)) {

            ccds_catalog_record_auto_execution(
                'catalog',
                0,
                'download_error',
                $catalog_started_at,
                array(
                    'daily_run_id' => $commercial['run_id'],
                    'error' => $run_id->get_error_code()
                )
            );

            return;
        }

        ccds_daily_run_catalog_attempt(
            (int) $run_id,
            (int) $commercial['run_id'],
            (int) ($active['id'] ?? 0),
            $today,
            0,
            $catalog_started_at
        );

        // El cliente del catalogo ya programa el procesamiento
        // al completar correctamente la descarga.

    } finally {

        ccds_catalog_release_sync_lock($lock);
    }
}, 10, 3);

register_deactivation_hook(
    dirname(__DIR__, 2) . '/compuciber-deltron-sync.php',
    function () {

        wp_clear_scheduled_hook('ccds_daily_catalog_download');

        delete_option('ccds_daily_catalog_retry_state');
        delete_option('ccds_daily_commercial_retry_state');
    }
);
