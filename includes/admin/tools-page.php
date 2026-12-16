<?php
/** Navegacion agrupada; mantiene todas las pantallas anteriores accesibles. */
if (!defined('ABSPATH')) { exit; }
add_action('admin_menu', function () {
    add_submenu_page('compuciber-deltron-sync','Herramientas Deltron','Herramientas','manage_options','ccds-tools','ccds_tools_render');
}, 65);
/**
 * Ocultar las herramientas del menu lateral,
 * manteniendo sus paginas registradas en WordPress.
 *
 * Los accesos siguen disponibles desde Herramientas.
 */
add_action('admin_head', function () {
    ?>
    <style id="ccds-tools-menu-style">
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-price-preview"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-margin-rules"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-price-review"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-catalog-audit"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-batch-planner"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-quota-preview"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-fiscal-scenarios"]),
        #toplevel_page_compuciber-deltron-sync .wp-submenu li:has(> a[href*="page=ccds-help"]) {
            display: none !important;
        }
    </style>
    <?php
});
/** Acceso de regreso estable, independiente del historial del navegador. */
function ccds_render_back_to_tools() {
    if (!current_user_can('manage_options')) { return; }
    echo '<p class="ccds-tool-back"><a class="button button-secondary" href="' .
        esc_url(admin_url('admin.php?page=ccds-tools')) .
        '">← Volver a Herramientas</a></p>';
}

function ccds_tools_render() {
    if (!current_user_can('manage_options')) { return; }
    $categories = array(
        'Comercio y precios'=>array(
            array('ccds-price-preview','Simulador de precios','Conversión USD/PEN, margen e IGV sin escrituras'),
            array('ccds-margin-rules','Reglas de margen','Prioridad producto, categoría, marca y general'),
            array('ccds-price-review','Revisión de precios','Umbrales para cambios inusuales'),
            array('ccds-fiscal-scenarios','Escenarios fiscales','Comprobación orientativa de impuestos')
        ),
        'Catálogo y calidad'=>array(
            array('ccds-catalog-audit','Vista previa de importación','SKU, coincidencias y duplicados'),
            array('ccds-batch-planner','Planificador de lotes','Organizar el procesamiento local')
        ),
        'Ayuda y documentación'=>array(
            array('ccds-help','Centro de ayuda y documentación','Guía de instalación, manual y preguntas frecuentes')
        ),
        'API y mantenimiento'=>array(
            array('ccds-quota-preview','Simulador de cuotas','Evaluar los límites hipotéticos por endpoint'),
            array('ccds-diagnostics','Diagnóstico','Comprobar módulos y tablas'),
            array('ccds-price-history','Historial de precios','Ver copias y restauración manual')
        )
    );
    ?>
    <div class="wrap ccds-wrap"><header class="ccds-page-header"><div><p class="ccds-eyebrow">CENTRO DE HERRAMIENTAS</p><h1>Herramientas y simuladores</h1><p>Las pantallas originales siguen disponibles, organizadas por tarea. Nada se elimina del plugin.</p></div></header>
    <?php foreach($categories as $title=>$entries): ?>
      <section class="ccds-panel"><div class="ccds-panel-title"><div><h2><?php echo esc_html($title); ?></h2></div></div><div class="ccds-link-grid">
      <?php foreach($entries as $entry): ?><a class="ccds-nav-tile" href="<?php echo esc_url(add_query_arg('page',$entry[0],admin_url('admin.php'))); ?>"><span class="dashicons <?php echo $entry[0] === 'ccds-help' ? 'dashicons-book-alt' : 'dashicons-admin-tools'; ?>" aria-hidden="true"></span><strong><?php echo esc_html($entry[1]); ?></strong><small><?php echo esc_html($entry[2]); ?></small></a><?php endforeach; ?>
      </div></section>
    <?php endforeach; ?></div>
    <?php
}
