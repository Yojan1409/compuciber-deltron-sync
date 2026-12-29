<?php
/** Background processing of already-verified Deltron links, opt-in only. */
if (!defined('ABSPATH')) { exit; }

function ccds_catalog_schedule_process_action($run_id, $cursor=0, $delay=25, $daily_run_id=0, $retry=0) {
    $args = array(
        absint($run_id),
        absint($cursor),
        absint($daily_run_id),
        absint($retry)
    );
    if (function_exists('as_schedule_single_action')) {
        if (function_exists('as_has_scheduled_action') && as_has_scheduled_action('ccds_catalog_auto_process',$args,'compuciber-deltron')) return true;
        return (bool)as_schedule_single_action(time()+$delay,'ccds_catalog_auto_process',$args,'compuciber-deltron',true);
    }
    return (bool)wp_next_scheduled('ccds_catalog_auto_process',$args) || (bool)wp_schedule_single_event(time()+$delay,'ccds_catalog_auto_process',$args);
}
function ccds_catalog_schedule_processing($run_id) {
    if (function_exists('ccds_full_mode') && ccds_full_mode()) { ccds_full_schedule($run_id); return; }
    if (get_option('ccds_auto_sync_enabled') !== 'yes' || (int)get_option('ccds_sync_paused',1) !== 0) { return; }
    $run = ccds_catalog_active_run();
    if (!$run || (int)$run['id'] !== absint($run_id) || $run['status'] !== 'ready') {
        return;
    }

    if (is_wp_error(ccds_catalog_daily_sync_guard($run_id))) {
        return;
    }

    $daily = ccds_start_day_latest_ready();

    if (is_wp_error(ccds_start_day_ready_guard($daily))) {
        return;
    }

    $previous=get_option('ccds_last_processing_result',array());
    $same=(int)($previous['run']??0)===(int)$run_id && (int)($previous['daily_run_id']??0)===(int)$daily['id'];
    if ($same && in_array($previous['status']??'',array('completed','scheduled','processing','running'),true)) return;
    $cursor=$same?(int)($previous['cursor']??0):0;
    if (ccds_catalog_schedule_process_action($run_id,$cursor,25,(int)$daily['id'])) {
        ccds_catalog_save_auto_progress($run_id,(int)$daily['id'],$cursor,'scheduled',microtime(true));
    }
}

/** Historial limitado de operaciones automaticas. */
function ccds_catalog_record_auto_execution(
    $type,
    $run_id,
    $status,
    $started_at,
    $counts = array()
) {
    $allowed = array(
        'batch_processed',
        'completed',
        'db_error',
        'blocked_stale',
        'blocked_snapshot',
        'download_ready',
        'download_reused',
        'download_incomplete',
        'retry_scheduled',
        'download_error',
        'blocked_environment',
        'paused','scheduled','disabled','held'
    );

    if (
        !in_array($type, array('sync', 'catalog', 'commercial', 'drafts', 'media', 'promotions'), true)
        || !in_array($status, $allowed, true)
    ) {
        return;
    }

    $history = get_option(
        'ccds_catalog_auto_events',
        array()
    );

    if (!is_array($history)) {
        $history = array();
    }

    $safe_counts = array();

    foreach (array(
        'created',
        'skipped',
        'updated',
        'unchanged',
        'review',
        'received',
        'accepted',
        'excluded','processed','gallery_added'
    ) as $name) {
        $safe_counts[$name] = absint($counts[$name] ?? 0);
    }

    array_unshift($history, array(
        'type'         => $type,
        'run_id'       => absint($run_id),
        'daily_run_id' => absint($counts['daily_run_id'] ?? 0),
        'error'        => sanitize_key($counts['error'] ?? ''),
        'status'       => $status,
        'at'          => current_time('mysql', true),
        'duration_ms' => max(
            0,
            (int) round(
                (microtime(true) - (float) $started_at) * 1000
            )
        ),
        'counts'      => $safe_counts
    ));

    update_option(
        'ccds_catalog_auto_events',
        array_slice($history, 0, 20),
        false
    );
    if (function_exists('ccds_automatic_alert')) ccds_automatic_alert($type,$status,$safe_counts,$counts['error']??'');
}

