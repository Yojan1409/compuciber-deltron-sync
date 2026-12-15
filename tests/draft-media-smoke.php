<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__.'/'); define('ARRAY_A','ARRAY_A');
function add_action(){} function register_deactivation_hook(){}
function absint($v){return abs((int)$v);} function current_user_can($v){return $GLOBALS['allowed']??true;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);} function esc_url_raw($url){return $url;}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['opts'][$key]=$value;return true;}
function ccds_catalog_active_run(){return $GLOBALS['run'];}
function ccds_catalog_items_table(){return 'catalog';}
function ccds_auto_drafts_allowed(){return $GLOBALS['auto']??true;}
function ccds_catalog_mark_row($id,$status,$pid,$note){$GLOBALS['marked'][]=$id;return 1;}
function ccds_deltron_category_mapping_id($name){return 0;}
function wc_get_product_id_by_sku($sku){return 0;}
class WP_Error {private $code;private $message;function __construct($c,$m=''){$this->code=$c;$this->message=$m;} function get_error_code(){return $this->code;} function get_error_message(){return $this->message;}}
function is_wp_error($v){return $v instanceof WP_Error;}
class WC_Product_Simple {}
class TestDb {public $last_error=''; public $limit=0; public $queries=0; public $media_rows=null;
 function prepare($q,...$args){$this->limit=end($args);return $q;}
 function get_results($q,$format){$this->queries++;if($this->media_rows!==null)return $this->media_rows; $rows=[];for($i=1;$i<=$this->limit;$i++)$rows[]=['id'=>$i,'record_json'=>'{}','deltron_sku'=>''];return $rows;}
}
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "OK: $msg\n";}
require dirname(__DIR__).'/includes/catalog/import-engine.php';
require dirname(__DIR__).'/includes/catalog/media-import.php';
require dirname(__DIR__).'/includes/catalog/media-batch.php';
require dirname(__DIR__).'/includes/admin/catalog-category-page.php';
$GLOBALS['run']=['id'=>2,'status'=>'ready','declared_count'=>3298,'received_count'=>3298];
$GLOBALS['wpdb']=new TestDb(); $GLOBALS['marked']=[];
foreach ([[25,false,25],[50,false,50],[100,false,50],[50,true,10]] as [$n,$auto,$expected]){
 $res=ccds_catalog_create_drafts_locked(2,$n,$auto);
 check(!is_wp_error($res)&&$res['review']===$expected&&$GLOBALS['wpdb']->limit===$expected,"Motor real alcanza SQL y procesa $expected candidatos (solicitados $n; automatico ".(int)$auto.')');
}
$original=$GLOBALS['run'];
foreach ([null,['id'=>3,'status'=>'ready','declared_count'=>2,'received_count'=>2],['id'=>2,'status'=>'collecting','declared_count'=>2,'received_count'=>2],['id'=>2,'status'=>'ready','declared_count'=>2,'received_count'=>1]] as $invalid){$GLOBALS['run']=$invalid;$before=$GLOBALS['wpdb']->queries;check(is_wp_error(ccds_catalog_create_drafts_locked(2,25))&&$before===$GLOBALS['wpdb']->queries,'Captura incompatible bloqueada antes de consultar cola');}
$GLOBALS['run']=$original;$GLOBALS['allowed']=false;check(is_wp_error(ccds_catalog_create_drafts_locked(2,25)),'Sin permisos no crea borradores');$GLOBALS['allowed']=true;
$base='https://imagenes.deltron.com.pe/images/';$main=$base.'principal.jpg';$a=$base.'a.jpg';$b=$base.'b.jpg';
$item=['images'=>['image_listado'=>$main,'images_carrusel'=>[['url'=>$main],['url'=>$a],['url'=>$a],['url'=>'https://evil.example/f.jpg'],['url'=>$b],['url'=>$base.'blanco.jpg']]]];
check(ccds_catalog_main_image_url($item)===$main,'Prioriza foto de listado');check(ccds_catalog_gallery_urls($item)===[$a,$b],'Galeria elimina principal, duplicados y URL no autorizada');
$item['images']['image_listado']=$base.'blanco.jpg';$item['images']['images_carrusel'][4]['is_main']=true;
check(ccds_catalog_main_image_url($item)===$b,'Recupera principal marcada del carrusel');unset($item['images']['images_carrusel'][4]['is_main']);check(ccds_catalog_main_image_url($item)===$main,'Recupera primera foto valida sin marcador');
check(ccds_media_gallery_state([], '')&&!ccds_media_gallery_state([7],'')&&ccds_media_gallery_state([7,8],[7,8])&&!ccds_media_gallery_state([8,7],[7,8])&&!ccds_media_gallery_state([],[7]),'Protege galeria manual, reordenada o eliminada');
// Simulate existing WordPress media: no actual file download or DB mutation.
class TestProduct {public $main=0,$gallery=[],$meta=['_ccds_source'=>'deltron','_ccds_deltron_sku'=>'SKU','_ccds_created_by_plugin'=>'1']; public $status='draft';public $saves=0;
 function get_id(){return 42;}function is_type($x){return $x==='simple';}function get_status(){return $this->status;}function get_meta($k,$single=true){return $this->meta[$k]??'';}function get_image_id(){return $this->main;}function set_image_id($id){$this->main=$id;}function update_meta_data($k,$v){$this->meta[$k]=$v;}function save(){$this->saves++;return 42;}function get_gallery_image_ids(){return $this->gallery;}function set_gallery_image_ids($ids){$this->gallery=$ids;}}
