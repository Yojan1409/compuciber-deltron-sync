<?php
if (PHP_SAPI !== 'cli') { exit; }
/** Local tests. No network, database or real WooCommerce. */
define('ABSPATH', __DIR__);
class WP_Error {
    public $code;
    public function __construct($code, $message = '') { $this->code = $code; }
}
function is_wp_error($v) { return $v instanceof WP_Error; }
function current_user_can($cap) { return true; }
function ccds_api_guard_check($endpoint) { return true; }
function ccds_catalog_get_token() { return 'simulated-token'; }
function ccds_api_guard_start($endpoint) { $GLOBALS['calls']++; return 1; }
function ccds_api_guard_finish($endpoint,$attempt,$response) {}
function wp_safe_remote_get($url,$args) { $GLOBALS['last_url']=$url; return array('body'=>json_encode($GLOBALS['response'])); }
function wp_remote_retrieve_response_code($r) { return 200; }
function wp_remote_retrieve_body($r) { return $r['body']; }
require dirname(__DIR__) . '/includes/api/promotions.php';
function verify($ok,$label) { if (!$ok) { fwrite(STDERR,"ERROR: $label\n"); exit(1); } echo "OK: $label\n"; }
$detail = array('promocion_id'=>'#PROMOCIONX0878','fecha_fin'=>'2026-12-31 23:59:00','precio_promocion'=>274.5,
    'principal'=>array('sku'=>'ME16TFV5600HC38','cantidad'=>1.0),'items_total'=>1,
    'items'=>array(array('sku'=>'ME16TFV5600HC38','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>274.5)),
    'stock_promocion_total'=>1,'stock_promocion'=>array(array('almacen_id'=>'005','almacen_nombre'=>null,'cantidad'=>4,'hay_mas'=>false)));
verify(ccds_promo_review_type($detail)==='individual','Estructura individual documentada');
$d=$detail; $d['principal']['cantidad']=2.0; verify(ccds_promo_review_type($d)==='volume','Cantidad superior a uno');
$d=$detail; $d['items'][]=$d['items'][0]; $d['items_total']=2; verify(ccds_promo_review_type($d)==='combined','Varios articulos');
$d=$detail; $d['items_total']=51; verify(ccds_promo_review_type($d)==='incomplete','Muestra truncada');
$d=$detail; $d['items'][0]['tipo_item']='REGALO'; verify(ccds_promo_review_type($d)==='other','Tipo desconocido');
$d=$detail; $d['items'][0]['sku']='OTRO'; verify(ccds_promo_review_type($d)==='other','SKU distinto');
$d=$detail; $d['items'][0]['precio_unitario']=271.5; verify(ccds_promo_review_type($d)==='inconsistent','Precio unitario no coincide');
verify(!ccds_promo_review_price_equal(271.5,274.5) && ccds_promo_review_price_equal(274.50,274.5),'Diferencia comercial real');
$now=(new DateTimeImmutable('2026-12-04 12:00:00',new DateTimeZone('America/Lima')))->getTimestamp();
verify(ccds_promo_review_expiry($detail['fecha_fin'],$now)==='future','Fecha posterior');
verify(ccds_promo_review_expiry('2026-12-04 12:00:00',$now)==='expired','Fecha exacta de vencimiento');
verify(ccds_promo_review_expiry('2026-02-30 23:59:00',$now)==='invalid','Fecha imposible');
$item=array('stock'=>array('almacenes'=>array(array('almacen_id'=>'005','almacen_name'=>'LIMA SURQUILLO','cantidad'=>5,'hay_mas'=>false))));
$policy=array('enabled'=>true,'warehouse'=>'LIMA SURQUILLO','reserve'=>2);
verify(ccds_promo_review_stock($detail,$item,$policy)['quantity']===2,'Minimo entre stock normal y promocional menos reserva, por ID');
$d=$detail; $d['stock_promocion'][0]['cantidad']=0; verify(ccds_promo_review_stock($d,$item,$policy)['quantity']===0,'Stock promocional cero');
$d=$detail; $d['stock_promocion'][0]['hay_mas']=true; verify(ccds_promo_review_stock($d,$item,$policy)['quantity']===null,'Cantidad aproximada no se convierte en exacta');
$d=$detail; $d['stock_promocion'][]=$d['stock_promocion'][0]; $d['stock_promocion_total']=2; verify(ccds_promo_review_stock($d,$item,$policy)['quantity']===null,'Almacen duplicado');
verify(ccds_promo_review_stock($detail,$item,array())['quantity']===null,'No hay politica autorizada');
$calls=0; $response=array('status'=>'ok','result'=>array(array('promocion_id'=>'#PROMOCIONX0878','sku'=>'ME16TFV5600HC38')));
$r=ccds_promo_probe('list','','ME16TFV5600HC38');
verify(!is_wp_error($r) && $calls===1 && substr($last_url,-strlen('?sku=ME16TFV5600HC38'))==='?sku=ME16TFV5600HC38' && $r['requested_sku']==='ME16TFV5600HC38','Filtro SKU usa solo una consulta');
$r=ccds_promo_probe('list','','A&B'); verify(is_wp_error($r) && $calls===1,'Filtro inseguro sin consulta');
$response['result'][0]['sku']='OTRO'; $r=ccds_promo_probe('list','','ME16TFV5600HC38'); verify(is_wp_error($r) && $calls===2,'Filtro con respuesta de otro SKU rechazada');
$response['result']=array(); $r=ccds_promo_probe('list','','ME16TFV5600HC38'); verify(!is_wp_error($r) && $calls===3 && $r['list_diagnostic']['rows']===0,'Filtro sin coincidencias valido');
// Integration with simulated local storage and the real price calculator.
require dirname(__DIR__) . '/includes/pricing/price-calculator.php';
function ccds_catalog_active_run() { return array('id'=>1,'status'=>'ready','declared_count'=>1,'received_count'=>1,'completed_at'=>'2026-12-04 12:00:00'); }
function ccds_catalog_items_table() { return 'test_catalog'; }
class ReviewDB {
    public $last_error = '';
    public function prepare($sql,...$args) { return $args; }
    public function get_var($args) { return json_encode(array('sku'=>'ME16TFV5600HC38','promociones'=>array(array('promocion_id'=>'#PROMOCIONX0878','precio'=>274.5),array('promocion_id'=>'#OTRA','precio'=>271.5)))); }
}
function ccds_start_day_get_ready_item($sku) { return new WP_Error('snapshot'); }
function ccds_start_day_get_real_test_item($sku) { return array('run'=>array('id'=>4,'source_date'=>'2026-12-04'),'item'=>$GLOBALS['test_item'],'commercial_allowed'=>false); }
function wc_get_products($args) { return array(); }
function wc_get_product($id) { return null; }
function ccds_find_deltron_linked_product_ids($sku) { return array(); }
function ccds_resolve_product_margin($id) { return array('ok'=>true,'origin'=>'general','rule'=>null); }
function get_option($key,$default=null) {
    if ($key==='ccds_live_stock_policy') { return $GLOBALS['policy']; }
    if ($key==='ccds_commercial_settings') { return array('exchange_rate'=>'3.75','igv'=>'18','margin_type'=>'percentage','margin_value'=>'20'); }
    return $default;
}
$wpdb=new ReviewDB();
$test_item=$item; $test_item['price']=293.5; $test_item['price_promo']=271.5;
$review=ccds_promo_review_local($detail);
verify($review['source']==='test' && $review['authorized']===false && $review['sources']['test']['id']===4 && !$review['sources']['test']['match'],'Captura de ensayo nunca autoriza y conserva discrepancia');
verify($review['catalog']['total']===2 && $review['catalog']['rows'][1]['price']===271.5,'Lectura de promociones guardadas por SKU');
verify($review['simulation']['product_id']===0 && $review['simulation']['origin']==='general' && $review['simulation']['promo']['gross'] < $review['simulation']['regular']['gross'],'Simulacion usa calculador existente y distingue ausencia de vinculo');
function esc_html($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function number_format_i18n($value,$decimals) { return number_format($value,$decimals); }
require dirname(__DIR__) . '/includes/admin/promotion-review-view.php';
ob_start(); ccds_render_promo_local_review($detail); $html=ob_get_clean();
verify(strpos($html,'Ensayo no autorizado #4')!==false && strpos($html,'No coincide')!==false && strpos($html,'Retenida para revision')!==false,'Vista de revision conserva las advertencias');
echo "PRUEBAS DE EVALUACION DE PROMOCIONES CORRECTAS\n";
