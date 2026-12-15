<?php
/**
 * Almacenamiento independiente del resumen diario de Deltron.
 */
if (!defined('ABSPATH')) {
    exit;
}

function ccds_start_day_runs_table() {
    global $wpdb;
    return $wpdb->prefix . 'ccds_start_day_runs';
}

function ccds_start_day_items_table() {
    global $wpdb;
    return $wpdb->prefix . 'ccds_start_day_items';
}

function ccds_start_day_storage_ready() {
    global $wpdb;

    foreach (
        array(
            ccds_start_day_runs_table(),
            ccds_start_day_items_table()
        ) as $table
    ) {
        $found = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $wpdb->esc_like($table)
            )
        );

        if ($found !== $table) {
            return false;
        }
    }

    return true;
}

/**
 * Solo prepara tablas.
 * No importa ni sincroniza productos WooCommerce.
 */
function ccds_start_day_install_storage() {

    if (!current_user_can('manage_options')) {
        return;
    }

    if (
        get_option('ccds_start_day_schema_version') === '1'
        && ccds_start_day_storage_ready()
    ) {
        return;
    }

    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $collate = $wpdb->get_charset_collate();
    $runs = ccds_start_day_runs_table();
    $items = ccds_start_day_items_table();

    dbDelta("CREATE TABLE $runs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        status varchar(20) NOT NULL DEFAULT 'staging',
        source_date varchar(100) NOT NULL DEFAULT '',
        item_count int(10) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        completed_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY status_created (status,created_at)
    ) $collate;");

    dbDelta("CREATE TABLE $items (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        run_id bigint(20) unsigned NOT NULL,
        deltron_sku varchar(191) NOT NULL,
        record_json longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY run_sku (run_id,deltron_sku),
        KEY run_id (run_id,id)
    ) $collate;");

    if (ccds_start_day_storage_ready()) {
        update_option(
            'ccds_start_day_schema_version',
            '1',
            false
        );
    }
}

add_action(
    'admin_init',
    'ccds_start_day_install_storage'
);

/**
 * Guarda una captura comercial previamente validada.
 * No modifica productos de WooCommerce.
 */