function wc_get_product($id){return $GLOBALS['product'];}function ccds_inspect_product_identity($id,$sku){return $GLOBALS['identity']??'registry_pending';}
function get_posts($args){$id=array_search($args['meta_value'],$GLOBALS['urls'],true);return $id===false?[]:[$id];}
function wp_attachment_is_image($id){return isset($GLOBALS['urls'][$id]);}function get_attached_file($id){return __FILE__;}
function get_post_meta($id,$key,$single){return $key==='_ccds_image_verified_run'?'2':($key==='_ccds_source_image_url'?($GLOBALS['urls'][$id]??''):'');}
function wp_safe_remote_head($url,$args){throw new RuntimeException('Unexpected network');}
$GLOBALS['urls']=[11=>$main,12=>$a,13=>$b];$GLOBALS['product']=new TestProduct();
$item['images']['image_listado']=$main;
$row=['id'=>15,'wc_product_id'=>42,'import_status'=>'draft_created','deltron_sku'=>'SKU','record_json'=>json_encode($item)];
$budget=2;$r=ccds_media_process_row($row,true,true,$budget,microtime(true)+12);
check(!is_wp_error($r)&&$GLOBALS['product']->main===11&&$GLOBALS['product']->gallery===[12,13]&&$r['gallery_added']===2&&$budget===2,'Reutiliza medios existentes y asigna principal y galeria');
$saves=$GLOBALS['product']->saves;$r=ccds_media_process_row($row,true,true,$budget,microtime(true)+12);check($r['status']==='exists'&&$r['gallery_added']===0&&$GLOBALS['product']->saves===$saves,'Repeticion idempotente sin nuevas escrituras');
$GLOBALS['product']->gallery=[99];$r=ccds_media_process_row($row,true,true,$budget,microtime(true)+12);check($r['gallery_protected']&&$GLOBALS['product']->gallery===[99],'Conserva galeria editada manualmente');
$GLOBALS['product']->main=99;check(is_wp_error(ccds_media_process_row($row,true,true,$budget,microtime(true)+12)),'Conserva foto principal manual');$GLOBALS['product']->main=11;
$GLOBALS['product']->status='publish';check(is_wp_error(ccds_media_process_row($row,true,true,$budget,microtime(true)+12)),'Lote de imagenes excluye publicados');$GLOBALS['product']->status='draft';$GLOBALS['product']->gallery=[12,13];
$GLOBALS['product']->meta['_ccds_keep_manual_image']='yes';check(is_wp_error(ccds_media_process_row($row,true,true,$budget,microtime(true)+12)),'Respeta bloqueo de imagenes manual');unset($GLOBALS['product']->meta['_ccds_keep_manual_image']);
$GLOBALS['product']->meta['_ccds_source']='otro';check(is_wp_error(ccds_media_process_row($row,true,true,$budget,microtime(true)+12)),'Excluye productos ajenos');$GLOBALS['product']->meta['_ccds_source']='deltron';
$GLOBALS['product']->status='publish';$GLOBALS['identity']='matched';$GLOBALS['product']->gallery=[12,13];$GLOBALS['product']->meta['_ccds_gallery_owned']=[12,13];
$newrow=$row;$newrow['import_status']='linked';$newitem=$item;$newitem['images']['images_carrusel']=[['url'=>$main],['url'=>$b]];$newrow['record_json']=json_encode($newitem);
$r=ccds_media_process_row($newrow,true,false,$budget,microtime(true)+12,2);check(!is_wp_error($r)&&$GLOBALS['product']->gallery===[13],'Publicado vinculado: reemplaza galeria propia con carrusel completo');
$GLOBALS['product']->status='draft';$GLOBALS['identity']='registry_pending';$GLOBALS['product']->gallery=[12,13];$GLOBALS['product']->meta['_ccds_gallery_owned']=[12,13];
$GLOBALS['wpdb']->media_rows=[$row];$r=ccds_media_batch_locked(2,5,false,false);check($r['processed']===1&&$r['unchanged']===1&&ccds_media_cursor(2)===15&&$r['done'],'Lote conserva cursor y contabiliza producto ya completo');
ccds_media_rewind_for_draft(2,10);check(ccds_media_cursor(2)===9&&ccds_media_cursor(3)===0,'Cursor recupera borrador anterior y separa capturas');
$GLOBALS['opts']['ccds_auto_media_enabled']='yes';$GLOBALS['opts']['ccds_sync_paused']=1;check(!ccds_media_auto_allowed(),'Pausa bloquea imagenes automaticas');$GLOBALS['opts']['ccds_sync_paused']=0;check(ccds_media_auto_allowed(),'Automatizacion requiere opcion y ausencia de pausa');
// Budget must stop before issuing a new request, keeping the same row for continuation.
$GLOBALS['product']->gallery=[];unset($GLOBALS['product']->meta['_ccds_gallery_owned']);
$GLOBALS['urls']=[11=>$main];$budget=0;
$r=ccds_media_process_row($row,true,true,$budget,microtime(true)+12);
check($r['partial']&&$r['gallery_added']===0&&$GLOBALS['product']->gallery===[],'Pausa de descarga conserva principal y galeria pendiente');
$GLOBALS['urls']=[11=>$main,12=>$a,13=>$b];
$many=$item; $many['images']['images_carrusel']=array_map(function($i)use($base){return ['url'=>$base.$i.'.jpg'];},range(1,10));
check(count(ccds_catalog_gallery_urls($many))===5,'Limite de cinco fotos adicionales');
function get_term($id,$tax){return $id===91||$id===443?(object)['taxonomy'=>'product_cat']:null;}
$visible=[['deltron_category'=>'SSD'],['deltron_category'=>'SERVER']];$maps=['KEEP'=>7];
$changes=[['category'=>'SSD','old'=>0,'dest'=>91],['category'=>'SERVER','old'=>0,'dest'=>443]];
check(ccds_catalog_bulk_mapping_plan($changes,$visible,$maps)===['KEEP'=>7,'SSD'=>91,'SERVER'=>443],'Guardado multiple conserva equivalencias ajenas');$changes[1]['dest']=999;check(is_wp_error(ccds_catalog_bulk_mapping_plan($changes,$visible,$maps)),'Destino invalido bloquea todo el guardado');$changes[1]['dest']=443;$changes[1]['old']=1;check(is_wp_error(ccds_catalog_bulk_mapping_plan($changes,$visible,$maps)),'Cambio concurrente bloquea guardado multiple');
echo "PRUEBAS DE LOTES, IMAGENES Y EQUIVALENCIAS CORRECTAS\n";
