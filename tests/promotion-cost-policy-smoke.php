<?php
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
function add_action(){} function add_filter(){}
$options=[];
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
require __DIR__.'/../includes/api/promotions.php';
require __DIR__.'/../includes/pricing/promotion-evidence.php';
require __DIR__.'/../includes/pricing/promotion-cheapest.php';
require __DIR__.'/../includes/admin/commercial-explorer.php';
function check114($v,$m){if(!$v){fwrite(STDERR,"FAIL $m\n");exit(1);}echo "OK $m\n";}
$policy=ccds_promo_cost_policy();
check114($policy===['mode'=>'max','limit'=>5.0],'Default provisional conservative policy');
$l=ccds_promo_cost_reference(1149,1146);check114($l['ok']&&$l['cost']===1149.0&&$l['mode']==='max','Lenovo same ID resolves conservatively');
check114(ccds_promo_cost_reference(1146,1149)['cost']===1149.0,'Higher detail also wins');
check114(!ccds_promo_cost_reference(100,90)['ok']&&!ccds_promo_cost_reference(100,null)['ok'],'Large or missing discrepancy held');
check114(!ccds_promo_cost_reference(100,99,['mode'=>'strict','limit'=>5])['ok'],'Strict remains available');
check114(ccds_promo_cost_reference(100,100,['mode'=>'strict','limit'=>5])['ok'],'Equal allowed in strict');
check114(!ccds_promo_cost_reference(100,99,['mode'=>'max','limit'=>99])['ok'],'Invalid policy fails closed');
check114(ccds_promo_general_explained(95,[100,97,95,92])&&!ccds_promo_general_explained(94,[100,97,95,92]),'General price must be explained by current campaign evidence');
$current=['stock'=>3,'manage_stock'=>true,'backorders'=>'no'];
$rows=[['id'=>'#P1','price'=>ccds_promo_cost_reference(100,97)['cost'],'status'=>'verified','quantity'=>4],['id'=>'#P2','price'=>ccds_promo_cost_reference(95,92)['cost'],'status'=>'verified','quantity'=>4]];
check114(ccds_cheapest_campaign(120,$rows,$current)['campaign']['id']==='#P2','Resolve cost per ID, then choose lowest eligible');
$rows[1]['quantity']=2;check114(ccds_cheapest_campaign(120,$rows,$current)['campaign']['id']==='#P1','Cheaper campaign cannot exceed stock quota');
$stock=[['almacen_id'=>'005','cantidad'=>14,'hay_mas'=>false]];$ordinary=ccds_explorer_stock($stock,'005');
$p=['promocion_id'=>'#PROMOCIONX2598','precio'=>1149,'promocion_descripcion'=>'Comprando(01)'];
$d=['promocion_id'=>'#PROMOCIONX2598','principal'=>['sku'=>'PCLEN12SD009ELS','cantidad'=>1.0],'items_total'=>1,'items'=>[['sku'=>'PCLEN12SD009ELS','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>1146]],'precio_promocion'=>1146,'fecha_fin'=>'2099-12-31 23:59:00','stock_promocion_total'=>1,'stock_promocion'=>$stock];
$r=ccds_explorer_campaign($p,['detail'=>$d,'at'=>time()],'PCLEN12SD009ELS','005',$ordinary,1246,2);
check114($r['state']==='local_candidate'&&$r['match']==='different'&&$r['reference']===1149.0&&$r['promo_usable']===12.0,'Explorer retains raw discrepancy but shows candidate under policy');
foreach(['PROMO(3+1) POR LA COMPRA','PROMO(4+1)','PROMO(9+1)'] as $desc) { $r=ccds_explorer_campaign(array_replace($p,['promocion_descripcion'=>$desc]),[],'TEST','005',$ordinary,1246,2);check114($r['type']==='hint_volume','Bundle text hint: '.$desc); }
$queue=['skus'=>['A','B'],'discovered'=>['B']];$options['ccds_cheapest_auto_skus']=['A'];
check114(ccds_cheapest_queue_sku_allowed('A',$queue)&&!ccds_cheapest_queue_sku_allowed('B',$queue),'Discovery defaults disabled');
$options['ccds_cheapest_auto_discover']='yes';check114(ccds_cheapest_queue_sku_allowed('B',$queue)&&!ccds_cheapest_queue_sku_allowed('C',$queue),'Only discovered SKU in persisted queue allowed');
$options['ccds_cheapest_auto_discover']='no';check114(!ccds_cheapest_queue_sku_allowed('B',$queue),'Revocation immediate');
// Exercise automatic discovery against local DB/Woo doubles, without HTTP or writes to Woo.
define('ARRAY_A','ARRAY_A');
function ccds_promo_live_execution_available(){return true;}
function ccds_link_registry_table_exists(){return true;}
function ccds_catalog_active_run(){return ['id'=>8];}
function ccds_start_day_latest_ready(){return ['id'=>15];}
function ccds_start_day_ready_guard($r){return true;}function ccds_catalog_commercial_snapshot_guard($id){return true;}function is_wp_error($x){return false;}
function ccds_catalog_items_table(){return 'catalog';}function ccds_start_day_items_table(){return 'daily';}function ccds_link_registry_table_name(){return 'registry';}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}function get_transient($k){return false;}
function ccds_promo_native_expired($p,$now){return false;}
function ccds_promo_woo_read($id,$sku){return ['product_id'=>$id,'sku'=>$sku,'regular'=>'100.00','sale'=>'','active'=>'100.00','from'=>null,'to'=>null,'stock'=>2,'manage_stock'=>true,'backorders'=>'no','manual_price'=>$sku==='PROTECTED','manual_stock'=>false,'ownership'=>''];}
function wc_get_product($id){return new class {function get_meta($k,$s){return '';}};}
class DiscoveryDB {public $posts='posts'; public $last_error=''; public $sql=''; public $skus=['GOOD','VOLUME','PROTECTED','ZEROSTOCK','GOOD2']; function prepare($q,...$args){$this->sql=$q;return $args;} function get_results($args,$mode){$rows=[];foreach($this->skus as $i=>$sku){$n=$i+1;if($n<=$args[2])continue;$c=['sku'=>$sku,'promociones'=>[['promocion_id'=>'#P'.$n,'precio'=>90,'promocion_descripcion'=>$sku==='VOLUME'?'PROMO(3+1)':'Comprando(01)']]];$d=['sku'=>$sku,'price'=>100,'price_promo'=>90,'stock'=>['almacenes'=>[['almacen_id'=>'005','almacen_name'=>'LIMA SURQUILLO','cantidad'=>$sku==='ZEROSTOCK'?0:8,'hay_mas'=>false]]]];$rows[]=['id'=>$n,'deltron_sku'=>$sku,'wc_product_id'=>$n,'record_json'=>json_encode($c),'daily_json'=>json_encode($d)];}return $rows;}}
$wpdb=new DiscoveryDB();$options['ccds_cheapest_auto_discover']='yes';$options['ccds_auto_sync_enabled']='yes';$options['ccds_live_price_updates']='yes';$options['ccds_sync_paused']=0;$options['ccds_live_stock_policy']=['enabled'=>true,'warehouse'=>'LIMA SURQUILLO','reserve'=>2];
check114(ccds_cheapest_discover(15,[])===['GOOD','GOOD2']&&strpos($wpdb->sql,"l.link_status='active'")!==false&&strpos($wpdb->sql,"p.post_status='publish'")!==false,'Discovery scans approved published records, excludes volume/protection/no stock');
check114(ccds_cheapest_discover(15,['GOOD'])===['GOOD2'],'No duplication of explicit SKU');
$options['ccds_sync_paused']=1;check114(ccds_cheapest_discover(15,[])===[],'Discovery respects pause');

$options['ccds_sync_paused']=0;
$wpdb->skus=array_map(static function($i){return 'SKU'.$i;},range(1,35));
$options['ccds_cheapest_discovery_cursor']=0;
check114(count(ccds_cheapest_discover(15,[]))===35,'Automatic scope is no longer limited to ten products');
check114(count(ccds_cheapest_discover(15,['SKU1','SKU2']))===33,'Explicit priorities do not cap discovery');
