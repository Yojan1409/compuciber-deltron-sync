<?php
/**
 * CompuCiber Deltron Sync
 * Administracion de reglas comerciales.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action(
    'admin_menu',
    'ccds_register_margin_rules_menu'
);

add_action(
    'admin_post_ccds_save_margin_rule',
    'ccds_handle_margin_rule_post'
);

/**
 * Registrar el submenu.
 */
function ccds_register_margin_rules_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Margenes por categoria y producto',
        'Reglas de margen',
        'manage_options',
        'ccds-margin-rules',
        'ccds_render_margin_rules_page'
    );
}

/**
 * Procesar el guardado o eliminacion.
 */
function ccds_handle_margin_rule_post() {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso no autorizado.');
    }

    check_admin_referer(
        'ccds_edit_margin_rule',
        'ccds_rule_nonce'
    );

    $scope = isset($_POST['ccds_scope'])
        && is_string($_POST['ccds_scope'])
        ? sanitize_key(
            wp_unslash($_POST['ccds_scope'])
        )
        : '';

    $id = isset($_POST['ccds_object_id'])
        && is_scalar($_POST['ccds_object_id'])
        ? absint(
            wp_unslash($_POST['ccds_object_id'])
        )
        : 0;

    $operation = isset($_POST['ccds_rule_operation'])
        && is_string($_POST['ccds_rule_operation'])
        ? sanitize_key(
            wp_unslash($_POST['ccds_rule_operation'])
        )
        : '';

    $type = isset($_POST['ccds_margin_type'])
        && is_string($_POST['ccds_margin_type'])
        ? sanitize_key(
            wp_unslash($_POST['ccds_margin_type'])
        )
        : '';

    $value = isset($_POST['ccds_margin_value'])
        && is_scalar($_POST['ccds_margin_value'])
        ? sanitize_text_field(
            wp_unslash($_POST['ccds_margin_value'])
        )
        : '';

    $result = ccds_change_specific_margin_rule(
        $scope,
        $id,
        $operation,
        $type,
        $value
    );

    $notice = is_wp_error($result)
        ? 'invalid'
        : $result;

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-margin-rules',
                'ccds_notice' => $notice
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

/**
 * Mostrar los campos comunes del formulario.
 */
function ccds_margin_rule_fields($prefix) {
    ?>
    <p>
        <label for="ccds-type-<?php echo esc_attr($prefix); ?>">
            Tipo de margen
        </label>
        <br>

        <select
            id="ccds-type-<?php echo esc_attr($prefix); ?>"
            name="ccds_margin_type"
        >
            <option value="percentage">
                Porcentaje (%)
            </option>

            <option value="fixed">
                Monto fijo (S/)
            </option>
        </select>
    </p>

    <p>
        <label for="ccds-value-<?php echo esc_attr($prefix); ?>">
            Valor del margen
        </label>
        <br>

        <input
            id="ccds-value-<?php echo esc_attr($prefix); ?>"
            type="number"
            min="0"
            step="0.01"
            name="ccds_margin_value"
            placeholder="Ejemplo: 15.00"
        >
    </p>

    <p>
        <button
            type="submit"
            class="button button-primary"
            name="ccds_rule_operation"
            value="save"
        >
            Guardar regla
        </button>

        <button
            type="submit"
            class="button"
            name="ccds_rule_operation"
            value="delete"
            formnovalidate
        >
            Quitar regla
        </button>
    </p>
    <?php
}

/**
 * Mostrar pantalla administrativa.
 */
