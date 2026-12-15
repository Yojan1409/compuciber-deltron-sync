<?php
/** Prueba aislada del programador diario. Solo PHP CLI; sin WordPress ni API. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', dirname(__DIR__) . '/');
define('DB_NAME', 'ccds_smoke');
define('HOUR_IN_SECONDS', 3600);
function ccds_daily_now() { return $GLOBALS['ccds_test_clock'] ?? 1796396400; } // Fixed time, 2026-12-04, away from midnight.

class WP_Error {

    private $code;
    private $data;

    public function __construct(
        $code,
        $message = '',
        $data = null
    ) {
        $this->code = $code;
        $this->data = $data;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_data() {
        return $this->data;
    }
}

function is_wp_error($value) { return $value instanceof WP_Error; }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function current_time($type, $gmt = false) { return gmdate('Y-m-d H:i:s', ccds_daily_now()); }
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['hooks'][$hook] = $callback;
    $GLOBALS['accepted_args'][$hook] = $accepted_args;
}
function register_deactivation_hook($file, $callback) { }
function doing_action($hook) { return $GLOBALS['running'] && $hook === 'ccds_daily_catalog_download'; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) {
    if (array_key_exists($key, $GLOBALS['options']) && $GLOBALS['options'][$key] === $value) {
        return false;
    }
    $GLOBALS['options'][$key] = $value;
    return true;
}
function delete_option($key) {
    if (!array_key_exists($key, $GLOBALS['options'])) {
        return false;
    }
    unset($GLOBALS['options'][$key]);
    return true;
}
function as_schedule_single_action($timestamp, $hook, $args, $group, $unique = false) {
    if ($GLOBALS['schedule_failure']) {
        return 0;
    }
    $GLOBALS['retry_actions'][] = array(
        'at' => $timestamp,
        'hook' => $hook,
        'args' => $args,
        'group' => $group,
        'unique' => $unique
    );
    return count($GLOBALS['retry_actions']);
}

class CCDS_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $locks = 0;
    public function prepare($sql, ...$args) { return $sql; }
    public function get_var($sql) {
        if (strpos($sql, 'GET_LOCK') !== false) { $this->locks++; return 1; }
        if (strpos($sql, 'RELEASE_LOCK') !== false) { $this->locks--; return 1; }
        throw new RuntimeException('Consulta SQL no prevista en la prueba.');
    }
}

function ccds_catalog_acquire_sync_lock() { $GLOBALS['wpdb']->locks++; return 'test-sync-lock'; }
function ccds_catalog_release_sync_lock($lock) { $GLOBALS['wpdb']->locks--; }
function ccds_start_day_storage_ready() { return true; }
function ccds_start_day_latest_ready() { return $GLOBALS['ready']; }
function ccds_start_day_ready_guard($run) {
    if (!is_array($run) || ($run['source_date'] ?? '') !== $GLOBALS['today'] || ($run['status'] ?? '') !== 'ready' || empty($run['item_count'])) {
        return new WP_Error('snapshot_date');
    }
    return true;
}
function ccds_api_guard_check($endpoint) {
    if ($endpoint === 'start_day' && $GLOBALS['fetches'] >= $GLOBALS['quota_max']) {
        return new WP_Error('quota_limit');
    }
    return true;
}
function ccds_start_day_fetch_payload($save = false) {
    $GLOBALS['fetches']++;
    return $GLOBALS['response'];
}
function ccds_start_day_prepare_commercial_payload($body) { return $body; }
function ccds_start_day_save_validated($validated, $test, $real_test, $completed_at) {
    $GLOBALS['saves']++;
    $GLOBALS['ready'] = array('id' => 6, 'status' => 'ready', 'source_date' => $validated['fecha'], 'item_count' => $validated['count'], 'completed_at' => $completed_at);
    return array('run_id' => 6, 'count' => $validated['count']);
}
function ccds_catalog_active_run() { return $GLOBALS['catalog']; }
function ccds_catalog_pending_run() { return $GLOBALS['pending']; }
function ccds_catalog_new_run($mode) {

    $GLOBALS['catalog_creates']++;

    $GLOBALS['pending'] = array(
        'id' => 2,
        'status' => 'collecting',
        'mode' => $mode,
        'next_offset' => 0
    );

    return 2;
}

function ccds_catalog_download_step(
    $mode,
    $new,
    $background,
    $expected_run_id = 0
) {

    if (
        $new
        || !$background
        || ($GLOBALS['pending']['id'] ?? 0) !== $expected_run_id
    ) {
        throw new RuntimeException(
            'Descarga sin identificar la captura autorizada.'
        );
    }

    $GLOBALS['catalog_fetches']++;

    $result = $GLOBALS['catalog_response'];

    if (!is_wp_error($result)) {

        $GLOBALS['catalog'] = array(
            'id' => 2,
            'status' => 'ready',
            'declared_count' => 3300,
            'received_count' => 3300,
            'completed_at' => gmdate('Y-m-d H:i:s', ccds_daily_now())
        );

        $GLOBALS['pending'] = false;
    }

    return $result;
}
function ccds_catalog_schedule_processing($run_id) { $GLOBALS['scheduled'][] = $run_id; }
function ccds_catalog_record_auto_execution($type, $run_id, $status, $started_at, $counts = array()) { $GLOBALS['events'][] = array($type, $status, $counts); }

require dirname(__DIR__) . '/includes/scheduler/daily.php';

function ccds_test_reset() {
    $GLOBALS['today'] = ccds_daily_lima_now()->format('Y-m-d');
    $GLOBALS['wpdb'] = new CCDS_Test_DB();
    $GLOBALS['options'] = array('ccds_auto_catalog_enabled' => 'yes', 'ccds_sync_paused' => 0);
    $GLOBALS['running'] = true;
    $GLOBALS['ready'] = array('id' => 5, 'status' => 'ready', 'source_date' => $GLOBALS['today'], 'item_count' => 3290, 'completed_at' => gmdate('Y-m-d H:i:s', ccds_daily_now()));
    $GLOBALS['catalog'] = array('id' => 1, 'status' => 'ready', 'declared_count' => 3308, 'received_count' => 3308, 'completed_at' => gmdate('Y-m-d H:i:s', ccds_daily_now()));
    $GLOBALS['response'] = array('fecha' => $GLOBALS['today'], 'count' => 3290, 'received_count' => 3296, 'excluded_count' => 6);
    $GLOBALS['pending'] = false;
    $GLOBALS['fetches'] = $GLOBALS['saves'] = $GLOBALS['catalog_fetches'] = 0;
    $GLOBALS['events'] = $GLOBALS['scheduled'] = array();
    $GLOBALS['retry_actions'] = array();
    $GLOBALS['schedule_failure'] = false;
    $GLOBALS['quota_max'] = 3;
    $GLOBALS['catalog_quota_max'] = 4;
    $GLOBALS['catalog_creates'] = 0;

    $GLOBALS['catalog_response'] = array(
        'done' => true,
        'run_id' => 2
    );
}
function ccds_test_assert($condition, $label) {
    if (!$condition) { fwrite(STDERR, "ERROR: $label\n"); exit(1); }
    echo "OK: $label\n";
}
function ccds_test_run_daily(
    $date = '',
    $retry = 0,
    $run_id = 0
) {

    $hook = 'ccds_daily_catalog_download';

    $args = array_slice(
        array($date, $retry, $run_id),
        0,
        $GLOBALS['accepted_args'][$hook]
    );

    ($GLOBALS['hooks'][$hook])(...$args);
}

ccds_test_reset();
$GLOBALS['options']['ccds_sync_paused'] = 1;
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 0 && $GLOBALS['catalog_fetches'] === 0 && $GLOBALS['events'][0][1]==='paused' && isset($GLOBALS['options']['ccds_daily_paused_job']), 'Pausa impide la descarga y conserva trabajo pendiente');

ccds_test_reset();
$GLOBALS['running'] = false;
ccds_test_assert(is_wp_error(ccds_daily_prepare_commercial()) && $GLOBALS['fetches'] === 0, 'Bloqueo fuera del gancho diario');

ccds_test_reset();
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 0 && $GLOBALS['saves'] === 0 && $GLOBALS['catalog_fetches'] === 0 && $GLOBALS['scheduled'] === array(1) && $GLOBALS['events'][0][1] === 'download_reused' && $GLOBALS['wpdb']->locks === 0, 'Reutiliza ambas capturas y libera bloqueos');

ccds_test_reset();
$GLOBALS['ready'] = null;
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 1 && $GLOBALS['saves'] === 1 && $GLOBALS['events'][0][1] === 'download_ready' && $GLOBALS['events'][0][2]['daily_run_id'] === 6 && $GLOBALS['wpdb']->locks === 0, 'Descarga comercial simulada y registro de nueva captura');
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 1 && $GLOBALS['saves'] === 1, 'Segunda ejecucion reutiliza la nueva captura');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
ccds_test_run_daily();
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 1 && $GLOBALS['saves'] === 0 && $GLOBALS['catalog_fetches'] === 0 && !$GLOBALS['scheduled'] && $GLOBALS['wpdb']->locks === 0, 'Fallo comercial impide escrituras y repeticion inmediata');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response']['fecha'] = '2000-01-01';
ccds_test_run_daily();
ccds_test_assert($GLOBALS['saves'] === 0 && $GLOBALS['catalog_fetches'] === 0 && $GLOBALS['events'][0][2]['error'] === 'snapshot_date' && $GLOBALS['wpdb']->locks === 0, 'Fecha incorrecta impide activar');

ccds_test_reset();
$GLOBALS['catalog']['completed_at'] = '2000-01-01 00:00:00';
$GLOBALS['pending'] = true;
ccds_test_run_daily();
ccds_test_assert($GLOBALS['catalog_fetches'] === 0 && $GLOBALS['events'][1][1] === 'download_incomplete', 'Catalogo pendiente no se reemplaza');

ccds_test_reset();
$GLOBALS['catalog']['completed_at'] = '2000-01-01 00:00:00';
ccds_test_run_daily();
ccds_test_run_daily();
ccds_test_assert($GLOBALS['catalog_fetches'] === 1 && $GLOBALS['wpdb']->locks === 0, 'Un intento automatico de catalogo por dia');

// Los reintentos usan el reloj fijo de esta prueba, no la hora del equipo.
function ccds_test_retry_due() {
    // Simula que transcurrio la espera sin dormir ni usar el servidor.
    $GLOBALS['options']['ccds_daily_commercial_retry_state']['not_before'] = ccds_daily_now() - 1;
}

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
$started = ccds_daily_now();
ccds_test_run_daily();
$first = $GLOBALS['retry_actions'][0] ?? array();
ccds_test_assert(
    count($GLOBALS['retry_actions']) === 1
    && ($first['hook'] ?? '') === 'ccds_daily_catalog_download'
    && ($first['args'] ?? null) === array($GLOBALS['today'], 1)
    && ($first['group'] ?? '') === 'compuciber-deltron'
    && !empty($first['unique'])
    && ($first['at'] ?? 0) >= $started + 300
    && $first['at'] <= ccds_daily_now() + 300
    && $GLOBALS['events'][0][1] === 'retry_scheduled'
    && $GLOBALS['saves'] === 0,
    'Fallo de red programa primer reintento a 5 minutos'
);

ccds_test_run_daily($GLOBALS['today'], 1);
ccds_test_assert(
    $GLOBALS['fetches'] === 1
    && isset($GLOBALS['options']['ccds_daily_commercial_retry_state']),
    'Reintento anticipado no consulta ni consume autorizacion'
);

ccds_test_retry_due();
$GLOBALS['response'] = new WP_Error('start_day_transient_http');
$started = ccds_daily_now();
ccds_test_run_daily($GLOBALS['today'], 1);
$second = $GLOBALS['retry_actions'][1] ?? array();
ccds_test_assert(
    $GLOBALS['fetches'] === 2
    && count($GLOBALS['retry_actions']) === 2
    && ($second['args'] ?? null) === array($GLOBALS['today'], 2)
    && ($second['at'] ?? 0) >= $started + 600
    && $second['at'] <= ccds_daily_now() + 600,
    'Error transitorio programa segundo reintento a 10 minutos'
);

ccds_test_run_daily($GLOBALS['today'], 1);
ccds_test_assert($GLOBALS['fetches'] === 2, 'Reintento ya consumido no se ejecuta otra vez');

ccds_test_retry_due();
ccds_test_run_daily($GLOBALS['today'], 2);
ccds_test_assert(
    $GLOBALS['fetches'] === 3
    && count($GLOBALS['retry_actions']) === 2
    && !isset($GLOBALS['options']['ccds_daily_commercial_retry_state'])
    && $GLOBALS['saves'] === 0
    && $GLOBALS['catalog_fetches'] === 0
    && $GLOBALS['wpdb']->locks === 0,
    'Maximo tres intentos totales, sin activar datos tras fallos'
);
ccds_test_run_daily($GLOBALS['today'], 2);
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 3, 'No permite cuarto intento ni repetir tarea agotada');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
ccds_test_run_daily();
ccds_test_retry_due();
$GLOBALS['response'] = array('fecha' => $GLOBALS['today'], 'count' => 3290, 'received_count' => 3296, 'excluded_count' => 6);
ccds_test_run_daily($GLOBALS['today'], 1);
ccds_test_assert(
    $GLOBALS['fetches'] === 2
    && $GLOBALS['saves'] === 1
    && $GLOBALS['ready']['id'] === 6
    && count($GLOBALS['retry_actions']) === 1
    && !isset($GLOBALS['options']['ccds_daily_commercial_retry_state'])
    && $GLOBALS['wpdb']->locks === 0,
    'Reintento exitoso activa una captura y no programa otro'
);

foreach (array('start_day_http_401', 'start_day_http_403', 'start_day_http_429', 'start_day_json') as $code) {
    ccds_test_reset();
    $GLOBALS['ready'] = null;
    $GLOBALS['response'] = new WP_Error($code);
    ccds_test_run_daily();
    ccds_test_assert(
        $GLOBALS['fetches'] === 1
        && !$GLOBALS['retry_actions']
        && $GLOBALS['saves'] === 0
        && $GLOBALS['events'][0][1] === 'download_error',
        'Sin reintento automatico para ' . $code
    );
}

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
$GLOBALS['quota_max'] = 1;
ccds_test_run_daily();
ccds_test_assert($GLOBALS['fetches'] === 1 && !$GLOBALS['retry_actions'], 'Cuota agotada impide programar reintento');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
ccds_test_run_daily();
ccds_test_retry_due();
$GLOBALS['quota_max'] = 1;
ccds_test_run_daily($GLOBALS['today'], 1);
ccds_test_assert($GLOBALS['fetches'] === 1 && count($GLOBALS['retry_actions']) === 1, 'Cuota agotada antes de ejecutar impide consulta');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
ccds_test_run_daily();
ccds_test_retry_due();
ccds_test_run_daily('2000-01-01', 1);
ccds_test_assert($GLOBALS['fetches'] === 1, 'Reintento de otra fecha rechazado');
$GLOBALS['options']['ccds_sync_paused'] = 1;
ccds_test_run_daily($GLOBALS['today'], 1);
ccds_test_assert($GLOBALS['fetches'] === 1 && $GLOBALS['saves'] === 0, 'Pausa impide ejecutar reintento pendiente');

ccds_test_reset();
$GLOBALS['ready'] = null;
$GLOBALS['response'] = new WP_Error('start_day_network');
$GLOBALS['schedule_failure'] = true;
ccds_test_run_daily();
ccds_test_assert(
    !$GLOBALS['retry_actions']
    && !isset($GLOBALS['options']['ccds_daily_commercial_retry_state'])
    && $GLOBALS['events'][0][1] === 'download_error'
    && $GLOBALS['wpdb']->locks === 0,
    'Fallo de programacion elimina autorizacion y registra error'
);

ccds_test_reset();

$GLOBALS['catalog']['completed_at'] =
    '2000-01-01 00:00:00';

$GLOBALS['catalog_response'] = new WP_Error(
    'catalog_network',
    '',
    array('retryable' => true)
);

ccds_test_run_daily();

ccds_test_assert(
    $GLOBALS['catalog_creates'] === 1
    && $GLOBALS['catalog_fetches'] === 1
    && $GLOBALS['catalog']['id'] === 1
    && $GLOBALS['pending']['id'] === 2
    && $GLOBALS['events'][1][1] === 'retry_scheduled',
    'Catalogo: fallo temporal conserva captura anterior'
);

ccds_test_run_daily(
    $GLOBALS['today'],
    1,
    2
);

ccds_test_assert(
    $GLOBALS['catalog_fetches'] === 1,
    'Catalogo: reintento anticipado bloqueado'
);

$GLOBALS['options']
    ['ccds_daily_catalog_retry_state']
    ['not_before'] = ccds_daily_now() - 1;

$GLOBALS['catalog_response'] = array(
    'done' => true,
    'run_id' => 2
);

ccds_test_run_daily(
    $GLOBALS['today'],
    1,
    2
);

ccds_test_assert(
    $GLOBALS['catalog']['id'] === 2
    && $GLOBALS['catalog_creates'] === 1
    && $GLOBALS['catalog_fetches'] === 2
    && $GLOBALS['fetches'] === 0,
    'Catalogo: recuperacion correcta sin repetir descarga comercial'
);

ccds_test_run_daily(
    $GLOBALS['today'],
    1,
    2
);

ccds_test_assert(
    $GLOBALS['catalog_fetches'] === 2
    && $GLOBALS['wpdb']->locks === 0,
    'Catalogo: reintento duplicado bloqueado'
);

// Near midnight no retry may cross the Lima date.
$GLOBALS['ccds_test_clock']=(new DateTimeImmutable('2026-12-04 23:58:00',new DateTimeZone('America/Lima')))->getTimestamp();
ccds_test_reset();
$GLOBALS['ready']=null;
$GLOBALS['response']=new WP_Error('start_day_network');
ccds_test_run_daily();
ccds_test_assert(count($GLOBALS['retry_actions'])===0,'No se programa reintento que cruza medianoche de Lima');
unset($GLOBALS['ccds_test_clock']);
echo "PRUEBAS DEL PROGRAMADOR Y REINTENTOS CORRECTAS\n";
