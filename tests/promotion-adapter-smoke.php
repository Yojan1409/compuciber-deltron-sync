<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/pricing/promotion-lifecycle.php';
require dirname(__DIR__).'/includes/pricing/promotion-evidence.php';
require dirname(__DIR__).'/includes/pricing/promotion-executor.php';
class AdapterFixture109 {
    public $status='publish', $stock=8, $sale='', $manual=false, $backorders='no', $manage=true;
    function is_type($type){return $type==='simple';}
    function get_status(){return $this->status;}
    function get_date_on_sale_from($ctx){return null;}
    function get_date_on_sale_to($ctx){return null;}
    function get_stock_quantity($ctx){return $this->stock;}
    function get_regular_price($ctx){return '118.63';}
    function get_sale_price($ctx){return $this->sale;}
    function get_price($ctx){return $this->sale===''?'118.63':$this->sale;}
    function get_manage_stock($ctx){return $this->manage;}
    function get_backorders($ctx){return $this->backorders;}
    function get_meta($key,$single){return $key==='_ccds_keep_manual_stock' && $this->manual?'yes':'';}
    function save(){throw new RuntimeException('Unexpected write');}
}
$GLOBALS['fixture109']=new AdapterFixture109();
$GLOBALS['ids109']=[49755]; $GLOBALS['identity109']='matched';
function wc_get_product($id){return $id===49755?$GLOBALS['fixture109']:false;}
function ccds_find_deltron_linked_product_ids($sku){return $sku==='TEST109'?$GLOBALS['ids109']:[];}
function ccds_inspect_product_identity($id,$sku){return $GLOBALS['identity109'];}
function ccds_price_history_ready(){return true;}
function check109($ok,$name){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
$r=ccds_promo_woo_preflight('TEST109');
check109($r['product_id']===49755 && $r['state']['regular']==='118.63' && $r['state']['stock']===8 && $r['owner']==='none','Read real adapter interface with fixture');
check109($r['checks']['Tabla de copias de precio disponible'] && !$r['checks']['Gestión de ofertas autorizada'],'History available, live gate closed');
check109(ccds_promo_stock_coverage($r['state'],8) && !ccds_promo_stock_coverage($r['state'],7) && !ccds_promo_stock_coverage($r['state'],null),'Exact promotional coverage only');
$GLOBALS['fixture109']->sale='90.00'; $r=ccds_promo_woo_preflight('TEST109');
check109($r['owner']==='manual' && !$r['checks']['Oferta ausente o propiedad verificable'],'Manual sale protected');
$GLOBALS['fixture109']->manual=true; $r=ccds_promo_woo_preflight('TEST109');
check109(!$r['checks']['Sin protección manual de inventario'],'Manual inventory protection');
$GLOBALS['fixture109']->backorders='yes'; $r=ccds_promo_woo_preflight('TEST109');
check109(!ccds_promo_stock_coverage($r['state'],20),'Backorders not covered');
$GLOBALS['fixture109']->stock=3.5; $r=ccds_promo_woo_preflight('TEST109');
check109($r['state']['stock']===null,'Fractional stock not exact');
$GLOBALS['fixture109']->status='draft';
check109(ccds_promo_woo_preflight('TEST109')['state']===null,'Draft rejected');
$GLOBALS['fixture109']->status='publish'; $GLOBALS['identity109']='registry_pending';
check109(ccds_promo_woo_preflight('TEST109')['state']===null,'Pending link rejected');
$GLOBALS['ids109']=[49755,49756];
check109(ccds_promo_woo_preflight('TEST109')['state']===null,'Duplicate link rejected');
check109(ccds_promo_woo_preflight('OTHER')['state']===null,'Unlinked SKU rejected');
check109(ccds_promo_woo_execute(49755,'TEST109',[],[])['writes']===0,'Actual writer remains unreachable');
