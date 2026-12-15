<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'ccds_register_price_preview_menu');

function ccds_register_price_preview_menu() {
    add_submenu_page(
        'compuciber-deltron-sync',
        'Simulador de precios',
        'Simulador de precios',
        'manage_options',
        'ccds-price-preview',
        'ccds_render_price_preview_page'
    );
}

/** Pantalla de simulacion. No escribe en productos ni opciones. */
function ccds_render_price_preview_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = get_option(
        'ccds_commercial_settings',
        array()
    );

    $cost_usd = '';
    $product_id = '';
    $result = null;
    $rule_note = '';

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['ccds_preview_submit'])
    ) {

        check_admin_referer(
            'ccds_preview_price',
            'ccds_preview_nonce'
        );

        $cost_usd = isset($_POST['ccds_cost_usd'])
            && is_scalar($_POST['ccds_cost_usd'])
            ? sanitize_text_field(
                wp_unslash($_POST['ccds_cost_usd'])
            )
            : '';

        $product_id = isset($_POST['ccds_product_id'])
            && is_scalar($_POST['ccds_product_id'])
            ? sanitize_text_field(
                wp_unslash($_POST['ccds_product_id'])
            )
            : '';

        // Obtener la regla comercial correspondiente.
        $resolved = ccds_resolve_product_margin(
            $product_id
        );

        if (!$resolved['ok']) {

            $result = array(
                'ok' => false,
                'message' => $resolved['message']
            );

        } else {

            $rule_note = $resolved['note'];

            $category_rule = null;
            $product_rule = null;

            if ($resolved['origin'] === 'categoria') {
                $category_rule = $resolved['rule'];
            }

            if ($resolved['origin'] === 'producto') {
                $product_rule = $resolved['rule'];
            }

            $result = ccds_calculate_price_preview(
                $cost_usd,
                $settings,
                $category_rule,
                $product_rule,
                $resolved['origin'] === 'marca' ? $resolved['rule'] : null
            );
        }
    }
    ?>

    <div class="wrap">
        <h1>Simulador de precios - Deltron Sync</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Prueba local sin API ni cambios en productos
            de WooCommerce.
        </p>

        <div class="card"
             style="max-width:760px;padding:18px 22px;box-sizing:border-box;">

            <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">
                <?php wp_nonce_field('ccds_preview_price', 'ccds_preview_nonce'); ?>

                <p>
                    <label for="ccds_cost_usd">
                        <strong>Costo del proveedor (USD, sin IGV)</strong>
                    </label>
                    <br>
                    <input
                        id="ccds_cost_usd"
                        name="ccds_cost_usd"
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                        value="<?php echo esc_attr($cost_usd); ?>"
                        placeholder="100.00"
                    >
                </p>
                <p>
                    <label for="ccds_product_id">
                        <strong>ID del producto WooCommerce (opcional)</strong>
                    </label>
                    <br>

                    <input
                        id="ccds_product_id"
                        name="ccds_product_id"
                        type="number"
                        min="1"
                        step="1"
                        value="<?php echo esc_attr($product_id); ?>"
                        placeholder="Ejemplo: 125"
                    >

                    <br>

                    <span class="description">
                        Si introduces un producto, se buscara su margen
                        individual, de categoría o de marca. Si lo dejas vacio,
                        se utilizara el margen general.
                    </span>
                </p>
                <?php submit_button('Simular precio', 'primary', 'ccds_preview_submit'); ?>
            </form>

            <?php if ($result !== null) : ?>

                <?php if (!$result['ok']) : ?>

                    <div class="notice notice-error inline">
                        <p>
                            <?php echo esc_html($result['message']); ?>
                        </p>
                    </div>

                <?php else : ?>

                    <div class="notice notice-success inline">
                        <p>
                            Simulacion completada.
                            No se ha guardado ningun precio.
                        </p>
                    </div>

                    <h2>Resultado orientativo</h2>

                    <p>
                        <strong>Regla comercial aplicada:</strong>
                        <?php echo esc_html($rule_note); ?>
                    </p>                    

                    <p>
                        <strong>Precio sin IGV:</strong>
                        S/ <?php echo esc_html(number_format_i18n($result['net'], 2)); ?>
                    </p>

                    <p>
                        <strong>Precio con IGV:</strong>
                        S/ <?php echo esc_html(number_format_i18n($result['gross'], 2)); ?>
                    </p>

                    <details>
                        <summary>Ver detalle del calculo</summary>

                        <p>
                            Regla utilizada:
                            <?php echo esc_html($result['origin']); ?>
                        </p>

                        <p>
                            Costo convertido:
                            S/ <?php echo esc_html(number_format_i18n($result['cost_pen'], 2)); ?>
                        </p>

                        <p>
                            Margen agregado:
                            S/ <?php echo esc_html(number_format_i18n($result['added_margin'], 2)); ?>
                        </p>

                        <p>
                            Comisiones: S/ <?php echo esc_html(number_format_i18n($result['fees'] ?? 0, 2)); ?>
                        </p><p>
                            Precio neto final (con mínimo y redondeo): S/ <?php echo esc_html(number_format_i18n($result['net'], 2)); ?>
                        </p><p>
                            IGV calculado:
                            S/ <?php echo esc_html(number_format_i18n($result['tax'], 2)); ?>
                        </p>
                    </details>

                <?php endif; ?>

            <?php endif; ?>

        </div>

        <p>
            <em>
                El porcentaje usa un recargo sobre costo como
                supuesto provisional. Antes de sincronizar
                se deben aprobar margenes, redondeo y
                configuracion fiscal de WooCommerce.
            </em>
        </p>
    </div>

    <?php
}