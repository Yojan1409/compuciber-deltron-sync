<?php
/** Regression of the actual admin handlers with local WordPress doubles. */
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
$GLOBALS['opts']=[]; $GLOBALS['hooks']=[]; $GLOBALS['cap']=true; $GLOBALS['nonce']=true;
function add_action($n,$cb,...$args){$GLOBALS['hooks'][$n][]=$cb;}
function add_filter(...$args){}
function current_user_can($cap){return $GLOBALS['cap'];}
function check_admin_referer($name){if(!$GLOBALS['nonce'])throw new LogicException('nonce');}
function wp_die($s){throw new LogicException('denied');}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$a=null){$GLOBALS['opts'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['opts'][$k]);return true;}
function home_url($p=''){return 'https://store.example'.$p;}
function site_url($p=''){return 'https://store.example/wp'.$p;}
function get_current_blog_id(){return 1;}
function get_current_user_id(){return 12;}
function wp_unslash($v){return $v;}
function admin_url($p){return 'https://store.example/wp-admin/'.$p;}
function wp_safe_redirect($url){throw new LogicException('saved');}
require dirname(__DIR__).'/includes/pricing/promotion-executor.php';
require dirname(__DIR__).'/includes/admin/category-terms.php';
function run118($hook,$post){$_POST=$post;try{foreach($GLOBALS['hooks'][$hook] as $cb)$cb();}catch(LogicException $e){return $e->getMessage();}return 'unexpected';}
function ck118($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "OK: $msg\n";}
$hook='admin_post_ccds_offer_test_access_save';
$auto='admin_post_ccds_offer_auto_save';
ck118(!ccds_promo_live_execution_available(),'Fresh install off');
$GLOBALS['cap']=false;ck118(run118($hook,['enable'=>'1','confirm'=>'1'])==='denied'&&!ccds_promo_live_execution_available(),'Capability required');
$GLOBALS['cap']=true;$GLOBALS['nonce']=false;ck118(run118($hook,['enable'=>'1','confirm'=>'1'])==='nonce'&&!ccds_promo_live_execution_available(),'CSRF nonce required');
$GLOBALS['nonce']=true;ck118(run118($hook,['enable'=>'1'])==='denied'&&!ccds_promo_live_execution_available(),'Explicit confirmation required');
ck118(run118($auto,['discover'=>'1','confirm'=>'1'])==='denied','Queue denied before grant');
ck118(run118($hook,['enable'=>'1','confirm'=>'1'])==='saved'&&ccds_promo_live_execution_available(),'Portable local grant saved');
ck118(run118($auto,['discover'=>'1'])==='denied','Queue confirmation required');
ck118(run118($auto,['discover'=>'1','confirm'=>'1'])==='saved'&&get_option('ccds_cheapest_auto_discover')==='yes','Automatic discovery saved');
ck118(run118($hook,[])==='saved'&&!ccds_promo_live_execution_available()&&get_option('ccds_cheapest_auto_discover')==='no'&&get_option('ccds_cheapest_auto_skus')===[],'Revocation clears automatic authorization');
