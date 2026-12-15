<?php
/** Almacenamiento de versiones de catalogo; nunca toca productos WooCommerce. */
if (!defined('ABSPATH')) { exit; }

function ccds_catalog_runs_table() { global $wpdb; return $wpdb->prefix . 'ccds_catalog_runs'; }
function ccds_catalog_items_table() { global $wpdb; return $wpdb->prefix . 'ccds_catalog_items'; }

function ccds_catalog_storage_ready() {
    global $wpdb;
    foreach (array(ccds_catalog_runs_table(), ccds_catalog_items_table()) as $name) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) !== $name) { return false; }
    }
    return true;
}
function ccds_catalog_install() {
    if (!current_user_can('manage_options')) { return; }
    if (get_option('ccds_catalog_schema_version') === '3' && ccds_catalog_storage_ready()) { return; }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $collate = $wpdb->get_charset_collate();
    $runs = ccds_catalog_runs_table();
    $items = ccds_catalog_items_table();
    dbDelta("CREATE TABLE $runs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        mode varchar(15) NOT NULL DEFAULT 'complete',
        status varchar(20) NOT NULL DEFAULT 'collecting',
        declared_count int(10) unsigned NOT NULL DEFAULT 0,
        received_count int(10) unsigned NOT NULL DEFAULT 0,
        next_offset int(10) unsigned NOT NULL DEFAULT 0,
        error_code varchar(80) NOT NULL DEFAULT '',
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
        import_status varchar(24) NOT NULL DEFAULT 'pending',
        wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
        last_note varchar(191) NOT NULL DEFAULT '',


        last_daily_run_id bigint(20) unsigned NOT NULL DEFAULT 0,

        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY run_sku (run_id,deltron_sku),
        KEY run_id (run_id,id),
        KEY run_status (run_id,import_status)
    ) $collate;");
    $checkpoint_column = $wpdb->get_var($wpdb->prepare(
            'SHOW COLUMNS FROM ' . $items . ' LIKE %s',
            $wpdb->esc_like('last_daily_run_id')
        ));

        if (
            ccds_catalog_storage_ready()
            && $checkpoint_column === 'last_daily_run_id'
        ) {
            update_option('ccds_catalog_schema_version', '3', false);
        }
}
add_action('admin_init', 'ccds_catalog_install');

function ccds_catalog_get_run($run_id) {
    if (!ccds_catalog_storage_ready()) { return null; }
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM ' . ccds_catalog_runs_table() . ' WHERE id = %d', absint($run_id)
    ), ARRAY_A);
}
function ccds_catalog_active_run() {
    return ccds_catalog_get_run((int) get_option('ccds_catalog_active_run', 0));
}
function ccds_catalog_pending_run() {
    if (!ccds_catalog_storage_ready()) { return null; }
    global $wpdb;
    return $wpdb->get_row('SELECT * FROM ' . ccds_catalog_runs_table() . " WHERE status='collecting' ORDER BY id DESC LIMIT 1", ARRAY_A);
}
function ccds_catalog_new_run($mode) {
    if (!ccds_catalog_storage_ready() || !in_array($mode, array('complete','paged'), true)) {
        return new WP_Error('storage', 'Almacenamiento no preparado.');
    }
    global $wpdb;
    if (!$wpdb->insert(ccds_catalog_runs_table(), array(
        'mode'=>$mode, 'status'=>'collecting', 'declared_count'=>0, 'received_count'=>0,
        'next_offset'=>0, 'created_at'=>current_time('mysql', true)
    ))) { return new WP_Error('storage', 'No se pudo preparar la descarga.'); }
    return (int) $wpdb->insert_id;
}

