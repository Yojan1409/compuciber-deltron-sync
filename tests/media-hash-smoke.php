<?php
if (PHP_SAPI !== 'cli') { exit; }
// No WordPress or HTTP service needed: simulate attachments and two remote PNGs.
$dir=sys_get_temp_dir().'/ccds-media-test-'.bin2hex(random_bytes(8));mkdir($dir.'/wp-admin/includes',0700,true);
foreach(['file','media','image'] as $name)touch($dir.'/wp-admin/includes/'.$name.'.php');
define('ABSPATH',$dir.'/');
register_shutdown_function(function()use($dir){$files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($files as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($dir);});
$png1=base64_decode('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAbklEQVR4nGNkZGDgFRYnHjFeNCggTcPChAekaSicEECaBscDB0jTIPjBgDQNDxUWkKZhY4AASRpYLmAL1gtwtoE4rzCKAsbADR9Ic5LigwTSNHwUuECahoMODqRpmFiwgTQNiQsUSNNgeGECSRoAFYhLXAvhPKgAAAAASUVORK5CYII=');
$png2=base64_decode('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAbklEQVR4nGNkYmDgFRYnHjFeMiggTcOihAekaSiaEECaBqcDB0jTIPTBgDQNjxQWkKZhU4AASRpYLmAE6wVkroE4rzCKAsagDR9Ic5LSgwTSNHwSuECahkMODqRpmFSwgTQNSQsUSNNgdGECSRoAMEJLa8d0vjMAAAAASUVORK5CYII=');
$remote=$png1;$meta=[];$attachments=[];$downloads=0;
class WP_Error {private $code;function __construct($c,$m=''){$this->code=$c;}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}function wp_parse_url($u,$c=-1){return parse_url($u,$c);}function esc_url_raw($u){return $u;}function sanitize_file_name($n){return $n;}
function get_posts($args){return array_reverse(array_keys(array_filter($GLOBALS['meta'],function($m)use($args){return ($m['_ccds_source_image_url']??'')===$args['meta_value'];})));}
function get_post_meta($id,$k,$s=true){return $GLOBALS['meta'][$id][$k]??'';}function update_post_meta($id,$k,$v){$GLOBALS['meta'][$id][$k]=$v;return true;}
function get_attached_file($id){return $GLOBALS['attachments'][$id]??'';}function wp_attachment_is_image($id){return is_file(get_attached_file($id));}
function wp_safe_remote_head($u,$args){return ['code'=>200,'length'=>strlen($GLOBALS['remote'])];}function wp_safe_remote_get($u,$args){$GLOBALS['downloads']++;file_put_contents($args['filename'],$GLOBALS['remote']);return ['code'=>200];}
function wp_remote_retrieve_response_code($r){return $r['code'];}function wp_remote_retrieve_header($r,$k){return $r['length'];}function wp_tempnam($n){return tempnam(ABSPATH,'tmp');}
function wp_get_image_mime($p){return getimagesize($p)['mime']??'';}function media_handle_sideload($a,$id,$d){$n=count($GLOBALS['attachments'])+1;$p=ABSPATH.'attachment-'.$n.'.png';rename($a['tmp_name'],$p);$GLOBALS['attachments'][$n]=$p;return $n;}
function ok($v,$m){if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
require __DIR__.'/../includes/catalog/media-import.php';
$url='https://cdn.deltron.com/test.png';$deadline=microtime(true)+20;$b=2;
$a=ccds_media_attachment($url,1,'SKU',$b,$deadline,1);ok($a===1 && $b===1,'first attachment');
$a=ccds_media_attachment($url,1,'SKU',$b,$deadline,1);ok($a===1 && $downloads===1,'same capture reused without HTTP');
$a=ccds_media_attachment($url,1,'SKU',$b,$deadline,2);ok($a===1 && $downloads===2 && count($attachments)===1,'unchanged bytes reused');
$remote=$png2;$b=2;$a=ccds_media_attachment($url,1,'SKU',$b,$deadline,3);ok($a===2 && count($attachments)===2 && file_get_contents(get_attached_file(1))===$png1,'same URL changed content safely replaced');
$b=0;$a=ccds_media_attachment($url,1,'SKU',$b,$deadline,4);ok(is_wp_error($a)&&$a->get_error_code()==='image_budget'&&count($attachments)===2,'budget preserves attachments');
echo "PASS media hash: unchanged content reused, changed bytes detected, budget preserves prior files\n";
