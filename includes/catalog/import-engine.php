<?php
/**
 * Importacion revisada de borradores y actualizacion explicita de productos
 * cuyo origen, SKU, metadatos y registro central coinciden.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resuelve una marca Deltron mediante una equivalencia
 * aprobada o una coincidencia exacta en WooCommerce.
 */
function ccds_catalog_resolve_brand($brand_name) {
    $brand_name = trim(
        sanitize_text_field((string) $brand_name)
    );

    if ($brand_name === '' || !taxonomy_exists('product_brand')) {
        return 0;
    }

    $mappings = get_option(
        'ccds_deltron_brand_mappings',
        array()
    );

    if (!is_array($mappings)) {
        $mappings = array();
    }

    $key = strtolower($brand_name);

    // Priorizar la equivalencia manual.
    if (array_key_exists($key, $mappings)) {
        $term_id = absint($mappings[$key]);

        if (!$term_id) {
            return 0;
        }

        $term = get_term($term_id, 'product_brand');

        return ($term && !is_wp_error($term))
            ? (int) $term->term_id
            : 0;
    }

    // Mantener la coincidencia exacta existente.
    $term = get_term_by(
        'name',
        $brand_name,
        'product_brand'
    );

    return ($term && !is_wp_error($term))
        ? (int) $term->term_id
        : 0;
}

/** Limpieza conservadora de descripciones Deltron. */
function ccds_catalog_clean_description($description) {
    if (!is_string($description)) {
        return '';
    }

    $description = wp_check_invalid_utf8($description);

    // Normalizar saltos de linea.
    $description = str_replace(
        array("\r\n", "\r"),
        "\n",
        $description
    );

    // Eliminar caracteres invisibles.
    $description = str_replace(
        array("\xEF\xBB\xBF", "\xE2\x80\x8B", "\x00"),
        '',
        $description
    );

    // Normalizar espacios no separables.
    $description = str_replace(
        array('&nbsp;', '&#160;', "\xC2\xA0"),
        ' ',
        $description
    );

    // Normalizar separadores de Deltron.
    $description = str_replace(
        '[@@@]',
        "\n",
        $description
    );

    // Conservar solamente HTML permitido por WordPress.
    $description = wp_kses_post($description);

    // Eliminar espacios excesivos dentro de cada linea.
    $description = preg_replace(
        '/[ \t]{2,}/',
        ' ',
        $description
    );

    // Limpiar espacios alrededor de los saltos.
    $description = preg_replace(
        '/[ \t]*\n[ \t]*/',
        "\n",
        $description
    );

    // Eliminar parrafos vacios.
    $description = preg_replace(
        '~<p>\s*(?:<br\s*/?>\s*)*</p>~i',
        '',
        $description
    );

    // Eliminar separadores aislados sin contenido.
    $description = preg_replace(
        '/^[ \t]*[|]+[ \t]*$/m',
        '',
        $description
    );

    // Evitar saltos de linea excesivos.
    $description = preg_replace(
        '/\n{3,}/',
        "\n\n",
        $description
    );

    return trim($description);
}

function ccds_catalog_item_has_core_fields($item) {
    if (!is_array($item)) {
        return false;
    }

    return trim((string) ($item['sku'] ?? '')) !== ''
        && trim((string) ($item['name'] ?? '')) !== '';
}

function ccds_catalog_item_from_row($row) {
    $item = is_array($row) ? json_decode((string)($row['record_json'] ?? ''), true) : null;
    return is_array($item) ? $item : null;
}

/** Only manual admin action creates new simple hidden drafts. */
function ccds_catalog_create_drafts($run_id, $count) {
    if (!current_user_can('manage_options')) { return new WP_Error('forbidden', 'Acceso denegado.'); }
    $lock = ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { return $lock; }
    try { return ccds_catalog_create_drafts_locked($run_id, $count); }
    finally { ccds_catalog_release_sync_lock($lock); }
}

/** Limite por ejecucion; no ampliar los lotes automaticos. */
function ccds_catalog_draft_batch_limit($count, $background = false) {

    return max(
        1,
        min($background ? 10 : 50, (int) $count)
    );
}

/** A draft may use a complete stored catalog; it does not require daily prices. */
function ccds_catalog_draft_snapshot_guard($run, $run_id) {
    if (!is_array($run) || empty($run['id'])) {
        return new WP_Error('snapshot', 'No se encontro una captura activa.');
    }
    if ((int) $run['id'] !== absint($run_id)) {
        return new WP_Error('snapshot', sprintf('Captura solicitada #%d distinta de la activa #%d.', absint($run_id), (int)$run['id']));
    }
    if (($run['status'] ?? '') !== 'ready') {
        return new WP_Error('snapshot', 'La captura activa no esta preparada.');
    }
    $total = (int)($run['declared_count'] ?? 0);
    if ($total < 1 || (int)($run['received_count'] ?? 0) !== $total) {
        return new WP_Error('snapshot', 'La captura activa esta incompleta.');
    }
    return true;
}

