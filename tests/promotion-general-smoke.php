<?php
if(PHP_SAPI!=='cli')exit;
define('ABSPATH',__DIR__);
function add_action(){} function add_filter(){}
require __DIR__.'/../includes/api/promotions.php';
require __DIR__.'/../includes/pricing/promotion-cheapest.php';
function ck117($v,$m){if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "OK: $m\n";}
$rows=[];for($i=1;$i<=50;$i++)$rows[]=(object)['sku'=>'SKU'.$i,'promocion_id'=>'#PROMO'.$i];
$rows[]=(object)['sku'=>'SKU1','promocion_id'=>'#PROMO51'];
$body=(object)['status'=>'ok','result'=>$rows];$idx=ccds_promo_global_index($body);
ck117(count($idx)===50&&count($idx['SKU1'])===2&&isset($idx['SKU50']),'Global list includes all rows beyond diagnostic sample');
ck117(ccds_cheapest_global_matches($idx,'SKU1',['#PROMO51','#PROMO1']),'Multiple campaign membership order independent');
ck117(!ccds_cheapest_global_matches($idx,'SKU1',['#PROMO1']),'Missing campaign blocks selection');
ck117(ccds_cheapest_global_matches($idx,'ABSENT',[])&&!ccds_cheapest_global_matches($idx,'ABSENT',['#PROMO1']),'No campaign distinguished from mismatch');
$bad=clone $body;$bad->result[]=(object)['sku'=>'SKU52','promocion_id'=>'PROMO1'];ck117(ccds_promo_global_index($bad)===null,'Duplicate canonical campaign rejects global index');
$bad=clone $body;$bad->result[]=(object)['sku'=>'','promocion_id'=>'#BAD'];ck117(ccds_promo_global_index($bad)===null,'Malformed row rejects global index');
ck117(ccds_promo_global_index((object)['status'=>'error','result'=>[]])===null,'Error response not interpreted as no offers');
ck117(ccds_promo_global_index((object)['status'=>'ok','result'=>[]])===[],'Valid empty result remains empty');
ck117(ccds_cheapest_global_key(['capture_id'=>15,'catalog_id'=>8])!==ccds_cheapest_global_key(['capture_id'=>16,'catalog_id'=>8]),'Cache scoped to daily capture');
class Q117 {private $c;function __construct($c){$this->c=$c;}function get_error_code(){return $this->c;}function get_error_message(){return 'test';}}
foreach(['quota_limit','quota_busy','quota_cooldown','promo_http_429','point_http_429'] as $c)ck117(ccds_cheapest_api_failure(new Q117($c))['status']==='waiting_quota','Deferred '.$c);
ck117(ccds_cheapest_api_failure(new Q117('promo_json'))['status']==='held','Invalid commercial evidence remains held');