function ccds_start_day_save_validated(
    $validated,
    $test_only = false,
    $real_test = false,
    $source_completed_at = null
) {


    if (
            !empty($validated['diagnostic_only'])
            && ($test_only !== true || $real_test !== true)
        ) {
            return new WP_Error(
                'start_day_diagnostic_blocked',
                'Los datos de diagnostico solo pueden guardarse como test_real.'
            );
        }

    if (!ccds_start_day_storage_ready()) {
        return new WP_Error(
            'start_day_tables',
            'Tablas comerciales no disponibles.'
        );
    }

    if (
        !is_array($validated)
        || ($validated['ok'] ?? null) !== true
        || !is_string($validated['fecha'] ?? null)
        || !is_array($validated['items'] ?? null)
    ) {
        return new WP_Error(
            'start_day_data',
            'Datos diarios no validados.'
        );
    }

    $items = $validated['items'];
    $total = count($items);

    if (
        $total < 1
        || $total > 100000
        || $total !== (int) ($validated['count'] ?? -1)
    ) {
        return new WP_Error(
            'start_day_count',
            'La cantidad recibida es incoherente.'
        );
    }

    global $wpdb;

    $runs_table = ccds_start_day_runs_table();
    $items_table = ccds_start_day_items_table();

    $created = $wpdb->insert(
        $runs_table,
        array(
            'status' => 'staging',
            'source_date' => $validated['fecha'],
            'item_count' => 0,
            'created_at' => current_time('mysql', true)
        ),
        array('%s', '%s', '%d', '%s')
    );

    if ($created !== 1) {
        return new WP_Error(
            'start_day_prepare',
            'No se pudo preparar la captura diaria.'
        );
    }

    $run_id = (int) $wpdb->insert_id;

    /*
     * Guardar lotes pequeños para evitar
     * miles de consultas SQL individuales.
     */
    foreach (array_chunk($items, 50) as $chunk) {

        $placeholders = array();
        $values = array();
        $error = false;

        foreach ($chunk as $item) {

            $json = wp_json_encode(
                $item,
                JSON_UNESCAPED_UNICODE
                    | JSON_INVALID_UTF8_SUBSTITUTE
            );

            if (!is_string($json) || $json === '') {
                $error = true;
                break;
            }

            $placeholders[] = '(%d,%s,%s)';
            $values[] = $run_id;
            $values[] = $item['sku'];
            $values[] = $json;
        }

        $saved = false;

        if (!$error) {
            $sql = "INSERT INTO {$items_table}
                    (run_id,deltron_sku,record_json)
                    VALUES "
                . implode(',', $placeholders);

            $saved = $wpdb->query(
                $wpdb->prepare($sql, $values)
            );
        }

        if ($saved !== count($chunk)) {

            $wpdb->update(
                $runs_table,
                array('status' => 'failed'),
                array('id' => $run_id),
                array('%s'),
                array('%d')
            );

            return new WP_Error(
                'start_day_insert',
                'La nueva captura quedo incompleta. ' .
                'La anterior sigue disponible.'
            );
        }
    }

    /*
     * Comprobar que se almacenaron
     * todos los productos recibidos.
     */
    $stored = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$items_table}
             WHERE run_id = %d",
            $run_id
        )
    );

    if (
        $wpdb->last_error !== ''
        || (int) $stored !== $total
    ) {
        $wpdb->update(
            $runs_table,
            array('status' => 'failed'),
            array('id' => $run_id),
            array('%s'),
            array('%d')
        );

        return new WP_Error(
            'start_day_verify',
            'No coincide el total almacenado. ' .
            'La captura anterior sigue disponible.'
        );
    }

    /*
     * Solo ahora queda disponible
     * como captura comercial completa.
     */
    $ready = $wpdb->update(
        $runs_table,
        array(
            'status' => $test_only === true
                ? ($real_test === true ? 'test_real' : 'test')
                : 'ready',
            'item_count' => $total,
            'completed_at' => $source_completed_at !== null
                ? $source_completed_at
                : current_time('mysql', true)
        ),
        array(
            'id' => $run_id,
            'status' => 'staging'
        ),
        array('%s', '%d', '%s'),
        array('%d', '%s')
    );

    if ($ready !== 1) {

        $wpdb->update(
            $runs_table,
            array('status' => 'failed'),
            array('id' => $run_id),
            array('%s'),
            array('%d')
        );

        return new WP_Error(
            'start_day_ready',
            'No se pudo completar la nueva captura.'
        );
    }

    return array(
        'ok' => true,
        'run_id' => $run_id,
        'count' => $total,
        'test_only' => $test_only === true
    );
}

/**
 * Obtener la ultima captura comercial completa.
 * Ignora capturas incompletas o fallidas.
 */
function ccds_start_day_latest_ready() {

    if (!ccds_start_day_storage_ready()) {
        return null;
    }

    global $wpdb;

    return $wpdb->get_row(
        "SELECT *
         FROM " . ccds_start_day_runs_table() . "
         WHERE status = 'ready'
         ORDER BY id DESC
         LIMIT 1",
        ARRAY_A
    );
}

/**
 * Prueba administrativa del almacenamiento comercial.
 * Utiliza un producto ficticio y no consulta Deltron.
 */