function ccds_catalog_create_drafts_locked($run_id, $count, $background = false) {
    if ($background ? !ccds_auto_drafts_allowed() : !current_user_can('manage_options')) {
        return new WP_Error('forbidden', 'Acceso denegado.');
    }
    if (!class_exists('WC_Product_Simple') || !function_exists('wc_get_product_id_by_sku')) {
        return new WP_Error('woocommerce', 'WooCommerce no disponible.');
    }
    $run = ccds_catalog_active_run();
    $guard = ccds_catalog_draft_snapshot_guard($run, $run_id);
    if (is_wp_error($guard)) { return $guard; }
    $count = ccds_catalog_draft_batch_limit($count, $background);
    $started = microtime(true);
    // Search entire active run for pending rows, independent of pagination.
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT id,record_json,deltron_sku FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND import_status=%s ORDER BY id ASC LIMIT %d',
        absint($run_id), 'pending', $count
    ), ARRAY_A);
    if ($wpdb->last_error !== '' || !is_array($rows)) { return new WP_Error('draft_read','No se pudo consultar la cola de borradores.'); }
    $summary = array(
        'created' => 0,
        'review' => 0,
        'skipped' => 0,
        'messages' => array(),
        'time_limited' => false
    );

    foreach ((array)$rows as $row) {

        if ($background && !ccds_auto_drafts_allowed()) {
            $summary['time_limited']=true;
            break;
        }

        if (microtime(true) - $started >= 12) {

            $summary['time_limited'] = true;

            break;
        }
        $item = ccds_catalog_item_from_row($row);
        $sku = is_array($item) ? (string)($item['sku'] ?? '') : '';
        // El campo status del proveedor no interviene en la preparación.
        if (!ccds_catalog_item_has_core_fields($item)) {
            $summary['review']++;
            ccds_catalog_mark_row($row['id'], 'review', 0, 'SKU o nombre del producto no informado');
            continue;
        }
        $category = (string)($item['category_name'] ?? ($item['category_id'] ?? ''));
        $term_id = function_exists('ccds_deltron_category_mapping_id')
            ? ccds_deltron_category_mapping_id($category) : 0;
        if (!$term_id) {
            $summary['review']++;
            ccds_catalog_mark_row($row['id'], 'review', 0, 'Categoria Deltron sin equivalencia WooCommerce aprobada');
            continue;
        }
        $check = ccds_preview_catalog_sku($sku);
        if (($check['status'] ?? '') !== 'candidate') {
            $summary['skipped']++;
            ccds_catalog_mark_row($row['id'], 'skipped', absint($check['product_id'] ?? 0), 'SKU existente o vinculo pendiente de revision');
            continue;
        }
        $matches = ccds_find_possible_catalog_matches((string)($item['part_number'] ?? ''), (string)($item['name'] ?? ''), $background);
        if (empty($matches['checked']) || !empty($matches['matches'])) {
            $summary['review']++;
            ccds_catalog_mark_row($row['id'], 'review', 0, 'Posible duplicado por numero de parte o nombre exacto');
            continue;
        }
        // Record central must be ready and contain both unique constraints.
        $audit = ccds_check_registry_unique_keys();
        if (empty($audit['checked']) || empty($audit['product_unique']) || empty($audit['sku_unique'])) {
            return new WP_Error('registry', 'No es seguro crear borradores: indices unicos ausentes.');
        }
        $product_id = 0;
        $registry_saved = false;
        try {
            $product = new WC_Product_Simple();
            $product->set_name(sanitize_text_field($item['name']));
            $product->set_status('draft');
            $product->set_catalog_visibility('hidden');
            $product->set_sku($sku);
            $product->set_description(
                ccds_catalog_clean_description(
                    $item['description_large'] ?? ''
                )
            );

            $product->set_short_description(
                ccds_catalog_clean_description(
                    $item['description_small'] ?? ''
                )
            );
            $product->set_category_ids(array($term_id));
            if (function_exists('ccds_draft_tax_set_new')) { ccds_draft_tax_set_new($product); }
            $product->set_manage_stock(false);
            $product->set_stock_status('outofstock');
            $product->update_meta_data('_ccds_source', 'deltron');
            $product->update_meta_data('_ccds_deltron_sku', $sku);
            $product->update_meta_data('_ccds_created_by_plugin', '1');
            $product->update_meta_data('_ccds_import_run', (string)$run_id);
            $product->update_meta_data('_ccds_brand_name', sanitize_text_field((string)($item['brand_name'] ?? '')));
            $product->update_meta_data('_ccds_part_number', sanitize_text_field((string)($item['part_number'] ?? '')));
            $product_id = (int)$product->save();
            if ($product_id < 1) {
                throw new RuntimeException('No se pudo crear el borrador.');
            }
            $linked = $wpdb->insert(ccds_link_registry_table_name(), array(
                'wc_product_id'=>$product_id, 'deltron_sku'=>$sku,
                'link_status'=>'pending','created_at'=>current_time('mysql', true),
                'updated_at'=>current_time('mysql', true)
            ), array('%d','%s','%s','%s','%s'));
            if ($linked !== 1) {
                throw new RuntimeException('No se pudo registrar la vinculacion unica.');
            }
            $registry_saved = true;
            // Asignar una marca existente mediante equivalencia aprobada.
            $brand_name = sanitize_text_field(
                (string) ($item['brand_name'] ?? '')
            );

            $brand_term_id = ccds_catalog_resolve_brand($brand_name);

            if ($brand_term_id > 0) {
                wp_set_object_terms(
                    $product_id,
                    array($brand_term_id),
                    'product_brand'
                );
            }
            if (ccds_catalog_mark_row($row['id'], 'draft_created', $product_id, 'Borrador oculto creado para revision manual') !== 1) {
                return new WP_Error('draft_checkpoint','Borrador y registro conservados; revisar la fila del catálogo antes de continuar.');
            }
            $summary['created']++;
            // A recovered candidate may precede the media scan cursor.
            if (function_exists('ccds_media_rewind_for_draft')) { ccds_media_rewind_for_draft($run_id, $row['id']); }
        } catch (Throwable $e) {
            // Only delete a product created by this very attempt, never existing products.
            if ($product_id > 0 && !$registry_saved) {
                $candidate = wc_get_product($product_id);
                if ($candidate && $candidate->get_meta('_ccds_created_by_plugin') === '1' && $candidate->get_status() === 'draft') {
                    $candidate->delete(true);
                }
            }
            $summary['review']++;
            ccds_catalog_mark_row($row['id'], 'review', $registry_saved ? $product_id : 0, 'Error al crear el borrador o registrar la vinculacion');
        }
    }
    return $summary;
}