function ccds_render_margin_rules_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $categories = get_terms(
        array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false
        )
    );

    if (is_wp_error($categories)) {
        $categories = array();
    }

    $brands = taxonomy_exists('product_brand') ? get_terms(array('taxonomy'=>'product_brand','hide_empty'=>false)) : array();
    if (is_wp_error($brands)) { $brands = array(); }
    $rules = ccds_get_margin_rules();

    $messages = array(
        'saved' => array(
            'success',
            'Regla comercial guardada correctamente.'
        ),
        'deleted' => array(
            'success',
            'Regla comercial eliminada correctamente.'
        ),
        'unchanged' => array(
            'info',
            'No habia cambios para guardar.'
        ),
        'invalid' => array(
            'error',
            'No se pudo guardar. Revisa los datos.'
        )
    );

    $notice = isset($_GET['ccds_notice'])
        && is_string($_GET['ccds_notice'])
        ? sanitize_key(
            wp_unslash($_GET['ccds_notice'])
        )
        : '';
    ?>

    <div class="wrap" id="ccds-admin">

        <h1>Reglas de margen - Deltron Sync</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Configura la utilidad por producto, categoría o marca. Prioridad: producto > categoría > marca > general.
            Estos cambios no modifican precios actuales.
        </p>

        <?php if (isset($messages[$notice])) : ?>

            <div class="notice notice-<?php
                echo esc_attr($messages[$notice][0]);
            ?> is-dismissible ccds-operation-feedback">

                <p>
                    <?php
                    echo esc_html(
                        $messages[$notice][1]
                    );
                    ?>
                </p>

            </div>

        <?php endif; ?>

        <div class="card">

            <details open>

                <summary>Margen por categoria</summary>

                <div class="inside">

                    <p>
                        Selecciona una categoria de WooCommerce.
                    </p>

                    <form class="ccds-ajax-form"
                        method="post"
                        action="<?php echo esc_url(
                            admin_url('admin-post.php')
                        ); ?>"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="ccds_save_margin_rule"
                        >

                        <input
                            type="hidden"
                            name="ccds_scope"
                            value="category"
                        >

                        <?php
                        wp_nonce_field(
                            'ccds_edit_margin_rule',
                            'ccds_rule_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds-category">
                                Categoria
                            </label>
                            <br>

                            <select
                                id="ccds-category"
                                name="ccds_object_id"
                                required
                            >
                                <option value="">
                                    Selecciona una categoria
                                </option>

                                <?php foreach ($categories as $category) : ?>

                                    <option value="<?php
                                        echo esc_attr(
                                            $category->term_id
                                        );
                                    ?>">
                                        <?php
                                        echo esc_html(
                                            $category->name
                                        );
                                        ?>
                                    </option>

                                <?php endforeach; ?>
                            </select>
                        </p>

                        <?php ccds_margin_rule_fields('cat'); ?>

                    </form>

                </div>

            </details>

        </div>

        <div class="card">

            <details>

                <summary>Margen por marca</summary>

                <div class="inside">

                    <p>
                        Selecciona una marca de WooCommerce.
                    </p>

                    <form class="ccds-ajax-form"
                        method="post"
                        action="<?php echo esc_url(
                            admin_url('admin-post.php')
                        ); ?>"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="ccds_save_margin_rule"
                        >

                        <input
                            type="hidden"
                            name="ccds_scope"
                            value="brand"
                        >

                        <?php
                        wp_nonce_field(
                            'ccds_edit_margin_rule',
                            'ccds_rule_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds-brand">
                                Marca
                            </label>
                            <br>

                            <select
                                id="ccds-brand"
                                name="ccds_object_id"
                                required
                            >
                                <option value="">
                                    Selecciona una marca
                                </option>

                                <?php foreach ($brands as $brand) : ?>

                                    <option value="<?php
                                        echo esc_attr(
                                            $brand->term_id
                                        );
                                    ?>">
                                        <?php
                                        echo esc_html(
                                            $brand->name
                                        );
                                        ?>
                                    </option>

                                <?php endforeach; ?>
                            </select>
                        </p>

                        <?php ccds_margin_rule_fields('brand'); ?>

                    </form>

                </div>

            </details>

        </div>

        <div class="card">

            <details>

                <summary>Margen por producto</summary>

                <div class="inside">

                    <p>
                        Introduce el ID de un producto
                        existente en WooCommerce.
                    </p>

                    <form class="ccds-ajax-form"
                        method="post"
                        action="<?php echo esc_url(
                            admin_url('admin-post.php')
                        ); ?>"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="ccds_save_margin_rule"
                        >

                        <input
                            type="hidden"
                            name="ccds_scope"
                            value="product"
                        >

                        <?php
                        wp_nonce_field(
                            'ccds_edit_margin_rule',
                            'ccds_rule_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds-product">
                                ID del producto
                            </label>
                            <br>

                            <input
                                id="ccds-product"
                                type="number"
                                min="1"
                                name="ccds_object_id"
                                required
                            >
                        </p>

                        <?php ccds_margin_rule_fields('prod'); ?>

                    </form>

                </div>

            </details>

        </div>

        <div class="card">

            <details>

                <summary>Reglas guardadas</summary>

                <div class="inside">

                    <?php
                    foreach (
                        array(
                            'categories' => 'Categorias',
                            'brands' => 'Marcas',
                            'products' => 'Productos'
                        ) as $key => $label
                    ) :
                    ?>

                        <h3><?php echo esc_html($label); ?></h3>

                        <table class="widefat striped">

                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Tipo</th>
                                    <th>Valor</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php
                                $items = $rules[$key];

                                ksort($items, SORT_NUMERIC);

                                $items = array_slice(
                                    $items,
                                    0,
                                    30,
                                    true
                                );
                                ?>

                                <?php if (empty($items)) : ?>

                                    <tr>
                                        <td colspan="3">
                                            No hay reglas guardadas.
                                        </td>
                                    </tr>

                                <?php else : ?>

                                    <?php foreach ($items as $id => $rule) : ?>

                                        <tr>
                                            <td>
                                                <?php echo esc_html($id); ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo ($rule['type'] ?? '') === 'fixed'
                                                    ? 'Monto fijo (S/)'
                                                    : 'Porcentaje (%)';
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $rule['value'] ?? ''
                                                );
                                                ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    <?php endforeach; ?>

                    <p>
                        Se muestran hasta 30 reglas
                        por tipo en esta vista inicial.
                    </p>

                </div>

            </details>

        </div>

    </div>

    <?php
}