/** Validate the response shape before saving any product (no inferred fields). */
function ccds_catalog_validate_payload($body, $mode, $expected_offset = 0) {
    if (!is_array($body) || ($body['status'] ?? '') !== 'ok' || !isset($body['result']) || !is_array($body['result'])) {
        return new WP_Error('catalog_format', 'La respuesta no contiene status=ok y result.');
    }
    $r = $body['result'];
    if (!isset($r['total']) || !is_numeric($r['total']) || (int)$r['total'] < 1 || (int)$r['total'] > 100000) {
        return new WP_Error('catalog_total', 'El total no esta informado o es invalido.');
    }
    if (($r['currency_cod'] ?? '') !== 'USD' || !isset($r['items']) || !is_array($r['items'])) {
        return new WP_Error('catalog_currency', 'Moneda o lista de productos inesperada.');
    }
    $count = count($r['items']);
    if ($count === 0 || $count > (int)$r['total'] || ($mode === 'paged' && $count > 500)) {
        return new WP_Error('catalog_count', 'Cantidad recibida incoherente con el modo de descarga.');
    }
    if (isset($r['offset']) && (!is_numeric($r['offset']) || (int)$r['offset'] !== $expected_offset)) {
        return new WP_Error('catalog_offset', 'El offset recibido no coincide con el solicitado.');
    }
    $seen = array();
    foreach ($r['items'] as $i => $item) {
        if (!is_array($item)) { return new WP_Error('catalog_item', 'Registro no valido en posicion ' . $i); }
        $sku = $item['sku'] ?? '';
        if (!is_string($sku) || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)) {
            return new WP_Error('catalog_sku', 'SKU no valido en posicion ' . $i);
        }
        if (isset($seen[$sku])) { return new WP_Error('catalog_duplicate', 'SKU repetido en la respuesta: ' . $sku); }
        $seen[$sku] = true;
        if (!is_string($item['name'] ?? null) || trim($item['name']) === '') {
            return new WP_Error('catalog_name', 'Nombre no valido en posicion ' . $i);
        }
    }
    if ($mode === 'complete' && $count !== (int)$r['total']) {
        return new WP_Error('catalog_incomplete', 'Catálogo incompleto: total declarado ' . (int)$r['total'] . ', recibidos ' . $count . '. Se conserva la versión anterior.');
    }
    return array('total'=>(int)$r['total'], 'count'=>$count, 'items'=>$r['items']);
}