/**
 * Protecciones manuales para productos Deltron.
 * Solo aparecen en productos simples creados por el plugin.
 */
add_action(
    'woocommerce_product_options_general_product_data',
    'ccds_catalog_manual_protection_fields'
);

function ccds_catalog_manual_protection_fields() {
    if (!current_user_can('manage_woocommerce')
        || !function_exists('wc_get_product')) {
        return;
    }

    global $product_object;

    $product = $product_object instanceof WC_Product
        ? $product_object
        : wc_get_product(get_the_ID());

    if (!$product || !$product->is_type('simple')
        || $product->get_meta('_ccds_source', true) !== 'deltron'
        || $product->get_meta('_ccds_created_by_plugin', true) !== '1') {
        return;
    }

    echo '<div class="options_group">';

    wp_nonce_field(
        'ccds_manual_protection',
        'ccds_manual_protection_nonce'
    );

    woocommerce_wp_checkbox(array(
        'id'          => 'ccds_keep_manual_price',
        'label'       => 'Proteger precio manual',
        'description' => 'No sobrescribir el precio regular desde Deltron.',
        'desc_tip'    => true,
        'value'       => $product->get_meta(
            '_ccds_keep_manual_price', true
        ) === 'yes' ? 'yes' : 'no'
    ));

    woocommerce_wp_checkbox(array(
        'id'          => 'ccds_keep_manual_stock',
        'label'       => 'Proteger inventario manual',
        'description' => 'No sobrescribir las existencias ni su estado desde Deltron.',
        'desc_tip'    => true,
        'value'       => $product->get_meta(
            '_ccds_keep_manual_stock', true
        ) === 'yes' ? 'yes' : 'no'
    ));

    woocommerce_wp_checkbox(array(
        'id'=>'ccds_keep_manual_image','label'=>'Proteger imagen manual',
        'description'=>'No importar ni reemplazar la foto principal ni la galeria desde Deltron.','desc_tip'=>true,
        'value'=>$product->get_meta('_ccds_keep_manual_image', true) === 'yes' ? 'yes' : 'no'
    ));
    echo '</div>';
}

/** Guarda las protecciones usando el guardado de WooCommerce. */
add_action(
    'woocommerce_admin_process_product_object',
    'ccds_catalog_save_manual_protections'
);

function ccds_catalog_save_manual_protections($product) {
    if (!($product instanceof WC_Product)
        || !$product->is_type('simple')
        || $product->get_meta('_ccds_source', true) !== 'deltron'
        || $product->get_meta('_ccds_created_by_plugin', true) !== '1'
        || !current_user_can('manage_woocommerce')
        || !current_user_can('edit_post', $product->get_id())) {
        return;
    }

    $nonce = isset($_POST['ccds_manual_protection_nonce'])
        && is_string($_POST['ccds_manual_protection_nonce'])
        ? sanitize_text_field(
            wp_unslash($_POST['ccds_manual_protection_nonce'])
        )
        : '';

    if (!$nonce || !wp_verify_nonce(
        $nonce, 'ccds_manual_protection'
    )) {
        return;
    }

    $product->update_meta_data(
        '_ccds_keep_manual_price',
        isset($_POST['ccds_keep_manual_price']) ? 'yes' : 'no'
    );

    $product->update_meta_data('_ccds_keep_manual_image', isset($_POST['ccds_keep_manual_image']) ? 'yes' : 'no');

    $product->update_meta_data(
        '_ccds_keep_manual_stock',
        isset($_POST['ccds_keep_manual_stock']) ? 'yes' : 'no'
    );
}

