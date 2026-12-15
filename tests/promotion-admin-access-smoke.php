<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
$home='https://shop.example'; $site=$home; $blog=1; $options=[];
function home_url($path=''){global $home;return $home.$path;}
function site_url($path=''){global $site;return $site.$path;}
function get_current_blog_id(){global $blog;return $blog;}
function get_option($k,$default=false){global $options;return $options[$k]??$default;}
function wp_get_environment_type(){return 'production';}
require dirname(__DIR__).'/includes/pricing/promotion-executor.php';
function ck118($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "OK: $msg\n";}
ck118(!ccds_promo_live_execution_available(),'Off by default in production');
$grant=['site'=>ccds_promo_installation_id(),'user'=>3,'time'=>time()];
$options['ccds_promo_admin_test_grant_v1']=$grant;
ck118(!ccds_promo_live_execution_available(),'Legacy test grant does not authorize release');
$options['ccds_promo_admin_grant_v2']=$grant;
ck118(ccds_promo_live_execution_available(),'Explicit admin grant on production installation');
$home='https://another.example';$site=$home;
ck118(!ccds_promo_live_execution_available(),'Copied authorization cannot enable another domain');
$options['ccds_promo_admin_grant_v2']=['site'=>ccds_promo_installation_id(),'user'=>4,'time'=>time()];
ck118(ccds_promo_live_execution_available(),'Another domain may independently authorize');
$site=$home.'/wp';ck118(!ccds_promo_live_execution_available(),'Different WordPress installation denied');
$site=$home;$blog=2;ck118(!ccds_promo_live_execution_available(),'Different blog denied');
$blog=1;unset($options['ccds_promo_admin_grant_v2']);ck118(!ccds_promo_live_execution_available(),'Revocation blocks');
$options['ccds_promo_admin_grant_v2']=['site'=>ccds_promo_installation_id(),'user'=>0,'time'=>time()];ck118(!ccds_promo_live_execution_available(),'Invalid grant denied');
$options['ccds_promo_admin_grant_v2']=['site'=>ccds_promo_installation_id(),'user'=>4,'time'=>time()];define('CCDS_PROMO_ISOLATED_PILOT',false);ck118(!ccds_promo_live_execution_available(),'Explicit server veto respected');