/** Commit one page atomically, promoting complete snapshots only after validation. */
function ccds_catalog_save_page($run_id, $body) {
    global $wpdb;
    $run = ccds_catalog_get_run($run_id);
    if (!$run || $run['status'] !== 'collecting') { return new WP_Error('catalog_run', 'Descarga no disponible para continuar.'); }
    $mode = $run['mode'];
    $validated = ccds_catalog_validate_payload($body, $mode, (int)$run['next_offset']);
    if (is_wp_error($validated)) { return $validated; }
    if ((int)$run['declared_count'] && (int)$run['declared_count'] !== $validated['total']) {
        return new WP_Error('catalog_changed', 'El total de Deltron cambio durante la descarga. Reinicia la captura.');
    }
    $new_total = (int)$run['received_count'] + $validated['count'];
    if ($new_total > $validated['total']) { return new WP_Error('catalog_overrun', 'Se recibieron mas registros de los declarados.'); }
    if ($wpdb->query('START TRANSACTION') === false) {
        return new WP_Error('catalog_transaction', 'No se pudo iniciar la transaccion del catalogo.');
    }
    $success = true;
    $now = current_time('mysql', true);
    foreach ($validated['items'] as $item) {
        $json = wp_json_encode($item, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!$json || !$wpdb->insert(ccds_catalog_items_table(), array(
            'run_id'=>$run_id, 'deltron_sku'=>$item['sku'], 'record_json'=>$json,
            'import_status'=>'pending', 'wc_product_id'=>0, 'last_note'=>'', 'updated_at'=>$now
        ), array('%d','%s','%s','%s','%d','%s','%s'))) {
            $success = false; break;
        }
    }
    $complete = $new_total === $validated['total'];
    if ($success) {
        $success = $wpdb->update(ccds_catalog_runs_table(), array(
            'declared_count'=>$validated['total'], 'received_count'=>$new_total,
            'next_offset'=>$new_total, 'status'=>$complete ? 'ready' : 'collecting',
            'completed_at'=>$complete ? $now : null
        ), array('id'=>$run_id), array('%d','%d','%d','%s','%s'), array('%d')) === 1;
    }
    if (!$success) {
        $wpdb->query('ROLLBACK');
        return new WP_Error('catalog_storage', 'No se guardo el lote o existe un SKU duplicado entre paginas. No se activó el catálogo.');
    }
    // Mark rows as linked only when the UNIQUE central registry is active.
    // The synchronization engine will verify WooCommerce metadata again.
    $items_table = ccds_catalog_items_table();
    $links_table = ccds_link_registry_table_name();
    if (!empty($validated['items'])) {
        $wpdb->query($wpdb->prepare(
            "UPDATE $items_table i INNER JOIN $links_table l ON l.deltron_sku=i.deltron_sku
             SET i.import_status='linked',i.wc_product_id=l.wc_product_id
             WHERE i.run_id=%d AND l.link_status='active' AND i.import_status='pending'",
            (int)$run_id
        ));
        if ($wpdb->last_error !== '') {
            $wpdb->query('ROLLBACK');
            return new WP_Error('catalog_link_audit','No se pudieron verificar vinculaciones; captura anterior conservada.');
        }

    /**
     * Recuperar borradores solo desde la captura activa anterior.
     * Verificar que el producto siga siendo un borrador Deltron valido.
     */
    $previous_run_id = absint(
        get_option('ccds_catalog_active_run', 0)
    );

    if ($previous_run_id > 0 && $previous_run_id !== (int) $run_id) {

        /**
         * Conservar el checkpoint comercial de productos vinculados.
         * Solo se recupera cuando coinciden SKU e ID de WooCommerce.
         */
        $checkpoint_restored = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$items_table} AS current_item
                INNER JOIN {$items_table} AS previous_item
                    ON previous_item.run_id = %d
                    AND BINARY previous_item.deltron_sku =
                        BINARY current_item.deltron_sku
                    AND previous_item.wc_product_id =
                        current_item.wc_product_id
                SET current_item.last_daily_run_id =
                    previous_item.last_daily_run_id
                WHERE current_item.run_id = %d
                    AND current_item.import_status = %s
                    AND current_item.wc_product_id > 0
                    AND previous_item.last_daily_run_id >
                        current_item.last_daily_run_id",
                $previous_run_id,
                (int) $run_id,
                'linked'
            )
        );

        if ($checkpoint_restored === false) {

            $wpdb->query('ROLLBACK');

            return new WP_Error(
                'catalog_checkpoint_restore',
                'No se pudieron conservar los checkpoints comerciales.'
            );
        }

        $candidates = $wpdb->get_results($wpdb->prepare(
            "SELECT current_item.id, current_item.deltron_sku,
                    registry.wc_product_id
            FROM {$items_table} AS current_item
            INNER JOIN {$links_table} AS registry
            ON registry.deltron_sku = current_item.deltron_sku
            INNER JOIN {$items_table} AS previous_item
            ON previous_item.run_id = %d
            AND previous_item.deltron_sku = current_item.deltron_sku
            AND previous_item.wc_product_id = registry.wc_product_id
            AND previous_item.import_status = %s
            WHERE current_item.run_id = %d
            AND current_item.import_status = %s
            AND registry.link_status = %s",
            $previous_run_id,
            'draft_created',
            (int) $run_id,
            'pending',
            'pending'
        ), ARRAY_A);

        if ($wpdb->last_error !== '') {
            $wpdb->query('ROLLBACK');

            return new WP_Error(
                'catalog_draft_audit',
                'No se pudieron verificar los borradores anteriores.'
            );
        }

        foreach ((array) $candidates as $candidate) {

            $product_id = absint($candidate['wc_product_id']);
            $sku = (string) $candidate['deltron_sku'];

            $product = function_exists('wc_get_product')
                ? wc_get_product($product_id)
                : false;

            $valid = $product
                && $product->is_type('simple')
                && $product->get_status() === 'draft'
                && $product->get_meta('_ccds_source', true) === 'deltron'
                && $product->get_meta('_ccds_created_by_plugin', true) === '1'
                && $product->get_meta('_ccds_deltron_sku', true) === $sku
                && (string) $product->get_sku('edit') === $sku
                && function_exists('ccds_inspect_product_identity')
                && ccds_inspect_product_identity(
                    $product_id,
                    $sku
                ) === 'registry_pending';

            $updated = $wpdb->update(
                $items_table,
                array(
                    'import_status' => $valid
                        ? 'draft_created'
                        : 'review',

                    'wc_product_id' => $valid
                        ? $product_id
                        : 0,

                    'last_note' => $valid
                        ? 'Borrador anterior verificado'
                        : 'Vinculacion pendiente: requiere conciliacion manual',

                    'updated_at' => $now
                ),
                array(
                    'id' => absint($candidate['id'])
                ),
                array('%s', '%d', '%s', '%s'),
                array('%d')
            );

            if ($updated === false) {
                $wpdb->query('ROLLBACK');

                return new WP_Error(
                    'catalog_draft_restore',
                    'No se pudieron registrar los borradores anteriores.'
                );
            }
        }
    }

    }
    if ($wpdb->query('COMMIT') === false) {
        $wpdb->query('ROLLBACK');
        return new WP_Error('catalog_commit', 'No se pudo confirmar la transaccion del catalogo.');
    }
    if ($complete) {
        update_option('ccds_catalog_active_run', $run_id, false);
        if ((int) get_option('ccds_catalog_active_run', 0) !== (int) $run_id) {
            return new WP_Error('catalog_activation', 'No se pudo activar la captura completa.');
        }
    }
    return array('done'=>$complete, 'received'=>$new_total, 'total'=>$validated['total'], 'run_id'=>$run_id);
}

