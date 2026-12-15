<?php
if (PHP_SAPI !== 'cli') { exit; }
/** Execute: php tests/smoke.php. No WordPress, no API and no database required. */
define('ABSPATH',__DIR__);
function add_action() {}
function add_filter() {}
function wp_parse_url($url, $component=-1) { return parse_url($url, $component); }
function esc_url_raw($v) { return $v; }
class WP_Error {
    private $code;
    private $message;
    function __construct($c,$m) {$this->code=$c;$this->message=$m;}
    function get_error_code() {return $this->code;}
    function get_error_message() {return $this->message;}
}
function is_wp_error($v) { return $v instanceof WP_Error; }
require dirname(__DIR__).'/includes/api/quota-policy.php';
require dirname(__DIR__).'/includes/catalog/catalog-store.php';
require dirname(__DIR__).'/includes/pricing/price-calculator.php';
require dirname(__DIR__).'/includes/pricing/price-guard.php';
require dirname(__DIR__).'/includes/catalog/media-import.php';
function must($condition,$label) {
    if (!$condition) { fwrite(STDERR,"FAIL: $label\n"); exit(1); }
    echo "OK: $label\n";
}
$body = array('status'=>'ok', 'result'=>array('total'=>2, 'currency_cod'=>'USD','offset'=>0,'items'=>array(
    array('sku'=>'DL-1','name'=>'Laptop uno','price'=>100,'status'=>'ACTIVO'),
    array('sku'=>'DL-2','name'=>'Mouse dos','price'=>10,'status'=>'ACTIVO')
)));
$valid = ccds_catalog_validate_payload($body,'complete',0);
must(!is_wp_error($valid) && $valid['count']===2,'Catálogo completo valido');
$short = $body; array_pop($short['result']['items']);
must(is_wp_error(ccds_catalog_validate_payload($short,'complete',0)), 'Bloquea respuesta completa truncada');
must(!is_wp_error(ccds_catalog_validate_payload($short,'paged',0)), 'Pagina parcial valida en modo paginado');
must(is_wp_error(ccds_catalog_validate_payload($body,'paged',1)), 'Bloquea offset incorrecto');
$dup=$body; $dup['result']['items'][1]['sku']='DL-1';
must(is_wp_error(ccds_catalog_validate_payload($dup,'complete',0)), 'Bloquea SKU duplicado');
$usd=$body; $usd['result']['currency_cod']='PEN';
must(is_wp_error(ccds_catalog_validate_payload($usd,'complete',0)), 'Bloquea moneda inesperada');
$quota=ccds_quota_evaluate_preview('catalog',array('day'=>0,'four_hours'=>4),1);
must($quota['valid'] && !$quota['allowed'],'Bloqueo de cuota en ventana 4h');
$quota=ccds_quota_evaluate_preview('catalog',array('day'=>0,'four_hours'=>3),1);
must($quota['valid'] && $quota['allowed'],'Permite consulta dentro de ambas cuotas');
$price=ccds_calculate_price_preview(100,array('exchange_rate'=>'3.75','margin_type'=>'percentage','margin_value'=>'20','igv'=>'18'));
must(!empty($price['ok']) && $price['gross'] === 531.0,'Precio USD/PEN mas margen e IGV');
$review=ccds_review_price_change('500','650','20');
must($review['status']==='review','Alerta de incremento de precio');
$item=array('images'=>array('image_listado'=>'https://cdn.deltron.com/products/blanco.jpg'));
must(ccds_catalog_main_image_url($item)==='', 'No importa imagen blanco.jpg');

$item['images']['image_listado']='http://evil.example/photo.jpg';
must(ccds_catalog_main_image_url($item)==='', 'Rechaza imagen de host ajeno');

$photo = 'https://imagenes.deltron.com.pe/images/productos/listados/SKU/SKU.jpg';

$item['images']['image_listado'] = $photo;

must(
    ccds_catalog_main_image_url($item) === $photo,
    'Permite host real de imagenes Deltron por HTTPS'
);

foreach (array(
    'http://imagenes.deltron.com.pe/photo.jpg',
    'https://imagenes.deltron.com.pe.evil.example/photo.jpg',
    'https://imagenes.deltron.com.pe@evil.example/photo.jpg',
    'https://imagenes.deltron.com.pe:8443/photo.jpg',
    'https://imagenes.deltron.com.pe/photo.svg',
    'https://imagenes.deltron.com.pe/images/productos/items/blanco.jpg'
) as $bad_url) {

    $item['images']['image_listado'] = $bad_url;

    must(
        ccds_catalog_main_image_url($item) === '',
        'Rechaza imagen no permitida: ' . $bad_url
    );
}

echo "ALL OFFLINE CHECKS PASSED\n";