add_action('admin_post_ccds_start_day_store_test', function () {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_start_day_store_test',
        'ccds_store_test_nonce'
    );

    $feedback = array(
        'ok' => false,
        'message' => 'La prueba no pudo completarse.'
    );

    if (
        function_exists('ccds_start_day_validate_payload')
        && function_exists('ccds_start_day_save_validated')
        && ccds_start_day_storage_ready()
    ) {
        $previous_ready = ccds_start_day_latest_ready();
        $previous_id = (int) ($previous_ready['id'] ?? 0);

        $sample = array(
            'status' => 'ok',
            'result' => array(
                'fecha' => gmdate('Y-m-d'),
                'items' => array(
                    array(
                        'sku' => 'CCDS-TEST-STORE-001',
                        'name' => 'Producto ficticio de prueba',
                        'price' => 100.50,
                        'price_promo' => null,
                        'stock' => array(
                            'almacenes' => array()
                        )
                    )
                )
            )
        );

        $validated = ccds_start_day_validate_payload($sample);

        if (is_wp_error($validated)) {
            $feedback['message'] = $validated->get_error_message();
        } else {
            $saved = ccds_start_day_save_validated(
                $validated,
                true
            );

            if (is_wp_error($saved)) {
                $feedback['message'] = $saved->get_error_message();
            } else {
                global $wpdb;

                $run_id = (int) ($saved['run_id'] ?? 0);

                $run = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT status, item_count
                         FROM " . ccds_start_day_runs_table() . "
                         WHERE id = %d",
                        $run_id
                    ),
                    ARRAY_A
                );

                $stored = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*)
                         FROM " . ccds_start_day_items_table() . "
                         WHERE run_id = %d",
                        $run_id
                    )
                );

                $current_ready = ccds_start_day_latest_ready();
                $current_id = (int) ($current_ready['id'] ?? 0);

                $passed = is_array($run)
                    && ($run['status'] ?? '') === 'test'
                    && (int) ($run['item_count'] ?? 0) === 1
                    && $stored === 1
                    && $previous_id === $current_id;

                $feedback = array(
                    'ok' => $passed,
                    'message' => $passed
                        ? 'Prueba correcta: 1 registro guardado como test. La captura comercial activa no cambio.'
                        : 'Comprobacion incorrecta. Revisar estado y conteo de las tablas.'
                );
            }
        }
    } else {
        $feedback['message'] =
            'Las tablas o las funciones comerciales no estan disponibles.';
    }

    set_transient(
        'ccds_store_test_result_' . get_current_user_id(),
        $feedback,
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_store_test_done' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
});

/**
 * Boton de prueba, visible solo en Conexion API.
 */
function ccds_api_render_start_day_store_test() {

    if (
        !current_user_can('manage_options')
        || !isset($_GET['page'])
        || sanitize_key(wp_unslash($_GET['page']))
            !== 'ccds-api-connection'
    ) {
        return;
    }

    $feedback = false;

    if (isset($_GET['ccds_store_test_done'])) {
        $key = 'ccds_store_test_result_' . get_current_user_id();
        $feedback = get_transient($key);
        delete_transient($key);
    }
    ?>

    <div class="card ccds-api-card" id="ccds-api-store-test">

        <h3>Prueba local de almacenamiento comercial</h3>

        <p>
            Guarda un unico producto ficticio con estado test.
            No consulta Deltron ni modifica WooCommerce.
        </p>

        <form method="post"
              action="<?php echo esc_url(
                  admin_url('admin-post.php')
              ); ?>">

            <input type="hidden"
                   name="action"
                   value="ccds_start_day_store_test">

            <?php wp_nonce_field(
                'ccds_start_day_store_test',
                'ccds_store_test_nonce'
            ); ?>

            <?php submit_button(
                'Probar almacenamiento local',
                'secondary',
                'submit',
                false
            ); ?>
        </form>

        <?php if (is_array($feedback)) : ?>
            <div class="notice <?php
                echo !empty($feedback['ok'])
                    ? 'notice-success'
                    : 'notice-error';
            ?> inline">
                <p><?php echo esc_html(
                    (string) ($feedback['message'] ?? '')
                ); ?></p>
            </div>
        <?php endif; ?>

    </div>

    <?php
}

/**
 * Consulta un SKU de la ultima captura comercial valida.
 * No utiliza capturas test, staging o failed.
 * No modifica WooCommerce ni consulta Deltron.
 */
