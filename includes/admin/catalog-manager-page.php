<?php
/** Panel de operaciones controladas: descarga, revision e importacion en borradores. */
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () {
    add_submenu_page('compuciber-deltron-sync', 'Catalogo Deltron', 'Catalogo y lotes', 'manage_options', 'ccds-catalog-manager', 'ccds_catalog_manager_render');
});

function ccds_catalog_manager_feedback($kind, $message) {
    set_transient('ccds_catalog_feedback_' . get_current_user_id(), array(
        'kind'=>$kind, 'message'=>sanitize_text_field($message)
    ), 4*MINUTE_IN_SECONDS);
}

/** Registro resumido sin credenciales ni respuestas API. */
function ccds_catalog_record_admin_event(
    $operation,
    $run_id,
    $ok,
    $started_at
) {
    $allowed = array(
        'settings',
        'download_new',
        'download_continue',
        'retry_review',
        'drafts',
        'sync',
        'image',
        'gallery',
        'media_batch',
        'draft_tax',
        'brand_mapping',
        'delete_brand_mapping'
    );

    if (!in_array($operation, $allowed, true)) {
        return;
    }

    $events = get_option(
        'ccds_catalog_admin_events',
        array()
    );

    if (!is_array($events)) {
        $events = array();
    }

    array_unshift($events, array(
        'operation'   => $operation,
        'run_id'      => absint($run_id),
        'status'      => $ok ? 'ok' : 'error',
        'at'          => current_time('mysql', true),
        'duration_ms' => max(
            0,
            (int) round(
                (microtime(true) - (float) $started_at) * 1000
            )
        )
    ));

    update_option(
        'ccds_catalog_admin_events',
        array_slice($events, 0, 20),
        false
    );
}

