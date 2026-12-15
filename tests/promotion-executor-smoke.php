<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/pricing/promotion-lifecycle.php';
require dirname(__DIR__).'/includes/pricing/promotion-evidence.php';
require dirname(__DIR__).'/includes/pricing/promotion-executor.php';
function check108($condition,$name){if(!$condition){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
$r=ccds_promo_executor_examples();
check108(count($r)===15,'15 cases');
check108($r['Aplicación individual']['status']==='confirmed' && $r['Aplicación individual']['sale']==='90.00' && $r['Aplicación individual']['ownership'] && $r['Aplicación individual']['copies']===1,'Apply with ownership and backup');
foreach (['Retirada por vencimiento confirmado','Retirada por stock cero confirmado'] as $case) {check108($r[$case]['status']==='confirmed' && $r[$case]['sale']==='' && !$r[$case]['ownership'],'Withdraw: '.$case);}
foreach (['Oferta propia vigente','Oferta manual','Edición externa','Diferencia de precios','Campañas múltiples','Stock local supera cuota promocional','Contrato no confirmado','Sin autorización','Copia previa fallida','Cambio concurrente antes de escribir','Respuesta API no verificable'] as $case) {check108($r[$case]['writes']===0,'No write: '.$case);}
check108($r['Guardado incierto']['status']==='review' && $r['Guardado incierto']['writes']===1,'Uncertain save not replayed');
check108(ccds_promo_live_execution_available()===false && ccds_promo_woo_execute(1,'TEST1',[],[])['writes']===0,'Real writer blocked without explicit authorization');
$state109=['identity'=>true,'approved'=>true,'manual_price'=>false,'manual_stock'=>false,'capture_valid'=>true,'details_fresh'=>true,'rules_confirmed'=>true,'timezone_confirmed'=>true,'campaign_status'=>'active','type'=>'individual','campaign_count'=>1,'same_id_prices_match'=>true,'point_price_match'=>true,'quantity'=>2,'sale_net'=>90,'regular_net'=>100,'commercial_controls'=>true,'same_campaign_and_terms'=>true];
$current109=['product_id'=>1,'sku'=>'TEST1','regular'=>'100.00','sale'=>'90.00','from'=>null,'to'=>1800000000,'active'=>'90.00','stock'=>3,'manage_stock'=>true,'backorders'=>'no'];
$record109=['version'=>1,'product_id'=>1,'sku'=>'TEST1','campaign_id'=>'#TEST1','regular'=>'100.00','sale'=>'90.00','from'=>null,'to'=>1800000000];
check108(ccds_promo_write_intent($state109,$current109,$record109,[],1700000000)['action']==='hold','Owned offer with insufficient stock coverage cannot be confirmed unchanged');
