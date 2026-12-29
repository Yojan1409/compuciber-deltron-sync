<?php
if (PHP_SAPI !== 'cli') { exit; }
/** Confirms that modules load together without PHP fatal, outside WordPress. */
define('ABSPATH',__DIR__);
function plugin_dir_path($f){ return dirname($f).'/'; }
function add_action(){ }
function add_filter(){ }
function register_deactivation_hook(){ }
require dirname(__DIR__).'/compuciber-deltron-sync.php';
$required = array('ccds_api_check_connection','ccds_catalog_download_step','ccds_catalog_create_drafts',
    'ccds_catalog_sync_batch','ccds_catalog_manager_render','ccds_api_guard_start',
    'ccds_restore_price_snapshot','ccds_catalog_main_image_url','ccds_catalog_schedule_processing','ccds_start_day_promo_summary','ccds_promo_probe','ccds_api_render_promo_review','ccds_quota_effective_rules','ccds_availability_issue','ccds_daily_prepare_drafts_locked','ccds_price_approval_candidate','ccds_point_probe','ccds_full_worker','ccds_full_admin','ccds_full_history_admin');
foreach ($required as $fn) {
    if (!function_exists($fn)) { fwrite(STDERR,'MISSING FUNCTION: '.$fn."\n"); exit(1); }
}
echo "ALL MODULES LOAD CORRECTLY (".count($required)." CRITICAL FUNCTIONS FOUND)\n";
