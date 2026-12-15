<?php
/**
 * Diagnostico local de CompuCiber Deltron Sync.
 * No realiza solicitudes externas ni modifica productos.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'ccds_register_diagnostics_menu');

function ccds_register_diagnostics_menu() {
    add_submenu_page(
        'compuciber-deltron-sync',
        'Diagnostico de Deltron Sync',
        'Diagnostico',
        'manage_options',
        'ccds-diagnostics',
        'ccds_render_diagnostics_page'
    );
}

function ccds_render_diagnostics_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $root = dirname(__DIR__, 2);
    $calculator_file = $root . '/includes/pricing/price-calculator.php';
    $preview_file = $root . '/includes/admin/price-preview-page.php';
    $calculator_loaded = function_exists('ccds_calculate_price_preview');
    $preview_loaded = function_exists('ccds_render_price_preview_page');

    // Prueba matematica con valores ficticios.
    $test_ok = false;

    if ($calculator_loaded) {
        try {
            $test = ccds_calculate_price_preview(
                '100',
                array(
                    'exchange_rate' => '3.75',
                    'margin_type' => 'percentage',
                    'margin_value' => '20',
                    'igv' => '18',
                )
            );

            $test_ok = is_array($test)
                && !empty($test['ok'])
                && isset($test['gross'])
                && abs((float) $test['gross'] - 531.00) < 0.001;

        } catch (Throwable $error) {
            $test_ok = false;
        }
    }

    $settings = get_option('ccds_commercial_settings', array());
    $settings = is_array($settings) ? $settings : array();

    $settings_ready = isset(
        $settings['exchange_rate'],
        $settings['margin_type'],
        $settings['margin_value'],
        $settings['igv']
    )
        && is_numeric($settings['exchange_rate'])
        && (float) $settings['exchange_rate'] > 0
        && in_array(
            $settings['margin_type'],
            array('percentage', 'fixed'),
            true
        )
        && is_numeric($settings['margin_value'])
        && (float) $settings['margin_value'] >= 0
        && is_numeric($settings['igv'])
        && (float) $settings['igv'] >= 0
        && (float) $settings['igv'] <= 100;

    $registry_ready = function_exists('ccds_link_registry_table_exists')
        && ccds_link_registry_table_exists();

    $checks = array(
        'WooCommerce activo' =>
            class_exists('WooCommerce'),

        'Archivo del calculador presente' =>
            is_file($calculator_file),

        'Archivo del simulador presente' =>
            is_file($preview_file),

        'Funcion de calculo cargada' =>
            $calculator_loaded,

        'Pantalla del simulador cargada' =>
            $preview_loaded,

        'Prueba matematica (S/ 531.00)' =>
            $test_ok,

        'Configuracion comercial completa' =>
            $settings_ready,

        'Tabla de vinculaciones disponible' =>
            $registry_ready,

        'Registro local de cuotas API' =>
            function_exists('ccds_api_guard_ready') && ccds_api_guard_ready(),

        'Almacenamiento del catalogo' =>
            function_exists('ccds_catalog_storage_ready') && ccds_catalog_storage_ready(),

        'Cliente de descarga controlada' =>
            function_exists('ccds_catalog_download_step'),

        'Motor de borradores protegido' =>
            function_exists('ccds_catalog_create_drafts'),

        'Restauracion manual protegida' =>
            function_exists('ccds_restore_price_snapshot'),

    );
    ?>

    <div class="wrap">
        <h1>Diagnostico de Deltron Sync</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Comprobaciones locales de solo lectura.
            No se consultan las APIs de Deltron
            ni se modifican productos.
        </p>

        <table
            class="widefat striped"
            style="max-width:860px;"
        >
            <thead>
                <tr>
                    <th scope="col">Comprobacion</th>
                    <th scope="col">Resultado</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($checks as $label => $passed) : ?>
                    <tr>
                        <td>
                            <?php echo esc_html($label); ?>
                        </td>

                        <td>
                            <?php if ($passed) : ?>
                                <strong style="color:#167344;">
                                    Correcto
                                </strong>
                            <?php else : ?>
                                <strong style="color:#a13b22;">
                                    Revisar
                                </strong>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <details style="max-width:860px;margin-top:18px;">
            <summary style="cursor:pointer;font-weight:600;">
                Que significa cada resultado
            </summary>

            <p>
                Si falta un archivo, revisa su ruta
                y nombre. Si existe pero su funcion
                no esta cargada, revisa require_once.
            </p>

            <p>
                Si falla la prueba matematica,
                revisaremos el motor de precios.
            </p>
        </details>

        <p>
            <em>
                La prueba matematica utiliza un recargo
                provisional sobre el costo.
                No valida la politica comercial definitiva.
            </em>
        </p>
    </div>

    <?php
}