/** Recognize manual publishing only; cannot self-publish anything. */
add_action('transition_post_status', 'ccds_catalog_on_manual_product_status', 20, 3);
function ccds_catalog_on_manual_product_status($new, $old, $post) {
    if (!$post || $post->post_type !== 'product' || $new === $old
        || !current_user_can('manage_woocommerce')
        || !in_array($new, array('publish', 'draft', 'pending', 'private'), true)
        || !function_exists('wc_get_product')) {
        return;
    }

    $product = wc_get_product($post->ID);

    if (!$product
        || $product->get_meta('_ccds_source') !== 'deltron'
        || $product->get_meta('_ccds_created_by_plugin') !== '1') {
        return;
    }

    $sku = (string) $product->get_meta('_ccds_deltron_sku');

    if ($sku === '' || (string) $product->get_sku('edit') !== $sku) {
        return;
    }

    $identity_before = ccds_inspect_product_identity(
        (int) $post->ID,
        $sku
    );

    if (!in_array(
        $identity_before,
        array('registry_pending', 'matched'),
        true
    )) {
        return;
    }

    global $wpdb;

    $link_status = $new === 'publish' ? 'active' : 'pending';

    $result = $wpdb->update(
        ccds_link_registry_table_name(),
        array(
            'link_status' => $link_status,
            'updated_at' => current_time('mysql', true)
        ),
        array(
            'wc_product_id' => (int) $post->ID,
            'deltron_sku' => $sku
        ),
        array('%s', '%s'),
        array('%d', '%s')
    );

    if ($result === false) {
        return;
    }

    $expected = $new === 'publish'
        ? 'matched'
        : 'registry_pending';

    if (ccds_inspect_product_identity(
        (int) $post->ID,
        $sku
    ) !== $expected) {
        return;
    }

    $run = ccds_catalog_active_run();

    if (!$run || $run['status'] !== 'ready') {
        return;
    }

    $items_table = ccds_catalog_items_table();

    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT id, import_status FROM {$items_table}
         WHERE run_id=%d AND deltron_sku=%s AND wc_product_id=%d LIMIT 1",
        (int) $run['id'],
        $sku,
        (int) $post->ID
    ), ARRAY_A);

    if (!$row || !in_array(
        $row['import_status'],
        array('draft_created', 'linked', 'updated', 'unchanged', 'review'),
        true
    )) {
        return;
    }

    if (function_exists('ccds_media_rewind_for_draft')) ccds_media_rewind_for_draft((int)$run['id'],(int)$row['id']);
    ccds_catalog_mark_row(
        (int) $row['id'],
        $new === 'publish' ? 'linked' : 'draft_created',
        (int) $post->ID,
        $new === 'publish'
            ? 'Producto publicado y vinculado; requiere controles comerciales'
            : 'Producto pendiente de aprobación manual'
    );
}

/** No stock is applied until one warehouse has been explicitly approved. */
require_once __DIR__.'/stock-commercial.php';
function ccds_catalog_stock_from_item($item) {
    $policy = get_option('ccds_live_stock_policy', array());
    if (!is_array($policy) || empty($policy['enabled']) || empty($policy['warehouse'])) { return null; }
    if (ccds_stock_combined_policy($policy)) { $v=ccds_combined_stock($item['stock']['almacenes']??null,null,$policy['reserve']??10); return $v['quantity']??null; }
    $target = (string)$policy['warehouse'];
    $reserve = absint($policy['reserve'] ?? 0);
    $warehouses = $item['stock']['almacenes'] ?? array();
    if (!is_array($warehouses)) { return null; }
    foreach ($warehouses as $warehouse) {
        if (!is_array($warehouse) || (string)($warehouse['almacen_name'] ?? '') !== $target) { continue; }
        if (!empty($warehouse['hay_mas']) || !isset($warehouse['cantidad']) || !is_numeric($warehouse['cantidad'])) { return null; }
        $quantity = (float)$warehouse['cantidad'];
        if (
            !is_finite($quantity)
            || $quantity < 0
            || $quantity > PHP_INT_MAX
            || floor($quantity) !== $quantity
        ) {
            return null;
        }
        return max(0, (int)$quantity - $reserve);
    }
    return null;
}

/**
 * Diagnostico de stock de solo lectura.
 * No modifica inventarios de WooCommerce.
 */
function ccds_catalog_stock_diagnostic($item) {
    $policy = get_option('ccds_live_stock_policy', array());

    if (!is_array($policy) || empty($policy['enabled'])) {
        return array(
            'quantity' => null,
            'message' => 'Actualizacion de stock no autorizada'
        );
    }

    if (ccds_stock_combined_policy($policy)) {
        $v=ccds_combined_stock($item['stock']['almacenes']??null,null,$policy['reserve']??10);
        return array('quantity'=>$v['quantity']??null,'message'=>$v===null?'Faltan datos válidos de los tres almacenes Lima':('Lima combinada: '.$v['total'].' menos reserva total '.(int)$policy['reserve'].($v['lower']?' (referencia conservadora, no exacta)':'')));
    }
    $warehouse_name = trim((string) ($policy['warehouse'] ?? ''));

    if ($warehouse_name === '') {
        return array(
            'quantity' => null,
            'message' => 'Falta seleccionar un almacen'
        );
    }

    $warehouses = is_array($item)
        ? ($item['stock']['almacenes'] ?? null)
        : null;

    if (!is_array($warehouses)) {
        return array(
            'quantity' => null,
            'message' => 'La captura no contiene almacenes verificables'
        );
    }

    foreach ($warehouses as $warehouse) {
        if (
            !is_array($warehouse)
            || (string) ($warehouse['almacen_name'] ?? '') !== $warehouse_name
        ) {
            continue;
        }

        if (!empty($warehouse['hay_mas'])) {
            return array(
                'quantity' => null,
                'message' => 'Cantidad aproximada (hay_mas)'
            );
        }

        if (
            !isset($warehouse['cantidad'])
            || !is_numeric($warehouse['cantidad'])
        ) {
            return array(
                'quantity' => null,
                'message' => 'Cantidad no numerica o ausente'
            );
        }

        $quantity = (float) $warehouse['cantidad'];

        if (
            !is_finite($quantity)
            || $quantity < 0
            || floor($quantity) !== $quantity
        ) {
            return array(
                'quantity' => null,
                'message' => 'Cantidad no entera o negativa'
            );
        }

        return array(
            'quantity' => ccds_catalog_stock_from_item($item),
            'message' => 'Cantidad segun ultima captura y reserva configurada'
        );
    }

    return array(
        'quantity' => null,
        'message' => 'El almacen autorizado no aparece en la captura'
    );
}