function ccds_start_day_get_ready_item($sku, $expected_run_id = 0) {

    if (
        !is_string($sku)
        || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)
    ) {
        return new WP_Error(
            'start_day_bad_sku',
            'SKU de consulta invalido.'
        );
    }

    $run = ccds_start_day_latest_ready();

    $guard = ccds_start_day_ready_guard($run);

    if (is_wp_error($guard)) {
        return $guard;
    }    

    if (
        !is_array($run)
        || (int) ($run['id'] ?? 0) <= 0
    ) {
        return new WP_Error(
            'start_day_no_ready',
            'Todavia no existe una captura comercial validada.'
        );
    }

    if (
        $expected_run_id > 0
        && (int) $run['id'] !== (int) $expected_run_id
    ) {
        return new WP_Error(
            'snapshot',
            'La captura comercial cambio durante el lote.'
        );
    }
    
    /**
     * No utilizar capturas comerciales antiguas.
     * La fecha de finalizacion se guarda en UTC.
     */
    $completed_at = trim(
        (string) ($run['completed_at'] ?? '')
    );

    $completed_timestamp = $completed_at !== ''
        ? strtotime($completed_at . ' UTC')
        : false;

    if (
        $completed_timestamp === false
        || $completed_timestamp <= 0
        || $completed_timestamp > time() + 5 * MINUTE_IN_SECONDS
    ) {
        return new WP_Error(
            'start_day_invalid_date',
            'La fecha de la captura comercial no es valida.'
        );
    }

    $max_age_hours = max(
        1,
        min(
            168,
            (int) get_option(
                'ccds_catalog_max_age_hours',
                24
            )
        )
    );

    if (
        time() - $completed_timestamp
        > $max_age_hours * HOUR_IN_SECONDS
    ) {
        return new WP_Error(
            'start_day_stale',
            'La captura comercial supera el limite de '
            . $max_age_hours
            . ' horas. No utilizar para actualizar precios ni inventario.'
        );
    }

    global $wpdb;

    $items_table = ccds_start_day_items_table();
    $run_id = (int) $run['id'];

    $row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT record_json
             FROM {$items_table}
             WHERE run_id = %d
               AND deltron_sku = %s
             LIMIT 1",
            $run_id,
            $sku
        ),
        ARRAY_A
    );

    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'start_day_read_sql',
            'No se pudo consultar la captura diaria.'
        );
    }

    if (!is_array($row)) {
        return new WP_Error(
            'start_day_sku_missing',
            'El SKU no figura en la ultima captura diaria. No implica que este descontinuado.'
        );
    }

    $item = json_decode(
        (string) $row['record_json'],
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (
        json_last_error() !== JSON_ERROR_NONE
        || !is_array($item)
        || ($item['sku'] ?? null) !== $sku
        || !is_numeric($item['price'] ?? null)
        || !is_finite((float) $item['price'])
        || (float) $item['price'] < 0
    ) {
        return new WP_Error(
            'start_day_corrupt_item',
            'El registro comercial no es valido.'
        );
    }

    $stock = $item['stock'] ?? null;

    if (
        $stock !== null
        && (
            !is_array($stock)
            || !is_array($stock['almacenes'] ?? null)
        )
    ) {
        return new WP_Error(
            'start_day_invalid_stock',
            'La estructura de inventario no es valida.'
        );
    }

    return array(
        'run_id' => $run_id,
        'source_date' => (string) (
            $run['source_date'] ?? ''
        ),
        'item' => $item
    );
}

/**
 * Consulta datos reales de ensayo.
 * No autoriza actualizaciones comerciales.
 */
function ccds_start_day_get_real_test_item($sku) {

    if (
        !is_string($sku)
        || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)
    ) {
        return new WP_Error(
            'daily_test_sku',
            'SKU invalido.'
        );
    }

    if (!ccds_start_day_storage_ready()) {
        return new WP_Error(
            'daily_test_storage',
            'Almacenamiento no disponible.'
        );
    }

    global $wpdb;

    $runs = ccds_start_day_runs_table();
    $items = ccds_start_day_items_table();

    $run = $wpdb->get_row(
        "SELECT id, source_date, item_count
         FROM {$runs}
         WHERE status = 'test_real'
         ORDER BY id DESC
         LIMIT 1",
        ARRAY_A
    );

    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'daily_test_sql',
            'No se pudo consultar la captura.'
        );
    }

    if (!is_array($run)) {
        return new WP_Error(
            'daily_test_missing',
            'Todavia no existe una captura real de ensayo.'
        );
    }

    $json = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT record_json
             FROM {$items}
             WHERE run_id = %d
               AND deltron_sku = %s
             LIMIT 1",
            (int) $run['id'],
            $sku
        )
    );

    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'daily_test_read',
            'Error al consultar el SKU almacenado.'
        );
    }

    if (!is_string($json) || $json === '') {
        return new WP_Error(
            'daily_test_not_found',
            'SKU no encontrado en la captura real de ensayo.'
        );
    }

    $item = json_decode(
        $json,
        true,
        512,
        JSON_BIGINT_AS_STRING
    );

    if (
        json_last_error() !== JSON_ERROR_NONE
        || !is_array($item)
        || ($item['sku'] ?? null) !== $sku
    ) {
        return new WP_Error(
            'daily_test_corrupt',
            'Registro comercial invalido.'
        );
    }

    return array(
        'run' => $run,
        'item' => $item,
        'commercial_allowed' => false
    );
}

