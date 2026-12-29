<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action(
    'wp_ajax_ccds_identity_check',
    'ccds_ajax_identity_check'
);

add_action(
    'admin_enqueue_scripts',
    'ccds_enqueue_identity_script'
);

function ccds_enqueue_identity_script($hook) {
    $page = isset($_GET['page']) && is_string($_GET['page'])
        ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (!ccds_is_admin_page($page)) { return; }
    $root = dirname(__DIR__, 2);
    $plugin = $root . '/compuciber-deltron-sync.php';
    $css = $root . '/assets/css/admin.css';
    wp_enqueue_style('ccds-admin-style', plugins_url('assets/css/admin.css', $plugin), array(), is_file($css) ? (string) filemtime($css) : '0.2.0');
    $ccds_js_file = $root . '/assets/js/admin-actions-v4.js';

    wp_enqueue_script(
        'ccds-admin-actions',
        plugins_url('assets/js/admin-actions-v4.js', $plugin),
        array(),
        is_file($ccds_js_file)
            ? (string) filemtime($ccds_js_file)
            : '0.2.50',
        true
    );
    $explorer_js = $root . '/assets/js/commercial-explorer.js';
    wp_enqueue_script('ccds-commercial-explorer', plugins_url('assets/js/commercial-explorer.js', $plugin), array(), (string) filemtime($explorer_js), true);
    if ($page === 'ccds-full-automation') {
        $live_js = $root . '/assets/js/full-live-monitor.js';
        wp_enqueue_script('ccds-full-live-monitor', plugins_url('assets/js/full-live-monitor.js', $plugin), array(), (string) filemtime($live_js), true);
    }
    if ($page === 'compuciber-deltron-sync') {
        $identity_js = $root . '/assets/js/identity-check.js';
        wp_enqueue_script('ccds-identity-check', plugins_url('assets/js/identity-check.js', $plugin), array(), is_file($identity_js) ? (string) filemtime($identity_js) : '0.2.25', true);
        wp_localize_script('ccds-identity-check', 'ccdsIdentitySettings', array(
            'ajaxUrl'=>admin_url('admin-ajax.php'),
            'nonce'=>wp_create_nonce('ccds_identity_check_nonce')
        ));
    }
}

function ccds_is_admin_page($page) {
    return is_string($page) && (
        strpos($page, 'ccds-') === 0 ||
        $page === 'compuciber-deltron-sync' ||
        $page === 'compuciber-deltron-settings'
    );
}
add_filter('admin_body_class', function($classes) {
    $page = isset($_GET['page']) && is_string($_GET['page'])
        ? sanitize_key(wp_unslash($_GET['page'])) : '';
    return ccds_is_admin_page($page) ? $classes . ' ccds-admin-screen' : $classes;
});

/**
 * Comprobar un producto sin modificarlo.
 */
function ccds_ajax_identity_check() {

    if (!current_user_can('manage_options')) {
        wp_send_json_error(
            array(
                'message' => 'No tienes permiso para esta comprobacion.'
            ),
            403
        );
    }

    if (!check_ajax_referer(
        'ccds_identity_check_nonce',
        'nonce',
        false
    )) {
        wp_send_json_error(
            array(
                'message' => 'Sesion vencida. Recarga la pagina.'
            ),
            403
        );
    }

    $product_id = isset($_POST['ccds_test_product_id'])
        && is_scalar($_POST['ccds_test_product_id'])
        ? absint(
            wp_unslash($_POST['ccds_test_product_id'])
        )
        : 0;

    $sku = isset($_POST['ccds_test_deltron_sku'])
        && is_string($_POST['ccds_test_deltron_sku'])
        ? sanitize_text_field(
            wp_unslash($_POST['ccds_test_deltron_sku'])
        )
        : '';

    if (
        $product_id < 1 ||
        $sku === '' ||
        strlen($sku) > 128
    ) {
        wp_send_json_error(
            array(
                'message' => 'Ingresa un ID valido y un SKU de hasta 128 caracteres.'
            ),
            400
        );
    }

    $status = ccds_inspect_product_identity(
        $product_id,
        $sku
    );

    $messages = ccds_get_identity_messages();

    // Auditoria adicional de vinculaciones.
    $link_audit_message = ccds_describe_deltron_sku_links(
        $sku
    );

    // Simular una posible vinculacion.
    $link_preview = ccds_preview_deltron_link(
        $product_id,
        $sku
    );    

    wp_send_json_success(
        array(
            'status' => $status,

            'matched' => $status === 'matched',

            'message' => $messages[$status]
                ?? 'No se pudo verificar el producto.',

            'link_audit_message' => $link_audit_message,
            'link_preview_status' => $link_preview['status'],
            'link_preview_message' => $link_preview['message']
        )
    );
}