/**
 * Comprueba el catalogo de referencia y la vigencia
 * independiente de los datos comerciales diarios.
 */
function ccds_catalog_daily_sync_guard($run_id) {

    $run = ccds_catalog_active_run();

    if (
        !$run
        || (int) $run['id'] !== absint($run_id)
        || ($run['status'] ?? '') !== 'ready'
    ) {
        return new WP_Error(
            'snapshot',
            'No existe un catalogo de referencia validado.'
        );
    }

    $total = (int) ($run['declared_count'] ?? 0);

    if (
        $total < 1
        || (int) ($run['received_count'] ?? 0) !== $total
    ) {
        return new WP_Error(
            'snapshot',
            'El catalogo de referencia esta incompleto.'
        );
    }

    if (
        !function_exists('ccds_start_day_latest_ready')
        || !function_exists('ccds_start_day_ready_guard')
    ) {
        return new WP_Error(
            'snapshot',
            'La fuente comercial diaria no esta disponible.'
        );
    }

    $daily = ccds_start_day_latest_ready();

    return ccds_start_day_ready_guard($daily);
}

/** Control de vigencia antes de actualizar precios o inventario. */
function ccds_catalog_commercial_snapshot_guard($run_id) {
    $run = ccds_catalog_active_run();

    if (!$run || (int) $run['id'] !== absint($run_id)
        || ($run['status'] ?? '') !== 'ready') {
        return new WP_Error(
            'snapshot',
            'No hay una captura activa y validada.'
        );
    }

    $total = (int) ($run['declared_count'] ?? 0);

    if ($total < 1
        || (int) ($run['received_count'] ?? 0) !== $total) {
        return new WP_Error(
            'snapshot',
            'La captura no esta completa.'
        );
    }

    $date = trim((string) ($run['completed_at'] ?? ''));
    $completed = $date !== ''
        ? strtotime($date . ' UTC')
        : false;

    if ($completed === false || $completed <= 0
        || $completed > time() + 5 * MINUTE_IN_SECONDS) {
        return new WP_Error(
            'snapshot_date',
            'Fecha de la captura no verificable.'
        );
    }

    $hours = max(
        1,
        min(168, (int) get_option(
            'ccds_catalog_max_age_hours',
            24
        ))
    );

    if (time() - $completed > $hours * HOUR_IN_SECONDS) {
        return new WP_Error(
            'snapshot_stale',
            sprintf(
                'Captura con mas de %d horas. Obtener una captura nueva antes de actualizar precios o stock.',
                $hours
            )
        );
    }

    return true;
}

/**
 * Simulacion comercial con datos de /api/inicio-dia.
 *
 * Solo lectura:
 * - No modifica WooCommerce.
 * - No aprueba productos.
 * - No consulta Deltron.
 * - No utiliza capturas test ni antiguas.
 */