function ccds_catalog_run_items($run_id, $page = 1, $per_page = 25) {
    if (!ccds_catalog_storage_ready()) { return array(); }
    global $wpdb;
    $offset = max(0, ($page-1)*$per_page);
    return $wpdb->get_results($wpdb->prepare(
        'SELECT id,run_id,deltron_sku,record_json,import_status,wc_product_id,last_note FROM '.ccds_catalog_items_table().' WHERE run_id=%d ORDER BY id ASC LIMIT %d OFFSET %d',
        absint($run_id), min(100, absint($per_page)), $offset
    ), ARRAY_A);
}
function ccds_catalog_mark_row($item_id, $status, $product_id = 0, $note = '') {
    global $wpdb;
    return $wpdb->update(ccds_catalog_items_table(), array(
        'import_status'=>$status, 'wc_product_id'=>absint($product_id),
        'last_note'=>sanitize_text_field($note), 'updated_at'=>current_time('mysql', true)
    ), array('id'=>absint($item_id)), array('%s','%d','%s','%s'), array('%d'));
}

/** Guardar el resultado y el checkpoint comercial juntos. */
function ccds_catalog_mark_sync_row($row, $status, $product_id, $note, $daily_run_id) {
    global $wpdb;

    $saved = $wpdb->update(
        ccds_catalog_items_table(),
        array(
            'import_status' => $status,
            'wc_product_id' => absint($product_id),
            'last_note' => sanitize_text_field($note),
            'updated_at' => current_time('mysql', true),
            'last_daily_run_id' => absint($daily_run_id)
        ),
        array(
            'id' => absint($row['id']),
            'run_id' => absint($row['run_id']),
            'last_daily_run_id' => absint($row['last_daily_run_id'])
        ),
        array('%s', '%d', '%s', '%s', '%d'),
        array('%d', '%d', '%d')
    );

    if ($saved !== 1) {
        return new WP_Error(
            'sync_checkpoint',
            'No se pudo confirmar el resultado del producto. Revisar el lote antes de continuar.'
        );
    }

    return true;
}

/** Read-only list of previously linked products missing from a complete capture. */
function ccds_catalog_missing_links($run_id, $limit = 15) {
    if (!ccds_catalog_storage_ready() || !ccds_link_registry_table_exists()) { return array(); }
    global $wpdb;
    $links = ccds_link_registry_table_name();
    $items = ccds_catalog_items_table();
    $limit = min(30, max(1, (int)$limit));
    return (array)$wpdb->get_results($wpdb->prepare(
        "SELECT l.deltron_sku, l.wc_product_id
         FROM $links l LEFT JOIN $items i ON i.deltron_sku=l.deltron_sku AND i.run_id=%d
         WHERE l.link_status=%s AND i.id IS NULL ORDER BY l.deltron_sku ASC LIMIT %d",
        absint($run_id), 'active', $limit
    ), ARRAY_A);
}
