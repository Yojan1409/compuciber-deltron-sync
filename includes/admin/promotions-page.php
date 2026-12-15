<?php
/** Panel de promociones en Conexion API. No modifica productos. */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/promotion-review-view.php';
require_once dirname(__DIR__) . '/pricing/promotion-lifecycle.php';
require_once __DIR__ . '/promotion-evidence-view.php';
require_once dirname(__DIR__) . '/pricing/promotion-executor.php';
require_once __DIR__ . '/promotion-daily-view.php';

add_action('admin_post_ccds_promo_probe', function () {
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.'); }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Metodo no permitido.'); }
    check_admin_referer('ccds_promo_probe', 'ccds_promo_nonce');
    $mode = is_string($_POST['promo_mode'] ?? null) ? wp_unslash($_POST['promo_mode']) : '';
    $id = is_string($_POST['promo_id'] ?? null) ? wp_unslash($_POST['promo_id']) : '';
    $sku = array_key_exists('promo_sku', $_POST)
        ? (is_string($_POST['promo_sku']) ? wp_unslash($_POST['promo_sku']) : null)
        : '';
    $result = ccds_promo_probe($mode, $id, $sku);
    $feedback = is_wp_error($result)
        ? array('error' => $result->get_error_message())
        : array('result' => $result);
    if (!is_wp_error($result) && $mode === 'detail' && function_exists('ccds_explorer_cache_detail')) {
        ccds_explorer_cache_detail($result['detail_diagnostic']['detail'] ?? null);
    }
    if (!is_wp_error($result) && $mode === 'list') {
        set_transient('ccds_promo_sample_' . get_current_user_id(), $result['sample'] ?? array(), 3600);
    }
    set_transient('ccds_promo_feedback_' . get_current_user_id(), $feedback, 300);
    wp_safe_redirect(add_query_arg(array('page' => 'ccds-api-connection', 'ccds_promo_done' => '1'), admin_url('admin.php')));
    exit;
});

