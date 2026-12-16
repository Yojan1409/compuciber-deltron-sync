<?php
/** Centro de ayuda local. No procesa acciones comerciales ni modifica opciones. */
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () {
    add_submenu_page('compuciber-deltron-sync', 'Centro de ayuda y documentación',
        'Centro de ayuda', 'manage_options', 'ccds-help', 'ccds_help_render');
}, 66);

add_action('admin_enqueue_scripts', function ($hook) {
    if (!current_user_can('manage_options') || !isset($_GET['page']) ||
        !is_string($_GET['page']) || sanitize_key(wp_unslash($_GET['page'])) !== 'ccds-help') { return; }
    $plugin = dirname(__DIR__, 2) . '/compuciber-deltron-sync.php';
    wp_enqueue_style('ccds-help', plugins_url('assets/css/help-center.css', $plugin), array(), '1.0.1');
    wp_enqueue_script('ccds-help', plugins_url('assets/js/help-center.js', $plugin), array(), '1.0.1', true);
});

/** Sólo enlaces internos fijos, sin acciones, nonces, ni parámetros del visitante. */
function ccds_help_route($data, $key) {
    if (!isset($data['routes'][$key])) { return; }
    $route = $data['routes'][$key];
    echo '<div class="ccds-help-route"><span class="ccds-help-route-label">Ruta</span><span>' . esc_html($route[0]) . '</span>';
    if (!empty($route[1])) {
        echo '<a class="button button-small" data-ccds-native="1" href="' . esc_url(admin_url($route[1])) . '">Abrir pantalla <span aria-hidden="true">↗</span></a>';
    }
    echo '</div>';
}

function ccds_help_article($data, $entry, $type, $index) {
    $category = $entry[0]; $route = $entry[1]; $title = $entry[2]; $body = $entry[3];
    $keywords = isset($entry[4]) ? $entry[4] : '';
    $effect = $type === 'manual' && isset($entry[5]) ? $entry[5] : '';
    echo '<details class="ccds-help-article" data-help-article data-category="' . esc_attr($category) .
        '" data-keywords="' . esc_attr($keywords) . '" id="ccds-help-' . esc_attr($type) . '-' . (int)$index . '">';
    echo '<summary><span class="ccds-help-question">' . esc_html($title) . '</span><span class="ccds-help-category">' .
        esc_html($category) . '</span></summary><div class="ccds-help-answer">';
    if ($effect !== '') {
        echo '<p class="ccds-help-effect"><strong>Al usar la función:</strong> ' . esc_html($effect) . '</p>';
    }
    foreach (explode("\n", $body) as $paragraph) {
        if (trim($paragraph) !== '') { echo '<p>' . esc_html($paragraph) . '</p>'; }
    }
    ccds_help_route($data, $route);
    echo '</div></details>';
}

function ccds_help_collection($data, $type, $title, $subtitle) {
    $entries = $data[$type];
    $categories = array_values(array_unique(array_column($entries, 0)));
    ?>
    <section class="ccds-help-section" id="ccds-help-<?php echo esc_attr($type); ?>" data-help-panel="<?php echo esc_attr($type); ?>">
        <header class="ccds-help-section-header"><h2><?php echo esc_html($title); ?></h2><p><?php echo esc_html($subtitle); ?></p></header>
        <div data-help-collection="<?php echo esc_attr($type); ?>">
            <div class="ccds-help-controls" data-help-controls hidden>
                <div class="ccds-help-search"><label for="ccds-help-search-<?php echo esc_attr($type); ?>">Buscar <?php echo $type === 'faq' ? 'preguntas y respuestas' : 'funcionalidades'; ?></label>
                    <input id="ccds-help-search-<?php echo esc_attr($type); ?>" type="search" data-help-search placeholder="<?php echo esc_attr($type === 'faq' ? 'Ej.: margen 2%, error 429, diferencia de precios...' : 'Ej.: imágenes, cron, clase fiscal...'); ?>" maxlength="180" autocomplete="off">
                </div>
                <div><label for="ccds-help-category-<?php echo esc_attr($type); ?>">Categoría</label>
                    <select id="ccds-help-category-<?php echo esc_attr($type); ?>" data-help-category><option value="">Todas las categorías</option>
                        <?php foreach ($categories as $c): ?><option value="<?php echo esc_attr($c); ?>"><?php echo esc_html($c); ?></option><?php endforeach; ?>
                    </select></div>
                <button type="button" class="button" data-help-reset>Limpiar filtros</button>
            </div>
            <p class="ccds-help-count" data-help-count role="status" aria-live="polite"><?php echo (int)count($entries); ?> artículos disponibles</p>
            <div class="ccds-help-articles" data-help-list>
                <?php foreach ($entries as $i => $entry) { ccds_help_article($data, $entry, $type, $i); } ?>
            </div>
            <div class="ccds-help-empty" data-help-empty hidden>
                <strong>No encontramos una respuesta relacionada.</strong>
                <p>Prueba con palabras más cortas o selecciona Todas las categorías. Si la consulta continúa sin respuesta, contacta al desarrollador o responsable de la tienda. No compartas credenciales, tokens ni datos de clientes.</p>
            </div>
            <nav class="ccds-help-pagination" data-help-pagination aria-label="Paginación de artículos" hidden>
                <button type="button" class="button" data-help-first>Primera</button>
                <button type="button" class="button" data-help-prev>Anterior</button>
                <span data-help-page aria-live="polite"></span>
                <button type="button" class="button" data-help-next>Siguiente</button>
                <button type="button" class="button" data-help-last>Última</button>
            </nav>
        </div>
    </section>
    <?php
}

