<?php
/** Local policy regression, using deterministic Woo/WordPress stubs. No network. */
if (PHP_SAPI!=='cli') exit;
define('ABSPATH',__DIR__);
$GLOBALS['options']=array();
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function add_action(...$args){}
function register_deactivation_hook(...$args){}
function ccds_daily_lima_now(){return new DateTimeImmutable('2026-12-30 03:00',new DateTimeZone('America/Lima'));}
class WP_Error { public $code; public $msg; function __construct($c,$m=''){$this->code=$c;$this->msg=$m;} function get_error_message(){return $this->msg;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wc_get_product($id){return $GLOBALS['products'][$id]??false;}
function wp_attachment_is_image($id){return $id===7;}
function get_attached_file($id){return __FILE__;}
function get_post_status($id){return wc_get_product($id)->get_status('edit');}
function ccds_inspect_product_identity($id,$sku){return $GLOBALS['identity'][$id]??'protected_product';}
function ccds_link_registry_table_name(){return 'wp_ccds_links';}
function current_time($kind,$utc=false){return '2026-12-30 08:00:00';}
function ccds_api_tax_matches_simulator_policy($slug){return $slug==='igv-deltron';}
function ccds_start_day_get_ready_item($sku,$id){return array('source_date'=>'2026-12-30','item'=>array('price'=>56),'run_id'=>$id);}
function ccds_catalog_preview_daily_for_product($id,$sku){return array('run_id'=>9,'price_calculation'=>array('ok'=>true,'net'=>56));}
function ccds_catalog_stock_from_item($item){return $GLOBALS['stock'];}
function ccds_catalog_claim_daily_stock($id,$date){if(!empty($GLOBALS['claimed'][$id]))return false;$GLOBALS['claimed'][$id]=true;return true;}
function ccds_capture_price_snapshot($id,$t,$sku){$GLOBALS['snapshots']++;return 1;}
function wc_format_decimal($p,$n){return number_format($p,$n,'.','');}
function ccds_review_price_change($old,$new,$threshold){return array('status'=>'review');}
class DB { function update($t,$data,$where){$GLOBALS['identity'][$where['wc_product_id']]='matched';return 1;} }
$GLOBALS['wpdb']=new DB;
class Product {
    public $id=1,$status='draft',$image=7,$regular='58.00',$sale='',$price='58.00',$stock=5,$manage=true,$stock_status='instock',$vis='hidden',$changes=array(),$source='deltron',$manual=false;
    function get_id(){return $this->id;}
    function is_type($x){return $x==='simple';}
    function get_status($context=''){return $this->status;}
    function get_image_id(){return $this->image;}
    function get_sku($context=''){return 'ABC';}
    function get_meta($k,$single=true){return array('_ccds_source'=>$this->source,'_ccds_deltron_sku'=>'ABC','_ccds_created_by_plugin'=>'1','_ccds_keep_manual_price'=>$this->manual?'yes':'no')[$k]??'';}
    function get_regular_price($c=''){return $this->regular;}
    function get_sale_price($c=''){return $this->sale;}
    function get_manage_stock($c=''){return $this->manage;}
    function get_stock_quantity($c=''){return $this->stock;}
    function get_tax_class($c=''){return 'igv-deltron';}
    function get_tax_status($c=''){return 'taxable';}
    function get_changes(){return $this->changes;}
    function set_regular_price($v){$this->regular=$v;$this->changes['regular_price']=$v;}
    function set_price($v){$this->price=$v;$this->changes['price']=$v;}
    function set_manage_stock($v){$this->manage=$v;$this->changes['manage']=$v;}
    function set_stock_quantity($v){$this->stock=$v;$this->changes['stock']=$v;}
    function set_stock_status($v){$this->stock_status=$v;$this->changes['stock_status']=$v;}
    function set_catalog_visibility($v){$this->vis=$v;}
    function set_status($v){$this->status=$v;}
    function save(){$this->changes=array();return $this->id;}
}
require dirname(__DIR__).'/includes/scheduler/full-catalog.php';
function expect_full($x,$message){if(!$x){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo "OK: $message\n";}
expect_full(!ccds_full_mode(),'Legacy mode remains default on upgrade.');
expect_full(ccds_full_in_window('03:00','00:00','06:00'),'Ordinary time window.');
expect_full(!ccds_full_in_window('06:00','00:00','06:00'),'End of window exclusive.');
expect_full(ccds_full_in_window('00:01','22:00','06:00')&&!ccds_full_in_window('12:00','22:00','06:00'),'Overnight window.');
expect_full(ccds_full_in_window('12:00','00:00','00:00')&&!ccds_full_time_valid('24:00'),'All day and invalid time validation.');
$GLOBALS['options']=array('ccds_full_catalog_mode'=>'yes','ccds_auto_catalog_enabled'=>'yes','ccds_auto_sync_enabled'=>'yes','ccds_sync_paused'=>0,'ccds_live_price_updates'=>'yes');
$GLOBALS['products'][1]=$p=new Product();$GLOBALS['identity'][1]='registry_pending';$GLOBALS['stock']=20;$GLOBALS['snapshots']=0;
expect_full(ccds_full_allowed(),'Full mode is explicit and respects existing permissions.');
$p->image=0;
expect_full(is_wp_error(ccds_full_publish(1,'ABC')) && $p->status==='draft','No image, no publication.');
$p->image=7;$p->regular='';
expect_full(is_wp_error(ccds_full_publish(1,'ABC')),'No price, no publication.');
$p->regular='58.00';$p->manage=false;
expect_full(is_wp_error(ccds_full_publish(1,'ABC')),'No confirmed stock, no publication.');
$p->manage=true;
expect_full(ccds_full_commercial($p,'ABC',9)===true && $p->regular==='56.00' && $p->sale==='' && $p->stock===20,'Regular price drop is not a fabricated promotion.');
expect_full(ccds_full_publish(1,'ABC')===true && $p->status==='publish' && $p->vis==='visible' && $GLOBALS['identity'][1]==='matched','Valid draft publishes with active registry and visible catalogue.');
$p->stock=19;
expect_full(ccds_full_commercial($p,'ABC',9)===true && $p->stock===19,'Same cut never replenishes sold units.');
$p->regular='58';$p->sale='55';
expect_full(is_wp_error(ccds_full_commercial($p,'ABC',9)) && $p->regular==='58','Existing offer is not overwritten.');
$p->sale='';$GLOBALS['options']['ccds_full_price_review']='yes';
expect_full(is_wp_error(ccds_full_commercial($p,'ABC',9)),'Optional unusual-price guard.');
unset($GLOBALS['options']['ccds_full_price_review']);
$p->source='other';
expect_full(ccds_full_product(1,'ABC')===false,'Foreign product is not eligible.');
$p->source='deltron';$p->status='draft';$GLOBALS['options']['ccds_sync_paused']=1;
expect_full(!ccds_full_allowed() && is_wp_error(ccds_full_publish(1,'ABC')),'Pause prevents publication.');
expect_full(ccds_full_changes(array('stock'=>5,'nombre'=>'X'),array('stock'=>6,'nombre'=>'X'))===array('stock'),'History identifies changed fields only.');