function ccds_catalog_preview_daily_for_product(
    $product_id,
    $sku,
    $test_only = false
) {

    $product_id = absint($product_id);
    $sku = trim((string) $sku);

    if (
        !$product_id
        || $sku === ''
        || !function_exists('wc_get_product')
        || !function_exists('ccds_start_day_get_ready_item')
    ) {
        return new WP_Error(
            'daily_preview_environment',
            'No estan disponibles los requisitos de la vista previa.'
        );
    }

    $product = wc_get_product($product_id);

    if (!$product || !$product->is_type('simple')) {
        return new WP_Error(
            'daily_preview_product',
            'Producto WooCommerce inexistente o incompatible.'
        );
    }

    $identity = ccds_inspect_product_identity(
        $product_id,
        $sku
    );

    if (!in_array(
        $identity,
        array('matched', 'registry_pending'),
        true
    )) {
        return new WP_Error(
            'daily_preview_identity',
            'La identidad Deltron no coincide con el producto.'
        );
    }

    /*
     * Esta funcion rechaza automaticamente:
     * - Capturas test.
     * - Capturas incompletas.
     * - Capturas comerciales antiguas.
     * - SKU ausentes o registros corruptos.
     */
    if ($test_only === true) {

        if (!function_exists('ccds_start_day_get_real_test_item')) {
            return new WP_Error(
                'daily_test_missing',
                'Lectura de ensayo no disponible.'
            );
        }

        $test = ccds_start_day_get_real_test_item($sku);

        if (is_wp_error($test)) {
            return $test;
        }

        $daily = array(
            'run_id' => (int) $test['run']['id'],
            'source_date' => (string) $test['run']['source_date'],
            'item' => $test['item']
        );

    } else {

        $daily = ccds_start_day_get_ready_item($sku);
    }

    if (is_wp_error($daily)) {
        return $daily;
    }

    $item = $daily['item'];

    $usd = $item['price'] ?? null;

    if (
        !is_numeric($usd)
        || !is_finite((float) $usd)
        || (float) $usd <= 0
    ) {
        return new WP_Error(
            'daily_preview_price',
            'El precio diario no es valido para calcular una venta.'
        );
    }

    $margin = ccds_resolve_product_margin(
        (string) $product_id
    );

    if (empty($margin['ok'])) {
        return new WP_Error(
            'daily_preview_margin',
            'No hay una regla de margen comercial valida.'
        );
    }

    $settings = get_option(
        'ccds_commercial_settings',
        array()
    );

    $calculation = ccds_calculate_price_preview(
        $usd,
        $settings,
        ($margin['origin'] ?? '') === 'categoria'
            ? $margin['rule'] : null,
        ($margin['origin'] ?? '') === 'producto'
            ? $margin['rule'] : null,
        ($margin['origin'] ?? '') === 'marca' ? $margin['rule'] : null
    );

    if (empty($calculation['ok'])) {
        return new WP_Error(
            'daily_preview_calculation',
            'No se pudo calcular el precio comercial.'
        );
    }

    $stock_diagnostic = ccds_catalog_stock_diagnostic(
        $item
    );

    $tax_compatible =
        $product->get_tax_status('edit') === 'taxable'
        && function_exists('ccds_api_tax_matches_simulator_policy')
        && ccds_api_tax_matches_simulator_policy(
            $product->get_tax_class('edit')
        );

    return array(
        'ok' => true,
        'product_id' => $product_id,
        'sku' => $sku,
        'run_id' => (int) $daily['run_id'],
        'source_date' => (string) $daily['source_date'],
        'price_source' => 'inicio-dia',
        'test_only' => $test_only === true,
        'price_usd' => (float) $usd,
        'price_promo_usd' => $item['price_promo'] ?? null,
        'source_warehouses' => is_array(
            $item['stock']['almacenes'] ?? null
        )
            ? $item['stock']['almacenes']
            : array(),
        'price_calculation' => $calculation,
        'tax_compatible' => $tax_compatible,
        'stock_diagnostic' => $stock_diagnostic,
        'approved' => (
            $identity === 'matched'
            && $product->get_status() === 'publish'
        )
    );
}

/** Sync one already-active Deltron product. Never touch foreign or pending records. */
function ccds_catalog_claim_daily_stock($product_id, $source_date) {
    global $wpdb;

    $key = '_ccds_stock_source_date';
    $source_date = (string) $source_date;
    $last_date = (string) get_post_meta($product_id, $key, true);

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $source_date)) {
        return new WP_Error(
            'stock_checkpoint',
            'Fecha comercial no valida.'
        );
    }

    if ($last_date !== '') {

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $last_date)) {
            return new WP_Error(
                'stock_checkpoint',
                'Registro de inventario no valido.'
            );
        }

        if (strcmp($last_date, $source_date) >= 0) {
            return false;
        }
    }

    $already_processed = false;

    if ($last_date === '') {

        $previous = $wpdb->get_var($wpdb->prepare(
            'SELECT MAX(updated_at) FROM ' . ccds_catalog_items_table() .
            ' WHERE wc_product_id=%d AND import_status IN (%s,%s)',
            $product_id, 'updated', 'unchanged'
        ));

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'stock_checkpoint',
                'No se pudo verificar el historial de sincronizacion.'
            );
        }

        if ($previous !== null && $previous !== '') {

            $timestamp = strtotime($previous . ' UTC');

            if ($timestamp === false) {
                return new WP_Error(
                    'stock_checkpoint',
                    'Fecha de sincronizacion anterior no valida.'
                );
            }

            $local_date = (new DateTimeImmutable('@' . $timestamp))
                ->setTimezone(new DateTimeZone('America/Lima'))
                ->format('Y-m-d');

            $already_processed = strcmp(
                $local_date,
                $source_date
            ) >= 0;
        }
    }

    // Reservar el corte antes de escribir stock.
    // Ante fallo, no repetirlo a ciegas.
    update_post_meta(
        $product_id,
        $key,
        $source_date
    );

    if (
        (string) get_post_meta($product_id, $key, true)
        !== $source_date
    ) {
        return new WP_Error(
            'stock_checkpoint',
            'No se pudo guardar el control diario de inventario.'
        );
    }

    return !$already_processed;
}

