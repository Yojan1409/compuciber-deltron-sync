<?php
/**
 * Plugin Name: CompuCiber Deltron Sync
 * Description: Sincronizacion controlada de productos Deltron con WooCommerce.
 * Version: 1.1.1
 * Author: CompuCiber
 * Text Domain: compuciber-deltron-sync
 */

if (!defined('ABSPATH')) {
    exit;
}

// Registrar el menu de administracion.
add_action('admin_menu', 'ccds_register_menu');

function ccds_register_menu() {

    add_menu_page(
        'CompuCiber Deltron Sync',
        'Deltron Sync',
        'manage_options',
        'compuciber-deltron-sync',
        'ccds_render_dashboard',
        'dashicons-update',
        56
    );

    // Primer submenu con nombre diferente.
    add_submenu_page(
        'compuciber-deltron-sync',
        'Panel principal de Deltron Sync',
        'Panel principal',
        'manage_options',
        'compuciber-deltron-sync',
        'ccds_render_dashboard'
    );
}
function ccds_render_dashboard() {

    if (!current_user_can('manage_options')) {
        return;
    }

    require plugin_dir_path(__FILE__)
        . 'includes/admin/dashboard-page.php';
}

/**
 * Submenu de configuracion.
 */
add_action('admin_menu', 'ccds_register_settings_menu');

function ccds_register_settings_menu() {
    add_submenu_page(
        'compuciber-deltron-sync',
        'Configuracion de Deltron Sync',
        'Configuracion',
        'manage_options',
        'compuciber-deltron-settings',
        'ccds_render_settings_page'
    );
}

/**
 * Cargar el modulo de configuracion.
 */
require_once plugin_dir_path(__FILE__) . 'includes/admin/settings-page.php';
/**
 * Cargar el modulo de identificacion de productos.
 */
require_once plugin_dir_path(__FILE__) . 'includes/catalog/product-identity.php';
/**
 * Cargar el modulo de busqueda de vinculaciones.
 */
require_once plugin_dir_path(__FILE__) . 'includes/catalog/product-link-lookup.php';
/**
 * Cargar los mensajes centralizados de identidad.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/catalog/identity-messages.php';

/**
 * Registro persistente de vinculaciones Deltron.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/catalog/link-registry.php';
/**
 * Simulador de vinculaciones Deltron.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/catalog/link-preview.php';    
    
/**
 * Cargar el controlador AJAX de identidad.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/identity-ajax.php';

/**
 * Motor de calculo comercial.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/pricing/price-calculator.php';

/**
 * Pantalla administrativa del simulador.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/price-preview-page.php';
    
/**
 * Pantalla de diagnostico tecnico.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/diagnostics-page.php';
/**
 * PASO 34 - Motor de reglas comerciales.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/pricing/margin-rules.php';

/**
 * PASO 36 - Selector de margenes comerciales.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/pricing/margin-resolver.php';    
/**
 * PASO 35 - Pantalla de reglas comerciales.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/margin-rules-page.php';  
    
/**
 * PASO 40 - Detector de cambios sospechosos de precio.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/pricing/price-guard.php';
    
/**
 * PASO 41 - Pantalla de revision de precios.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/price-review-page.php';    
    
/**
 * PASO 42 - Almacenamiento del historial.
 */
$ccds_history_store = plugin_dir_path(__FILE__)
    . 'includes/history/snapshots.php';

if (is_file($ccds_history_store)) {
    require_once $ccds_history_store;
}

/**
 * PASO 43 - Pantalla del historial.
 */
$ccds_history_screen = plugin_dir_path(__FILE__)
    . 'includes/admin/history-page.php';

if (
    function_exists('ccds_get_price_snapshots') &&
    is_file($ccds_history_screen)
) {
    require_once $ccds_history_screen;
}
/**
 * PASO 49 - Vista previa segura del catalogo.
 */
$ccds_catalog_audit_file = plugin_dir_path(__FILE__)
    . 'includes/admin/catalog-audit-page.php';

if (
    function_exists('ccds_preview_catalog_sku') &&
    is_file($ccds_catalog_audit_file)
) {
    require_once $ccds_catalog_audit_file;
}   

/**
 * PASO 54 - Importador local de borradores ficticios.
 */
$ccds_mock_drafts_file = plugin_dir_path(__FILE__)
    . 'includes/catalog/mock-drafts.php';

if (is_file($ccds_mock_drafts_file)) {
    require_once $ccds_mock_drafts_file;
}

/**
 * Persistencia y cuotas del catalogo.
 */
require_once plugin_dir_path(__FILE__) . 'includes/catalog/catalog-store.php';
require_once plugin_dir_path(__FILE__) . 'includes/api/request-guard.php';

/**
 * Almacenamiento independiente de precios y stock diarios.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/api/start-day-store.php';

/**
 * Conexion oficial Deltron Partner API.
 */
$ccds_api_client_file = plugin_dir_path(__FILE__)
    . 'includes/api/connection.php';

if (is_file($ccds_api_client_file)) {
    require_once $ccds_api_client_file;
}

/**
 * Pantalla de conexion API.
 */
$ccds_api_page_file = plugin_dir_path(__FILE__)
    . 'includes/admin/api-connection-page.php';

if (
    function_exists('ccds_api_check_connection') &&
    is_file($ccds_api_page_file)
) {
    require_once $ccds_api_page_file;
}

/**
 * PASO 91 - Simulador de escenarios fiscales.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/fiscal-scenarios-page.php';

/**
 * PASO 95 - Planificador de lotes.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/admin/batch-planner-page.php';    

/**
 * PASO 101 - Reglas y simulador de cuotas Deltron.
 */
require_once plugin_dir_path(__FILE__)
    . 'includes/api/quota-policy.php';

require_once plugin_dir_path(__FILE__)
    . 'includes/admin/quota-preview-page.php';    
/**
 * Motor de catalogo, borradores, imagenes y operaciones.
 */
require_once plugin_dir_path(__FILE__) . 'includes/api/catalog-client.php';
require_once plugin_dir_path(__FILE__) . 'includes/api/promotions.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/promotions-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/catalog/draft-tax.php';
require_once plugin_dir_path(__FILE__) . 'includes/catalog/import-engine.php';
require_once plugin_dir_path(__FILE__) . 'includes/catalog/media-import.php';
require_once plugin_dir_path(__FILE__) . 'includes/catalog/media-batch.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/catalog-manager-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/catalog-category-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/scheduler/daily.php';
require_once plugin_dir_path(__FILE__) . 'includes/scheduler/processing.php';
require_once plugin_dir_path(__FILE__) . 'includes/history/restore.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/tools-page.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/help-page.php';

require_once plugin_dir_path(__FILE__) . 'includes/catalog/availability.php';
require_once plugin_dir_path(__FILE__) . 'includes/scheduler/drafts.php';
require_once plugin_dir_path(__FILE__) . 'includes/pricing/price-approval.php';
require_once plugin_dir_path(__FILE__) . 'includes/api/point-probe.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/point-probe-page.php';

require_once plugin_dir_path(__FILE__) . 'includes/admin/category-terms.php';

require_once plugin_dir_path(__FILE__) . 'includes/scheduler/recovery.php';

require_once plugin_dir_path(__FILE__) . 'includes/admin/commercial-explorer.php';



require_once plugin_dir_path(__FILE__) . 'includes/scheduler/full-catalog.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/full-catalog-page.php';
