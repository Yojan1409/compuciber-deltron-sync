<?php
/** Central pause/resume and queue monitoring. No remote calls on page load. */
if (!defined('ABSPATH')) exit;
function ccds_automatic_state() {
    if (function_exists('ccds_full_mode') && ccds_full_mode()) {
        if (!ccds_full_allowed()) return (int)get_option('ccds_sync_paused',1)!==0?'paused':'disabled';
        $s=get_option('ccds_full_state',array());
        $d=ccds_start_day_latest_ready(); $c=ccds_catalog_active_run();
        if ((int)($s['daily']??0)!==(int)($d['id']??0) || (int)($s['run']??0)!==(int)($c['id']??0)) return 'waiting';
        return ($s['status']??'')==='blocked'?'blocked_environment':($s['status']??'waiting');
    }
    $last=get_option('ccds_last_processing_result',array());
    if (!is_array($last)) $last=array();
    if ((int)get_option('ccds_sync_paused',1)!==0) return 'paused';
    if (get_option('ccds_auto_sync_enabled')!=='yes') return 'disabled';
    return (string)($last['status']??'waiting');
}
function ccds_automatic_state_label($state) {
    $labels=array('paused'=>'Pausado','disabled'=>'Desactivado','waiting'=>'A la espera de captura','scheduled'=>'Programado','processing'=>'Entre lotes','running'=>'En ejecución o interrumpido sin confirmar','completed'=>'Completado','blocked_environment'=>'Interrumpido: revisar entorno','blocked_stale'=>'Bloqueado: datos antiguos','blocked_snapshot'=>'Bloqueado: captura incompatible','db_error'=>'Error de base de datos');
    return $labels[$state]??$state;
}
function ccds_automatic_alert($type,$status,$counts,$error) {
    if (get_option('ccds_auto_alerts_enabled','no')!=='yes' || !in_array($status,array('download_error','download_incomplete','db_error','blocked_stale','blocked_snapshot','blocked_environment'),true)) return;
    $today=ccds_daily_lima_now()->format('Y-m-d'); $last=get_option('ccds_auto_alert_sent',array());
    if (!is_array($last) || ($last['date']??'')!==$today) $last=array('date'=>$today,'types'=>array());
    if (in_array($type,$last['types'],true)) return;
    $email=get_option('admin_email'); if (!is_email($email)) return;
    $last['types'][]=$type; update_option('ccds_auto_alert_sent',$last,false);
    // No secret, product data, upstream body or credentials in mail. At most once per type per day.
    $ok=wp_mail($email,'Deltron Sync: revisar sincronización',"Proceso: ".sanitize_key($type)."\nEstado: ".sanitize_key($status)."\nCódigo: ".sanitize_key($error)."\nRevisar el panel: ".admin_url('admin.php?page=ccds-catalog-manager'));
    update_option('ccds_auto_alert_last',array('at'=>current_time('mysql',true),'sent'=>(bool)$ok,'type'=>sanitize_key($type)),false);
}
function ccds_recovery_schedule() {
    if (!wp_next_scheduled('ccds_recover_automatic_work')) wp_schedule_single_event(time()+300,'ccds_recover_automatic_work');
}
add_action('admin_init','ccds_recovery_schedule');
add_action('update_option_ccds_sync_paused',function($old,$new){
    // A short queued recovery, never run writes inside the settings request.
    if ((int)$old!==(int)$new) {
        if ((int)$new===0 && !wp_next_scheduled('ccds_resume_after_pause')) wp_schedule_single_event(time()+30,'ccds_resume_after_pause');
        ccds_media_setup_schedule();
    }
},10,2);
add_action('ccds_resume_after_pause','ccds_recover_automatic_work');
add_action('ccds_recover_automatic_work',function(){ ccds_recovery_schedule(); ccds_recover_automatic_work(); });
function ccds_recover_automatic_work() {
    if ((int)get_option('ccds_sync_paused',1)!==0) return;
    $paused=get_option('ccds_daily_paused_job',array());
    if (is_array($paused) && isset($paused['date'])) {
        $today=ccds_daily_lima_now()->format('Y-m-d');
        if ($paused['date']!==$today || get_option('ccds_auto_catalog_enabled')!=='yes') delete_option('ccds_daily_paused_job');
        elseif (is_array($paused['args']??null) && count($paused['args'])===3 && delete_option('ccds_daily_paused_job')) {
            do_action('ccds_daily_catalog_download',...$paused['args']);
        }
    }
    $run=ccds_catalog_active_run(); $daily=ccds_start_day_latest_ready();
    if (!$run || !$daily || is_wp_error(ccds_catalog_daily_sync_guard((int)$run['id'])) || is_wp_error(ccds_start_day_ready_guard($daily))) return;
    if (function_exists('ccds_full_mode') && ccds_full_mode()) {
        ccds_full_schedule((int)$run['id']);
        $s=get_option('ccds_full_state',array());
        if ((int)($s['daily']??0)===(int)$daily['id'] && in_array($s['phase']??'',array('gallery'),true) && function_exists('ccds_cheapest_resume_daily')) ccds_cheapest_resume_daily((int)$daily['id']);
        return;
    }
    $last=get_option('ccds_last_processing_result',array());
    if (get_option('ccds_auto_sync_enabled')==='yes') {
        $same=(int)($last['run']??0)===(int)$run['id'] && (int)($last['daily_run_id']??0)===(int)$daily['id'];
        $state=$last['status']??''; $at=strtotime(($last['at']??'').' UTC');
        $recoverable=!$same || in_array($state,array('paused','disabled'),true) || (in_array($state,array('processing','scheduled'),true) && (!$at || time()-$at>=300)) || ($state==='blocked_environment' && ($last['error']??'')==='sync_locked' && (!$at || time()-$at>=300));
        if ($recoverable) {
            $cursor=$same?(int)($last['cursor']??0):0;
            // Checkpoints in the catalog table, not the action cursor, are authoritative.
            if (ccds_catalog_schedule_process_action((int)$run['id'],$cursor,25,(int)$daily['id'])) ccds_catalog_save_auto_progress((int)$run['id'],(int)$daily['id'],$cursor,'scheduled',microtime(true));
        } elseif ($same && $state==='completed' && function_exists('ccds_cheapest_resume_daily')) ccds_cheapest_resume_daily((int)$daily['id']);
    }
    $drafts=get_option('ccds_auto_drafts_state',array());
    if (get_option('ccds_auto_catalog_enabled')==='yes' && get_option('ccds_auto_drafts_enabled')==='yes' && ($drafts['date']??'')===ccds_auto_drafts_date() && (int)($drafts['run']??0)===(int)$run['id']) ccds_auto_drafts_queue($drafts);
    ccds_media_setup_schedule();
}
register_deactivation_hook(dirname(__DIR__,2).'/compuciber-deltron-sync.php',function(){wp_clear_scheduled_hook('ccds_recover_automatic_work');wp_clear_scheduled_hook('ccds_resume_after_pause');});
