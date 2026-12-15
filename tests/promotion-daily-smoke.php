<?php
if (PHP_SAPI!=='cli') {exit;}
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/pricing/promotion-lifecycle.php';
require dirname(__DIR__).'/includes/pricing/promotion-evidence.php';
require dirname(__DIR__).'/includes/pricing/promotion-executor.php';
require dirname(__DIR__).'/includes/pricing/promotion-daily.php';
function ok110($condition,$label){if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$catalog=['run_id'=>4,'total'=>1,'invalid'=>0,'rows'=>[['id'=>'#PROMO1','price'=>90]]];
$p=ccds_promo_daily_reference_plan(100,90,$catalog);
ok110($p['state']==='candidate' && $p['id']==='#PROMO1','One matching catalog ID');
ok110(ccds_promo_daily_reference_plan(100,null,$catalog)['state']==='hold','No general promo');
ok110(ccds_promo_daily_reference_plan(100,91,$catalog)['state']==='hold','No matching price');
$multi=$catalog;$multi['total']=2;$multi['rows'][]=['id'=>'#PROMO2','price'=>95];
ok110(ccds_promo_daily_reference_plan(100,90,$multi)['state']==='hold','Multiple campaigns even if one matches');
$bad=$catalog;$bad['invalid']=1;ok110(ccds_promo_daily_reference_plan(100,90,$bad)['state']==='hold','Invalid catalog');
$ref=['sku'=>'TEST1','plan'=>$p,'regular'=>100,'promo'=>90,'capture_id'=>11,'catalog_id'=>4,'fingerprint'=>'test'];
$detail=['promocion_id'=>'#PROMO1','fecha_fin'=>'2026-12-31 23:59:00','principal'=>['sku'=>'TEST1','cantidad'=>1.0],'items_total'=>1,'items'=>[['sku'=>'TEST1','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>90]],'precio_promocion'=>90];
$review=['type'=>'individual','sources'=>['ready'=>['id'=>11,'regular'=>100,'promo'=>90]],'catalog'=>$catalog,'stock'=>['quantity'=>2],'simulation'=>['regular'=>['net'=>100],'promo'=>['net'=>90]]];
$product=['identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,'owner'=>'none','intact'=>true,'capture_guard'=>true,'commercial_controls'=>true,'stock_state'=>['stock'=>2,'manage_stock'=>true,'backorders'=>'no']];
$point=['sku'=>'TEST1','comparable'=>true,'price'=>100,'price_promo'=>90,'currency'=>'USD','tax_included'=>false,'has_promo'=>true,'warnings'=>[]];
$now=strtotime('2026-12-09 15:00:00 UTC');
$terms=ccds_promo_daily_pilot_terms($ref,$detail,$point,$review,$product,$now);
ok110(!isset($terms['error']) && $terms['terms']['expires_at']===strtotime('2026-12-10 05:00:00 UTC'),'Isolated candidate, limited to Lima day');
$missing=array_replace($point,['currency'=>null,'tax_included'=>null,'has_promo'=>null,'warnings'=>['currency: no informado.','tax_included: no informado.','has_promo: no informado.']]);
ok110(!isset(ccds_promo_daily_pilot_terms($ref,$detail,$missing,$review,$product,$now)['error']),'Documented omitted fields accepted only in isolated terms');
ok110(isset(ccds_promo_daily_pilot_terms($ref,$detail,['currency'=>'PEN']+$point,$review,$product,$now)['error']),'Explicit fiscal conflict held');
ok110(isset(ccds_promo_daily_pilot_terms($ref,$detail,['price_promo'=>87]+$point,$review,$product,$now)['error']),'Point mismatch held');
ok110(isset(ccds_promo_daily_pilot_terms($ref,['precio_promocion'=>87]+$detail,$point,$review,$product,$now)['error']),'Detail mismatch held');
ok110(isset(ccds_promo_daily_pilot_terms($ref,$detail,$point,['sources'=>['ready'=>['id'=>12]]]+$review,$product,$now)['error']),'New capture held');
ok110(isset(ccds_promo_daily_pilot_terms($ref,$detail,$point,$review,['stock_state'=>['stock'=>3,'manage_stock'=>true,'backorders'=>'no']]+$product,$now)['error']),'Excess stock held');
ok110(isset(ccds_promo_daily_pilot_terms($ref,$detail,$point,$review,['owner'=>'manual']+$product,$now)['error']),'Manual offer held');
ok110(!ccds_promo_live_execution_available(),'Default live execution closed');
$current=['product_id'=>1,'sku'=>'TEST1','regular'=>'100','sale'=>'','active'=>'100','from'=>null,'to'=>null,'ownership'=>['version'=>1,'product_id'=>1,'sku'=>'TEST1','campaign_id'=>'#PROMO1','regular'=>'100','sale'=>'90','from'=>null,'to'=>$now-1]];
ok110(ccds_promo_native_expired($current,$now),'Native expiry cleared, marker eligible for explicit cleanup');
ok110(!ccds_promo_native_expired(['sale'=>'95']+$current,$now),'External sale never treated as expired');
