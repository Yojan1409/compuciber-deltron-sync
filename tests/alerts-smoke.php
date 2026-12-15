<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
$GLOBALS['opts']=['admin_email'=>'admin@example.test','ccds_auto_alerts_enabled'=>'yes'];$GLOBALS['mail']=[];$GLOBALS['day']='2026-12-14';$GLOBALS['deliver']=true;
function add_action(...$a){} function register_deactivation_hook(...$a){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$a=null){$GLOBALS['opts'][$k]=$v;return true;}
function ccds_daily_lima_now(){return new DateTimeImmutable($GLOBALS['day'],new DateTimeZone('America/Lima'));}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function admin_url($p){return 'https://shop.example/wp-admin/'.$p;}
function current_time($f,$gmt=false){return '2026-12-14 08:00:00';}
function wp_mail($to,$subject,$body){$GLOBALS['mail'][]=[$to,$subject,$body];return $GLOBALS['deliver'];}
function ck($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "OK: $msg\n";}
require dirname(__DIR__).'/includes/scheduler/recovery.php';
ccds_automatic_alert('catalog','completed',[],'');ck(count($GLOBALS['mail'])===0,'Success sends no alert');
ccds_automatic_alert('catalog','download_error',['raw'=>'PRIVATE_BODY'],'http_500');ck(count($GLOBALS['mail'])===1&&!str_contains($GLOBALS['mail'][0][2],'PRIVATE_BODY')&&get_option('ccds_auto_alert_last')['sent']===true,'Failure invokes mail without response body');
ccds_automatic_alert('catalog','download_error',[],'http_500');ck(count($GLOBALS['mail'])===1,'One per type per day');
ccds_automatic_alert('commercial','blocked_stale',[],'stale');ck(count($GLOBALS['mail'])===2,'Other type independently allowed');
$GLOBALS['day']='2026-12-15';$GLOBALS['deliver']=false;ccds_automatic_alert('catalog','download_error',[],'http_500');ck(count($GLOBALS['mail'])===3&&get_option('ccds_auto_alert_last')['sent']===false,'Next day and mail return failure recorded');
update_option('ccds_auto_alerts_enabled','no');ccds_automatic_alert('other','db_error',[],'db');ck(count($GLOBALS['mail'])===3,'Disabled alerts do not send');