function ccds_help_render() {
    if (!current_user_can('manage_options')) { return; }
    $file = __DIR__ . '/help/content.json';
    $data = is_readable($file) ? json_decode(file_get_contents($file), true) : null;
    ?>
    <div class="wrap ccds-wrap ccds-help" id="ccds-help-root">
        <?php ccds_render_back_to_tools(); ?>
        <header class="ccds-page-header ccds-help-header"><div><h1>Centro de ayuda y documentación</h1>
            <p>Instala, configura y administra Deltron Sync en tu tienda WooCommerce.</p></div>
            <span class="ccds-help-version">v1.0.1</span>
        </header>
        <?php if (!is_array($data) || !isset($data['routes'], $data['guide'], $data['manual'], $data['faq'])): ?>
            <div class="notice notice-error inline"><p>La documentación local no está disponible. Comprueba que se hayan instalado todos los archivos de esta versión.</p></div>
        <?php else: ?>
            <nav class="ccds-help-nav" aria-label="Apartados del centro de ayuda">
                <a href="#ccds-help-guide" data-help-tab="guide"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><strong>Guía de instalación</strong><small>Puesta en marcha paso a paso</small></a>
                <a href="#ccds-help-manual" data-help-tab="manual"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span><strong>Manual de funcionalidades</strong><small><?php echo (int)count($data['manual']); ?> artículos por pantalla</small></a>
                <a href="#ccds-help-faq" data-help-tab="faq"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><strong>Preguntas frecuentes</strong><small><?php echo (int)count($data['faq']); ?> respuestas y soluciones</small></a>
            </nav>
            <p class="ccds-help-safety"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span> Consultar esta ayuda no consume cuota de Deltron ni cambia la configuración. Los enlaces solo abren pantallas; revisa sus confirmaciones antes de realizar operaciones.</p>
            <section id="ccds-help-guide" class="ccds-help-section" data-help-panel="guide">
                <header class="ccds-help-section-header"><h2>Instalación y puesta en marcha</h2><p>Completa las etapas en orden. Los valores numéricos son ejemplos: valida la política de tu propia tienda.</p></header>
                <div class="ccds-help-guide-grid">
                    <?php foreach ($data['guide'] as $i => $step): ?>
                    <article class="ccds-help-step">
                        <div class="ccds-help-step-heading"><span class="ccds-help-step-number"><?php echo (int)$i + 1; ?></span><h3><?php echo esc_html($step[1]); ?></h3></div>
                        <?php foreach (explode("\n", $step[2]) as $paragraph) { if (trim($paragraph) !== '') { echo '<p>' . esc_html($paragraph) . '</p>'; } } ?>
                        <?php foreach ($step[0] as $route) { ccds_help_route($data, $route); } ?>
                        <p class="ccds-help-check"><strong>Comprueba:</strong> <?php echo esc_html($step[3]); ?></p>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php ccds_help_collection($data, 'manual', 'Manual de funcionalidades', 'Busca por pantalla, botón o configuración. Cada ficha explica el efecto de la operación y su ruta en WordPress.'); ?>
            <?php ccds_help_collection($data, 'faq', 'Preguntas frecuentes y solución de problemas', 'Busca palabras de tu consulta, incluso sin tildes. Las respuestas son documentación local, no un chatbot ni un diagnóstico de datos en vivo.'); ?>
            <noscript><p>JavaScript está desactivado. Puedes recorrer los tres apartados y desplegar todos los artículos; la búsqueda y paginación requieren JavaScript.</p></noscript>
        <?php endif; ?>
    </div>
    <?php
}
