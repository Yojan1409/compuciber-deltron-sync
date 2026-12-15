<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registrar la pantalla del historial.
 */
add_action(
    'admin_menu',
    'ccds_add_price_history_menu'
);

function ccds_add_price_history_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Historial de precios',
        'Historial de precios',
        'manage_options',
        'ccds-price-history',
        'ccds_render_price_history_page'
    );
}

/**
 * Guardar una copia de prueba.
 */
add_action(
    'admin_post_ccds_test_price_snapshot',
    'ccds_save_test_price_snapshot'
);

function ccds_save_test_price_snapshot() {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso no autorizado.');
    }

    check_admin_referer(
        'ccds_test_price_snapshot',
        'ccds_history_nonce'
    );

    $id = isset($_POST['product_id'])
        && is_scalar($_POST['product_id'])
        ? absint(wp_unslash($_POST['product_id']))
        : 0;

    $result = ccds_capture_price_snapshot(
        $id,
        'test'
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-price-history',
                'product_id' => $id,
                'ccds_result' => is_wp_error($result)
                    ? 'error'
                    : 'saved'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

/**
 * Mostrar la pantalla.
 */
function ccds_render_price_history_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $id = isset($_GET['product_id'])
        && is_scalar($_GET['product_id'])
        ? absint(wp_unslash($_GET['product_id']))
        : 0;

    $product = $id && function_exists('wc_get_product')
        ? wc_get_product($id)
        : false;

    $rows = $product
        ? ccds_get_price_snapshots($id)
        : array();

    $result = isset($_GET['ccds_result'])
        && is_string($_GET['ccds_result'])
        ? sanitize_key(wp_unslash($_GET['ccds_result']))
        : '';
    ?>

    <div class="wrap" id="ccds-admin">

        <h1>Historial de precios</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Registro local para futuras restauraciones.
            Guarda copias de seguridad. La restauracion manual solo se permite para productos Deltron vinculados y copias anteriores a una sincronizacion.
        </p>

        <?php if (isset($_GET['ccds_restore_done'])):
            $feedback = get_transient('ccds_restore_feedback_'.get_current_user_id());
            delete_transient('ccds_restore_feedback_'.get_current_user_id());
            if (is_array($feedback)): ?>
                <div class="notice notice-<?php echo !empty($feedback['ok'])?'success':'error'; ?> inline ccds-operation-feedback"><p><?php echo esc_html($feedback['message']); ?></p></div>
            <?php endif;
        endif; ?>

        <?php if (!ccds_price_history_ready()) : ?>

            <div class="notice notice-error inline">
                <p>
                    La tabla del historial no esta disponible.
                    Revisa la instalacion.
                </p>
            </div>

        <?php endif; ?>

        <?php if ($result === 'saved') : ?>

            <div class="notice notice-success inline ccds-operation-feedback">
                <p>
                    Copia de prueba guardada en el historial.
                </p>
            </div>

        <?php elseif ($result === 'error') : ?>

            <div class="notice notice-error inline ccds-operation-feedback">
                <p>
                    No se guardo la copia.
                    Comprueba que sea un producto simple.
                </p>
            </div>

        <?php endif; ?>

        <div class="card">

            <h2>Consultar un producto</h2>

            <form
                method="get"
                action="<?php echo esc_url(admin_url('admin.php')); ?>"
            >

                <input
                    type="hidden"
                    name="page"
                    value="ccds-price-history"
                >

                <label for="ccds_history_product_id">
                    ID de WooCommerce
                </label>

                <input
                    type="number"
                    id="ccds_history_product_id"
                    name="product_id"
                    min="1"
                    required
                    value="<?php echo esc_attr($id ?: ''); ?>"
                >

                <?php
                submit_button(
                    'Consultar',
                    'secondary',
                    'submit',
                    false
                );
                ?>

            </form>

        </div>

        <?php if ($id && !$product) : ?>

            <div class="notice notice-warning inline">
                <p>No existe un producto con ese ID.</p>
            </div>

        <?php endif; ?>

        <?php if ($product) : ?>

            <div class="card">

                <h2>
                    <?php echo esc_html($product->get_name()); ?>
                </h2>

                <p>
                    SKU:
                    <code>
                        <?php echo esc_html($product->get_sku()); ?>
                    </code>
                </p>

                <p>
                    Precio actual:
                    <strong>
                        <?php echo esc_html($product->get_price()); ?>
                    </strong>

                    (<?php
                    echo esc_html(get_woocommerce_currency());
                    ?>)
                </p>
                <?php

                $ccds_history_sku = (string) $product->get_meta(
                    '_ccds_deltron_sku',
                    true
                );

                $ccds_history_identity =
                    $ccds_history_sku !== ''
                    && function_exists('ccds_inspect_product_identity')
                        ? ccds_inspect_product_identity(
                            $id,
                            $ccds_history_sku
                        )
                        : '';

                ?>

                <p>

                    <a class="button button-secondary"
                    href="<?php echo esc_url(
                        get_edit_post_link($id)
                    ); ?>">

                        Abrir producto en WooCommerce

                    </a>

                    <?php if (in_array(
                        $ccds_history_identity,
                        array('matched', 'registry_pending'),
                        true
                    )) : ?>

                        <a class="button button-primary"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array(
                                    'page' => 'ccds-api-connection',
                                    'ccds_daily_product_id' => $id,
                                    'ccds_daily_sku' => $ccds_history_sku,
                                    'ccds_daily_preview' => '1'
                                ),
                                admin_url('admin.php')
                            ) . '#ccds-daily-preview'
                        ); ?>">

                            Ver datos comerciales

                        </a>

                        <a class="button button-secondary"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array(
                                    'page' => 'ccds-catalog-manager',
                                    'ccds_search_sku' => $ccds_history_sku
                                ),
                                admin_url('admin.php')
                            )
                        ); ?>">

                            Volver al catalogo

                        </a>

                    <?php endif; ?>

                </p>

                <hr>
                <form class="ccds-ajax-form"
                    method="post"
                    action="<?php echo esc_url(
                        admin_url('admin-post.php')
                    ); ?>"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="ccds_test_price_snapshot"
                    >

                    <input
                        type="hidden"
                        name="product_id"
                        value="<?php echo esc_attr($id); ?>"
                    >

                    <?php
                    wp_nonce_field(
                        'ccds_test_price_snapshot',
                        'ccds_history_nonce'
                    );
                    ?>

                    <?php if (
                        $product->is_type('simple') &&
                        ccds_price_history_ready()
                    ) : ?>

                        <?php
                        submit_button(
                            'Guardar copia de prueba',
                            'secondary',
                            'submit',
                            false
                        );
                        ?>

                    <?php else : ?>

                        <p>
                            La copia solo esta disponible
                            para productos simples.
                        </p>

                    <?php endif; ?>

                </form>

                <p class="description">
                    Solo guarda una copia en la tabla del plugin.
                    No modifica WooCommerce.
                    Las copias de prueba no se podran
                    utilizar para restaurar precios.
                </p>

            </div>

            <div class="card">

                <details open>

                    <summary>
                        <strong>
                            Ultimas 20 copias guardadas
                        </strong>
                    </summary>

                    <div class="inside">

                        <?php if (!$rows) : ?>

                            <p>
                                Todavia no hay copias
                                para este producto.
                            </p>

                        <?php else : ?>

                            <table class="widefat striped">

                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Fecha (UTC)</th>
                                        <th>Tipo</th>
                                        <th>Precio normal</th>
                                        <th>Oferta</th>
                                        <th>Comprobacion</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach ($rows as $row) : ?>

                                        <?php
                                        $data = json_decode(
                                            $row['snapshot_json'],
                                            true
                                        );

                                        $data = is_array($data)
                                            ? $data
                                            : array();
                                        ?>

                                        <tr>

                                            <td>
                                                <?php
                                                echo esc_html($row['id']);
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['created_at']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['snapshot_type'] === 'test'
                                                        ? 'Prueba'
                                                        : 'Antes de sincronizar'
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $data['regular_price'] ?? ''
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $data['sale_price'] ?? ''
                                                );
                                                ?>
                                            </td>
                                            <td>
                                                <?php
                                                $audit = ccds_audit_history_row(
                                                    $product,
                                                    $row
                                                );
                                                ?>

                                                <strong>
                                                    <?php echo esc_html($audit['label']); ?>
                                                </strong>

                                                <details>
                                                    <summary>Ver comparacion</summary>

                                                    <p>
                                                        <?php
                                                        echo esc_html($audit['message']);
                                                        ?>
                                                    </p>

                                                    <p>
                                                        Esta comprobacion es de solo lectura.
                                                        No modifica ni restaura precios.
                                                    </p>
                                                </details>
                                                <?php
                                                $restore_policy = ccds_check_snapshot_restore_policy(
                                                    $product,
                                                    $row
                                                );
                                                ?>

                                                <p>
                                                    <strong>Estado de recuperacion:</strong>
                                                    <?php
                                                    echo esc_html($restore_policy['label']);
                                                    ?>
                                                </p>

                                                <details>
                                                    <summary>Ver proteccion de recuperacion</summary>

                                                    <p>
                                                        <?php
                                                        echo esc_html($restore_policy['message']);
                                                        ?>
                                                    </p>

                                                    <?php if (($row['snapshot_type'] ?? '') === 'before_sync' &&
                                                        ccds_product_matches_deltron($product->get_id(),(string)$row['deltron_sku'])) : ?>
                                                        <form class="ccds-ajax-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                          <input type="hidden" name="action" value="ccds_restore_price">
                                                          <input type="hidden" name="ccds_snapshot_id" value="<?php echo (int)$row['id']; ?>">
                                                          <input type="hidden" name="ccds_product_id" value="<?php echo (int)$product->get_id(); ?>">
                                                          <?php wp_nonce_field('ccds_restore_price_'.$row['id'],'ccds_restore_nonce'); ?>
                                                          <label><input type="checkbox" name="ccds_confirm_restore" value="1" required> Confirmo restaurar esta copia y reemplazar los importes actuales.</label>
                                                          <p><button type="submit" class="button button-secondary">Restaurar precio</button></p>
                                                        </form>
                                                    <?php else : ?>
                                                        <p>Esta copia no es restaurable.</p>
                                                    <?php endif; ?>
                                                </details>                                                
                                            </td>                                            

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        <?php endif; ?>

                    </div>

                </details>

            </div>

        <?php endif; ?>

    </div>

    <?php
}