<?php
/** Pruebas aisladas de autenticacion y cuotas. No acceden a WordPress ni a Internet. */
if (PHP_SAPI !== 'cli') { exit; }
if (!extension_loaded('openssl') || !function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
    fwrite(STDERR, "REQUISITO: OpenSSL no está cargado en PHP CLI. Ejecuta php --ini y php -m; no uses php -n. Habilita extension=openssl en el php.ini de CLI antes de repetir.\n");
    exit(1);
}
$dir = sys_get_temp_dir() . '/ccds-api-test-' . bin2hex(random_bytes(8));
mkdir($dir . '/wp-admin/includes', 0700, true);
file_put_contents($dir . '/wp-admin/includes/file.php', '<?php');
define('ABSPATH', $dir . '/');
register_shutdown_function(function () use ($dir) {
    foreach (glob($dir . '/catalog-*') ?: array() as $file) { unlink($file); }
    unlink($dir . '/wp-admin/includes/file.php');
    rmdir($dir . '/wp-admin/includes');
    rmdir($dir . '/wp-admin');
    rmdir($dir);
});
class WP_Error {
    private $code, $message, $data;
    public function __construct($code, $message = '', $data = null) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
class CCDS_API_Test_DB {
    public $prefix = 'test_';
    public $last_error = '';
    public $insert_id = 0;
    public $rows = array();
    public function esc_like($s) { return $s; }
    public function prepare($sql, ...$args) { return array($sql, $args); }
    public function get_var($q) {
        list($sql, $args) = $q;
        if (strpos($sql, 'SHOW TABLES') === 0) { return $args[0]; }
        if (strpos($sql, 'SELECT COUNT(*)') === 0) {
            return count(array_filter($this->rows, function ($r) use ($args) {
                return $r['endpoint'] === $args[0] && $r['requested_at'] > $args[1];
            }));
        }
        throw new RuntimeException('Consulta no prevista.');
    }
    public function insert($table, $data, $formats = array()) { $this->rows[++$this->insert_id] = $data; return 1; }
    public function update($table, $data, $where, ...$formats) {
        $this->rows[$where['id']] = array_merge($this->rows[$where['id']], $data);
        return 1;
    }
}
function add_action() {}
function is_wp_error($v) { return $v instanceof WP_Error; }
function current_user_can($cap) { return true; }
function current_time($type, $gmt = false) { return gmdate('Y-m-d H:i:s'); }
function wp_date($format, $time) { return gmdate($format, $time); }
function wp_salt($scheme) { return 'offline-test-salt'; }
function wp_json_encode($data) { return json_encode($data); }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($s)); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function get_option($k, $default = false) { return $GLOBALS['options'][$k] ?? $default; }
function update_option($k, $v, $autoload = null) { $GLOBALS['options'][$k] = $v; return true; }
function add_option($k, $v, ...$args) { if (isset($GLOBALS['options'][$k])) { return false; } return update_option($k, $v); }
function delete_option($k) { unset($GLOBALS['options'][$k]); return true; }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k, $v, $ttl) { $GLOBALS['transients'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); return true; }
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_remote_retrieve_header($r, $name) { return $r['headers'][$name] ?? ''; }
function wp_tempnam($name) { return tempnam(ABSPATH, 'catalog-'); }
function wp_safe_remote_post($url, $args) {
    $GLOBALS['auths']++;
    if ($GLOBALS['throw_auth']) { throw new RuntimeException('Fallo simulado de transporte auth.'); }
    return array('response' => array('code' => 200), 'body' => json_encode(array(
        'status' => 'ok', 'result' => array('token' => 'token-renovado', 'expires_in' => 3600, 'client_ip' => '192.0.2.1')
    )));
}
function wp_safe_remote_get($url, $args) {
    $GLOBALS['requests'][] = array('url' => $url, 'authorization' => $args['headers']['Authorization']);
    if (empty($GLOBALS['responses'])) { throw new RuntimeException('Consulta adicional inesperada.'); }
    $r = array_shift($GLOBALS['responses']);
    if ($r instanceof Throwable) { throw $r; }
    if (is_wp_error($r)) { return $r; }
    if (!empty($args['stream'])) { file_put_contents($args['filename'], $r['body']); }
    return $r;
}
require dirname(__DIR__) . '/includes/api/quota-policy.php';
require dirname(__DIR__) . '/includes/api/request-guard.php';
require dirname(__DIR__) . '/includes/api/connection.php';
require dirname(__DIR__) . '/includes/api/catalog-client.php';
function check($ok, $label) {
    if (!$ok) { fwrite(STDERR, 'ERROR: ' . $label . "\n"); exit(1); }
    echo 'OK: ' . $label . "\n";
}
function response($status, $body = '', $retry = '') {
    return array('response' => array('code' => $status), 'body' => $body, 'headers' => array('retry-after' => $retry));
}
function reset_case($responses) {
    $GLOBALS['wpdb'] = new CCDS_API_Test_DB();
    $GLOBALS['options'] = $GLOBALS['transients'] = $GLOBALS['requests'] = array();
    $GLOBALS['auths'] = 0;
    $GLOBALS['throw_auth'] = false;
    $GLOBALS['responses'] = $responses;
    if (!ccds_api_save_credentials('offline-key', 'offline-secret')) { throw new RuntimeException('OpenSSL requerido.'); }
    set_transient('ccds_deltron_token', ccds_api_encrypt(json_encode(array('token' => 'token-anterior', 'valid_until' => time() + 3600))), 3600);
}
function call_endpoint($endpoint) {
    if ($endpoint === 'start_day') { return ccds_start_day_fetch_payload(); }
    if ($endpoint === 'catalog') { return ccds_catalog_request_page('complete'); }
    return ccds_api_preview_sku('TEST-001');
}
$body = json_encode(array('status' => 'ok', 'result' => array('sku' => 'TEST-001', 'name' => 'Producto de prueba')));
foreach (array('start_day', 'catalog', 'catalog_sku') as $endpoint) {
    reset_case(array(response(401), response(200, $body)));
    $r = call_endpoint($endpoint);
    $success = $endpoint === 'catalog_sku' ? !empty($r['ok']) : is_array($r) && $r['status'] === 'ok';
    check($success && $GLOBALS['auths'] === 1 && count($GLOBALS['requests']) === 2
        && $GLOBALS['requests'][0]['authorization'] === 'Bearer token-anterior'
        && $GLOBALS['requests'][1]['authorization'] === 'Bearer token-renovado'
        && array_column($GLOBALS['wpdb']->rows, 'http_code') === array(401, 200, 200)
        && !get_option('ccds_api_request_mutex') && !glob(ABSPATH . 'catalog-*'), $endpoint . ': 401, renovacion unica, 200, cuotas y limpieza');
    reset_case(array(response(401), response(401)));
    $r = call_endpoint($endpoint);
    check(($endpoint === 'catalog_sku' ? empty($r['ok']) : is_wp_error($r))
        && count($GLOBALS['requests']) === 2 && $GLOBALS['auths'] === 1
        && !get_transient('ccds_deltron_token') && !get_option('ccds_api_request_mutex'), $endpoint . ': segundo 401 detiene peticiones');
    foreach (array(403, 429, 500) as $status) {
        reset_case(array(response($status, '', '172800')));
        $r = call_endpoint($endpoint);
        check(count($GLOBALS['requests']) === 1 && $GLOBALS['auths'] === 0
            && !get_option('ccds_api_request_mutex'), $endpoint . ': HTTP ' . $status . ' no renueva token');
        if ($status === 429) {
            check((int) get_option('ccds_api_cooldown_' . $endpoint) >= time() + 172799
                && is_wp_error(ccds_api_guard_check($endpoint)), $endpoint . ': 429 respeta 48 horas de espera');
        }
    }
}
// Additional non-success and malformed-response paths required by acceptance.
foreach (array('start_day', 'catalog', 'catalog_sku') as $endpoint) {
    foreach (array(response(404),response(422),new WP_Error('http_request_failed','timeout'),response(200,'{"status":"ok","result":')) as $case) {
        reset_case(array($case));
        $r=call_endpoint($endpoint);
        $failed=$endpoint==='catalog_sku'?empty($r['ok']):is_wp_error($r);
        check($failed && count($GLOBALS['requests'])===1 && $GLOBALS['auths']===0 && !get_option('ccds_api_request_mutex') && !glob(ABSPATH . 'catalog-*'), $endpoint . ': rejects '.(is_wp_error($case)?'timeout':($case['response']['code']===200?'truncated JSON':$case['response']['code'])).' and releases transport');
    }
}
reset_case(array(response(401)));
for ($i = 0; $i < 2; $i++) {
    $GLOBALS['wpdb']->insert('test_ccds_api_usage', array('endpoint' => 'start_day', 'requested_at' => current_time('mysql', true), 'http_code' => 200));
}
$r = call_endpoint('start_day');
check(is_wp_error($r) && $r->get_error_code() === 'quota_limit' && $GLOBALS['auths'] === 0 && count($GLOBALS['requests']) === 1, '401 con cuota agotada impide renovacion y repeticion');
$now = 1800000000;
foreach (array(
    array('300', 300), array('172800', 172800), array('0', 60), array('', 3600), array('invalido', 3600),
    array(gmdate('D, d M Y H:i:s', $now + 7200) . ' GMT', 7200)
) as $pair) {
    check(ccds_api_retry_after_until($pair[0], $now) === $now + $pair[1], 'Retry-After: espera correcta de ' . $pair[1] . ' segundos');
}
reset_case(array(response(429, '', '300')));
$attempt = ccds_api_guard_start('catalog');
update_option('ccds_api_cooldown_catalog', time() + 10000);
ccds_api_guard_finish('catalog', $attempt, response(429, '', '300'));
check(get_option('ccds_api_cooldown_catalog') >= time() + 9999, '429 no acorta bloqueo existente');
reset_case(array(new RuntimeException('Fallo simulado de transporte.')));
try { call_endpoint('catalog'); check(false, 'excepcion esperada'); } catch (RuntimeException $e) {}
check(!get_option('ccds_api_request_mutex') && !glob(ABSPATH . 'catalog-*'), 'Excepcion de catalogo libera mutex y archivo temporal');
reset_case(array());
delete_transient('ccds_deltron_token');
$GLOBALS['throw_auth'] = true;
try { ccds_api_check_connection(); check(false, 'excepcion esperada'); } catch (RuntimeException $e) {}
check(!get_option('ccds_api_request_mutex'), 'Excepcion de autenticacion libera mutex');
reset_case(array(response(200, $body)));
update_option('ccds_quota_limits',array('start_day'=>array('day'=>0)));
$r = call_endpoint('start_day');
check(is_wp_error($r) && $r->get_error_code()==='quota_limit' && count($GLOBALS['requests'])===0,'Cuota configurable cero bloquea solicitud real simulada');
reset_case(array(response(200, $body),response(200, $body)));
update_option('ccds_quota_limits',array('start_day'=>array('day'=>1)));
$r=call_endpoint('start_day');
$r2=call_endpoint('start_day');
check(is_array($r) && is_wp_error($r2) && $r2->get_error_code()==='quota_limit' && count($GLOBALS['requests'])===1,'Cuota efectiva se aplica al guard real');
echo "PRUEBAS DE AUTENTICACION Y CUOTAS CORRECTAS\n";