function ccds_catalog_manager_redirect() {
    $args = array('page'=>'ccds-catalog-manager','ccds_notice'=>'1');
    if (isset($_POST['ccds_return_sku']) && is_string($_POST['ccds_return_sku'])) {
        $sku = substr(sanitize_text_field(wp_unslash($_POST['ccds_return_sku'])), 0, 191);
        if ($sku !== '') {
            $args['ccds_search_sku'] = $sku;
        }
    }
    if (isset($_POST['ccds_return_page']) && is_scalar($_POST['ccds_return_page'])) {
        $args['ccds_catalog_page'] = min(2000, max(1, absint($_POST['ccds_return_page'])));
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}

add_action('admin_post_ccds_catalog_action', 'ccds_catalog_manager_post');
function ccds_catalog_manager_post() {
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.', 403); }
    check_admin_referer('ccds_catalog_manage', 'ccds_catalog_nonce');
    $operation = isset($_POST['ccds_operation']) && is_string($_POST['ccds_operation'])
        ? sanitize_key(wp_unslash($_POST['ccds_operation'])) : '';
    $run_id = absint($_POST['ccds_run_id'] ?? 0);
    $ccds_action_started = microtime(true);
    $ok = false;
    $message = 'Operacion desconocida.';
    if ($operation === 'settings') {
        $mode = isset($_POST['ccds_mode']) && is_string($_POST['ccds_mode']) ? sanitize_key(wp_unslash($_POST['ccds_mode'])) : 'complete';
        if (!in_array($mode, array('complete','paged'), true)) { $mode = 'complete'; }
        update_option('ccds_catalog_mode', $mode, false);

        $threshold = isset($_POST['ccds_threshold']) && is_scalar($_POST['ccds_threshold']) ? (float) $_POST['ccds_threshold'] : 20;
        update_option('ccds_live_price_threshold', max(1, min(100, $threshold)), false);
        update_option('ccds_live_price_updates', !empty($_POST['ccds_price_enabled']) ? 'yes' : 'no', false);
        $max_hours = absint(
            $_POST['ccds_catalog_max_age_hours']
            ?? get_option('ccds_catalog_max_age_hours', 24)
        );

        update_option(
            'ccds_catalog_max_age_hours',
            max(1, min(168, $max_hours)),
            false
        );        
        $warehouse = isset($_POST['ccds_stock_warehouse']) && is_string($_POST['ccds_stock_warehouse'])
            ? sanitize_text_field(wp_unslash($_POST['ccds_stock_warehouse'])) : '';
        if (!in_array($warehouse, array_merge(array('LIMA COMBINADA'),ccds_stock_policy_draft_catalog()), true)) { $warehouse = ''; }
        $reserve = absint($_POST['ccds_stock_reserve'] ?? 0);
        update_option('ccds_live_stock_policy', array(
            'enabled'=>!empty($_POST['ccds_stock_enabled']) && $warehouse !== '',
            'warehouse'=>$warehouse,
            'reserve'=>min(1000,$reserve)
        ), false);
        update_option('ccds_auto_catalog_enabled', !empty($_POST['ccds_auto_catalog_enabled']) ? 'yes' : 'no', false);
        update_option('ccds_auto_sync_enabled', !empty($_POST['ccds_auto_sync_enabled']) ? 'yes' : 'no', false);
        update_option('ccds_auto_drafts_enabled', !empty($_POST['ccds_auto_drafts_enabled']) ? 'yes' : 'no', false);
        update_option('ccds_auto_drafts_batch', ccds_auto_drafts_daily_limit(absint($_POST['ccds_auto_drafts_batch'] ?? 5)), false);
        update_option('ccds_auto_media_enabled', !empty($_POST['ccds_auto_media_enabled']) ? 'yes' : 'no', false);
        update_option('ccds_auto_alerts_enabled', !empty($_POST['ccds_auto_alerts_enabled']) ? 'yes' : 'no', false);
        ccds_catalog_setup_schedule();
        ccds_media_setup_schedule();
        $ok = true;
        $message = 'Preferencias guardadas. La sincronizacion sigue sujeta a la pausa administrativa y a los controles de seguridad.';
    } elseif ($operation === 'download_new' || $operation === 'download_continue') {
        $mode = get_option('ccds_catalog_mode', 'complete');
        if ($mode === 'paged' && empty($_POST['ccds_paged_confirm'])) {
            $result = new WP_Error('confirm', 'Marca la casilla de compatibilidad experimental antes de usar paginacion.');
        } else {
            $lock = ccds_catalog_acquire_sync_lock();

            if (is_wp_error($lock)) {

                $result = $lock;

            } else {

                try {

                    $result = ccds_catalog_download_step(
                        $mode,
                        $operation === 'download_new'
                    );

                } finally {

                    ccds_catalog_release_sync_lock($lock);
                }
            }
        }
        $ok = !is_wp_error($result);
        $message = $ok
            ? sprintf('Captura %d: %d de %d productos guardados. %s', $result['run_id'], $result['received'], $result['total'], $result['done'] ? 'Validada y activa.' : 'Pendiente de siguiente pagina.')
            : $result->get_error_message();
    } elseif ($operation === 'delete_brand_mapping') {
        $brand = isset($_POST['ccds_source_brand'])
            && is_string($_POST['ccds_source_brand'])
            ? sanitize_text_field(
                wp_unslash($_POST['ccds_source_brand'])
            )
            : '';

        $key = strtolower(trim($brand));

        $mappings = get_option(
            'ccds_deltron_brand_mappings',
            array()
        );

        if (
            $key === ''
            || !is_array($mappings)
            || !array_key_exists($key, $mappings)
        ) {
            $ok = false;
            $message = 'La equivalencia de marca no existe.';
        } else {
            unset($mappings[$key]);

            $ok = update_option(
                'ccds_deltron_brand_mappings',
                $mappings,
                false
            );

            $message = $ok
                ? 'Equivalencia de marca eliminada correctamente.'
                : 'No se pudo eliminar la equivalencia.';
        }

    } elseif ($operation === 'brand_mapping') {
        $brand = isset($_POST['ccds_source_brand'])
            && is_string($_POST['ccds_source_brand'])
            ? sanitize_text_field(
                wp_unslash($_POST['ccds_source_brand'])
            )
            : '';

        $term_id = isset($_POST['ccds_target_brand'])
            && is_scalar($_POST['ccds_target_brand'])
            ? absint($_POST['ccds_target_brand'])
            : 0;

        $term = $term_id && taxonomy_exists('product_brand')
            ? get_term($term_id, 'product_brand')
            : false;

        if ($brand === '' || !$term || is_wp_error($term)) {
            $ok = false;
            $message = 'Selecciona una marca Deltron y una marca valida de WooCommerce.';
        } else {
            $mappings = get_option(
                'ccds_deltron_brand_mappings',
                array()
            );

            if (!is_array($mappings)) {
                $mappings = array();
            }

            $key = strtolower(trim($brand));
            $mappings[$key] = (int) $term->term_id;

            $ok = update_option(
                'ccds_deltron_brand_mappings',
                $mappings,
                false
            ) || get_option('ccds_deltron_brand_mappings') === $mappings;

            $message = $ok
                ? 'Equivalencia de marca guardada correctamente.'
                : 'No se pudo guardar la equivalencia.';
        }
    } elseif ($operation === 'retry_review') {
        $active = ccds_catalog_active_run();
        if (!$active || $run_id !== (int)$active['id'] || empty($_POST['ccds_confirm_retry'])) {
            $ok = false; $message = 'Confirma la reevaluacion de una captura activa.';
        } else {
            global $wpdb;
            $updated = $wpdb->query($wpdb->prepare(
                'UPDATE '.ccds_catalog_items_table().' SET import_status=%s,last_note=%s WHERE run_id=%d AND import_status=%s AND wc_product_id=0',
                'pending','Reevaluacion administrativa', $run_id,'review'
            ));
            $ok = $updated !== false;
            $message = $ok ? (int)$updated.' candidatos devueltos a revision de borrador. No se modificaron productos WooCommerce.' : 'No se pudo restaurar la cola de revision.';
        }
    } elseif ($operation === 'drafts') {

        $batch = $_POST['ccds_batch_count'] ?? '5';

        if (empty($_POST['ccds_confirm_drafts'])) {

            $result = new WP_Error(
                'confirm',
                'Confirma expresamente la creacion manual de borradores.'
            );

        } elseif (
            !is_string($batch)
            || !in_array($batch, array('5', '10', '25', '50'), true)
        ) {

            $result = new WP_Error(
                'batch',
                'Cantidad de candidatos no permitida.'
            );

        } else {

            $result = ccds_catalog_create_drafts(
                $run_id,
                (int) $batch
            );
        }

        $ok = !is_wp_error($result);

        $message = $ok
            ? sprintf(
                'Borradores creados: %d. Para revision: %d. Omitidos: %d.',
                $result['created'],
                $result['review'],
                $result['skipped']
            )
            : $result->get_error_message();

        if (is_string($batch) && in_array($batch,array('5','10','25','50'),true)) {
            update_user_meta(get_current_user_id(),'ccds_manual_draft_batch',(int)$batch);
        }
        if ($ok) {
            $message .= sprintf(
                ' Procesados: %d de %d solicitados.',
                $result['created']
                    + $result['review']
                    + $result['skipped'],
                (int) $batch
            );

            if (!empty($result['time_limited'])) {

                $message .= ' Pausa por tiempo de procesamiento. Los candidatos restantes siguen pendientes.';
            }
        }
    } elseif ($operation === 'sync') {
        if (empty($_POST['ccds_confirm_sync'])) {
            $result = new WP_Error('confirm','Confirma la actualizacion de productos vinculados.');
        } else {
            $result = ccds_catalog_sync_batch($run_id, min(10, absint($_POST['ccds_batch_count'] ?? 5)));
        }
        $ok = !is_wp_error($result);

        if ($ok) {

            if ((int) $result['processed'] === 0) {

                $message = sprintf(
                    'No hay productos aprobados pendientes para la captura comercial #%d.',
                    $result['daily_run_id']
                );

            } else {

                $message = sprintf(
                    'Captura comercial #%d. Procesados: %d. Actualizados: %d. Sin cambios: %d. Requieren revision: %d.',
                    $result['daily_run_id'],
                    $result['processed'],
                    $result['updated'],
                    $result['unchanged'],
                    $result['review']
                );
            }

        } else {

            $message = $result->get_error_message();

            $partial = $result->get_error_data();

            if (
                is_array($partial)
                && !empty($partial['processed'])
            ) {

                $message .= sprintf(
                    ' Productos confirmados antes de la interrupcion: %d.',
                    $partial['processed']
                );
            }
        }
    } elseif ($operation === 'image' || $operation === 'gallery') {
        $gallery = $operation === 'gallery';
        $result = ccds_catalog_import_main_image(absint($_POST['ccds_item_id'] ?? 0), $run_id, $gallery);
        $ok = !is_wp_error($result);
        $message = $ok ? 'Imagen principal verificada y procesada.' : $result->get_error_message();
        if ($ok && $gallery) {
            $message .= sprintf(' Galeria: %d fotos nuevas.', $result['gallery_added']);
            if ($result['partial']) { $message .= ' Quedan fotos pendientes; repite Importar galeria para continuar.'; }
            elseif ($result['gallery_protected']) { $message .= ' Galeria manual conservada.'; }
            elseif ($result['gallery_error'] !== '') { $ok=false; $message .= ' ' . $result['gallery_error']; }
            else { $message .= ' Galeria verificada.'; }
        }
    } elseif ($operation === 'draft_tax') {
        $size = $_POST['ccds_tax_count'] ?? '';
        $result = empty($_POST['ccds_confirm_draft_tax']) || !is_string($size) || !in_array($size,array('10','25','50'),true)
            ? new WP_Error('confirm','Confirma la asignacion fiscal y un lote valido.')
            : ccds_draft_tax_batch($run_id,(int)$size,!empty($_POST['ccds_tax_reset']));
        $ok = !is_wp_error($result);
        $message = $ok ? sprintf('Fiscalidad: %d revisados; %d asignados, %d ya compatibles, %d protegidos, %d identidad no elegible, %d errores. %s', $result['processed'],$result['updated'],$result['unchanged'],$result['protected'],$result['identity'],$result['errors'],$result['done']?'Fin del recorrido.':'Repite el lote para continuar.') : $result->get_error_message();
    } elseif ($operation === 'media_batch') {
        $size=$_POST['ccds_media_count']??'';
        if (empty($_POST['ccds_confirm_media']) || !is_string($size) || !in_array($size,array('5','10'),true)) {
            $result=new WP_Error('confirm','Confirma el lote de imagenes y una cantidad valida.');
        } else {
            $result=ccds_media_batch($run_id,(int)$size,false,!empty($_POST['ccds_media_reset']));
        }
        $ok=!is_wp_error($result);
        $message=$ok ? sprintf('Imagenes: %d candidatos finalizados; %d actualizados, %d sin cambios, %d omitidos, %d en revision. Fotos de galeria agregadas: %d.', $result['processed'],$result['updated'],$result['unchanged'],$result['skipped'],$result['review'],$result['gallery_added']) : $result->get_error_message();
        if ($ok && $result['partial']) { $message.=' Pausa preventiva: repite el lote para continuar desde el avance guardado.'; }
        if ($ok && $result['done']) { $message.=' Fin del recorrido actual.'; }
        if ($ok && $result['note']!=='') { $message.=' Ultima incidencia: '.$result['note']; }
    }

    ccds_catalog_record_admin_event(
        $operation,
        $run_id,
        $ok,
        $ccds_action_started
    );

    ccds_catalog_manager_feedback($ok ? 'success' : 'error', $message);
    ccds_catalog_manager_redirect();
}

function ccds_catalog_manager_form_start($operation, $run_id=0, $ajax=true) {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.($ajax ? ' class="ccds-ajax-form"'.($operation === 'settings' ? ' data-ccds-ajax-mode="settings"' : '') : '').'>';
    echo '<input type="hidden" name="action" value="ccds_catalog_action">';
    echo '<input type="hidden" name="ccds_operation" value="'.esc_attr($operation).'">';
    echo '<input type="hidden" name="ccds_run_id" value="'.(int)$run_id.'">';
    if (isset($_GET['ccds_search_sku']) && is_string($_GET['ccds_search_sku'])) {
        echo '<input type="hidden" name="ccds_return_sku" value="'.esc_attr(substr(sanitize_text_field(wp_unslash($_GET['ccds_search_sku'])), 0, 191)).'">';
    }
    if (isset($_GET['ccds_catalog_page']) && is_scalar($_GET['ccds_catalog_page'])) {
        echo '<input type="hidden" name="ccds_return_page" value="'.min(2000, max(1, absint($_GET['ccds_catalog_page']))).'">';
    }
    wp_nonce_field('ccds_catalog_manage','ccds_catalog_nonce');
}

function ccds_catalog_manager_render() {
    if (!current_user_can('manage_options')) { return; }
    $active = ccds_catalog_active_run();
    $pending = ccds_catalog_pending_run();
    $mode = get_option('ccds_catalog_mode','complete');
    $stock = get_option('ccds_live_stock_policy', array());
    $stock = is_array($stock) ? $stock : array();
    $feedback = isset($_GET['ccds_notice']) ? get_transient('ccds_catalog_feedback_'.get_current_user_id()) : false;
    if ($feedback) { delete_transient('ccds_catalog_feedback_'.get_current_user_id()); }
    $page = min(2000,max(1, absint($_GET['ccds_catalog_page'] ?? 1)));
    $rows = $active ? ccds_catalog_run_items((int) $active['id'], $page, 25) : array();
    $ccds_search_sku = isset($_GET['ccds_search_sku'])
        && is_string($_GET['ccds_search_sku'])
        ? substr(sanitize_text_field(wp_unslash($_GET['ccds_search_sku'])), 0, 191)
        : '';

    if ($active && $ccds_search_sku !== '') {
        global $wpdb;

        $ccds_found_row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, run_id, deltron_sku, record_json,
                        import_status, wc_product_id, last_note
                FROM ' . ccds_catalog_items_table() . '
                WHERE run_id = %d AND deltron_sku = %s
                LIMIT 1',
                (int) $active['id'],
                $ccds_search_sku
            ),
            ARRAY_A
        );

        $rows = $ccds_found_row
            ? array($ccds_found_row)
            : array();
    }
    $paused = (int) get_option('ccds_sync_paused',1) !== 0;
    ?>
    <div class="wrap ccds-wrap" id="ccds-main-shell">
        <div class="ccds-page-header"><div>
          <p class="ccds-eyebrow">OPERACIONES / DELTRON PARTNER API</p>
          <h1>Catálogo y sincronización</h1><p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ccds-commercial-explorer&ex_scope=all')); ?>">Buscar en todo el catálogo (filtros comerciales)</a></p>
          <p>Capturas versionadas, revisión y lotes. Nunca crea pedidos en Deltron. <?php echo function_exists('ccds_full_mode') && ccds_full_mode()?'El modo integral puede publicar fichas elegibles automáticamente.':'El modo anterior no publica productos nuevos automáticamente.'; ?></p>
        </div><span class="ccds-pill <?php echo $paused ? 'ccds-pill-warn' : 'ccds-pill-ok'; ?>"><?php echo $paused ? 'Sincronización pausada' : 'Pausa desactivada'; ?></span></div>
        <?php if (is_array($feedback)): ?>
          <div class="notice notice-<?php echo esc_attr($feedback['kind']); ?> inline ccds-result-alert" role="status"><p><?php echo esc_html($feedback['message']); ?></p></div>
        <?php endif; ?>
        <div class="ccds-metrics">
            <div class="ccds-metric"><span>Último catálogo válido</span><strong><?php echo $active ? number_format_i18n($active['received_count']) : '—'; ?></strong><small>Productos almacenados</small></div>
            <div class="ccds-metric">

                <span>Captura del catalogo</span>

                <strong><?php echo $active
                    ? '#' . (int) $active['id']
                    : 'Pendiente'; ?></strong>

                <small><?php echo $active
                    ? esc_html($active['completed_at']) . ' UTC'
                    : 'No se ha descargado'; ?></small>

            </div>

            <?php
            $ccds_daily_run = function_exists(
                'ccds_start_day_latest_ready'
            )
                ? ccds_start_day_latest_ready()
                : null;

            $ccds_daily_valid = is_array($ccds_daily_run)
                && function_exists('ccds_start_day_ready_guard')
                && ccds_start_day_ready_guard($ccds_daily_run) === true;
            ?>

            <div class="ccds-metric">

                <span>Captura comercial diaria</span>

                <strong><?php echo is_array($ccds_daily_run)
                    ? '#' . (int) $ccds_daily_run['id']
                    : 'Pendiente'; ?></strong>

                <small><?php echo is_array($ccds_daily_run)
                    ? esc_html($ccds_daily_run['source_date'])
                    : 'Sin datos comerciales activos'; ?></small>

            </div>

            <div class="ccds-metric">

                <span>Registros comerciales validados</span>

                <strong><?php echo is_array($ccds_daily_run)
                    ? esc_html(number_format_i18n(
                        (int) $ccds_daily_run['item_count']
                    ))
                    : '0'; ?></strong>

                <small><?php echo $ccds_daily_valid
                    ? 'Captura comercial vigente'
                    : 'No apta para sincronizacion'; ?></small>

            </div>
            <div class="ccds-metric"><span>Modo</span><strong><?php echo $mode === 'paged' ? 'Experimental' : 'Completo'; ?></strong><small><?php echo $mode === 'paged' ? 'Máximo 500 por solicitud' : 'Una respuesta por catálogo'; ?></small></div>
            <div class="ccds-metric"><span>Catálogo en espera</span><strong><?php echo $pending ? (int)$pending['received_count'].' / '.(int)$pending['declared_count'] : 'Ninguno'; ?></strong><small>Reanudable por administrador</small></div>
        </div>
        <section class="ccds-panel" style="margin-bottom:20px;" id="ccds-brand-panel">
            <div class="ccds-panel-title">
                <div>
                    <h2>Equivalencias de marcas</h2>
                    <p>Asocia marcas de Deltron con marcas existentes de WooCommerce.</p>
                </div>
            </div>

            <?php
            $ccds_brand_terms = taxonomy_exists('product_brand')
                ? get_terms(array(
                    'taxonomy'   => 'product_brand',
                    'hide_empty' => false,
                    'orderby'    => 'name',
                    'order'      => 'ASC'
                ))
                : array();

            $ccds_saved_mappings = get_option(
                'ccds_deltron_brand_mappings',
                array()
            );

            if (!is_array($ccds_saved_mappings)) {
                $ccds_saved_mappings = array();
            }
            ?>

            <?php if (!empty($ccds_brand_terms) && !is_wp_error($ccds_brand_terms)): ?>

                <details>
                    <summary>Agregar o actualizar equivalencia</summary>

                    <div class="ccds-details-body">

                        <?php ccds_catalog_manager_form_start('brand_mapping', 0, false); ?>

                            <div class="ccds-field">
                                <label for="ccds_source_brand">
                                    Marca original de Deltron
                                </label>

                                <input
                                    type="text"
                                    id="ccds_source_brand"
                                    name="ccds_source_brand"
                                    placeholder="Ejemplo: MICROSOFT OEM"
                                    maxlength="200"
                                    required
                                >
                            </div>

                            <div class="ccds-field">
                                <label for="ccds_target_brand">
                                    Marca de WooCommerce
                                </label>

                                <select
                                    id="ccds_target_brand"
                                    name="ccds_target_brand"
                                    required
                                >
                                    <option value="">
                                        Seleccionar marca
                                    </option>

                                    <?php foreach ($ccds_brand_terms as $brand_term): ?>

                                        <option value="<?php echo (int) $brand_term->term_id; ?>">
                                            <?php echo esc_html($brand_term->name); ?>
                                        </option>

                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php submit_button(
                                'Guardar equivalencia',
                                'primary',
                                'submit',
                                false
                            ); ?>

                        </form>

                    </div>
                </details>

            <?php else: ?>

                <p>No hay marcas disponibles en la taxonomia product_brand.</p>

            <?php endif; ?>

            <details>
                <summary>
                    Equivalencias registradas
                    (<?php echo count($ccds_saved_mappings); ?>)
                </summary>

                <div class="ccds-details-body">

                    <?php if (empty($ccds_saved_mappings)): ?>

                        <p>Todavia no hay equivalencias registradas.</p>

                    <?php else: ?>

                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th>Marca Deltron</th>
                                    <th>Marca WooCommerce</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($ccds_saved_mappings as $source => $target): ?>

                                    <?php
                                    $target_term = get_term(
                                        absint($target),
                                        'product_brand'
                                    );
                                    ?>

                                    <tr>
                                        <td>
                                            <?php echo esc_html(strtoupper($source)); ?>
                                        </td>
                                        <td>
                                            <?php echo esc_html(
                                                $target_term && !is_wp_error($target_term)
                                                    ? $target_term->name
                                                    : 'Marca no disponible'
                                            ); ?>
                                        </td>

                                        <td>
                                            <?php ccds_catalog_manager_form_start(
                                                'delete_brand_mapping',
                                                0,
                                                false
                                            ); ?>

                                                <input
                                                    type="hidden"
                                                    name="ccds_source_brand"
                                                    value="<?php echo esc_attr($source); ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="button button-small"
                                                    style="color:#b32d2e;"
                                                    onclick="return confirm('Eliminar esta equivalencia de marca? Los productos existentes no seran modificados.');"
                                                >
                                                    Eliminar
                                                </button>

                                            </form>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>
                            </tbody>
                        </table>

                    <?php endif; ?>

                </div>
            </details>

            <p class="description">
                Las equivalencias se aplican a nuevos borradores.
                No modifican productos existentes ni crean marcas automaticamente.
            </p>
        </section>
        <section class="ccds-panel" id="ccds-category-tools">
            <div class="ccds-panel-title"><div><h2>Equivalencias de categorías</h2><p>Relaciona categorías Deltron con categorías existentes de WooCommerce.</p></div></div>
            <details<?php if (($_GET['ccds_category_manager'] ?? '') === '1') { echo ' open'; } ?>>
                <summary>Gestionar equivalencias de categorías</summary>
                <div class="ccds-details-body">
                    <?php if ($active): ?>
                    <p>Revisa primero las categorías con productos retenidos. No consume API ni crea productos.</p>
                    <?php if (($_GET['ccds_category_manager'] ?? '') !== '1'): ?>
                        <a class="button button-secondary" href="<?php echo esc_url(ccds_catalog_category_admin_url()); ?>">Abrir gestor de categorías</a>
                    <?php endif; ?>
                    <?php else: ?><p>Necesitas una captura completa del catálogo para gestionar las equivalencias.</p><?php endif; ?>
                    <?php if ($active && ($_GET['ccds_category_manager'] ?? '') === '1') { ccds_catalog_category_manager_render($active); } ?>
                </div>
            </details>
        </section>
        <?php
        $ccds_snapshot_ready = is_array($active)
            && ($active['status'] ?? '') === 'ready'
            && (int) ($active['received_count'] ?? 0) > 0
            && (int) ($active['received_count'] ?? 0) ===
            (int) ($active['declared_count'] ?? 0);

        $ccds_snapshot_timestamp = false;
        $ccds_snapshot_age = null;

        if ($ccds_snapshot_ready && !empty($active['completed_at'])) {
            $ccds_snapshot_timestamp = strtotime(
                (string) $active['completed_at'] . ' UTC'
            );

            if (
                $ccds_snapshot_timestamp !== false
                && $ccds_snapshot_timestamp <= time()
            ) {
                $ccds_snapshot_age = time() - $ccds_snapshot_timestamp;
            }
        }

        // Utilizar el detector existente de vinculaciones ausentes.
        $ccds_missing_products = $ccds_snapshot_ready
            ? ccds_catalog_missing_links((int) $active['id'], 15)
            : array();

        // Consultar el ultimo procesamiento registrado.
        $ccds_last_processing = get_option(
            'ccds_last_processing_result',
            array()
        );

        $ccds_last_processing = is_array($ccds_last_processing)
            ? $ccds_last_processing
            : array();
        ?>

        <details class="ccds-panel" style="margin:18px 0;">

            <summary>
                Salud del catalogo y productos ausentes (solo lectura)
            </summary>

            <div class="ccds-details-body">

                <?php if (!$ccds_snapshot_ready): ?>

                    <p>
                        No hay una captura completa y validada
                        para este diagnostico.
                    </p>

                <?php else: ?>

                    <p>
                        <strong>Ultima captura:</strong>

                        <?php
                        echo $ccds_snapshot_timestamp !== false
                            ? esc_html(wp_date(
                                'd/m/Y H:i',
                                $ccds_snapshot_timestamp
                            ))
                            : 'Fecha no verificable';
                        ?>

                        (hora de WordPress).
                    </p>

                    <p>
                        <strong>Antiguedad de los datos:</strong>

                        <?php if ($ccds_snapshot_age === null): ?>

                            No verificable.

                        <?php else: ?>

                            <?php echo esc_html(
                                human_time_diff(
                                    $ccds_snapshot_timestamp,
                                    time()
                                )
                            ); ?>.

                            <?php if (
                                $ccds_snapshot_age > DAY_IN_SECONDS
                            ): ?>

                                <strong>
                                    Advertencia: supera 24 horas.
                                </strong>

                            <?php endif; ?>

                        <?php endif; ?>
                    </p>

                    <p>
                        Esta antiguedad es informativa.
                        No confirma precio ni stock en tiempo real.
                    </p>

                    <h3>
                        Vinculaciones activas ausentes de esta captura
                    </h3>

                    <?php if (!$ccds_missing_products): ?>

                        <p>
                            No se detectaron vinculaciones activas ausentes.
                        </p>

                    <?php else: ?>

                        <table class="widefat striped">

                            <thead>
                                <tr>
                                    <th>SKU Deltron</th>
                                    <th>ID WooCommerce</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach (
                                    $ccds_missing_products as $missing
                                ): ?>

                                    <tr>
                                        <td>
                                            <code>
                                                <?php echo esc_html(
                                                    $missing['deltron_sku']
                                                ); ?>
                                            </code>
                                        </td>

                                        <td>
                                            <?php echo (int) $missing[
                                                'wc_product_id'
                                            ]; ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>
                        </table>

                        <p>
                            Se muestran como maximo 15 coincidencias.
                            Deben revisarse manualmente.
                        </p>

                    <?php endif; ?>

                    <p>
                        No se borran, ocultan ni despublican productos
                        por faltar en una captura.
                    </p>

                <?php endif; ?>

                <h3>Último procesamiento programado</h3><p>Estado actual de la automatización: <strong><?php echo esc_html(ccds_automatic_state_label(ccds_automatic_state())); ?></strong>. La fecha de abajo corresponde al último registro, no a la hora de pausa.</p>

                <?php if (
                    isset(
                        $ccds_last_processing['status'],
                        $ccds_last_processing['at']
                    )
                ): ?>

                    <p>
                        Estado:
                        <code>
                            <?php echo esc_html(
                                ccds_automatic_state_label(ccds_automatic_state())
                            ); ?>
                        </code>

                        Fecha UTC:
                        <?php echo esc_html(
                            (string) $ccds_last_processing['at']
                        ); ?>
                    </p>

                <?php else: ?>

                    <p>
                        No hay un resultado de procesamiento
                        programado registrado.
                    </p>

                <?php endif; ?>

            </div>
        </details>        

        <?php
        $ccds_admin_events = get_option(
            'ccds_catalog_admin_events',
            array()
        );

        $ccds_admin_events = is_array($ccds_admin_events)
            ? array_slice($ccds_admin_events, 0, 12)
            : array();

        $ccds_status_counts = array();
        $ccds_count_error = false;

        if ($active && ccds_catalog_storage_ready()) {
            global $wpdb;

            $ccds_status_counts = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT import_status, COUNT(*) AS total FROM '.
                    ccds_catalog_items_table().
                    ' WHERE run_id=%d GROUP BY import_status ORDER BY import_status',
                    (int) $active['id']
                ),
                ARRAY_A
            );

            $ccds_count_error = $wpdb->last_error !== '';
        }
        ?>

        <details class="ccds-panel" style="margin:18px 0;">
            <summary>
                Monitor de procesamiento y operaciones (solo lectura)
            </summary>

            <div class="ccds-details-body">

                <h3>Estados de la captura activa</h3>

                <?php if (!$active): ?>

                    <p>No existe una captura activa.</p>

                <?php elseif ($ccds_count_error): ?>

                    <p>No se pudieron consultar los estados locales.</p>

                <?php else: ?>

                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Estado</th>
                                <th>Cantidad</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ((array) $ccds_status_counts as $count): ?>
                                <tr>
                                    <td>
                                        <code><?php echo esc_html($count['import_status']); ?></code>
                                    </td>
                                    <td><?php echo (int) $count['total']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php endif; ?>
                <?php if (
                    $active
                    && !$ccds_count_error
                    && ccds_catalog_storage_ready()
                ): ?>

                    <?php

                    global $wpdb;

                    $review_counts = $wpdb->get_results(
                        $wpdb->prepare(
                            'SELECT last_note, COUNT(*) AS total FROM ' .
                            ccds_catalog_items_table() .
                            ' WHERE run_id=%d AND import_status=%s
                            GROUP BY last_note
                            ORDER BY total DESC, last_note ASC',
                            (int) $active['id'],
                            'review'
                        ),
                        ARRAY_A
                    );

                    $review_error = $wpdb->last_error !== ''
                        || !is_array($review_counts);

                    ?>

                    <h3>Motivos de candidatos en revision</h3>

                    <?php if ($review_error): ?>

                        <p>No se pudieron consultar los motivos locales.</p>

                    <?php elseif (!$review_counts): ?>

                        <p>No hay candidatos en revision en esta captura.</p>

                    <?php else: ?>

                        <table class="widefat striped">

                            <thead>
                                <tr>
                                    <th>Motivo</th>
                                    <th>Cantidad</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($review_counts as $reason): ?>

                                    <tr>

                                        <td>
                                            <?php echo esc_html(
                                                $reason['last_note'] !== ''
                                                    ? $reason['last_note']
                                                    : 'Sin motivo registrado'
                                            ); ?>
                                        </td>

                                        <td>
                                            <?php echo (int) $reason['total']; ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    <?php endif; ?>

                <?php endif; ?>
                <h3>Ultimas operaciones administrativas</h3>

                <?php if (!$ccds_admin_events): ?>

                    <p>
                        Todavia no hay operaciones registradas
                        desde la incorporacion del monitor.
                    </p>

                <?php else: ?>

                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Fecha UTC</th>
                                <th>Operacion</th>
                                <th>Captura</th>
                                <th>Resultado</th>
                                <th>Duracion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ccds_admin_events as $event): ?>
                                <tr>
                                    <td>
                                        <?php echo esc_html(
                                            (string) ($event['at'] ?? '')
                                        ); ?>
                                    </td>
                                    <td>
                                        <code><?php echo esc_html(
                                            (string) ($event['operation'] ?? '')
                                        ); ?></code>
                                    </td>
                                    <td>
                                        <?php echo absint($event['run_id'] ?? 0); ?>
                                    </td>
                                    <td>
                                        <?php echo esc_html(
                                            ($event['status'] ?? '') === 'ok'
                                                ? 'Correcta'
                                                : 'Error'
                                        ); ?>
                                    </td>
                                    <td>
                                        <?php echo absint(
                                            $event['duration_ms'] ?? 0
                                        ); ?> ms
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php endif; ?>

                <h3>Ultimas ejecuciones automaticas</h3>

                <?php
                $ccds_auto_events = get_option(
                    'ccds_catalog_auto_events',
                    array()
                );

                $ccds_auto_events = is_array($ccds_auto_events)
                    ? array_slice($ccds_auto_events, 0, 20)
                    : array();
                ?>

                <?php if (!$ccds_auto_events): ?>

                    <p>
                        Todavia no se han registrado ejecuciones automaticas.
                    </p>

                <?php else: ?>

                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Fecha UTC</th>
                                <th>Tipo</th>
                                <th>Captura</th>
                                <th>Estado</th>
                                <th>Resultados</th>
                                <th>Duracion</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($ccds_auto_events as $event): ?>

                                <?php
                                $counts = is_array($event['counts'] ?? null)
                                    ? $event['counts']
                                    : array();
                                ?>

                                <tr>
                                    <td>
                                        <?php echo esc_html(
                                            (string) ($event['at'] ?? '')
                                        ); ?>
                                    </td>

                                    <td>
                                        <?php
                                        $event_type = $event['type'] ?? '';

                                        $event_labels = array(
                                            'sync' => 'Sincronizacion',
                                            'catalog' => 'Catalogo',
                                            'commercial' => 'Datos comerciales',
                                            'drafts' => 'Borradores automáticos',
                                            'media' => 'Imágenes automáticas',
                                            'promotions'=>'Ofertas automáticas'
                                        );

                                        echo esc_html(
                                            $event_labels[$event_type]
                                                ?? 'Operacion'
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo absint(
                                            $event['run_id'] ?? 0
                                        ); ?>

                                        <?php if (!empty($event['daily_run_id'])): ?>
                                            <br>
                                            <small>
                                                Comercial #<?php echo absint(
                                                    $event['daily_run_id']
                                                ); ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <code>
                                            <?php echo esc_html(
                                                (string) ($event['status'] ?? '')
                                            ); ?>
                                        </code>

                                        <?php if (!empty($event['error'])): ?>
                                            <br>
                                            <small>
                                                <?php echo esc_html(
                                                    $event['error']
                                                ); ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php
                                        if ($event_type === 'commercial') {

                                            if (($event['status'] ?? '') === 'download_reused') {

                                                echo esc_html(sprintf(
                                                    'Captura vigente reutilizada: %d registros.',
                                                    absint($counts['accepted'] ?? 0)
                                                ));

                                            } elseif (($event['status'] ?? '') === 'download_ready') {

                                                echo esc_html(sprintf(
                                                    'Recibidos: %d, aceptados: %d, excluidos: %d',
                                                    absint($counts['received'] ?? 0),
                                                    absint($counts['accepted'] ?? 0),
                                                    absint($counts['excluded'] ?? 0)
                                                ));

                                            } elseif (
                                                ($event['status'] ?? '')
                                                === 'retry_scheduled'
                                            ) {

                                                echo esc_html(
                                                    'Fallo temporal. Reintento programado.'
                                                );

                                            } else {

                                                echo esc_html(
                                                    'No se activo una nueva captura.'
                                                );
                                            }

                                        } elseif ($event_type === 'media') {
                                            echo esc_html(sprintf('Actualizados: %d, sin cambios: %d, omitidos: %d, revision: %d',absint($counts['updated']??0),absint($counts['unchanged']??0),absint($counts['skipped']??0),absint($counts['review']??0)));
                                        } elseif ($event_type === 'drafts') {
                                            echo esc_html(sprintf('Creados: %d, revisión: %d, omitidos: %d', absint($counts['created'] ?? 0),absint($counts['review'] ?? 0),absint($counts['skipped'] ?? 0)));
                                        } elseif ($event_type === 'sync') {

                                            echo esc_html(sprintf(
                                                'Actualizados: %d, sin cambios: %d, revision: %d',
                                                absint($counts['updated'] ?? 0),
                                                absint($counts['unchanged'] ?? 0),
                                                absint($counts['review'] ?? 0)
                                            ));

                                        } else {

                                            $catalog_messages = array(
                                                'retry_scheduled' => 'Fallo temporal. Reintento de catalogo programado.',
                                                'download_ready' => 'Nueva captura de catalogo validada.',
                                                'download_reused' => 'Captura de catalogo vigente reutilizada.',
                                                'download_incomplete' => 'Captura pendiente de completar o revisar.',
                                                'download_error' => 'Descarga detenida. Se conserva el catalogo activo anterior.',
                                                'blocked_environment' => 'Descarga bloqueada por controles de seguridad.'
                                            );

                                            echo esc_html(
                                                $catalog_messages[$event['status'] ?? '']
                                                    ?? 'Operacion de catalogo.'
                                            );
                                        }
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo absint(
                                            $event['duration_ms'] ?? 0
                                        ); ?> ms
                                    </td>
                                </tr>

                            <?php endforeach; ?>
                        </tbody>
                    </table>

                <?php endif; ?>

                <p class="description">
                    Se conservan las ultimas 20 operaciones administrativas.
                    Los estados corresponden a la captura activa.
                    No se guardan credenciales ni tokens.
                </p>

            </div>
        </details>        

        <div class="ccds-panel-grid">
          <section class="ccds-panel" id="ccds-capture-panel">
            <div class="ccds-panel-title"><div><h2>Captura del catálogo</h2><p>Solo lectura de Deltron. Guarda una versión local validada sin tocar WooCommerce.</p></div></div>
            <?php if (!ccds_catalog_storage_ready() || !ccds_api_guard_ready()): ?>
              <div class="notice notice-error inline"><p>Faltan tablas. Visita el panel como administrador para instalarlas y actualiza.</p></div>
            <?php else: ?>
              <div class="ccds-notice">La descarga completa puede tardar. Se usa un archivo temporal protegido y se conserva la captura anterior ante errores. El límite local no conoce consultas realizadas en otros sistemas.</div>
              <?php ccds_catalog_manager_form_start('download_new', 0, false); ?>
                <?php if ($mode === 'paged'): ?><p><label><input type="checkbox" name="ccds_paged_confirm" value="1" required> Confirmo que la paginación es experimental; una página consume una consulta.</label></p><?php endif; ?>
                <?php submit_button('Iniciar nueva captura (consume API)', 'primary', 'submit', false); ?>
              </form>
              <?php if ($pending && $pending['mode'] === $mode): ?>
                <?php ccds_catalog_manager_form_start('download_continue', (int)$pending['id'], false); ?>
                  <?php if ($mode === 'paged'): ?><p><label><input type="checkbox" name="ccds_paged_confirm" value="1" required> Continuar en modo paginado experimental</label></p><?php endif; ?>
                  <?php submit_button('Continuar captura #'.(int)$pending['id'], 'secondary', 'submit', false); ?>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          </section>
          <section class="ccds-panel" id="ccds-approval-panel">
            <div class="ccds-panel-title"><div><h2>Configuración y aprobaciones</h2><p><?php echo function_exists('ccds_full_mode') && ccds_full_mode()?'El modo integral crea categorías y publica fichas válidas con autorización. Los controles clásicos siguen disponibles.':'Las importaciones se validan por SKU, identidad, categorías y aprobación manual.'; ?></p></div></div>
            <?php ccds_catalog_manager_form_start('settings'); ?>
              <div class="ccds-field"><label for="ccds_mode">Modo de descarga</label>
                <select name="ccds_mode" id="ccds_mode"><option value="complete" <?php selected($mode,'complete'); ?>>Completa (documentación Xpand)</option><option value="paged" <?php selected($mode,'paged'); ?>>Paginada (experimental)</option></select>
              </div>

            <details>
                <summary>
                    Vigencia de datos para la sincronización comercial
                </summary>

                <div class="ccds-details-body">

                    <div class="ccds-field">

                        <label for="ccds_catalog_max_age_hours">
                            Antigüedad máxima de la captura (horas)
                        </label>

                        <input
                            type="number"
                            id="ccds_catalog_max_age_hours"
                            name="ccds_catalog_max_age_hours"
                            min="1"
                            max="168"
                            step="1"
                            value="<?php echo esc_attr(
                                max(
                                    1,
                                    min(
                                        168,
                                        (int) get_option(
                                            'ccds_catalog_max_age_hours',
                                            24
                                        )
                                    )
                                )
                            ); ?>"
                        >

                    </div>

                    <p class="description">
                        Por defecto: 24 horas. Una captura antigua
                        puede consultarse, pero no actualizará
                        precios o inventario.
                    </p>

                </div>
            </details>
              
              
              <details><summary>Opciones de precio (solo productos vinculados y aprobados)</summary>
                <div class="ccds-details-body">
                   <p><label><input type="checkbox" name="ccds_price_enabled" value="1" <?php checked(get_option('ccds_live_price_updates'),'yes'); ?>> Autorizar cálculo y actualización automática de precios en productos Deltron publicados</label></p>
                   <div class="ccds-field"><label>Umbral de revisión de variación de precio (%)</label><input type="number" name="ccds_threshold" min="1" max="100" step="0.1" value="<?php echo esc_attr(get_option('ccds_live_price_threshold',20)); ?>"></div>
                   <p class="description">Solo se aplicará cuando la tienda tenga impuestos compatibles, margen válido e historial de seguridad.</p>
                </div>
              </details>
              <details><summary>Almacenes y reserva de seguridad (política activa)</summary>
                <div class="ccds-details-body">
                   <p><label><input type="checkbox" name="ccds_stock_enabled" value="1" <?php checked(!empty($stock['enabled'])); ?>> Autorizar inventario Deltron según almacenes y reserva</label></p>
                   <div class="ccds-field"><label>Almacén o grupo permitido</label><select name="ccds_stock_warehouse"><option value="">No seleccionado</option>
                      <?php foreach(array_merge(array('LIMA COMBINADA'),ccds_stock_policy_draft_catalog()) as $w): ?><option value="<?php echo esc_attr($w); ?>" <?php selected($stock['warehouse'] ?? '', $w); ?>><?php echo esc_html($w); ?></option><?php endforeach; ?>
                   </select></div>
                   <div class="ccds-field"><label>Reserva de seguridad</label><input type="number" name="ccds_stock_reserve" min="0" max="1000" value="<?php echo esc_attr($stock['reserve'] ?? 0); ?>"></div>
                   <p class="description">LIMA COMBINADA: suma Principal (000), Surquillo (005) y Compuplaza (007); reserva una sola vez sobre el total. Si hay más de 20, se usa hasta 20 como referencia conservadora por almacén. Datos ausentes o duplicados se retienen.</p>
                </div>
              </details>
              <details><summary>Programación diaria de Deltron (desactivada por defecto)</summary>
                <div class="ccds-details-body"><p><label><input type="checkbox" name="ccds_auto_catalog_enabled" value="1" <?php checked(get_option('ccds_auto_catalog_enabled'),'yes'); ?>> Programar la descarga diaria de catálogo y datos comerciales (hora definida en Automatización integral; modo anterior: 02:30 WordPress)</label></p>
                   <p class="description">Requiere desactivar también la pausa en Configuración. WP-Cron no garantiza ejecución a la hora exacta si no existe cron de servidor.</p>
                   <p><label><input type="checkbox" name="ccds_auto_sync_enabled" value="1" <?php checked(get_option('ccds_auto_sync_enabled'),'yes'); ?>> Autorizar la actualización automática de precios e inventario de productos Deltron publicados y aprobados, después de validar los datos diarios</label></p>
                   <p class="description">Modo anterior: actualiza fichas aprobadas. En <a href="<?php echo esc_url(admin_url('admin.php?page=ccds-full-automation')); ?>">Automatización integral</a> también se crean/publican fichas con datos válidos e imagen.</p>
                   <p><label><input type="checkbox" name="ccds_auto_drafts_enabled" value="1" <?php checked(get_option('ccds_auto_drafts_enabled'),'yes'); ?>> Preparar borradores nuevos durante la ejecución diaria</label></p>
                   <div class="ccds-field"><label>Máximo de candidatos por día (solo modo anterior)</label><input type="number" name="ccds_auto_drafts_batch" min="1" max="500" value="<?php echo (int)get_option('ccds_auto_drafts_batch',5); ?>"></div>
                   <p class="description">Solo modo anterior, hasta el máximo diario indicado, en tandas de hasta diez candidatos. En modo integral no se utiliza este límite ni esta autorización de borradores. Conserva las comprobaciones de duplicados y categorías. Habilitar después de la prueba de 10 SKU.</p>
                   <p><label><input type="checkbox" name="ccds_auto_media_enabled" value="1" <?php checked(get_option('ccds_auto_media_enabled','no'),'yes'); ?>> Importar y revisar automáticamente imágenes de borradores y publicados Deltron</label></p>
                   <p class="description">Desactivado por defecto. Tandas pequeñas reanudables, sujetas a WP-Cron y a la pausa general. Solo imágenes propias o espacios vacíos de productos vinculados; conserva las fotos manuales.</p><p><label><input type="checkbox" name="ccds_auto_alerts_enabled" value="1" <?php checked(get_option('ccds_auto_alerts_enabled','no'),'yes'); ?>> Avisar por correo al administrador ante fallos automáticos (máximo un aviso por tipo al día)</label></p></div>
              </details>
              <?php submit_button('Guardar preferencias', 'primary', 'submit', false); ?>
            </form>
          </section>
        </div>
        <section class="ccds-panel" id="ccds-preparation-panel">
           <div class="ccds-panel-title"><div><h2>Preparación de productos</h2><p>Trabaja únicamente con la captura completa activa. Las operaciones se ejecutan en lotes pequeños y tienen confirmación independiente.</p></div></div>
           <?php if (!$active): ?><div class="ccds-empty"><strong>Aún no hay un catálogo completo validado.</strong><p>La configuración puede prepararse antes de hacer una descarga real.</p></div>
           <?php else: ?>
             <?php $missing = ccds_catalog_missing_links((int)$active['id']); if ($missing): ?>
             <details><summary>Atención: productos vinculados que no aparecen en la nueva captura</summary>
               <div class="ccds-details-body"><p>Se muestran hasta 15 SKU. No se elimina ni se oculta nada automáticamente; revisa su situación comercial con Deltron.</p>
               <table class="widefat striped"><thead><tr><th>SKU Deltron</th><th>Producto WooCommerce</th></tr></thead><tbody>
               <?php foreach ($missing as $miss): ?><tr><td><code><?php echo esc_html($miss['deltron_sku']); ?></code></td><td><?php echo (int)$miss['wc_product_id']; ?></td></tr><?php endforeach; ?>
               </tbody></table></div>
             </details>
             <?php endif; ?>
             <div class="ccds-notice">Los posibles duplicados y las categorías sin equivalencia se retienen para revisión. Tras corregir los datos puedes devolver esos casos a la cola sin hacer otra consulta a Deltron. El código de estado recibido se conserva como dato informativo.</div>
            <div class="ccds-action-card" id="ccds-review-tools">
                <h3>Reevaluar candidatos retenidos</h3>
                <p>Vuelve a revisar los registros después de corregir categorías o posibles duplicados.</p>
            <?php ccds_catalog_manager_form_start('retry_review',(int)$active['id']); ?>
               <label><input type="checkbox" name="ccds_confirm_retry" value="1" required> Reevaluar únicamente filas en revisión sin ID de producto</label>
               <?php submit_button('Revisar de nuevo candidatos', 'secondary', 'submit', false); ?>
             </form>
            </div>


             <details class="ccds-action-card ccds-fold-tool" id="ccds-fiscal-tools"><summary>Clase fiscal de borradores Deltron</summary><div class="ccds-details-body">
                <p>Asigna IGV Deltron solo a borradores ocultos del plugin con vinculo verificado, clase estándar y sin precio guardado. Los nuevos borradores reciben esta clase cuando es compatible. No modifica impuestos generales, precios, inventario ni publicación.</p>
                <?php $ccds_tax_target = ccds_draft_tax_target(); ?>
                <?php if (is_wp_error($ccds_tax_target)): ?>
                    <div class="ccds-notice"><?php echo esc_html($ccds_tax_target->get_error_message()); ?></div>
                <?php else: ?>
                    <p><strong>Clase existente y compatible: IGV Deltron.</strong> Los datos se procesan localmente, sin consumo de API.</p>
                    <?php $ccds_tax_progress = ccds_draft_tax_progress((int)$active['id']); if (is_array($ccds_tax_progress)): ?>
                        <p>Candidatos recorridos: <strong><?php echo (int)$ccds_tax_progress['scanned']; ?> de <?php echo (int)$ccds_tax_progress['total']; ?></strong> (incluye omitidos y errores).</p>
                    <?php endif; ?>
                    <?php ccds_catalog_manager_form_start('draft_tax',(int)$active['id'],false); ?>
                    <label>Lote <select name="ccds_tax_count"><option value="10">10 productos</option><option value="25">25 productos</option><option value="50" selected>50 productos</option></select></label>
                    <p><label><input type="checkbox" name="ccds_confirm_draft_tax" value="1" required> Confirmar asignación fiscal exclusiva a borradores elegibles</label></p>
                    <p><label><input type="checkbox" name="ccds_tax_reset" value="1"> Reiniciar recorrido (revisar casos omitidos o errores)</label></p>
                    <?php submit_button('Asignar IGV Deltron por lote','secondary','submit',false); ?>
                    </form>
                <?php endif; ?>
             </div></details>
             <div class="ccds-actions">
               <?php ccds_catalog_manager_form_start('drafts', (int)$active['id']); ?>
                 <h3>Importar productos</h3>
                 <p class="description">Crea borradores para revisión manual.</p>
                <?php
                $draft_batch = (int) get_user_meta(
                    get_current_user_id(),
                    'ccds_manual_draft_batch',
                    true
                );

                if (!in_array(
                    $draft_batch,
                    array(5, 10, 25, 50),
                    true
                )) {
                    $draft_batch = 5;
                }
                ?>

                <label class="ccds-inline-label">

                    Lote

                    <select name="ccds_batch_count">

                        <?php foreach (array(5, 10, 25, 50) as $size): ?>

                            <option
                                value="<?php echo (int) $size; ?>"
                                <?php selected($draft_batch, $size); ?>
                            >
                                <?php echo (int) $size; ?> productos
                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>
                 <label class="ccds-inline-label"><input type="checkbox" name="ccds_confirm_drafts" value="1" required> Crear borradores ocultos, sin precios ni stock comercial</label>
                 <?php submit_button('Crear borradores revisables', 'secondary', 'submit', false); ?>
               </form>
               <?php ccds_catalog_manager_form_start('sync', (int)$active['id']); ?>
                 <h3>Actualizar productos aprobados</h3>
                 <p class="description">Aplica las reglas comerciales a productos vinculados.</p>
                 <label class="ccds-inline-label">Lote <select name="ccds_batch_count"><option value="5">5 productos</option><option value="10">10 productos</option></select></label>
                 <label class="ccds-inline-label"><input type="checkbox" name="ccds_confirm_sync" value="1" required> Actualizar solo productos activos y vinculados</label>
                 <?php submit_button('Sincronizar lote aprobado', 'secondary', 'submit', false); ?>
               </form>
             </div>
             <details class="ccds-action-card ccds-fold-tool" id="ccds-media-tools"><summary>Importar imágenes por lotes</summary><div class="ccds-details-body">
                <p>Descarga la foto principal y hasta cinco fotos adicionales de los borradores y productos publicados Deltron vinculados. Conserva las imágenes manuales y el avance entre lotes.</p>
                <?php ccds_catalog_manager_form_start('media_batch',(int)$active['id']); ?>
                <?php $media_progress=ccds_media_scan_progress((int)$active['id']); ?>
                <?php if (is_array($media_progress)): ?>
                    <div class="ccds-media-progress">
                        <label for="ccds-media-progress">Candidatos recorridos: <?php echo (int)$media_progress['scanned']; ?> de <?php echo (int)$media_progress['total']; ?></label>
                        <progress id="ccds-media-progress" value="<?php echo (int)$media_progress['scanned']; ?>" max="<?php echo max(1,(int)$media_progress['total']); ?>"></progress>
                    </div>
                <?php endif; ?>
                <p class="description">Hasta dos descargas nuevas por ejecución; los archivos existentes se verifican por contenido y se reutilizan si no cambiaron. Los recorridos incluyen productos omitidos y con incidencias, no solo fotos descargadas.</p>
                <label class="ccds-inline-label">Lote <select name="ccds_media_count"><option value="5">5 productos</option><option value="10">10 productos</option></select></label>
                <label><input type="checkbox" name="ccds_confirm_media" value="1" required> Confirmar importación y revisión de imágenes Deltron</label>
                <label><input type="checkbox" name="ccds_media_reset" value="1"> Reiniciar recorrido (para revisar omisiones o errores anteriores)</label>
                <?php submit_button('Procesar lote de imágenes','secondary','submit',false); ?>
                </form>
             </div></details>
            <div class="ccds-notice">
                <strong>Estados originales recibidos de Deltron</strong>

                <p>
                    Resumen informativo de los valores originales del catálogo guardado.
                    No se utiliza para autorizar borradores, consultar la API ni modificar productos.
                </p>

                <a class="button button-secondary" href="<?php
                    echo esc_url(add_query_arg(
                        array(
                            'page' => 'ccds-catalog-manager',
                            'ccds_status_audit' => '1'
                        ),
                        admin_url('admin.php')
                    ));
                ?>">
                    Analizar estados de la captura activa
                </a>
            </div>

            <?php if (
                isset($_GET['ccds_status_audit']) &&
                $_GET['ccds_status_audit'] === '1'
            ): ?>

            <?php
            global $wpdb;

            $ccds_tabla = ccds_catalog_items_table();

            $ccds_estados = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        CASE
                            WHEN JSON_VALID(record_json) = 0
                                THEN '(JSON inválido)'
                            ELSE COALESCE(
                                NULLIF(
                                    TRIM(
                                        JSON_UNQUOTE(
                                            JSON_EXTRACT(
                                                record_json,
                                                '$.status'
                                            )
                                        )
                                    ),
                                    ''
                                ),
                                '(sin estado)'
                            )
                        END AS estado,
                        COUNT(*) AS cantidad,
                        MIN(deltron_sku) AS sku_ejemplo
                    FROM {$ccds_tabla}
                    WHERE run_id = %d
                    GROUP BY estado
                    ORDER BY cantidad DESC",
                    (int) $active['id']
                ),
                ARRAY_A
            );

            $ccds_error_sql = $wpdb->last_error;
            $ccds_total_contado = 0;
            ?>

            <h3>
                Estados de la captura #<?php echo (int) $active['id']; ?>
            </h3>

            <?php if ($ccds_error_sql): ?>

                <p class="notice notice-error inline">
                    No se pudo ejecutar el diagnóstico local.
                </p>

            <?php else: ?>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Estado original</th>
                        <th>Cantidad</th>
                        <th>SKU de ejemplo</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($ccds_estados as $ccds_estado): ?>

                    <?php
                    $ccds_total_contado += (int) $ccds_estado['cantidad'];
                    ?>

                    <tr>
                        <td>
                            <code>
                                <?php echo esc_html($ccds_estado['estado']); ?>
                            </code>
                        </td>

                        <td>
                            <?php echo (int) $ccds_estado['cantidad']; ?>
                        </td>

                        <td>
                            <code>
                                <?php echo esc_html($ccds_estado['sku_ejemplo']); ?>
                            </code>
                        </td>
                    </tr>

                    <?php endforeach; ?>
                </tbody>
            </table>

            <p>
                <strong>Total analizado:</strong>

                <?php echo (int) $ccds_total_contado; ?>
                /

                <?php echo (int) $active['received_count']; ?>
                productos.
            </p>

            <?php
            $ccds_sku_referencia = 'PREPL15150-N';

            $ccds_json_referencia = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT record_json
                    FROM {$ccds_tabla}
                    WHERE run_id = %d
                    AND deltron_sku = %s
                    LIMIT 1",
                    (int) $active['id'],
                    $ccds_sku_referencia
                )
            );

            $ccds_item_referencia = $ccds_json_referencia
                ? json_decode($ccds_json_referencia, true)
                : null;
            ?>

            <?php if (is_array($ccds_item_referencia)): ?>

            <p>
                <strong>Estado almacenado de PREPL15150-N:</strong>

                <code>
                    <?php
                    echo esc_html(
                        wp_json_encode(
                            array(
                                'sku' => $ccds_item_referencia['sku'] ?? null,
                                'status' => $ccds_item_referencia['status'] ?? null
                            )
                        )
                    );
                    ?>
                </code>
            </p>

            <?php else: ?>

            <p>
                El SKU PREPL15150-N no aparece en esta captura.
                El resumen general sigue siendo válido.
            </p>

            <?php endif; ?>

            <?php endif; ?>

            <?php endif; ?>
            <details style="margin-top:18px;">
                <summary>Vista previa comercial (5 productos, solo lectura)</summary>
                <div class="ccds-details-body">
                    <p>
                        Los importes son orientativos. No se aprueban productos,
                        no se consultan APIs y no se guardan precios ni inventarios.
                    </p>

                    <?php
                    global $wpdb;

                    $ccds_preview_rows = $wpdb->get_results($wpdb->prepare(
                        'SELECT * FROM '.ccds_catalog_items_table().
                        ' WHERE run_id=%d AND wc_product_id>0 AND import_status IN (%s,%s,%s,%s) ORDER BY id ASC LIMIT 5',
                        (int) $active['id'],
                        'draft_created',
                        'linked',
                        'updated',
                        'unchanged'
                    ), ARRAY_A);

                    $ccds_preview_settings = get_option(
                        'ccds_commercial_settings',
                        array()
                    );

                    $ccds_preview_guard = ccds_catalog_commercial_snapshot_guard(
                        (int) $active['id']
                    );

                    $ccds_preview_paused = (
                        (int) get_option('ccds_sync_paused', 1) !== 0
                    );

                    ?>

                    <?php if ($ccds_preview_paused): ?>
                        <div class="notice notice-info inline"
                            style="margin:10px 0;padding:10px 12px;">
                            <p>
                                <strong>Sincronizacion pausada:</strong>
                                las actualizaciones comerciales estan desactivadas
                                por el administrador.
                            </p>
                        </div>
                    <?php endif; ?>

                    <?php if (is_wp_error($ccds_preview_guard)): ?>
                        <div class="notice notice-warning inline"
                            style="margin:10px 0;padding:10px 12px;">
                            <p>
                                <strong>Captura no apta para sincronizacion:</strong>
                                <?php echo esc_html(
                                    $ccds_preview_guard->get_error_message()
                                ); ?>
                            </p>

                            <p>
                                Los precios siguientes son solo orientativos.
                                No se pueden aplicar hasta resolver el bloqueo.
                            </p>
                        </div>
                    <?php endif; ?>

                    <div class="ccds-table-scroll">
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th>SKU</th>
                                    <th>Estado</th>
                                    <th>Precio actual (S/)</th>
                                    <th>Calculado sin IGV (S/)</th>
                                    <th>IGV WooCommerce (S/)</th>
                                    <th>Total con IGV (S/)</th>
                                    <th>Stock aplicable</th>
                                    <th>Controles</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ((array) $ccds_preview_rows as $preview_row): ?>
                                    <?php
                                    $preview_item = ccds_catalog_item_from_row($preview_row);

                                    if (!is_array($preview_item)) {
                                        continue;
                                    }

                                    $preview_id = (int) $preview_row['wc_product_id'];
                                    $preview_sku = (string) $preview_row['deltron_sku'];

                                    $preview_product = function_exists('wc_get_product')
                                        ? wc_get_product($preview_id)
                                        : false;

                                    $preview_approved = $preview_product
                                        && $preview_product->is_type('simple')
                                        && $preview_product->get_status() === 'publish'
                                        && ccds_inspect_product_identity(
                                            $preview_id,
                                            $preview_sku
                                        ) === 'matched';

                                    $preview_margin = ccds_resolve_product_margin(
                                        (string) $preview_id
                                    );

                                    $preview_calc = !empty($preview_margin['ok'])
                                        ? ccds_calculate_price_preview(
                                            $preview_item['price'] ?? null,
                                            $ccds_preview_settings,
                                            ($preview_margin['origin'] ?? '') === 'categoria' ? $preview_margin['rule'] : null,
                                            ($preview_margin['origin'] ?? '') === 'producto' ? $preview_margin['rule'] : null,
                                            ($preview_margin['origin'] ?? '') === 'marca' ? $preview_margin['rule'] : null
                                        )
                                        : array('ok' => false);

                                    $ccds_tax_amount = null;
                                    $ccds_tax_total = null;

                                    if (
                                        $preview_product
                                        && !empty($preview_calc['ok'])
                                        && $preview_product->get_tax_status('edit') === 'taxable'
                                        && function_exists('ccds_api_tax_matches_simulator_policy')
                                        && ccds_api_tax_matches_simulator_policy(
                                            $preview_product->get_tax_class('edit')
                                        )
                                        && class_exists('WC_Tax')
                                    ) {
                                        $ccds_rates = WC_Tax::get_base_tax_rates(
                                            $preview_product->get_tax_class('edit')
                                        );

                                        if (is_array($ccds_rates) && !empty($ccds_rates)) {
                                            $ccds_net = (float) $preview_calc['net'];

                                            $ccds_tax_lines = WC_Tax::calc_tax(
                                                $ccds_net,
                                                $ccds_rates,
                                                false
                                            );

                                            if (is_array($ccds_tax_lines)) {
                                                $ccds_tax_amount = round(
                                                    array_sum($ccds_tax_lines),
                                                    2
                                                );

                                                $ccds_tax_total = round(
                                                    $ccds_net + $ccds_tax_amount,
                                                    2
                                                );
                                            }
                                        }
                                    }                                        

                                    $preview_stock_info = ccds_catalog_stock_diagnostic(
                                        $preview_item
                                    );

                                    $preview_stock = $preview_stock_info['quantity'];
                                    $preview_flags = array();
                                    if ($preview_product) {
                                        if (
                                            $preview_product->get_meta(
                                                '_ccds_keep_manual_price', true
                                            ) === 'yes'
                                        ) {
                                            $preview_flags[] = 'Precio protegido manualmente';
                                        }

                                        if (
                                            $preview_product->get_meta(
                                                '_ccds_keep_manual_stock', true
                                            ) === 'yes'
                                        ) {
                                            $preview_flags[] = 'Inventario protegido manualmente';
                                        }
                                    }                                    

                                    if (!$preview_approved) {
                                        $preview_flags[] = 'Sin aprobación';
                                    }

                                    if (get_option('ccds_live_price_updates') !== 'yes') {
                                        $preview_flags[] = 'Precio desactivado';
                                    }

                                    if (
                                        !function_exists('ccds_api_tax_matches_simulator_policy')
                                        || !$preview_product
                                        || $preview_product->get_tax_status('edit') !== 'taxable'
                                        || !ccds_api_tax_matches_simulator_policy(
                                            $preview_product->get_tax_class('edit')
                                        )
                                    ) {
                                        $tax_problem = 'No coincide con la politica fiscal del simulador';

                                        if (
                                            !function_exists('get_woocommerce_currency')
                                            || get_woocommerce_currency() !== 'PEN'
                                        ) {
                                            $tax_problem = 'La moneda de WooCommerce debe ser PEN';

                                        } elseif (
                                            !function_exists('wc_tax_enabled')
                                            || !wc_tax_enabled()
                                        ) {
                                            $tax_problem = 'Los impuestos de WooCommerce estan desactivados';

                                        } elseif (
                                            get_option('woocommerce_prices_include_tax', 'no') !== 'no'
                                        ) {
                                            $tax_problem = 'WooCommerce recibe precios con impuestos incluidos';

                                        } elseif (!class_exists('WC_Tax')) {
                                            $tax_problem = 'Motor fiscal de WooCommerce no disponible';

                                        } else {
                                            $rates = WC_Tax::get_base_tax_rates(
                                                $preview_product
                                                    ? $preview_product->get_tax_class('edit')
                                                    : ''
                                            );

                                            if (empty($rates) || !is_array($rates)) {
                                                $tax_problem = 'No existe una tasa fiscal base configurada';

                                            } else {
                                                $configured_igv = $ccds_preview_settings['igv'] ?? null;

                                                if (!is_numeric($configured_igv)) {
                                                    $tax_problem = 'IGV comercial no valido';

                                                } else {
                                                    $tax_values = WC_Tax::calc_tax(100, $rates, false);

                                                    if (
                                                        !is_array($tax_values)
                                                        || abs(
                                                            round(array_sum($tax_values), 2)
                                                            - (float) $configured_igv
                                                        ) > 0.02
                                                    ) {
                                                        $tax_problem = 'La tasa base no coincide con el IGV configurado';
                                                    }
                                                }
                                            }
                                        }

                                        $preview_flags[] = 'Fiscalidad: ' . $tax_problem;
                                    }

                                    if (empty($preview_calc['ok'])) {
                                        $preview_flags[] = 'Cálculo no válido';
                                    }

                                    if (
                                        $preview_product
                                        && !empty($preview_calc['ok'])
                                    ) {
                                        $old_price = (string) $preview_product->get_regular_price('edit');

                                        if ($old_price !== '' && is_numeric($old_price) && (float) $old_price > 0) {
                                            $limit = max(
                                                1,
                                                min(100, (float) get_option('ccds_live_price_threshold', 20))
                                            );

                                            if (function_exists('ccds_review_price_change')) {
                                                $price_review = ccds_review_price_change(
                                                    $old_price,
                                                    (string) $preview_calc['net'],
                                                    $limit
                                                );

                                                if (($price_review['status'] ?? '') !== 'normal') {
                                                    $preview_flags[] =
                                                        'Variacion de precio requiere revision (umbral '
                                                        . $limit . '%)';
                                                }
                                            } else {
                                                $preview_flags[] = 'Control de variacion no disponible';
                                            }
                                        }
                                    }

                                    if ($preview_stock === null) {
                                        $preview_flags[] = 'Stock: ' . $preview_stock_info['message'];
                                    }
                                    ?>

                                    <tr>
                                        <td>
                                            <code><?php echo esc_html($preview_sku); ?></code>
                                        </td>
                                        <td>
                                            <?php echo esc_html($preview_row['import_status']); ?>
                                        </td>
                                        <td>
                                            <?php
                                            echo $preview_product
                                                ? esc_html($preview_product->get_regular_price('edit') ?: '—')
                                                : '—';
                                            ?>
                                        </td>
                                        <td>
                                            <?php
                                            echo !empty($preview_calc['ok'])
                                                ? esc_html(number_format_i18n((float) $preview_calc['net'], 2))
                                                : '—';
                                            ?>
                                        </td>

                                        <td>
                                            <?php echo $ccds_tax_amount !== null
                                                ? esc_html(number_format_i18n($ccds_tax_amount, 2))
                                                : '—'; ?>
                                        </td>

                                        <td>
                                            <?php echo $ccds_tax_total !== null
                                                ? esc_html(number_format_i18n($ccds_tax_total, 2))
                                                : '—'; ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo $preview_stock === null
                                                ? '—'
                                                : (int) $preview_stock;
                                            ?>
                                        </td>
                                        <td>
                                            <?php echo esc_html(
                                                $preview_flags
                                                    ? implode('; ', $preview_flags)
                                                    : 'Sin bloqueos detectados por esta vista previa'
                                            ); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (!$ccds_preview_rows): ?>
                                    <tr>
                                        <td colspan="8">
                                            No hay borradores o vinculaciones para previsualizar.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
            <details open>
                <summary>Ver productos recibidos (página <?php echo (int) $page; ?>)</summary>

                <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>"
                    style="margin:15px 0;">
                    <input type="hidden" name="page" value="ccds-catalog-manager">

                    <input type="text"
                        name="ccds_search_sku"
                        value="<?php echo esc_attr($ccds_search_sku); ?>"
                        placeholder="Buscar SKU Deltron"
                        maxlength="191"
                        style="min-width:280px;">

                    <button type="submit" class="button button-primary">
                        Buscar SKU
                    </button>

                    <a class="button"
                    href="<?php echo esc_url(admin_url('admin.php?page=ccds-catalog-manager')); ?>">
                        Ver todos
                    </a>
                </form>

                <div class="ccds-details-body">
                    <div class="ccds-table-scroll">
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th>SKU Deltron</th>
                                    <th>Producto</th>
                                    <th>Estado API</th>
                                    <th>Costo Deltron (USD sin IGV)</th>
                                    <th>WooCommerce</th>
                                    <th>Procesamiento</th>
                                    <th>Imagen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row) : ?>
                                    <?php
                                    $item = ccds_catalog_item_from_row($row);
                                    if (!$item) {
                                        continue;
                                    }
                                    ?>
                                    <tr>
                                        <td><code><?php echo esc_html($row['deltron_sku']); ?></code></td>
                                        <td>
                                            <strong>
                                                <?php echo esc_html($item['name'] ?? ''); ?>
                                            </strong>

                                            <details style="margin-top:6px;">
                                                <summary style="cursor:pointer;">
                                                    Revisar producto
                                                </summary>

                                                <div style="padding:8px 0; line-height:1.7;">
                                                    <?php
                                                    $ccds_review_fields = array(
                                                        'SKU Deltron'     => $item['sku'] ?? '',
                                                        'Marca'           => $item['brand_name'] ?? '',
                                                        'Numero de parte' => $item['part_number'] ?? '',
                                                        'Categoria'       => $item['category_name'] ?? '',
                                                        'ID categoria'    => $item['category_id'] ?? '',
                                                        'Estado API'      => $item['status'] ?? '',
                                                        'Costo Deltron USD sin IGV' => $item['price'] ?? ''
                                                    );

                                                    foreach ($ccds_review_fields as $label => $value) :
                                                        $value = is_scalar($value)
                                                            ? trim((string) $value)
                                                            : '';
                                                    ?>
                                                        <div>
                                                            <strong><?php echo esc_html($label); ?>:</strong>
                                                            <?php echo esc_html(
                                                                $value !== '' ? $value : 'No informado'
                                                            ); ?>
                                                        </div>
                                                    <?php endforeach; ?>

                                                    <hr>

                                                    <?php
                                                    $ccds_brand_name = sanitize_text_field(
                                                        (string) ($item['brand_name'] ?? '')
                                                    );

                                                    $ccds_part_number = sanitize_text_field(
                                                        (string) ($item['part_number'] ?? '')
                                                    );

                                                    $ccds_brand_status = 'Marca no informada';
                                                    $ccds_brand_color = '#646970';

                                                    if ($ccds_brand_name !== '') {
                                                        if (!taxonomy_exists('product_brand')) {
                                                            $ccds_brand_status = 'Taxonomia de marcas no disponible';
                                                        } else {
                                                            static $ccds_brand_cache = array();

                                                            $ccds_brand_key = strtolower(trim($ccds_brand_name));

                                                            if (!array_key_exists($ccds_brand_key, $ccds_brand_cache)) {
                                                                $ccds_brand_cache[$ccds_brand_key] =
                                                                    ccds_catalog_resolve_brand($ccds_brand_name);
                                                            }

                                                            $ccds_resolved_id = $ccds_brand_cache[$ccds_brand_key];

                                                            $ccds_mappings = get_option(
                                                                'ccds_deltron_brand_mappings',
                                                                array()
                                                            );

                                                            $ccds_has_mapping = is_array($ccds_mappings)
                                                                && array_key_exists($ccds_brand_key, $ccds_mappings);

                                                            if ($ccds_resolved_id > 0) {
                                                                $ccds_resolved_term = get_term(
                                                                    $ccds_resolved_id,
                                                                    'product_brand'
                                                                );

                                                                if ($ccds_resolved_term && !is_wp_error($ccds_resolved_term)) {
                                                                    $ccds_brand_status = $ccds_has_mapping
                                                                        ? 'Equivalencia manual: ' . $ccds_resolved_term->name
                                                                        : 'Coincidencia exacta: ' . $ccds_resolved_term->name;

                                                                    $ccds_brand_color = '#008a20';
                                                                } else {
                                                                    $ccds_brand_status = 'Marca de destino no disponible';
                                                                    $ccds_brand_color = '#996800';
                                                                }
                                                            } elseif ($ccds_has_mapping) {
                                                                $ccds_brand_status = 'Equivalencia registrada no valida';
                                                                $ccds_brand_color = '#996800';
                                                            } else {
                                                                $ccds_brand_status = 'Marca sin coincidencia';
                                                                $ccds_brand_color = '#996800';
                                                            }
                                                        }
                                                    }
                                                    ?>

                                                    <strong>Validacion de marca y numero de parte:</strong>

                                                    <div>
                                                        <strong>Marca:</strong>
                                                        <?php echo esc_html(
                                                            $ccds_brand_name !== ''
                                                                ? $ccds_brand_name
                                                                : 'No informada'
                                                        ); ?>
                                                    </div>

                                                    <div style="color:<?php echo esc_attr($ccds_brand_color); ?>;">
                                                        <?php echo esc_html($ccds_brand_status); ?>
                                                    </div>

                                                    <div>
                                                        <strong>Numero de parte:</strong>

                                                        <?php if ($ccds_part_number !== '') : ?>

                                                            <code><?php echo esc_html($ccds_part_number); ?></code>

                                                            <span style="color:#008a20;">
                                                                Informado
                                                            </span>

                                                        <?php else : ?>

                                                            <span style="color:#996800;">
                                                                No informado por Deltron
                                                            </span>

                                                        <?php endif; ?>
                                                    </div>

                                                    <hr>

                                                    <strong>Descripcion corta:</strong>
                                                    <div>
                                                        <?php echo esc_html(
                                                            wp_strip_all_tags(
                                                                ccds_catalog_clean_description(
                                                                    $item['description_small'] ?? ''
                                                                )
                                                            ) ?: 'No informada'
                                                        ); ?>
                                                    </div>

                                                    <br>

                                                    <strong>Descripcion larga:</strong>
                                                    <div style="white-space:pre-wrap;">
                                                        <?php echo esc_html(
                                                            wp_strip_all_tags(
                                                                ccds_catalog_clean_description(
                                                                    $item['description_large'] ?? ''
                                                                )
                                                            ) ?: 'No informada'
                                                        ); ?>
                                                    </div>

                                                    <hr>

                                                    <strong>ID WooCommerce:</strong>
                                                    <?php echo (int) $row['wc_product_id']
                                                        ? (int) $row['wc_product_id']
                                                        : 'Sin vincular'; ?>

                                                    <div>
                                                        <strong>Procesamiento:</strong>
                                                        <?php echo esc_html($row['import_status']); ?>
                                                    </div>

                                                    <p>
                                                        <small>
                                                            Datos de la captura almacenada de Deltron.
                                                            Revision de solo lectura.
                                                        </small>
                                                    </p>
                                                </div>
                                            </details>
                                        </td>
                                        <td><?php echo esc_html($item['status'] ?? 'Sin informar'); ?></td>
                                        <td>
                                            <?php
                                            echo isset($item['price']) && is_numeric($item['price'])
                                                ? esc_html(number_format_i18n((float) $item['price'], 2))
                                                : '—';
                                            ?>
                                        </td>
                                        <td>
                                            <?php if ((int) $row['wc_product_id']) : ?>

                                                <a href="<?php echo esc_url(
                                                    get_edit_post_link(
                                                        (int) $row['wc_product_id']
                                                    )
                                                ); ?>">
                                                    <?php echo (int) $row['wc_product_id']; ?>
                                                </a>
                                                <?php if (function_exists('ccds_full_render_woo_prices')) ccds_full_render_woo_prices((int)$row['wc_product_id']); ?>

                                                <div style="margin-top:8px;">

                                                    <a class="button button-small"
                                                    href="<?php echo esc_url(
                                                        add_query_arg(
                                                            array(
                                                                'page' => 'ccds-api-connection',
                                                                'ccds_daily_product_id' =>
                                                                    (int) $row['wc_product_id'],
                                                                'ccds_daily_sku' =>
                                                                    $row['deltron_sku'],
                                                                'ccds_daily_preview' => '1'
                                                            ),
                                                            admin_url('admin.php')
                                                        ) . '#ccds-daily-preview'
                                                    ); ?>">

                                                        Ver datos comerciales

                                                    </a>

                                                </div>

                                            <?php else : ?>

                                                —

                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo esc_html($row['import_status']); ?>
                                            <?php if ($row['last_note']) : ?>
                                                <details>
                                                    <summary>Detalle</summary>
                                                    <small><?php echo esc_html($row['last_note']); ?></small>
                                                </details>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $image_info = ccds_catalog_main_image_info($item);

                                            $image_labels = array(
                                                'invalid_item'     => 'Datos no válidos',
                                                'no_image'         => 'Sin imagen',
                                                'placeholder'      => 'Imagen genérica',
                                                'invalid_protocol' => 'Protocolo no permitido',
                                                'invalid_host'     => 'Dominio no permitido',
                                                'invalid_format'   => 'Formato no permitido',
                                                'invalid_url'      => 'URL no válida',
                                                'available'        => 'Imagen disponible'
                                            );

                                            $image_status = $image_info['status'];
                                            ?>

                                            <?php if ($image_status === 'available') : ?>

                                                <span style="color:#008a20;">
                                                    Imagen disponible
                                                </span>

                                                <?php if ((int) $row['wc_product_id']) : ?>

                                                    <?php ccds_catalog_manager_form_start('image', (int) $active['id']); ?>
                                                        <input type="hidden" name="ccds_item_id" value="<?php echo (int) $row['id']; ?>">
                                                        <button type="submit" class="button button-small">Importar foto</button>
                                                    </form>
                                                    <?php if (ccds_catalog_gallery_urls($item)): ?>
                                                        <?php ccds_catalog_manager_form_start('gallery', (int)$active['id']); ?>
                                                        <input type="hidden" name="ccds_item_id" value="<?php echo (int)$row['id']; ?>">
                                                        <button type="submit" class="button button-small">Importar galeria</button>
                                                        </form>
                                                    <?php endif; ?>

                                                <?php else : ?>

                                                    <div>
                                                        <small>Requiere borrador</small>
                                                    </div>

                                                <?php endif; ?>

                                            <?php else : ?>

                                                <span style="color:#646970;">
                                                    <?php echo esc_html(
                                                        $image_labels[$image_status] ?? 'No disponible'
                                                    ); ?>
                                                </span>

                                                <?php if ($image_status === 'invalid_host') : ?>
                                                    <div style="margin-top:4px;">
                                                        <small>Dominio detectado:</small>
                                                        <br>
                                                        <code style="overflow-wrap:anywhere;">
                                                            <?php echo esc_html(
                                                                $image_info['host'] ?? 'Desconocido'
                                                            ); ?>
                                                        </code>
                                                    </div>
                                                <?php endif; ?>

                                            <?php endif; ?>

                                        <?php
                                        $ccds_img_data = is_array($item['images'] ?? null)
                                            ? $item['images']
                                            : array();

                                        $ccds_listing = is_string($ccds_img_data['image_listado'] ?? null)
                                            ? trim($ccds_img_data['image_listado'])
                                            : '';

                                        $ccds_carousel = is_array($ccds_img_data['images_carrusel'] ?? null)
                                            ? $ccds_img_data['images_carrusel']
                                            : array();
                                        ?>

                                        <details style="margin-top:8px;">
                                            <summary>Diagnostico de imagenes</summary>

                                            <div>
                                                <strong>Imagen listado:</strong>
                                                <code><?php
                                                    echo esc_html(
                                                        $ccds_listing !== ''
                                                            ? (string) wp_parse_url($ccds_listing, PHP_URL_PATH)
                                                            : 'No informada'
                                                    );
                                                ?></code>
                                            </div>

                                            <div>
                                                <strong>Imagenes en carrusel:</strong>
                                                <?php echo (int) count($ccds_carousel); ?>
                                            </div>

                                            <?php foreach (array_slice($ccds_carousel, 0, 8) as $ccds_img_entry) : ?>
                                                <?php
                                                $ccds_img_url = is_array($ccds_img_entry)
                                                    && is_string($ccds_img_entry['url'] ?? null)
                                                    ? trim($ccds_img_entry['url'])
                                                    : '';

                                                $ccds_img_path = $ccds_img_url !== ''
                                                    ? (string) wp_parse_url($ccds_img_url, PHP_URL_PATH)
                                                    : 'Sin URL';

                                                $ccds_is_main = is_array($ccds_img_entry)
                                                    && !empty($ccds_img_entry['is_main']);
                                                ?>

                                                <div style="margin-top:5px;">
                                                    <strong>Principal:</strong>
                                                    <?php echo $ccds_is_main ? 'Si' : 'No'; ?>

                                                    <code style="overflow-wrap:anywhere;">
                                                        <?php echo esc_html($ccds_img_path); ?>
                                                    </code>
                                                </div>
                                            <?php endforeach; ?>
                                        </details>

                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$rows) : ?>
                                    <tr><td colspan="7">No hay filas para esta página.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($ccds_search_sku === '') : ?>
                        <div class="ccds-pagination">
                            <?php if ($page > 1) : ?>
                                <a class="button" href="<?php
                                    echo esc_url(add_query_arg(
                                        array(
                                            'page' => 'ccds-catalog-manager',
                                            'ccds_catalog_page' => $page - 1
                                        ),
                                        admin_url('admin.php')
                                    ));
                                ?>">Anterior</a>
                            <?php endif; ?>

                            <?php if ($page * 25 < (int) $active['received_count']) : ?>
                                <a class="button" href="<?php
                                    echo esc_url(add_query_arg(
                                        array(
                                            'page' => 'ccds-catalog-manager',
                                            'ccds_catalog_page' => $page + 1
                                        ),
                                        admin_url('admin.php')
                                    ));
                                ?>">Siguiente</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
           <?php endif; ?>
        </section>
        <p class="ccds-disclaimer">Los productos ajenos a Deltron y los borradores no aprobados permanecen protegidos. No se hacen compras en Deltron ni se eliminan productos automáticamente.</p>
    </div>
    <?php
}
