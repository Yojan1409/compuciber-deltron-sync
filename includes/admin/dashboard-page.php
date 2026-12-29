<?php
/** Panel central. No network requests are made while rendering. */
if (!defined('ABSPATH')) { exit; }
$paused = (int)get_option('ccds_sync_paused',1) !== 0;
$woocommerce = function_exists('wc_get_product');
$stored = function_exists('ccds_api_credentials') && ccds_api_credentials() !== null;
$active = function_exists('ccds_catalog_active_run') ? ccds_catalog_active_run() : null;
$pending = function_exists('ccds_catalog_pending_run') ? ccds_catalog_pending_run() : null;
$registry = ccds_get_link_registry_status();
$unique = ccds_check_registry_unique_keys();
$usage = function_exists('ccds_api_usage_summary') ? ccds_api_usage_summary() : array();
$daily = ccds_start_day_latest_ready();
$daily_valid = !is_wp_error(ccds_start_day_ready_guard($daily));
$last_scheduler = get_option('ccds_catalog_last_scheduler_result', array());
$test_id = isset($_GET['ccds_test_product_id']) ? absint($_GET['ccds_test_product_id']) : 0;
$test_sku = isset($_GET['ccds_test_deltron_sku']) && is_string($_GET['ccds_test_deltron_sku'])
    ? sanitize_text_field(wp_unslash($_GET['ccds_test_deltron_sku'])) : '';