function ccds_api_render_promo_review() {
    if (!current_user_can('manage_options')) { return; }
    $review = ($_GET['ccds_promo_review'] ?? '') === '1';
    $feedback = false;
    $cached_sample = get_transient('ccds_promo_sample_' . get_current_user_id());
    if (($_GET['ccds_promo_done'] ?? '') === '1') {
        $key = 'ccds_promo_feedback_' . get_current_user_id();
        $feedback = get_transient($key);
        delete_transient($key);
    }
    ?>
    <div class="card ccds-api-card" id="ccds-api-promo-review">
        <h2>Revision de promociones Deltron</h2><p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ccds-commercial-explorer')); ?>">Abrir explorador comercial — todos los productos y campañas</a></p>
        <details<?php if ($review) { echo ' open'; } ?>><summary>Resumen de promociones guardadas</summary><div class="ccds-details-body">
        <p>Identifica precios promocionales de la captura comercial vigente. Esta revision no consulta la API ni modifica WooCommerce.</p>
        <form id="ccds-promo-review-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="ccds-api-connection">
            <input type="hidden" name="ccds_promo_review" value="1">
            <?php submit_button('Revisar promociones guardadas', 'secondary', 'submit', false); ?>
        </form>
        <?php if ($review): ?>
            <?php $summary = ccds_start_day_promo_summary(); ?>
            <?php if (is_wp_error($summary)): ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html($summary->get_error_message()); ?></p></div>
            <?php else: ?>
                <p>Captura #<?php echo (int) $summary['run_id']; ?> — <?php echo esc_html($summary['source_date']); ?></p>
                <table class="widefat striped"><tbody>
                    <tr><th scope="row">Registros revisados</th><td><?php echo (int) $summary['total']; ?></td></tr>
                    <tr><th scope="row">Precios promocionales candidatos</th><td><?php echo (int) $summary['counts']['candidate']; ?></td></tr>
                    <tr><th scope="row">Sin promocion informada</th><td><?php echo (int) $summary['counts']['absent']; ?></td></tr>
                    <tr><th scope="row">Precios promocionales no utilizables</th><td><?php echo (int) $summary['counts']['invalid']; ?></td></tr>
                </tbody></table>
                <p><a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=ccds-commercial-explorer&ex_scope=promo')); ?>">Ver todas las campañas y filtrar en el Explorador comercial</a></p>
                <p class="description">Precios originales del proveedor. Pendientes de verificar condiciones, vigencia y autorizacion comercial.</p>
            <?php endif; ?>
        <?php endif; ?>
        </div></details>
        <details<?php if (isset($_GET['ccds_reconcile_sku'])) { echo ' open'; } ?>><summary>Diagnóstico técnico: conciliación por SKU</summary><div class="ccds-details-body">
        <p>Compara la captura comercial vigente y el catalogo local. No consume API, no guarda precios ni modifica productos.</p>
        <form id="ccds-promo-reconcile-form" class="ccds-stacked-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="ccds-api-connection">
            <label>SKU interno Deltron <input name="ccds_reconcile_sku" required maxlength="120" autocomplete="off" value="<?php echo esc_attr(is_string($_GET['ccds_reconcile_sku'] ?? null) ? wp_unslash($_GET['ccds_reconcile_sku']) : ''); ?>"></label>
            <?php submit_button('Conciliar datos guardados', 'secondary', 'submit', false); ?>
        </form>
        <?php if (isset($_GET['ccds_reconcile_sku'])):
            $sku_local = is_string($_GET['ccds_reconcile_sku']) ? wp_unslash($_GET['ccds_reconcile_sku']) : '';
            if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku_local)) { echo '<p>SKU no valido.</p>'; }
            else {
                $ready_local = ccds_start_day_get_ready_item($sku_local);
                if (is_wp_error($ready_local)) { echo '<p>No hay captura comercial vigente verificable para este SKU.</p>'; }
                else {
                    $catalog_local = ccds_promo_review_catalog($sku_local);
                    echo '<p>Captura comercial #'.(int)$ready_local['run_id'].' — '.esc_html($ready_local['source_date']).' | Catalogo #'.(int)($catalog_local['run_id'] ?? 0).'</p>';
                    $item_local = $ready_local['item'];
                    echo '<p>Precio regular: '.esc_html(is_numeric($item_local['price'] ?? null) ? number_format_i18n((float)$item_local['price'],2) : 'No informado').' USD. Precio promocional general: '.esc_html(is_numeric($item_local['price_promo'] ?? null) ? number_format_i18n((float)$item_local['price_promo'],2) : 'No informado').' USD.</p>';
                    ccds_render_promo_reconciliation(ccds_promo_reconcile($item_local['price'] ?? null, $item_local['price_promo'] ?? null, $catalog_local));
                }
            }
        endif; ?>
        </div></details>
        <details<?php if (($_GET['ccds_promo_lifecycle'] ?? '') === '1') { echo ' open'; } ?>><summary>Gestión segura de ofertas — ensayo local</summary><div class="ccds-details-body">
        <p>Simula el ciclo de vida con casos ficticios. No consulta Deltron, no guarda cambios ni crea, modifica o retira ofertas reales. La ejecucion permanece deshabilitada.</p>
        <form id="ccds-promo-lifecycle-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="ccds-api-connection">
            <input type="hidden" name="ccds_promo_lifecycle" value="1">
            <?php submit_button('Simular gestion de ofertas', 'secondary', 'submit', false); ?>
        </form>
        <?php if (($_GET['ccds_promo_lifecycle'] ?? '') === '1'): ?>
            <?php $lifecycle_labels = array('apply'=>'Aplicaria (simulado)', 'keep'=>'Conservaria (simulado)', 'withdraw'=>'Retiraria (simulado)', 'hold'=>'Retenida / conservar sin cambios'); ?>
            <table class="widefat striped"><thead><tr><th>Escenario ficticio</th><th>Decision prevista</th><th>Motivo</th></tr></thead><tbody>
                <?php foreach (ccds_promo_lifecycle_examples() as $name=>$row): ?>
                    <tr><td><?php echo esc_html($name); ?></td><td><?php echo esc_html($lifecycle_labels[$row['action']]); ?></td><td><?php echo esc_html($row['reason']); ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>
            <p><strong>0 escrituras. 0 consultas API. Ninguna oferta autorizada.</strong></p>
        <?php endif; ?>
        </div></details>
        <details<?php if (is_array($feedback)) { echo ' open'; } ?>><summary>Consultar estructura de promociones en Deltron</summary><div class="ccds-details-body">
        <p>Consultas reales de solo lectura. Consumen cuota de los endpoints de promociones y pueden requerir renovar el token. No descargan catalogo ni inicio del dia. No activan ofertas. Disponibles de forma manual incluso con la sincronizacion pausada.</p>
        <form class="ccds-stacked-form" id="ccds-promo-list-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ccds_promo_probe">
            <input type="hidden" name="promo_mode" value="list">
            <?php wp_nonce_field('ccds_promo_probe', 'ccds_promo_nonce'); ?>
            <p><label for="ccds-promo-sku">SKU Deltron (opcional):</label>
                <input id="ccds-promo-sku" name="promo_sku" type="text" maxlength="120" autocomplete="off" value="<?php echo esc_attr($feedback['result']['requested_sku'] ?? ''); ?>"></p>
            <p class="description">Deja vacio para consultar todas las promociones o indica un SKU para filtrar por producto principal.</p>
            <?php submit_button('Consultar listado de promociones', 'secondary', 'submit', false); ?>
        </form>
        <form class="ccds-stacked-form" id="ccds-promo-detail-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ccds_promo_probe">
            <input type="hidden" name="promo_mode" value="detail">
            <?php wp_nonce_field('ccds_promo_probe', 'ccds_promo_nonce'); ?>
            <p><label for="ccds-promo-id">ID de promocion confirmado en Deltron:</label>
            <input id="ccds-promo-id" name="promo_id" type="text" required maxlength="80" autocomplete="off" list="ccds-promo-ids"></p>
            <datalist id="ccds-promo-ids">
                <?php foreach (is_array($cached_sample) ? $cached_sample : array() as $row): ?>
                    <option value="<?php echo esc_attr($row['id']); ?>"><?php echo esc_html($row['sku']); ?></option>
                <?php endforeach; ?>
            </datalist>
            <?php submit_button('Consultar detalle de promocion', 'secondary', 'submit', false); ?>
        </form>
        <?php if (is_array($feedback)): ?>
            <?php if (isset($feedback['error'])): ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html($feedback['error']); ?></p></div>
            <?php elseif (isset($feedback['result'])): ?>
                <div class="notice notice-info inline"><p>HTTP <?php echo (int) $feedback['result']['http']; ?>. Estructura JSON recibida (<?php echo (int) $feedback['result']['bytes']; ?> bytes). No implica validacion comercial.</p></div>
                <details><summary>Ver estructura JSON (diagnóstico técnico)</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html(wp_json_encode($feedback['result']['shape'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></details>
                <?php if ($feedback['result']['endpoint'] === 'promotions'): ?>

                    <?php $diagnostic = $feedback['result']['list_diagnostic'] ?? array(); ?>

                    <?php if ($diagnostic): ?>

                        <p>
                            Estado informado por Deltron:
                            <code><?php echo esc_html(
                                wp_json_encode($diagnostic['status'])
                            ); ?></code>
                        </p>

                        <p>
                            Registros con ID de formato compatible:
                            <?php echo (int) $diagnostic['valid_ids']; ?>
                            de
                            <?php echo (int) $diagnostic['rows']; ?>.
                        </p>

                    <?php endif; ?>
                    <h4>Muestra de IDs de promociones</h4>

                    <?php if (!empty($feedback['result']['sample'])): ?>

                        <table class="widefat striped">

                            <thead>
                                <tr>
                                    <th>ID de promocion</th>
                                    <th>SKU de ejemplo</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($feedback['result']['sample'] as $row): ?>

                                    <tr>
                                        <td><?php echo esc_html($row['id']); ?></td>
                                        <td><?php echo esc_html($row['sku']); ?></td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                        <p class="description">
                            Hasta 20 IDs distintos. Copia uno para
                            consultar su detalle. No implica vigencia
                            ni autorizacion comercial.
                        </p>

                    <?php else: ?>

                        <p>
                            No se encontraron IDs compatibles
                            con todos los filtros de la muestra.
                        </p>

                        <?php if (!empty($diagnostic['ids'])): ?>

                            <p>
                                IDs originales observados
                                (solo diagnostico; no consultar aun):
                            </p>

                            <pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html(
                                wp_json_encode(
                                    $diagnostic['ids'],
                                    JSON_PRETTY_PRINT
                                    | JSON_UNESCAPED_UNICODE
                                )
                            ); ?></pre>

                        <?php endif; ?>

                    <?php endif; ?>

                <?php endif; ?>

                <?php if ($feedback['result']['endpoint'] === 'promotion_detail'): ?>

                    <?php $diagnostic = $feedback['result']['detail_diagnostic'] ?? array(); ?>

                    <?php if (isset($diagnostic['error'])): ?>

                        <div class="notice notice-warning inline">
                            <p><?php echo esc_html($diagnostic['error']); ?></p>
                        </div>

                    <?php elseif (isset($diagnostic['detail'])): ?>

                        <h4>Detalle comercial informado por Deltron</h4>

                        <p>
                            Estado informado por Deltron:
                            <code><?php echo esc_html($diagnostic['status']); ?></code>
                        </p>

                        <details>

                            <summary>Ver valores comerciales (solo lectura)</summary>

                            <pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?php echo esc_html(
                                wp_json_encode(
                                    $diagnostic['detail'],
                                    JSON_PRETTY_PRINT
                                    | JSON_UNESCAPED_UNICODE
                                    | JSON_PRESERVE_ZERO_FRACTION
                                )
                            ); ?></pre>

                        </details>

                        <p class="description">
                            Valores originales, sin conversion ni aplicacion de ofertas.
                            Null indica un valor ausente o incompatible.
                            Hasta 50 registros por lista; el total se informa por separado.
                        </p>
                        <?php ccds_render_promo_local_review($diagnostic['detail'], null, true); ?>

                    <?php endif; ?>

                <?php endif; ?>

                <p class="description">
                    El diagnostico de estructura omite los demas valores.
                </p>
            <?php endif; ?>
        <?php endif; ?>
        </div></details>
        <?php ccds_render_promo_daily_view(); ?>
        <?php ccds_render_promo_evidence_form(); ?>
        <details id="ccds-promo-executor"<?php if (($_GET['ccds_promo_executor'] ?? '') === '1') { echo ' open'; } ?>><summary>Diagnóstico técnico: simulación del ejecutor (sin escrituras)</summary><div class="ccds-details-body">
        <p>Ensaya la secuencia de copia previa, aplicación, retirada y verificación con un producto ficticio en memoria. No consulta Deltron ni modifica WooCommerce.</p>
        <form id="ccds-promo-executor-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="ccds-api-connection"><input type="hidden" name="ccds_promo_executor" value="1">
            <div class="ccds-form-actions"><?php submit_button('Probar ejecutor de ofertas','secondary','submit',false); ?></div>
        </form>
        <?php if (($_GET['ccds_promo_executor'] ?? '') === '1'): ?>
        <div class="ccds-table-scroll"><table class="widefat striped"><thead><tr><th>Escenario</th><th>Decisión</th><th>Resultado</th><th>Copias / escrituras en memoria</th><th>Oferta resultante</th></tr></thead><tbody>
        <?php foreach (ccds_promo_executor_examples() as $name=>$row): ?>
        <tr><td><?php echo esc_html($name); ?></td><td><?php echo esc_html(array('apply'=>'Aplicar','withdraw'=>'Retirar','keep'=>'Conservar','hold'=>'Retener')[$row['action']]); ?></td><td><?php echo esc_html(array('confirmed'=>'Confirmado en memoria','held'=>'Sin escritura','review'=>'Revisión requerida')[$row['status']].' — '.$row['message']); ?></td><td><?php echo (int)$row['copies'].' / '.(int)$row['writes']; ?></td><td><?php echo esc_html($row['sale']==='' ? 'Sin oferta' : 'S/ '.$row['sale']); ?></td></tr>
        <?php endforeach; ?></tbody></table></div><p><strong>0 escrituras reales. 0 consultas API.</strong> Esta herramienta de diagnóstico nunca escribe en WooCommerce. Para la prueba real utiliza Gestión de ofertas.</p>
        <?php endif; ?></div></details>
        <details id="ccds-promo-woo-preflight"<?php if (isset($_GET['ccds_promo_woo_sku'])) { echo ' open'; } ?>><summary>Comprobar adaptador WooCommerce (solo lectura)</summary><div class="ccds-details-body">
        <p>Lee un producto existente mediante el adaptador de ofertas. No consulta Deltron, no genera copias y no modifica productos.</p>
        <form id="ccds-promo-woo-preflight-form" class="ccds-stacked-form" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="ccds-api-connection">
            <label>SKU interno Deltron <input name="ccds_promo_woo_sku" required maxlength="120" autocomplete="off" value="<?php echo esc_attr(is_string($_GET['ccds_promo_woo_sku'] ?? null) ? wp_unslash($_GET['ccds_promo_woo_sku']) : ''); ?>"></label>
            <div class="ccds-form-actions"><?php submit_button('Comprobar adaptador','secondary','submit',false); ?></div>
        </form>
        <?php if (isset($_GET['ccds_promo_woo_sku'])):
            $adapter=ccds_promo_woo_preflight(is_string($_GET['ccds_promo_woo_sku']) ? wp_unslash($_GET['ccds_promo_woo_sku']) : ''); ?>
            <p><strong><?php echo esc_html($adapter['message']); ?></strong></p>
            <?php if (isset($adapter['product_id'])): ?><p>ID WooCommerce: <?php echo (int)$adapter['product_id']; ?></p><?php endif; ?>
            <?php if (is_array($adapter['state'])): $st=$adapter['state']; ?>
            <p>Precio regular: <?php echo esc_html($st['regular']); ?> | Oferta: <?php echo esc_html($st['sale']==='' ? 'Sin oferta' : $st['sale']); ?> | Inventario: <?php echo esc_html($st['stock']===null ? 'No verificable' : (string)$st['stock']); ?></p>
            <div class="ccds-table-scroll"><table class="widefat striped"><thead><tr><th>Control local</th><th>Resultado</th></tr></thead><tbody>
            <?php foreach ($adapter['checks'] as $name=>$ok): ?><tr><td><?php echo esc_html($name); ?></td><td><?php echo esc_html($ok ? 'Cumple' : 'No cumple / pendiente'); ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?><p class="description">0 consultas API. 0 escrituras. No acredita elegibilidad promocional ni concurrencia.</p>
        <?php endif; ?></div></details>
        <p><strong>Aplicación de ofertas:</strong> requiere autorización en Términos y ofertas y verificación de las reglas, vigencia e inventario de cada campaña. Esta consulta no escribe precios.</p>
    </div>
    <?php
}
