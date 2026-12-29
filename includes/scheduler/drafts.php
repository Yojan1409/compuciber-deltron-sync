<?php
/** Small, resumable nightly draft batches. Never publish or assign price/stock. */
if (!defined('ABSPATH')) { exit; }

function ccds_auto_drafts_allowed() {
    if (function_exists('ccds_full_mode') && ccds_full_mode()) return false;
    return (doing_action('ccds_daily_catalog_download') || doing_action('ccds_auto_drafts_continue'))
        && get_option('ccds_auto_catalog_enabled') === 'yes'
        && get_option('ccds_auto_drafts_enabled') === 'yes'
        && (int)get_option('ccds_sync_paused',1) === 0;
}
function ccds_auto_drafts_daily_limit($value) { return max(1,min(500,(int)$value)); }
function ccds_auto_drafts_date() { return (new DateTimeImmutable('now',new DateTimeZone('America/Lima')))->format('Y-m-d'); }
function ccds_auto_drafts_queue($state,$delay=60) {
    if (($state['status'] ?? '')!=='queued' || !function_exists('wp_next_scheduled')) return;
    $args=array((int)$state['run'],(string)$state['date']);
    if (!wp_next_scheduled('ccds_auto_drafts_continue',$args)) wp_schedule_single_event(time()+$delay,'ccds_auto_drafts_continue',$args);
}
/** Caller holds shared catalog lock. Reserve the tranche before writes; do not replay uncertain writes. */
function ccds_daily_prepare_drafts_locked($run_id) {
    if (!ccds_auto_drafts_allowed() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run_id))) return;
    $today=ccds_auto_drafts_date();
    $state=get_option('ccds_auto_drafts_state',array());
    if (!is_array($state) || ($state['date'] ?? '')!==$today) {
        // An upgrade on a day already processed by an older version must not reset its daily limit.
        if (strcmp((string)get_option('ccds_auto_drafts_attempt_date',''),$today)>=0) return;
        $state=array('date'=>$today,'run'=>(int)$run_id,'used'=>0,'limit'=>ccds_auto_drafts_daily_limit(get_option('ccds_auto_drafts_batch',5)),'status'=>'queued');
        update_option('ccds_auto_drafts_attempt_date',$today,false);
        update_option('ccds_auto_drafts_state',$state,false);
        if (get_option('ccds_auto_drafts_attempt_date')!==$today || get_option('ccds_auto_drafts_state')!==$state) return;
    }
    if ((int)($state['run'] ?? 0)!==(int)$run_id || ($state['status'] ?? '')!=='queued') return;
    $limit=min((int)$state['limit'],ccds_auto_drafts_daily_limit(get_option('ccds_auto_drafts_batch',5)));
    $count=min(10,$limit-(int)$state['used']);
    if ($count<=0) { $state['status']='completed'; update_option('ccds_auto_drafts_state',$state,false); return; }
    $state['status']='running'; $state['used']+=$count;
    update_option('ccds_auto_drafts_state',$state,false);
    if (get_option('ccds_auto_drafts_state')!==$state) return;
    $start=microtime(true);
    try { $result=ccds_catalog_create_drafts_locked($run_id,$count,true); }
    catch (Throwable $e) { $result=new WP_Error('draft_exception','Error de preparación de borradores.'); }
    $counts=is_wp_error($result)?array('error'=>$result->get_error_code()):$result;
    if (is_wp_error($result)) $state['status']='blocked_environment';
    else {
        $done=(int)($result['created']??0)+(int)($result['review']??0)+(int)($result['skipped']??0);
        // Completed rows are checkpointed individually; unused capacity can be reclaimed on a clean return.
        $state['used']-=max(0,$count-min($count,$done));
        $more=$done===$count || !empty($result['time_limited']);
        $state['status']=$more && $state['used']<$limit?'queued':'completed';
    }
    update_option('ccds_auto_drafts_state',$state,false);
    ccds_catalog_record_auto_execution('drafts',$run_id,$state['status']==='queued'?'batch_processed':$state['status'],$start,$counts);
    if (ccds_auto_drafts_allowed()) ccds_auto_drafts_queue($state);
}
add_action('ccds_auto_drafts_continue',function($run_id,$date){
    if (!ccds_auto_drafts_allowed() || $date!==ccds_auto_drafts_date()) return;
    $state=get_option('ccds_auto_drafts_state',array());
    if (($state['date']??'')!==$date || (int)($state['run']??0)!==(int)$run_id || ($state['status']??'')!=='queued') return;
    $lock=ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { ccds_auto_drafts_queue($state,120); return; }
    try { ccds_daily_prepare_drafts_locked((int)$run_id); }
    finally { ccds_catalog_release_sync_lock($lock); }
},10,2);
register_deactivation_hook(dirname(__DIR__,2).'/compuciber-deltron-sync.php',function(){ if (function_exists('wp_unschedule_hook')) wp_unschedule_hook('ccds_auto_drafts_continue'); });