$identity = ($test_id && $test_sku) ? ccds_inspect_product_identity($test_id,$test_sku) : '';
$messages = ccds_get_identity_messages();
if (!function_exists('ccds_dashboard_link')) { function ccds_dashboard_link($slug) { return esc_url(add_query_arg('page',$slug,admin_url('admin.php'))); } }
?>
<div class="wrap ccds-wrap" id="ccds-admin">
  <header class="ccds-page-header">
    <div><p class="ccds-eyebrow">COMPUCIBER · PROVEEDORES</p><h1>Deltron Sync</h1>
      <p>Supervisa el catálogo, verifica productos y configura el modo de sincronización para tu tienda.</p></div>
    <span class="ccds-pill <?php echo $paused ? 'ccds-pill-warn' : 'ccds-pill-ok'; ?>">
      <?php echo $paused ? 'Pausado' : 'Pausa desactivada'; ?>
    </span>
  </header>
  <?php if (!$daily_valid): ?><div class="notice notice-warning inline"><p><strong>Datos comerciales no vigentes.</strong> Se conservan los últimos valores. Comprueba la captura comercial y las ejecuciones automáticas antes de sincronizar.</p></div><?php endif; ?>
  <div class="ccds-metrics">
    <div class="ccds-metric"><span>Conexión API</span><strong><?php echo $stored ? 'Configurada' : 'Pendiente'; ?></strong><small>Comprobación sin llamar a Deltron</small></div>
    <div class="ccds-metric"><span>Catálogo guardado</span><strong><?php echo $active ? number_format_i18n($active['received_count']) : '—'; ?></strong><small><?php echo $active ? 'Captura #'.(int)$active['id'] : 'Aún sin captura completa'; ?></small></div>
    <div class="ccds-metric"><span>Vinculaciones</span><strong><?php echo !empty($registry['ready']) ? number_format_i18n($registry['total']) : '—'; ?></strong><small>Registro central de origen Deltron</small></div>
    <div class="ccds-metric"><span>Consultas al catálogo (24 h)</span><strong><?php echo (int)($usage['catalog'] ?? 0); ?></strong><small>Solo solicitudes registradas por este plugin</small></div>
  </div>
  <div class="ccds-panel-grid">
    <section class="ccds-panel">
      <div class="ccds-panel-title"><div><h2>Accesos principales</h2><p>Operaciones agrupadas por su finalidad.</p></div></div>
      <div class="ccds-link-grid">
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-full-automation'); ?>"><span class="dashicons dashicons-clock"></span><strong>Automatización integral</strong><small>Publicación, horarios y avance de todo el catálogo</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-full-history'); ?>"><span class="dashicons dashicons-list-view"></span><strong>Resultados e historial</strong><small>Productos, retenciones y cambios por captura</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-full-prices'); ?>"><span class="dashicons dashicons-tag"></span><strong>Precios y promociones</strong><small>Utilidad, impuestos, ofertas y simulación</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-commercial-explorer'); ?>"><span class="dashicons dashicons-search"></span><strong>Explorador comercial</strong><small>Buscar productos, campañas, existencias y vínculos</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-catalog-manager'); ?>"><span class="dashicons dashicons-database"></span><strong>Catálogo y lotes</strong><small>Descargar, revisar y configurar precio, stock y lotes</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-api-connection'); ?>"><span class="dashicons dashicons-admin-links"></span><strong>Conexión API</strong><small>Credenciales y consulta por SKU</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('compuciber-deltron-settings'); ?>"><span class="dashicons dashicons-admin-settings"></span><strong>Configuración</strong><small>Precios, margen, pausa y almacenes</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-diagnostics'); ?>"><span class="dashicons dashicons-chart-line"></span><strong>Diagnóstico</strong><small>Salud técnica y reglas de seguridad</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-catalog-audit'); ?>"><span class="dashicons dashicons-search"></span><strong>Vista previa</strong><small>Duplicados y simulación sin escrituras</small></a>
        <a class="ccds-nav-tile" href="<?php echo ccds_dashboard_link('ccds-price-history'); ?>"><span class="dashicons dashicons-backup"></span><strong>Historial de precios</strong><small>Copias previas y restauración</small></a>
      </div>
    </section>
    <section class="ccds-panel">
      <div class="ccds-panel-title"><div><h2>Salud de la instalación</h2><p>Resumen local sin gastar consultas API.</p></div></div>
      <div class="ccds-status-list">
        <div><span>WooCommerce</span><b class="<?php echo $woocommerce ? 'ccds-text-ok' : 'ccds-text-warn'; ?>"><?php echo $woocommerce ? 'Disponible' : 'Inactivo'; ?></b></div>
        <div><span>Tablas del catálogo</span><b class="<?php echo ccds_catalog_storage_ready() ? 'ccds-text-ok' : 'ccds-text-warn'; ?>"><?php echo ccds_catalog_storage_ready() ? 'Listas' : 'Revisar'; ?></b></div>
        <div><span>SKU únicos en registro</span><b class="<?php echo !empty($unique['sku_unique']) && !empty($unique['product_unique']) ? 'ccds-text-ok' : 'ccds-text-warn'; ?>"><?php echo !empty($unique['sku_unique']) && !empty($unique['product_unique']) ? 'Verificados' : 'Revisar'; ?></b></div>
        <div><span>Captura pendiente</span><b><?php echo $pending ? '#'.(int)$pending['id'].' · '.(int)$pending['received_count'].' registros' : 'Ninguna'; ?></b></div>
        <div><span>Sincronización automática</span><b><?php echo esc_html(ccds_automatic_state_label(ccds_automatic_state())); ?></b></div>
        <div><span>Descarga diaria programada</span><b><?php echo get_option('ccds_auto_catalog_enabled') === 'yes' ? 'Habilitada (sujeta a pausa)' : 'Desactivada'; ?></b></div>
        <div><span>Captura comercial</span><b><?php echo $daily ? esc_html('#'.(int)$daily['id'].' · '.($daily['source_date'] ?? '').($daily_valid ? ' · Vigente' : ' · No vigente')) : 'Sin captura'; ?></b></div>
        <div><span>Próxima descarga diaria</span><b><?php $next = wp_next_scheduled('ccds_daily_catalog_download'); echo $next ? esc_html(wp_date('d/m/Y H:i', $next)) : 'No programada'; ?></b></div>
        <div><span>Último evento programado</span><b><?php echo is_array($last_scheduler) && !empty($last_scheduler['at']) ? esc_html($last_scheduler['status'].' · '.$last_scheduler['at']) : 'Sin ejecuciones'; ?></b></div>
      </div>
      <div class="ccds-notice">El catálogo, los borradores y la sincronización son procesos diferentes. Ningún producto ajeno a Deltron será seleccionado para actualizarse por su SKU global sin verificar su origen.</div>
    </section>
  </div>
  <section class="ccds-panel">
    <div class="ccds-panel-title"><div><h2>Comprobar identidad de producto</h2><p>Consulta las protecciones de origen y vinculaciones sin modificar WooCommerce.</p></div></div>
    <form id="ccds-identity-form" method="get" class="ccds-horizontal-form" action="<?php echo esc_url(admin_url('admin.php')); ?>">
      <input type="hidden" name="page" value="compuciber-deltron-sync">
      <div class="ccds-field"><label for="ccds_test_product_id">ID de WooCommerce</label><input id="ccds_test_product_id" type="number" min="1" required name="ccds_test_product_id" value="<?php echo esc_attr($test_id ?: ''); ?>"></div>
      <div class="ccds-field"><label for="ccds_test_deltron_sku">SKU interno Deltron</label><input id="ccds_test_deltron_sku" name="ccds_test_deltron_sku" maxlength="128" required value="<?php echo esc_attr($test_sku); ?>"></div>
      <button type="submit" class="button button-primary">Comprobar sin modificar</button>
    </form>
    <div id="ccds-identity-result" aria-live="polite">
      <?php if ($identity): ?><div class="notice <?php echo $identity==='matched' ? 'notice-success' : 'notice-warning'; ?> inline"><p><?php echo esc_html($messages[$identity] ?? 'No se pudo comprobar.'); ?></p></div><?php endif; ?>
    </div>
    <details><summary>Reglas que protege el plugin</summary><div class="ccds-details-body">
      <p>Una identidad se considera válida únicamente cuando coinciden el ID de WooCommerce, el SKU Deltron, los metadatos de origen y una fila activa en el registro central con índices únicos.</p>
      <p>La ausencia de coincidencias por SKU no es suficiente para vincular productos: los números de parte y los nombres también se auditan.</p>
    </div></details>
  </section>
  <p class="ccds-disclaimer">CompuCiber Deltron Sync: integración de solo lectura respecto a Deltron. Ninguna venta ni pedido se crea en el proveedor.</p>
</div>
