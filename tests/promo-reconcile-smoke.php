<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/api/promotions.php';
function check105($v,$label) { if (!$v) { fwrite(STDERR,"FAIL: $label\n"); exit(1); } echo "OK: $label\n"; }
$catalog=['total'=>2,'invalid'=>0,'rows'=>[['id'=>'#PROMOCIONX0878','price'=>278.0],['id'=>'#PROMOCIONX2620','price'=>271.5]]];
$detail=['promocion_id'=>'#PROMOCIONX2620','principal'=>['sku'=>'ME16TFV5600HC38','cantidad'=>1.0],'items_total'=>1,'items'=>[['sku'=>'ME16TFV5600HC38','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>268.5]],'precio_promocion'=>268.5];
$r=ccds_promo_reconcile(293.5,271.5,$catalog,$detail);
check105($r['state']==='unique_numeric_match' && $r['matches']===1 && $r['detail_delta']===-3.0 && $r['authorized']===false,'Real RAM example: unique numerical match and -3 USD same ID');
check105(!isset($r['rows'][0]['detail']) && $r['rows'][0]['delta_general']===6.5,'No cross-campaign detail attribution');
$c=$catalog;$c['rows'][0]['price']=271.5;check105(ccds_promo_reconcile(293.5,271.5,$c)['state']==='multiple_numeric_matches','Multiple numerical matches');
$c=$catalog;$c['rows'][1]['id']='PROMOCIONX0878';check105(ccds_promo_reconcile(293.5,271.5,$c)['state']==='unverifiable','Duplicate ID including hash normalization');
$c=$catalog;$c['total']=3;check105(ccds_promo_reconcile(293.5,271.5,$c)['state']==='unverifiable','Truncated list');
$c=$catalog;$c['rows'][1]['price']=null;check105(ccds_promo_reconcile(293.5,271.5,$c)['state']==='unverifiable','Invalid campaign amount');
check105(ccds_promo_reconcile(293.5,null,$catalog)['state']==='no_general_promo','Absent general promotion');
check105(ccds_promo_reconcile(293.5,270,$catalog)['state']==='no_numeric_match','No matching price');
check105(ccds_promo_reconcile(293.5,271.5,$catalog)['detail_delta']===null,'No invented live detail');
$c=['total'=>1,'invalid'=>0,'rows'=>[['id'=>'#COMBO','price'=>65]]];
$d=['promocion_id'=>'#COMBO','precio_promocion'=>65];
$r=ccds_promo_reconcile(63.5,65,$c,$d);
check105($r['state']==='invalid_general_price' && $r['rows'][0]['detail']===65.0 && $r['detail_delta']===0.0 && !$r['authorized'],'Combo more expensive than regular displays matching amounts, never authorized');
