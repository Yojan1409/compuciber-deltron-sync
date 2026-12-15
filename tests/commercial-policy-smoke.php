<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__); define('ARRAY_A','ARRAY_A');
class WP_Error { private $code; function __construct($c,$m=''){ $this->code=$c; } function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(){} function add_filter(){} function register_deactivation_hook(){} function add_settings_error(){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k] ?? $d;}
function update_option($k,$v,$a=false){$GLOBALS['opts'][$k]=$v;return true;}
function absint($v){return abs((int)$v);} function sanitize_text_field($s){return trim(strip_tags($s));}
function taxonomy_exists($t){return $t==='product_brand';}
function wp_get_post_terms($id,$tax,$args){return $tax==='product_brand' ? array(8) : array(7);}
class FakeProduct { public $id; public $source; function __construct($id,$s='deltron'){$this->id=$id;$this->source=$s;} function get_id(){return $this->id;} function is_type($t){return $t==='simple';} function get_status(){return 'publish';} function get_meta($k,$single=true){return $k==='_ccds_source'?$this->source:($k==='_ccds_deltron_sku'?'SKU-'.$this->id:'');} }
function wc_get_product($id){return new FakeProduct($id);}
function ccds_inspect_product_identity($id,$sku){return $id===8?'sku_conflict':'matched';}
function ccds_catalog_active_run(){return array('id'=>2,'status'=>'ready');}
function ccds_catalog_commercial_snapshot_guard($id){return $id===2?true:new WP_Error('invalid');}
function ccds_catalog_items_table(){return 'test_items';}
function ccds_start_day_get_ready_item($sku){return $sku==='SKU-5'?new WP_Error('snapshot_stale'):array('item'=>array());}
class FakeDB {public $last_error='';function prepare($q,...$args){return $args;}function get_row($a,$mode){$id=(int)substr($a[1],4);return $id===6?null:array('deltron_sku'=>$a[1],'wc_product_id'=>$id);}}
$GLOBALS['wpdb']=new FakeDB(); $GLOBALS['opts']=array();
function doing_action($hook){return !empty($GLOBALS['doing']);}
function ccds_catalog_create_drafts_locked($id,$count,$background){$GLOBALS['draft_calls'][]=array($id,$count,$background);return array('created'=>1,'review'=>0,'skipped'=>0);}
function ccds_catalog_record_auto_execution(...$args){$GLOBALS['events'][]=$args;}
$root=dirname(__DIR__);foreach(array('api/quota-policy.php','pricing/price-calculator.php','pricing/margin-rules.php','pricing/margin-resolver.php','admin/settings-page.php','catalog/availability.php','scheduler/drafts.php','api/point-probe.php') as $file){require $root.'/includes/'.$file;}
function ok($condition,$label){if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$settings=array('exchange_rate'=>'3.75','igv'=>'18','margin_type'=>'percentage','margin_value'=>'20');
$r=ccds_calculate_price_preview(100,$settings); ok($r['net']===450.0 && $r['gross']===531.0,'Cálculo anterior preservado');
$r=ccds_calculate_price_preview(100,array_merge($settings,array('margin_type'=>'fixed','margin_value'=>'50')));ok($r['net']===425.0,'Utilidad fija por unidad');
$r=ccds_calculate_price_preview(100,array_merge($settings,array('fee_percent'=>'2','fee_fixed'=>'3','minimum_net'=>'470.01','rounding'=>'up_010')));ok($r['fees']===10.5 && $r['net']===470.1 && $r['gross']===554.72,'Comisión, mínimo y redondeo');
$r=ccds_calculate_price_preview(100,$settings,null,null,array('type'=>'fixed','value'=>'25'));ok($r['origin']==='marca' && $r['net']===400.0,'Utilidad por marca efectiva');
$r=ccds_calculate_price_preview(100,$settings,array('type'=>'fixed','value'=>'40'),array('type'=>'fixed','value'=>'50'),array('type'=>'fixed','value'=>'30'));ok($r['origin']==='producto' && $r['net']===425.0,'Prioridad producto');
ok(empty(ccds_calculate_price_preview(100,array_merge($settings,array('fee_percent'=>'101')))['ok']),'Comisión inválida bloqueada');
$GLOBALS['opts']['ccds_margin_rules_v1']=array('brands'=>array(8=>array('type'=>'fixed','value'=>'25')));ok(ccds_resolve_product_margin('4')['origin']==='marca','Resolver marca de WooCommerce');
$GLOBALS['opts']['ccds_margin_rules_v1']['categories'][7]=array('type'=>'fixed','value'=>'40');ok(ccds_resolve_product_margin('4')['origin']==='categoria','Categoría prevalece sobre marca');
$GLOBALS['opts']['ccds_margin_rules_v1']['products'][4]=array('type'=>'fixed','value'=>'50');ok(ccds_resolve_product_margin('4')['origin']==='producto','Producto prevalece sobre categoría');
$GLOBALS['opts']['ccds_quota_limits']=array('catalog'=>array('day'=>2,'four_hours'=>1),'start_day'=>array('day'=>0));
ok(ccds_quota_effective_rules()['catalog']['limits']['day']===2 && !ccds_quota_evaluate_preview('catalog',array('day'=>0,'four_hours'=>1),1)['allowed'],'Cuota efectiva aplicada al simulador');
ok(!ccds_quota_evaluate_preview('start_day',array('day'=>0),1)['allowed'],'Cero deshabilita endpoint');
$input=array();foreach(ccds_quota_reference_rules() as $ep=>$rule){$input[$ep]=$rule['limits'];}ok(ccds_validate_quota_limits($input)['catalog']['day']===8,'Validación de cuotas completas');$input['catalog']['day']='-1';ok(ccds_validate_quota_limits($input)===$GLOBALS['opts']['ccds_quota_limits'],'Cuota inválida conserva configuración');
$GLOBALS['opts']['ccds_availability_policy']='block';ok(!ccds_availability_purchasable(true,new FakeProduct(5)),'Datos antiguos bloquean compra opcional');ok(!ccds_availability_purchasable(true,new FakeProduct(6)),'Ausente del catálogo bloquea compra opcional');ok(ccds_availability_purchasable(true,new FakeProduct(7)),'Producto vigente mantiene disponibilidad');ok(ccds_availability_purchasable(true,new FakeProduct(8)) && ccds_availability_purchasable(true,new FakeProduct(5,'other')),'Origen ajeno o no verificado no se toca');$GLOBALS['opts']['ccds_availability_policy']='retain';ok(ccds_availability_purchasable(true,new FakeProduct(5)),'Política conservar no cambia compra');
$GLOBALS['draft_calls']=array();$GLOBALS['events']=array();$GLOBALS['doing']=true;$GLOBALS['opts']['ccds_auto_catalog_enabled']='yes';$GLOBALS['opts']['ccds_sync_paused']=0;ccds_daily_prepare_drafts_locked(2);ok(count($GLOBALS['draft_calls'])===0,'Borradores automáticos desactivados por defecto');$GLOBALS['opts']['ccds_auto_drafts_enabled']='yes';$GLOBALS['opts']['ccds_auto_drafts_batch']=99;ccds_daily_prepare_drafts_locked(2);ccds_daily_prepare_drafts_locked(2);ok($GLOBALS['draft_calls']===array(array(2,10,true)),'Una tanda diaria autorizada, límite diez');
ok(ccds_point_parameter_allowed('sku') && !ccds_point_parameter_allowed('codigo_cliente') && !ccds_point_parameter_allowed('api_key') && !ccds_point_parameter_allowed('../param'),'Protección parámetros puntuales');
echo "PRUEBAS DE POLÍTICAS COMERCIALES CORRECTAS\n";
