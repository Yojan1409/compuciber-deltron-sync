<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/pricing/promotion-lifecycle.php';
require dirname(__DIR__).'/includes/pricing/promotion-evidence.php';
function check107($ok,$name){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);} echo "OK: $name\n";}
$current=['product_id'=>1,'sku'=>'TEST1','sale'=>'','regular'=>'100.00','from'=>null,'to'=>null];
check107(ccds_promo_ownership_state($current,'')['owner']==='none','No sale and no ownership record');
$current['sale']='90.00'; $current['to']=1800000000;
check107(ccds_promo_ownership_state($current,'')['owner']==='manual','Existing manual sale preserved');
$record=['version'=>1,'product_id'=>1,'sku'=>'TEST1','campaign_id'=>'#PROMO1','regular'=>100,'sale'=>90,'from'=>null,'to'=>1800000000];
check107(ccds_promo_ownership_state($current,$record)['owner']==='deltron_verified','Exact ownership record');
check107(ccds_promo_ownership_state(['sale'=>'91.00']+$current,$record)['owner']==='unknown','Changed sale price');
check107(ccds_promo_ownership_state(['to'=>null]+$current,$record)['owner']==='unknown','Changed date');
check107(ccds_promo_ownership_state(['sku'=>'OTHER']+$current,$record)['owner']==='unknown','Different SKU');
check107(ccds_promo_ownership_state($current,['version'=>1])['owner']==='unknown','Incomplete ownership');
$detail=['promocion_id'=>'#PROMO1','principal'=>['sku'=>'TEST1','cantidad'=>1.0],'items_total'=>1,'items'=>[['sku'=>'TEST1','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>90]],'precio_promocion'=>90];
$review=['type'=>'individual','sources'=>['ready'=>['regular'=>100,'promo'=>90]],'catalog'=>['total'=>1,'invalid'=>0,'rows'=>[['id'=>'#PROMO1','price'=>90]]],'stock'=>['quantity'=>2],'simulation'=>['regular'=>['net'=>100],'promo'=>['net'=>90]]];
$product=['identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,'owner'=>'none','intact'=>true,'capture_guard'=>true,'commercial_controls'=>true,'stock_state'=>['stock'=>2,'manage_stock'=>true,'backorders'=>'no']];
$point=['sku'=>'TEST1','comparable'=>true,'price'=>100,'price_promo'=>90,'currency'=>'USD','tax_included'=>false,'has_promo'=>true];
$r=ccds_promo_evidence_state($detail,$review,$product,$point,true);
check107($r['state']['same_id_prices_match']===true && $r['state']['point_price_match']===true,'All prices match');
check107($r['state']['commercial_controls']===true,'Covered inventory and fiscal controls');
check107($r['plan']['action']==='hold' && $r['plan']['authorized']===false,'Even reconciled evidence is disabled until Deltron confirms rules');
$r=ccds_promo_evidence_state($detail,$review,$product,['price_promo'=>93]+$point,true);
check107($r['state']['point_price_match']===false,'Point price discrepancy');
$r=ccds_promo_evidence_state($detail,$review,$product,null,false);
check107($r['state']['point_price_match']===null && !$r['state']['details_fresh'],'Unavailable point or stale detail not promoted to confirmed');
$r=ccds_promo_evidence_state($detail,$review,$product,['currency'=>null]+$point,true);
check107($r['state']['commercial_controls']===false,'Missing fiscal metadata');
$review['catalog']['rows'][]=['id'=>'#PROMO2','price'=>92]; $review['catalog']['total']=2;
$r=ccds_promo_evidence_state($detail,$review,$product,$point,true);
check107($r['state']['campaign_count']===2 && $r['plan']['action']==='hold','Two campaigns not selected');

$review['catalog']['rows']=array_slice($review['catalog']['rows'],0,1); $review['catalog']['total']=1;
$r=ccds_promo_evidence_state($detail,$review,['stock_state'=>['stock'=>3,'manage_stock'=>true,'backorders'=>'no']]+$product,$point,true);
check107($r['checks']['Inventario local cubierto por la cuota promocional']===false && !$r['state']['commercial_controls'],'Excess inventory not eligible');