/**
 * Verifica la vigencia de una captura comercial.
 */
function ccds_start_day_ready_guard($run, $now = null) {

    if (
        !is_array($run)
        || ($run['status'] ?? '') !== 'ready'
        || (int) ($run['item_count'] ?? 0) < 1
    ) {
        return new WP_Error(
            'snapshot',
            'No existe una captura comercial habilitada.'
        );
    }

    $source_date = (string) ($run['source_date'] ?? '');

    // Un solo instante para fecha local, UTC y antiguedad.
    $now = $now === null ? time() : (int) $now;
    $utc = new DateTimeImmutable('@' . $now);
    $today = $utc->setTimezone(new DateTimeZone('America/Lima'));
    $local_date = $today->format('Y-m-d');
    $utc_date = $utc->format('Y-m-d');

    if (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $source_date)
        || !checkdate((int) substr($source_date, 5, 2), (int) substr($source_date, 8, 2), (int) substr($source_date, 0, 4))
    ) {
        return new WP_Error('snapshot_date', 'Fecha comercial de Deltron invalida.');
    }

    $completed_at = trim(
        (string) ($run['completed_at'] ?? '')
    );

    $completed = $completed_at !== ''
        ? strtotime($completed_at . ' UTC')
        : false;

    if (
        $completed === false
        || $completed <= 0
        || $completed > $now + 300
    ) {
        return new WP_Error(
            'snapshot_date',
            'Fecha de almacenamiento comercial invalida.'
        );
    }

    $hours = max(
        1,
        min(
            168,
            (int) get_option(
                'ccds_catalog_max_age_hours',
                24
            )
        )
    );

    if ($now - $completed > $hours * HOUR_IN_SECONDS) {
        return new WP_Error(
            'snapshot_stale',
            'La captura comercial ha superado su vigencia.'
        );
    }

    // UTC es una pista de diagnostico, no una autorizacion comercial.
    if ($source_date !== $local_date) {
        $context = 'Deltron: ' . $source_date . '; Lima: ' . $local_date . '; UTC: ' . $utc_date . '.';
        if ($source_date === $utc_date && $utc_date > $local_date) {
            return new WP_Error(
                'snapshot_stale',
                'Pendiente de fecha comercial en Lima. ' . $context
                . ' Revisa la captura guardada a partir de las 00:00 de Lima, sin volver a consultar la API. '
                . ' Solo se habilitara si conserva su vigencia.'
            );
        }
        return new WP_Error(
            'snapshot_stale',
            'La fecha comercial no coincide con el dia actual de Lima. ' . $context
            . ' No se autoriza la sincronizacion.'
        );
    }

    return true;
}

/**
 * Genera una captura comercial a partir de datos reales
 * de ensayo previamente almacenados.
 * No modifica WooCommerce ni consulta Deltron.
 */