function ccds_catalog_save_auto_progress(
    $run_id, $daily_run_id, $cursor, $status,
    $started_at, $counts = array(), $error = ''
) {
    $counts['daily_run_id'] = absint($daily_run_id);
    $counts['error'] = sanitize_key($error);

    update_option(
        'ccds_last_processing_result',
        array(
            'run' => absint($run_id),
            'daily_run_id' => absint($daily_run_id),
            'status' => $status === 'batch_processed'
                ? 'processing'
                : $status,
            'cursor' => absint($cursor),
            'error' => sanitize_key($error),
            'at' => current_time('mysql', true)
        ),
        false
    );

    ccds_catalog_record_auto_execution(
        'sync',
        $run_id,
        $status,
        $started_at,
        $counts
    );
}

add_action('ccds_catalog_auto_process', function ($run_id, $cursor = 0, $daily_run_id = 0, $retry = 0) {

    if (function_exists('ccds_full_mode') && ccds_full_mode()) return;
    $ccds_started_at = microtime(true);

    $run_id = absint($run_id);
    $cursor = absint($cursor);
    $daily_run_id = absint($daily_run_id);
    $retry = absint($retry);

    $prev=get_option('ccds_last_processing_result',array());
    if ((int)($prev['run']??0)===$run_id && (int)($prev['daily_run_id']??0)===$daily_run_id && ($prev['status']??'')==='completed') return;
    $active=ccds_catalog_active_run(); $daily=ccds_start_day_latest_ready();
    if ((int)($active['id']??0)!==$run_id || (int)($daily['id']??0)!==$daily_run_id) return; // Ignore obsolete scheduled actions.
    if (get_option('ccds_auto_sync_enabled') !== 'yes' || (int)get_option('ccds_sync_paused',1)!==0) {
        ccds_catalog_save_auto_progress($run_id,$daily_run_id,$cursor,get_option('ccds_auto_sync_enabled')==='yes'?'paused':'disabled',$ccds_started_at);
        return;
    }

    $lock = ccds_catalog_acquire_sync_lock();

    if (is_wp_error($lock)) {

        ccds_catalog_save_auto_progress(
            $run_id,
            $daily_run_id,
            $cursor,
            'blocked_environment',
            $ccds_started_at,
            array(),
            'sync_locked'
        );

        if ($retry < 3) {

            ccds_catalog_schedule_process_action(
                $run_id,
                $cursor,
                60,
                $daily_run_id,
                $retry + 1
            );
        }

        return;
    }

    try {

        if (get_option('ccds_auto_sync_enabled') !== 'yes') {
            ccds_catalog_save_auto_progress($run_id,$daily_run_id,$cursor,'disabled',$ccds_started_at);
            return;
        }
        update_option('ccds_last_processing_result',array('run'=>$run_id,'daily_run_id'=>$daily_run_id,'cursor'=>$cursor,'status'=>'running','error'=>'','at'=>current_time('mysql',true)),false);

        $result = ccds_catalog_sync_batch_locked(
            $run_id,
            5,
            $daily_run_id
        );

    } catch (Throwable $e) {
        $result=new WP_Error('sync_exception','Ejecución interrumpida; comprobar historial y checkpoints antes de repetir.');
    } finally {

        ccds_catalog_release_sync_lock($lock);
    }

    if (is_wp_error($result)) {

        $code = $result->get_error_code();

        $counts = $result->get_error_data();

        $counts = is_array($counts)
            ? $counts
            : array();

        $status = 'blocked_environment';

        if ($code === 'paused') {
            $status='paused';
        } elseif ($code === 'snapshot_stale') {

            $status = 'blocked_stale';

        } elseif (in_array(
            $code,
            array('snapshot', 'snapshot_date'),
            true
        )) {

            $status = 'blocked_snapshot';

        } elseif ($code === 'batch_query') {

            $status = 'db_error';
        }

        ccds_catalog_save_auto_progress(
            $run_id,
            absint($counts['daily_run_id'] ?? $daily_run_id),
            absint($counts['cursor'] ?? $cursor),
            $status,
            $ccds_started_at,
            $counts,
            $code
        );

        return;
    }

    $daily_run_id = (int) $result['daily_run_id'];

    $processed = (int) $result['processed'];

    $cursor = $processed > 0
        ? (int) $result['cursor']
        : $cursor;

    ccds_catalog_save_auto_progress(
        $run_id,
        $daily_run_id,
        $cursor,
        $processed > 0
            ? 'batch_processed'
            : 'completed',
        $ccds_started_at,
        $result
    );

    if ($processed === 0 && function_exists('ccds_cheapest_schedule_daily')) { ccds_cheapest_schedule_daily($daily_run_id); }
    if ($processed > 0) {

        ccds_catalog_schedule_process_action($run_id,$cursor,25,$daily_run_id);
    }

}, 10, 4);
