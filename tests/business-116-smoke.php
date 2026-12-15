<?php
if(PHP_SAPI!=='cli')exit;
define('ABSPATH',__DIR__);
function add_action(){} function add_filter(){}
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/admin/commercial-explorer.php';
require dirname(__DIR__).'/includes/pricing/price-calculator.php';
function ck116($v,$label){if(!$v){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
function row116($id,$n,$lower=false){return ['almacen_id'=>$id,'cantidad'=>$n,'hay_mas'=>$lower];}
$a=[row116('000',10),row116('005',5),row116('007',3),row116('010',100)];
ck116(ccds_combined_stock($a,null,10)===['quantity'=>8,'total'=>18,'lower'=>false],'Three Lima warehouses; total reserve once; province excluded');
$b=[row116('000',20,true),row116('005',14),row116('007',0)];
ck116(ccds_combined_stock($b,null,10)===['quantity'=>24,'total'=>34,'lower'=>true],'More than twenty accepted conservatively');
ck116(ccds_combined_stock([row116('000',30,true),row116('005',4,true),row116('007',0)],null,10)['quantity']===14,'Cap lower bound at 20, never invent 20 if reported lower is smaller');
ck116(ccds_combined_stock(array_slice($b,0,2),null,10)===null,'Missing warehouse not zero');
ck116(ccds_combined_stock(array_merge($b,[$b[0]]),null,10)===null,'Duplicate warehouse rejected');
$c=[row116('000',8),row116('005',20,true),row116('007',0)];
ck116(ccds_combined_stock($b,$c,10)['quantity']===12,'Campaign capacity uses per-warehouse intersection, not cross-warehouse transfer');
ck116(ccds_combined_stock($a,null,100)['quantity']===0,'Reserve never yields negative inventory');
$p=['enabled'=>true,'warehouse'=>'LIMA COMBINADA','reserve'=>10];
$d=['promocion_id'=>'#P1','principal'=>['sku'=>'TEST1','cantidad'=>1.0],'items_total'=>1,'items'=>[['sku'=>'TEST1','cantidad'=>1.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>9.5]],'precio_promocion'=>9.5,'fecha_fin'=>'2099-12-31 23:59:00','stock_promocion_total'=>3,'stock_promocion'=>$c];
ck116(ccds_promo_review_stock($d,['stock'=>['almacenes'=>$b]],$p)['quantity']===12,'Live promotional stock shares combined policy');
$gift=['sku'=>'GIFT','cantidad'=>1.0,'tipo_item'=>'OTHER','tipo_item_descripcion'=>'REGALO','precio_unitario'=>0];
$d['items'][]=$gift;$d['items_total']=2;
ck116(ccds_promo_review_type($d)==='individual_gift','Explicit free gift on purchase of one main item');
$bad=$d;$bad['items'][1]['precio_unitario']=1;ck116(ccds_promo_review_type($bad)==='combined','Paid extra is not free gift');
$bad=$d;$bad['items'][1]['sku']='TEST1';ck116(ccds_promo_review_type($bad)==='combined','Same SKU bonus not individual gift');
$bad=$d;$bad['principal']['cantidad']=5;ck116(ccds_promo_review_type($bad)==='volume','Quantity offer excluded even with gift');
$r=ccds_explorer_campaign(['promocion_id'=>'#P1','precio'=>9.5],['detail'=>$d],'TEST1','lima_combined',ccds_explorer_stock($b,'lima_combined'),10.4,10,$b);
ck116($r['state']==='local_candidate'&&$r['promo_usable']===12.0,'Explorer matches live stock and gift rule');
$s=['exchange_rate'=>'3.75','igv'=>'18','margin_type'=>'fixed','margin_value'=>'20','rounding'=>'up_100'];
ck116(ccds_calculate_price_preview(1246,$s)['net']===4693.0&&ccds_calculate_price_preview(1149,$s)['net']===4329.0,'Round up net to whole soles for both regular and discounted prices');
