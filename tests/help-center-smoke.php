<?php
/** Smoke test of read-only help renderer with WordPress stubs, never on a web request. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__);
$GLOBALS['help_hooks'] = array();
$GLOBALS['help_admin'] = false;
function add_action($tag, $callback, $priority=10) { $GLOBALS['help_hooks'][$tag][] = $callback; }
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['help_admin']; }
function esc_html($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function esc_attr($v) { return esc_html($v); }
function esc_url($v) { return esc_html($v); }
function admin_url($path='') { return 'https://example.invalid/wp-admin/' . $path; }
function ccds_render_back_to_tools() { echo '<a href="admin.php?page=ccds-tools">Volver a Herramientas</a>'; }
function help_expect($condition,$message) { if (!$condition) { fwrite(STDERR,$message . PHP_EOL); exit(1); } }
require dirname(__DIR__).'/includes/admin/help-page.php';
help_expect(array_keys($GLOBALS['help_hooks']) === array('admin_menu','admin_enqueue_scripts'),'Unexpected action hook.');
ob_start(); ccds_help_render(); $out=ob_get_clean();
help_expect($out === '', 'Unauthorized access must not render help.');
$GLOBALS['help_admin']=true;
ob_start(); ccds_help_render(); $out=ob_get_clean();
$data=json_decode(file_get_contents(dirname(__DIR__).'/includes/admin/help/content.json'),true);
help_expect(is_array($data),'Invalid content.');
help_expect(substr_count($out,'data-help-article')===count($data['manual'])+count($data['faq']), 'Missing articles.');
help_expect(substr_count($out,'class="ccds-help-step"')===count($data['guide']), 'Missing guide steps.');
help_expect(strpos($out,'data-help-panel="faq"')!==false && strpos($out,'data-help-panel="manual"')!==false,'Missing panels.');
help_expect(strpos($out,'<form')===false && strpos($out,'admin-post.php')===false, 'Help should not contain operation forms.');
help_expect(strpos($out,'data-ccds-native="1"')!==false,'Missing native navigation.');
ob_start(); ccds_help_article(array('routes'=>array()),array('X','none','<script>','<b>','"><img>'),'faq',0); $escaped=ob_get_clean();
help_expect(strpos($escaped,'<script>')===false && strpos($escaped,'&lt;script&gt;')!==false && strpos($escaped,'<img>')===false,'Escaping failure.');
echo "Centro de ayuda: permisos, render, enlaces, conteo y escape OK.\n";