function ccds_catalog_sync_linked_row($row, $expected_daily_run_id = 0) {

    $fresh = ccds_catalog_daily_sync_guard(
        (int) ($row['run_id'] ?? 0)
    );

    if (is_wp_error($fresh)) {
        return $fresh;
    }

    if ((int)get_option('ccds_sync_paused', 1) !== 0) {
        return new WP_Error('paused', 'La sincronizacion esta pausada.');
    }
    if (!function_exists('wc_get_product')) {
        return new WP_Error('woo', 'WooCommerce no disponible.');
    }
    $item = ccds_catalog_item_from_row($row);
    $sku = is_array($item) ? (string)($item['sku'] ?? '') : '';
    if (!ccds_catalog_item_has_core_fields($item)) {
        return new WP_Error('item_incomplete', 'SKU o nombre del producto no informado.');
    }
    $check = ccds_preview_catalog_sku($sku);
    if (($check['status'] ?? '') !== 'linked' || !(int)($check['product_id'] ?? 0)) {
        return new WP_Error('identity', 'El producto no tiene vinculacion activa verificada.');
    }
    $id = (int)$check['product_id'];
    if (ccds_inspect_product_identity($id, $sku) !== 'matched') {
        return new WP_Error('identity', 'Registro, SKU y producto no coinciden.');
    }
    $product = wc_get_product($id);
    if (!$product || !$product->is_type('simple') || $product->get_status() !== 'publish') {
        return new WP_Error('type', 'Solo se sincronizan productos simples Deltron publicados y aprobados.');
    }
    if ($product->get_meta('_ccds_offer_ownership_v1',true) !== '' || get_option('ccds_promo_pilot_pending_'.$id,false)!==false) {
        return array('changed'=>array(),'product_id'=>$id,'note'=>'Oferta propia o escritura incierta: conservada para revisión comercial; no se modifican precio ni stock.');
    }
    /*
    * El catalogo identifica el producto.
    * Inicio-dia proporciona sus datos comerciales.
    */
    if (!function_exists('ccds_start_day_get_ready_item')) {
        return new WP_Error(
            'snapshot',
            'La fuente comercial diaria no esta disponible.'
        );
    }

    $daily = ccds_start_day_get_ready_item(
        $sku,
        $expected_daily_run_id
    );

    if (is_wp_error($daily)) {

        $code = $daily->get_error_code();

        if (in_array(
            $code,
            array(
                'start_day_sku_missing',
                'start_day_corrupt_item',
                'start_day_invalid_stock'
            ),
            true
        )) {
            return array(
                'changed' => array(),
                'product_id' => $id,
                'note' => 'Omitido: ' . $daily->get_error_message()
            );
        }

        return new WP_Error(
            'snapshot',
            $daily->get_error_message()
        );
    }

    $item = $daily['item'];

    $changed = array();
    if (
        get_option('ccds_live_price_updates') === 'yes'
        && $product->get_meta(
            '_ccds_keep_manual_price', true
        ) !== 'yes'
    ) {
        if (
            $product->get_tax_status('edit') !== 'taxable'
            || !function_exists('ccds_api_tax_matches_simulator_policy')
            || !ccds_api_tax_matches_simulator_policy(
                $product->get_tax_class('edit')
            )
        ) {
            return new WP_Error('tax', 'Configuracion fiscal incompatible o no confirmada. Precio no actualizado.');
        }
        $settings = get_option('ccds_commercial_settings', array());
        $margin = ccds_resolve_product_margin((string)$id);
        if (empty($margin['ok'])) {
            return new WP_Error('margin', 'Reglas de margen ambiguas.');
        }
        $calc = ccds_calculate_price_preview(
            $item['price'] ?? null,
            $settings,
            ($margin['origin'] ?? '') === 'categoria'
                ? $margin['rule'] : null,
            ($margin['origin'] ?? '') === 'producto'
                ? $margin['rule'] : null,
            ($margin['origin'] ?? '') === 'marca' ? $margin['rule'] : null
        );
        if (empty($calc['ok'])) {
            return new WP_Error('price', 'No se pudo calcular el precio.');
        }
        $new_price = (string)$calc['net']; // WooCommerce recibe precio SIN impuestos.
        $old_price = (string)$product->get_regular_price('edit');
        if ($old_price !== '' && (float) $old_price > 0) {
            $threshold = max(1, min(100, (float)get_option('ccds_live_price_threshold', 20)));
            $review = ccds_review_price_change($old_price, $new_price, $threshold);
            if (($review['status'] ?? '') !== 'normal') {
                return new WP_Error('price_review', 'Cambio de precio inusual; requiere aprobacion.');
            }
        }
        if (abs((float)$old_price - (float)$new_price) > 0.005) {
            if ($product->get_sale_price('edit') !== '') { return new WP_Error('manual_sale','Oferta existente: revisar antes de modificar el precio regular.'); }
            $saved = ccds_capture_price_snapshot($id, 'before_sync', $sku);
            if (is_wp_error($saved)) {
                return new WP_Error('history', 'No se guardo copia previa del precio.');
            }
            $product->set_regular_price(wc_format_decimal($new_price, 2));
            $changed[] = 'precio';
        }
    }
    $stock = $product->get_meta(
        '_ccds_keep_manual_stock', true
    ) === 'yes'
        ? null
        : ccds_catalog_stock_from_item($item);
    $stock_note = '';
    // Do not expand the inventory covered by a live offer before its next verified decision.
    if ($stock!==null && $product->get_sale_price('edit')!=='' && is_array($product->get_meta('_ccds_offer_ownership_v1',true)) && $stock>(int)$product->get_stock_quantity('edit')) {
        $stock=null; $stock_note='Inventario conservado hasta revalidar la oferta propia.';
    }
        if ($stock !== null) {

            $claim = ccds_catalog_claim_daily_stock(
                $id,
                $daily['source_date'] ?? ''
            );

            if (is_wp_error($claim)) {
                return $claim;
            }

            if ($claim === false) {

                $stock = null;

                $stock_note =
                    'Inventario conservado: corte comercial ya procesado o reservado.';
            }
        }

        if ($stock !== null) {
            $new_stock_status = $stock > 0
                ? 'instock'
                : 'outofstock';

        $current_stock = $product->get_stock_quantity('edit');

        $stock_changed = !$product->get_manage_stock('edit')
            || $current_stock === null
            || (int) $current_stock !== (int) $stock
            || $product->get_stock_status('edit') !== $new_stock_status;

        if ($stock_changed) {
            $product->set_manage_stock(true);
            $product->set_stock_quantity($stock);
            $product->set_stock_status($new_stock_status);

            $changed[] = 'stock';
        }
    }
    if (!$changed) {
            return array(
                'changed' => array(),
                'product_id' => $id,
                'note' => $stock_note !== ''
                    ? $stock_note
                    : 'Sin cambios de precio o stock'
            );
        }
    try {
        $product->save();
    } catch (Throwable $error) {
        return new WP_Error('woo_save', 'WooCommerce no acepto el cambio.');
    }
    return array('changed'=>$changed, 'product_id'=>$id);
}

