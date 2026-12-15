<?php
if(PHP_SAPI!=='cli')exit;
define('ABSPATH',__DIR__);
function add_action(){}
require dirname(__DIR__).'/includes/api/promotions.php';
require dirname(__DIR__).'/includes/admin/commercial-explorer.php';
function ck($ok,$name){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
$warehouse='005';$stock=[['almacen_id'=>'005','cantidad'=>6,'hay_mas'=>false],['almacen_id'=>'000','cantidad'=>20,'hay_mas'=>true]];
$ordinary=ccds_explorer_stock($stock,$warehouse);
ck($ordinary===['qty'=>6.0,'kind'=>'exact'],'Exact selected warehouse');
ck(ccds_explorer_stock($stock,'000')===['qty'=>20.0,'kind'=>'lower'],'Approximate warehouse remains lower bound');
ck(ccds_explorer_stock($stock,'007')['qty']===null,'Missing warehouse is not zero');
ck(ccds_explorer_stock(array_merge($stock,[$stock[0]]),'005')['qty']===null,'Duplicate warehouse rejected');
$p=['promocion_id'=>'#P1','precio'=>9.5,'promocion_descripcion'=>'PROMO POR CADA 5 UNI'];
$detail=['promocion_id'=>'#P1','principal'=>['sku'=>'TEST1','cantidad'=>5.0],'items_total'=>1,'items'=>[['sku'=>'TEST1','cantidad'=>5.0,'tipo_item'=>'MPIT000001','tipo_item_descripcion'=>'PRINCIPAL','precio_unitario'=>9.5]],'precio_promocion'=>9.5,'fecha_fin'=>'2099-12-31 23:59:00','stock_promocion_total'=>2,'stock_promocion'=>$stock];
$r=ccds_explorer_campaign($p,[],'TEST1','005',$ordinary,10.4,2);
ck($r['type']==='hint_volume'&&$r['state']==='pending','Description hint never confirms type');
$r=ccds_explorer_campaign($p,['detail'=>$detail,'at'=>time()],'TEST1','005',$ordinary,10.4,2);
ck($r['type']==='volume'&&$r['state']==='excluded'&&$r['match']==='match','Volume with matching prices is still excluded');
$reconcile=ccds_promo_reconcile(10.4,9.5,['total'=>1,'invalid'=>0,'rows'=>[['id'=>'#P1','price'=>9.5]]],$detail);
ck($reconcile['detail_delta']===0.0&&$reconcile['rows'][0]['detail']===9.5&&!$reconcile['authorized'],'Volume campaign displays real numeric comparison without authorization');
$detail['principal']['cantidad']=1.0;$detail['items'][0]['cantidad']=1.0;
$r=ccds_explorer_campaign($p,['detail'=>$detail,'at'=>time()],'TEST1','005',$ordinary,10.4,2);
ck($r['state']==='local_candidate'&&$r['promo_usable']===4.0,'Individual exact stock after reserve is local candidate only');
$bad=$detail;$bad['precio_promocion']=9.2;$bad['items'][0]['precio_unitario']=9.2;
ck(ccds_explorer_campaign($p,['detail'=>$bad],'TEST1','005',$ordinary,10.4,2)['state']==='conflict','Same ID conflicting cost remains blocked');
$bad=$detail;$bad['principal']['sku']='OTHER';ck(ccds_explorer_campaign($p,['detail'=>$bad],'TEST1','005',$ordinary,10.4,2)['type']==='hint_volume','Cached detail from another SKU ignored');
$bad=$detail;$bad['stock_promocion'][0]['cantidad']=0;ck(ccds_explorer_campaign($p,['detail'=>$bad],'TEST1','005',$ordinary,10.4,2)['state']==='excluded','Zero promotional stock excludes campaign');
$row=$r+['sku'=>'TEST1','name'=>'Audífono','part'=>'PN','product_id'=>12,'regular'=>10.4,'general'=>9.5,'ordinary'=>$ordinary,'usable'=>4.0,'discount'=>8.65,'category'=>'AUDIO','brand'=>'TEROS','campaigns'=>1,'link'=>'active','post'=>'publish','import'=>'updated','image'=>'yes','protected'=>'no','local_ready'=>'yes','general_match'=>'match'];
ck(ccds_explorer_filter($row,['q'=>'TEST1','promo_stock'=>'available','promo_stock_min'=>'4','min_buy_max'=>'1','local_ready'=>'yes','shortlist'=>'yes']),'Combined filters');
ck(!ccds_explorer_filter($row,['promo_stock_min'=>'5'])&&!ccds_explorer_filter($row,['campaigns'=>'multiple'])&&!ccds_explorer_filter($row,['category'=>'SSD']),'Filters exclude nonmatching rows');
ck(!ccds_explorer_filter(array_replace($row,['promo_usable'=>null]),['promo_stock_min'=>'0']),'Unknown quantity not coerced to zero');
ck(!ccds_explorer_filter(array_replace($row,['type'=>'hint_volume']),['shortlist'=>'yes']),'Shortlist hides volume hints only when selected');
// Integration of server-side filtering across SQL pages, with WP/DB doubles (not live WP).
define('ARRAY_A','ARRAY_A');
function current_user_can($x){return true;} function ccds_catalog_active_run(){return ['id'=>8,'status'=>'ready','declared_count'=>101,'received_count'=>101];}
function ccds_start_day_latest_ready(){return ['id'=>15];}function get_option($k,$default=null){return ['warehouse'=>'LIMA SURQUILLO','reserve'=>2];}
function is_wp_error($x){return false;}function ccds_start_day_ready_guard($x){return true;}function ccds_catalog_commercial_snapshot_guard($x){return true;}
function ccds_link_registry_table_exists(){return true;}function ccds_catalog_items_table(){return 'catalog';}function ccds_start_day_items_table(){return 'daily';}function ccds_link_registry_table_name(){return 'links';}
function get_transient($k){return false;}function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}function esc_attr($s){return esc_html($s);}function esc_url($s){return esc_html($s);}
function sanitize_text_field($s){return strip_tags($s);}function wp_unslash($s){return $s;}function selected($a,$b,$echo=false){return $a===$b?'selected':'';}
function admin_url($p){return '/wp-admin/'.$p;}function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}function wp_create_nonce($x){return 'nonce';}function number_format_i18n($n,$p=0){return number_format($n,$p);}
class ExplorerDbDouble{public $posts='posts';public $last_error='';public $calls=0;public function prepare($sql,...$args){return $args;}public function get_results($args,$mode){$this->calls++;$out=[];for($i=$args[2]+1;$i<=101&&count($out)<100;$i++){$sku='SKU'.$i;$cat=['sku'=>$sku,'name'=>'Product '.$i,'category_name'=>'AUDIO','brand_name'=>'TEROS','promociones'=>[['promocion_id'=>'#P'.$i,'precio'=>9.5]]];$daily=['sku'=>$sku,'price'=>10.4,'price_promo'=>9.5,'stock'=>['almacenes'=>[['almacen_id'=>'005','almacen_name'=>'LIMA SURQUILLO','cantidad'=>6,'hay_mas'=>false]]]];$out[]=['id'=>$i,'deltron_sku'=>$sku,'record_json'=>json_encode($cat),'daily_json'=>json_encode($daily),'import_status'=>'pending','wc_product_id'=>0,'linked_id'=>null,'link_status'=>null,'post_status'=>null];}return $out;}}
$wpdb=new ExplorerDbDouble();$_GET=['ex_q'=>'SKU101','ex_scope'=>'all'];ob_start();ccds_explorer_render();$html=ob_get_clean();
ck($wpdb->calls===2&&strpos($html,'1 filas coincidentes de 101')!==false&&strpos($html,'<code>SKU101</code>')!==false&&strpos($html,'<code>SKU100</code>')===false,'Server-side search finds last record beyond first 100, does not call API');
