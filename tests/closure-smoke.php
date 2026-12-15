<?php
if (PHP_SAPI !== 'cli') { exit; }
// Isolated scheduler integration: WordPress options/events are simulated, no network or WooCommerce writes.
define('ABSPATH', __DIR__.'/');
$options=['ccds_sync_paused'=>1,'ccds_auto_sync_enabled'=>'yes','ccds_auto_catalog_enabled'=>'yes','ccds_auto_drafts_enabled'=>'yes','ccds_auto_drafts_batch'=>23,'ccds_live_price_updates'=>'yes'];
$hooks=[];$events=[];$active_hook='';$batches=[];$sync=0;
class WP_Error { private $code; function __construct($code,$message=''){$this->code=$code;} function get_error_code(){return $this->code;} function get_error_data(){return null;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,$autoload=null){$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);return true;}
function add_action($n,$cb,$p=10,$a=1){$GLOBALS['hooks'][$n][]=$cb;}
function add_filter(...$a){}
function register_deactivation_hook(...$a){}
function doing_action($n){return $GLOBALS['active_hook']===$n;}
function wp_next_scheduled($n,$args=[]){return $GLOBALS['events'][$n][serialize($args)]??false;}
function wp_schedule_single_event($t,$n,$args=[]){$GLOBALS['events'][$n][serialize($args)]=$t;return true;}
function do_action($n,...$args){$prev=$GLOBALS['active_hook'];$GLOBALS['active_hook']=$n;unset($GLOBALS['events'][$n][serialize($args)]);foreach($GLOBALS['hooks'][$n]??[] as $cb)$cb(...$args);$GLOBALS['active_hook']=$prev;}
function absint($v){return abs((int)$v);} function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));} function current_time($format,$gmt=false){return gmdate('Y-m-d H:i:s');}
function ccds_catalog_active_run(){return ['id'=>4,'status'=>'ready'];} function ccds_start_day_latest_ready(){return ['id'=>11];}
function ccds_catalog_daily_sync_guard($r){return true;} function ccds_start_day_ready_guard($d){return true;} function ccds_catalog_commercial_snapshot_guard($r){return true;}
function ccds_catalog_acquire_sync_lock(){return 'lock';} function ccds_catalog_release_sync_lock($l){} function ccds_media_setup_schedule(){}
function ccds_catalog_sync_batch_locked($r,$n,$d){$GLOBALS['sync']++;return ['daily_run_id'=>$d,'processed'=>0,'cursor'=>0];}
function ccds_catalog_create_drafts_locked($r,$n,$a){$GLOBALS['batches'][]=$n;return ['created'=>$n];}
function ccds_promo_live_execution_available(){return false;}
function ok($v,$msg){if(!$v){fwrite(STDERR,"FAIL: $msg\n");exit(1);}}
require __DIR__.'/../includes/scheduler/drafts.php';
require __DIR__.'/../includes/scheduler/processing.php';
require __DIR__.'/../includes/scheduler/recovery.php';
require __DIR__.'/../includes/pricing/promotion-cheapest.php';
do_action('ccds_catalog_auto_process',4,0,11,0);
ok($sync===0 && ccds_automatic_state()==='paused','pause blocks writes');
update_option('ccds_sync_paused',0);ccds_recover_automatic_work();
ok(ccds_automatic_state()==='scheduled' && wp_next_scheduled('ccds_catalog_auto_process',[4,0,11,0]),'resume requeues current snapshot');
do_action('ccds_catalog_auto_process',4,0,11,0);do_action('ccds_catalog_auto_process',4,0,11,0);
ok($sync===1 && ccds_automatic_state()==='completed','completed capture not replayed');
add_action('ccds_daily_catalog_download',function(){ccds_daily_prepare_drafts_locked(4);});
do_action('ccds_daily_catalog_download');$date=ccds_auto_drafts_date();
update_option('ccds_sync_paused',1);do_action('ccds_auto_drafts_continue',4,$date);
ok($batches===[10],'draft continuation paused');
update_option('ccds_sync_paused',0);ccds_recover_automatic_work();
ok(wp_next_scheduled('ccds_auto_drafts_continue',[4,$date]),'draft continuation recovered');
do_action('ccds_auto_drafts_continue',4,$date);do_action('ccds_auto_drafts_continue',4,$date);
ok($batches===[10,10,3] && get_option('ccds_auto_drafts_state')['status']==='completed','daily limit respected across three batches');
update_option('ccds_cheapest_auto_skus',array_merge(['SKU1','SKU1','bad sku'],array_map(function($i){return 'SKU'.$i;},range(2,15))));
ok(count(ccds_cheapest_auto_skus())===10,'pilot SKU cap and dedup');
ccds_cheapest_schedule_daily(11);ok(!get_option('ccds_cheapest_queue'),'production gate prevents queue');
echo "PASS closure: pause/resume, no replay, draft checkpoints and limits, disabled authorization gate\n";