/** Sync a bounded batch of linked records from a validated snapshot. */
function ccds_catalog_acquire_sync_lock() {
    global $wpdb;

    $lock_name = hash(
        'sha256',
        DB_NAME . '|' . $wpdb->prefix . '|ccds_commercial_sync'
    );

    $locked = $wpdb->get_var(
        $wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock_name)
    );

    if ((string) $locked !== '1') {
        return new WP_Error(
            'sync_locked',
            'Sincronizacion en curso o bloqueo no disponible. No se ha iniciado otro lote.'
        );
    }

    return $lock_name;
}

function ccds_catalog_release_sync_lock($lock_name) {
    global $wpdb;

    $wpdb->get_var(
        $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name)
    );
}

function ccds_catalog_sync_batch($run_id, $count = 5) {
    if (!current_user_can('manage_options')) {
        return new WP_Error('forbidden', 'Acceso denegado.');
    }

    $lock = ccds_catalog_acquire_sync_lock();

    if (is_wp_error($lock)) {
        return $lock;
    }

    try {
        return ccds_catalog_sync_batch_locked($run_id, $count);
    } finally {
        ccds_catalog_release_sync_lock($lock);
    }
}

function ccds_catalog_sync_batch_locked($run_id, $count = 5, $expected_daily_run_id = 0) {
    $fresh = ccds_catalog_daily_sync_guard($run_id);

    if (is_wp_error($fresh)) {
        return $fresh;
    }

    if ((int) get_option('ccds_sync_paused', 1) !== 0) {
        return new WP_Error('paused', 'La sincronizacion esta pausada.');
    }

    if (get_option('ccds_catalog_schema_version') !== '3') {
        return new WP_Error(
            'sync_checkpoint',
            'Almacenamiento de checkpoints no preparado.'
        );
    }

    $daily = ccds_start_day_latest_ready();
    $guard = ccds_start_day_ready_guard($daily);

    if (is_wp_error($guard)) {
        return $guard;
    }

    $daily_run_id = (int) $daily['id'];

    if (
        $expected_daily_run_id > 0
        && $daily_run_id !== (int) $expected_daily_run_id
    ) {
        return new WP_Error(
            'snapshot',
            'La captura comercial cambio durante el ciclo de sincronizacion.'
        );
    }    

    global $wpdb;
    $count = max(1, min(10, absint($count)));

    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT * FROM ' . ccds_catalog_items_table() .
        ' WHERE run_id=%d AND import_status IN (%s,%s,%s)' .
        ' AND last_daily_run_id < %d ORDER BY id ASC LIMIT %d',
        absint($run_id), 'linked', 'updated', 'unchanged',
        $daily_run_id, $count
    ), ARRAY_A);

    if ($wpdb->last_error !== '') {
        return new WP_Error(
            'batch_query',
            'No se pudo consultar el lote de productos.'
        );
    }

    $summary = array(
        'updated' => 0,
        'review' => 0,
        'unchanged' => 0,
        'processed' => 0,
        'daily_run_id' => $daily_run_id,
        'cursor' => 0
    );

    $temporary_errors = array(
        'paused',
        'snapshot',
        'snapshot_date',
        'snapshot_stale',
        'woo',
        'woo_save',
        'history',
        'stock_checkpoint',
        'sync_checkpoint'
    );

    foreach ((array) $rows as $row) {
        $res = ccds_catalog_sync_linked_row($row, $daily_run_id);

        if (is_wp_error($res)) {
            if (in_array($res->get_error_code(), $temporary_errors, true)) {
                $res->add_data($summary);
                return $res;
            }

            $status = 'review';
            $product_id = absint($row['wc_product_id']);
            $note = $res->get_error_message();

        } elseif (!empty($res['changed'])) {

            $status = 'updated';
            $product_id = $res['product_id'];
            $note = implode(', ', $res['changed']);

        } else {

            $status = 'unchanged';
            $product_id = $res['product_id'];
            $note = $res['note'] ?? 'Sin cambios de precio o stock';
        }

        $saved = ccds_catalog_mark_sync_row(
            $row,
            $status,
            $product_id,
            $note,
            $daily_run_id
        );

        if (is_wp_error($saved)) {
            $saved->add_data($summary);
            return $saved;
        }

        $summary[$status]++;
        $summary['processed']++;
        $summary['cursor'] = (int) $row['id'];
    }

    return $summary;
}