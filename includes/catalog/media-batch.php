<?php
/** Separate image scan, limited and resumable. Never changes commercial data. */
if (!defined('ABSPATH')) { exit; }
function ccds_media_state($run_id) {
    $saved=get_option('ccds_media_scan',array());
    return is_array($saved) && (int)($saved['run_id']??0)===(int)$run_id
        ? array_merge(array('cursor'=>0,'pivot'=>0,'phase'=>'tail','done'=>false,'last_sku'=>''),$saved)
        : array('run_id'=>(int)$run_id,'cursor'=>0,'pivot'=>0,'phase'=>'tail','done'=>false,'last_sku'=>'');
}
function ccds_media_cursor($run_id) { return max(0,(int)ccds_media_state($run_id)['cursor']); }
function ccds_media_write_state(array $state) {
    update_option('ccds_media_scan',$state,false);
    return get_option('ccds_media_scan')===$state;
}
/** Continue fairly when a new daily snapshot replaces an unfinished scan. Called under lock. */
function ccds_media_begin_scan($run_id,$reset) {
    $old=get_option('ccds_media_scan',array()); $state=ccds_media_state($run_id);
    if ($reset) $state=array('run_id'=>(int)$run_id,'cursor'=>0,'pivot'=>0,'phase'=>'tail','done'=>false,'last_sku'=>'');
    elseif ((int)($old['run_id']??0)!==(int)$run_id && empty($old['done']) && !empty($old['last_sku'])) {
        global $wpdb;
        $pivot=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND BINARY deltron_sku=%s LIMIT 1',(int)$run_id,(string)$old['last_sku']));
        if ($wpdb->last_error!=='') return new WP_Error('media_read','No se pudo recuperar la posición de imágenes.');
        $state['cursor']=$state['pivot']=max(0,(int)$pivot);
        $state['last_sku']=(string)$old['last_sku'];
    }
    if (!ccds_media_write_state($state)) return new WP_Error('media_cursor','No se pudo guardar el recorrido.');
    return $state;
}
/** Progress measures scanned rows in the active capture, not downloaded images. */
function ccds_media_scan_progress($run_id) {
    global $wpdb;
    $s=ccds_media_state($run_id); $pivot=(int)$s['pivot']; $cursor=(int)$s['cursor'];
    $condition=$s['phase']==='head' ? $wpdb->prepare('(id>%d OR id<=%d)',$pivot,$cursor) : $wpdb->prepare('(id>%d AND id<=%d)',$pivot,$cursor);
    if ($s['done']) $condition='1=1';
    $row=$wpdb->get_row($wpdb->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN '.$condition.' THEN 1 ELSE 0 END) AS scanned FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND import_status IN (%s,%s,%s,%s) AND wc_product_id>0',absint($run_id),'draft_created','linked','updated','unchanged'),ARRAY_A);
    if ($wpdb->last_error!=='' || !is_array($row)) return null;
    return array('total'=>(int)$row['total'],'scanned'=>(int)$row['scanned']);
}
function ccds_media_rewind_for_draft($run_id,$row_id) {
    $saved=get_option('ccds_media_scan',array());
    if ((int)($saved['run_id']??0)!==(int)$run_id) return; // Preserve previous position for the next capture.
    $s=ccds_media_state($run_id);
    if ((int)$s['cursor'] >= (int)$row_id || (int)$s['pivot']>0) {
        // A newly approved earlier row must be picked up, even after a wrap.
        $s['cursor']=(int)$s['pivot']>0?0:max(0,(int)$row_id-1);
        $s['pivot']=0; $s['phase']='tail'; $s['last_sku']='';
    }
    $s['done']=false; ccds_media_write_state($s);
}
function ccds_media_auto_allowed() {
    if (function_exists('ccds_full_mode') && ccds_full_mode()) return false;
    return get_option('ccds_auto_media_enabled','no')==='yes' && (int)get_option('ccds_sync_paused',1)===0;
}
function ccds_media_batch($run_id,$count,$background=false,$reset=false) {
    if ($background ? ((!doing_action('ccds_auto_media_scan') && !doing_action('ccds_auto_media_continue')) || !ccds_media_auto_allowed() || $reset) : !current_user_can('manage_options')) { return new WP_Error('forbidden','Acceso denegado.'); }
    $lock=ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { return $lock; }
    try { return ccds_media_batch_locked($run_id,$count,$background,$reset); }
    catch (Throwable $e) { return new WP_Error('media_batch','Lote de imagenes interrumpido; se conservan los avances.'); }
    finally { ccds_catalog_release_sync_lock($lock); }
}
function ccds_media_batch_locked($run_id,$count,$background,$reset) {
    $guard=ccds_catalog_draft_snapshot_guard(ccds_catalog_active_run(),$run_id);
    if (is_wp_error($guard)) { return $guard; }
    global $wpdb;
    if ($background && is_wp_error($fresh=ccds_catalog_commercial_snapshot_guard($run_id))) return $fresh;
    $state=ccds_media_begin_scan($run_id,$reset); if (is_wp_error($state)) return $state;
    $count=max(1,min($background?5:10,(int)$count));
    $range=$state['phase']==='head'?$wpdb->prepare(' AND id<=%d',(int)$state['pivot']):'';
    $rows=$state['done']?array():$wpdb->get_results($wpdb->prepare('SELECT * FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND id>%d'.$range.' AND import_status IN (%s,%s,%s,%s) AND wc_product_id>0 ORDER BY id ASC LIMIT %d',absint($run_id),(int)$state['cursor'],'draft_created','linked','updated','unchanged',$count),ARRAY_A);
    if ($wpdb->last_error!=='' || !is_array($rows)) { return new WP_Error('media_read','No se pudo consultar la cola de imagenes.'); }
    $summary=array('processed'=>0,'updated'=>0,'unchanged'=>0,'skipped'=>0,'review'=>0,'gallery_added'=>0,'partial'=>false,'done'=>false,'note'=>'');
    $budget=2; $deadline=microtime(true)+12;
    foreach ($rows as $row) {
        if (microtime(true)>=$deadline || ($background && !ccds_media_auto_allowed())) { $summary['partial']=true; break; }
        $result=ccds_media_process_row($row,true,false,$budget,$deadline,(int)$run_id);
        if (is_wp_error($result)) {
            $code=$result->get_error_code();
            if ($code==='image_budget') { $summary['partial']=true; break; }
            if (in_array($code,array('image_url','identity','product','manual_image'),true)) { $summary['skipped']++; }
            else { $summary['review']++; }
            $summary['note']=$result->get_error_message();
        } else {
            $summary['gallery_added']+=(int)$result['gallery_added'];
            if ($result['partial']) { $summary['partial']=true; break; }
            if ($result['gallery_error']!=='') { $summary['review']++; $summary['note']=$result['gallery_error']; }
            elseif ($result['gallery_protected']) { $summary['skipped']++; $summary['note']='Galeria manual conservada.'; }
            elseif ($result['status']==='added') { $summary['updated']++; }
            else { $summary['unchanged']++; }
        }
        $state['cursor']=(int)$row['id']; $state['last_sku']=(string)$row['deltron_sku'];
        if (!ccds_media_write_state($state)) return new WP_Error('media_cursor','No se pudo guardar el avance; las imagenes existentes se conservan.');
        $summary['processed']++;
    }
    if (!$summary['partial'] && count($rows)<$count) {
        if ($state['phase']==='tail' && (int)$state['pivot']>0) { $state['phase']='head'; $state['cursor']=0; }
        else $state['done']=true;
        if (!ccds_media_write_state($state)) return new WP_Error('media_cursor','No se pudo cerrar el recorrido de imágenes.');
    }
    $summary['done']=$state['done'];
    return $summary;
}
function ccds_media_setup_schedule() {
    $next=wp_next_scheduled('ccds_auto_media_scan');
    if (!ccds_media_auto_allowed()) {
        if ($next) wp_clear_scheduled_hook('ccds_auto_media_scan');
        if (function_exists('wp_unschedule_hook')) wp_unschedule_hook('ccds_auto_media_continue');
        return;
    }
    if (!$next) wp_schedule_event(time()+60,'hourly','ccds_auto_media_scan');
}
add_action('admin_init','ccds_media_setup_schedule');
function ccds_media_run_auto($expected_run=0) {
    if (!ccds_media_auto_allowed()) return;
    $run=ccds_catalog_active_run();
    if (!$run || ($expected_run && (int)$run['id']!==(int)$expected_run)) return;
    $start=microtime(true); $result=ccds_media_batch((int)$run['id'],5,true);
    if (is_wp_error($result)) {
        ccds_catalog_record_auto_execution('media',(int)$run['id'],'blocked_environment',$start,array('error'=>$result->get_error_code()));
    } else {
        if ($result['processed'] || $result['partial']) ccds_catalog_record_auto_execution('media',(int)$run['id'],$result['done']?'completed':'batch_processed',$start,$result);
        if (!$result['done'] && ccds_media_auto_allowed()) {
            $args=array((int)$run['id']);
            if (!wp_next_scheduled('ccds_auto_media_continue',$args)) wp_schedule_single_event(time()+60,'ccds_auto_media_continue',$args);
        }
    }
}
add_action('ccds_auto_media_scan','ccds_media_run_auto');
add_action('ccds_auto_media_continue','ccds_media_run_auto',10,1);
register_deactivation_hook(dirname(__DIR__,2).'/compuciber-deltron-sync.php',function () {
    wp_clear_scheduled_hook('ccds_auto_media_scan');
    if (function_exists('wp_unschedule_hook')) wp_unschedule_hook('ccds_auto_media_continue');
});