function ccds_start_day_activate_real_test($run_id) {

    if (!current_user_can('manage_options')) {
        return new WP_Error(
            'forbidden',
            'Acceso denegado.'
        );
    }

    global $wpdb;

    $lock_name = hash(
        'sha256',
        DB_NAME . '|' . $wpdb->prefix . '|ccds_daily_activation'
    );

    $locked = $wpdb->get_var(
        $wpdb->prepare(
            'SELECT GET_LOCK(%s, 0)',
            $lock_name
        )
    );

    if ((string) $locked !== '1') {
        return new WP_Error(
            'start_day_activation_locked',
            'Activacion en curso o bloqueo no disponible.'
        );
    }

    try {
        return ccds_start_day_activate_real_test_locked(
            $run_id
        );
    } finally {
        $wpdb->get_var(
            $wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)',
                $lock_name
            )
        );
    }
}

function ccds_start_day_activate_real_test_locked($run_id) {

    if (!current_user_can('manage_options')) {
        return new WP_Error(
            'forbidden',
            'Acceso denegado.'
        );
    }

    if ((int) get_option('ccds_sync_paused', 1) !== 1) {
        return new WP_Error(
            'start_day_pause_required',
            'Debe pausar la sincronizacion antes de activar la captura.'
        );
    }

    if (!ccds_start_day_storage_ready()) {
        return new WP_Error(
            'start_day_storage',
            'Almacenamiento comercial no disponible.'
        );
    }

    global $wpdb;

    $run_id = absint($run_id);
    $runs = ccds_start_day_runs_table();
    $items = ccds_start_day_items_table();

    $run = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$runs}
             WHERE id = %d
               AND status = 'test_real'",
            $run_id
        ),
        ARRAY_A
    );

    if ($wpdb->last_error !== '' || !is_array($run)) {
        return new WP_Error(
            'start_day_test_missing',
            'No existe la captura real de ensayo solicitada.'
        );
    }

    /*
     * Comprobar la vigencia original sin modificar
     * el estado de la captura en la base de datos.
     */
    $candidate = $run;
    $candidate['status'] = 'ready';

    $guard = ccds_start_day_ready_guard($candidate);

    if (is_wp_error($guard)) {
        return $guard;
    }

    $latest = ccds_start_day_latest_ready();

    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'start_day_ready_read',
            'No se pudo comprobar la captura comercial anterior.'
        );
    }

    if (
        is_array($latest)
        && strcmp(
            (string) $latest['completed_at'],
            (string) $run['completed_at']
        ) >= 0
    ) {
        return new WP_Error(
            'start_day_already_active',
            'Ya existe una captura comercial igual o mas reciente.'
        );
    }

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT deltron_sku, record_json
             FROM {$items}
             WHERE run_id = %d
             ORDER BY id ASC",
            $run_id
        ),
        ARRAY_A
    );

    if (
        $wpdb->last_error !== ''
        || !is_array($rows)
        || count($rows) !== (int) $run['item_count']
    ) {
        return new WP_Error(
            'start_day_count_mismatch',
            'La captura original esta incompleta.'
        );
    }

    $original_items = array();
    $seen = array();

    foreach ($rows as $row) {

        $item = json_decode(
            (string) $row['record_json'],
            true,
            512,
            JSON_BIGINT_AS_STRING
        );

        $sku = $item['sku'] ?? null;

        if (
            json_last_error() !== JSON_ERROR_NONE
            || !is_array($item)
            || !is_string($sku)
            || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)
            || $sku !== $row['deltron_sku']
            || isset($seen[strtolower($sku)])
        ) {
            return new WP_Error(
                'start_day_identity',
                'Identidad o registro comercial inconsistente.'
            );
        }

        $seen[strtolower($sku)] = true;

        $original_items[] = $item;
    }

    $validated = ccds_start_day_prepare_commercial_payload(
        array(
            'status' => 'ok',
            'result' => array(
                'fecha' => $run['source_date'],
                'items' => $original_items
            )
        )
    );

    if (is_wp_error($validated)) {
        return $validated;
    }
    $saved = ccds_start_day_save_validated(
        $validated,
        false,
        false,
        $run['completed_at']
    );

    if (is_wp_error($saved)) {
        return $saved;
    }

    $saved['source_run_id'] = $run_id;
    $saved['received_count'] = count($rows);
    $saved['excluded_count'] = $validated['excluded_count'];
    $saved['excluded_examples'] = $validated['excluded_examples'];

    return $saved;
}