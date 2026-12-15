<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registrar el menu de vista previa.
 */
add_action(
    'admin_menu',
    'ccds_add_catalog_audit_menu'
);

function ccds_add_catalog_audit_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Vista previa de importacion',
        'Vista previa de importacion',
        'manage_options',
        'ccds-catalog-audit',
        'ccds_render_catalog_audit_page'
    );
}

/**
 * Pantalla de comprobacion individual y por lotes.
 * No modifica WooCommerce.
 */
function ccds_render_catalog_audit_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $sku = '';
    $batch_text = '';
    $single = null;
    $batch = null;

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

        check_admin_referer(
            'ccds_catalog_audit',
            'ccds_catalog_nonce'
        );

        // Comprobacion individual.
        if (isset($_POST['ccds_catalog_submit'])) {

            $sku = isset($_POST['ccds_catalog_sku'])
                && is_string($_POST['ccds_catalog_sku'])
                ? sanitize_text_field(
                    wp_unslash($_POST['ccds_catalog_sku'])
                )
                : '';

            $single = ccds_preview_catalog_sku($sku);
        }

        // Comprobacion por lotes.
        if (isset($_POST['ccds_batch_submit'])) {

            $batch_text = isset($_POST['ccds_batch_skus'])
                && is_string($_POST['ccds_batch_skus'])
                ? sanitize_textarea_field(
                    wp_unslash($_POST['ccds_batch_skus'])
                )
                : '';

            $batch = ccds_preview_catalog_batch(
                $batch_text
            );
        }
    }
    ?>

    <div class="wrap" id="ccds-admin">

        <h1>Vista previa de importacion</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Comprobaciones locales de SKU.
            No se crean productos, no se modifican
            precios ni stock y no se consulta Deltron.
        </p>

        <div class="card">

            <details open>

                <summary>
                    <strong>Comprobar un SKU</strong>
                </summary>

                <div class="inside">

                    <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

                        <?php
                        wp_nonce_field(
                            'ccds_catalog_audit',
                            'ccds_catalog_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds_catalog_sku">
                                SKU individual
                            </label>
                        </p>

                        <p>
                            <input
                                type="text"
                                id="ccds_catalog_sku"
                                name="ccds_catalog_sku"
                                maxlength="191"
                                required
                                value="<?php echo esc_attr($sku); ?>"
                            >
                        </p>

                        <?php
                        submit_button(
                            'Evaluar SKU',
                            'primary',
                            'ccds_catalog_submit'
                        );
                        ?>

                    </form>

                    <?php if (is_array($single)) : ?>

                        <div class="notice notice-info inline">

                            <p>
                                <?php
                                echo esc_html(
                                    $single['message'] ??
                                    'Sin resultado'
                                );
                                ?>
                            </p>

                        </div>

                        <p>
                            Estado:

                            <strong>
                                <?php
                                echo esc_html(
                                    $single['status'] ?? 'blocked'
                                );
                                ?>
                            </strong>

                            <?php if (!empty($single['product_id'])) : ?>

                                | ID WooCommerce:

                                <?php
                                echo esc_html(
                                    $single['product_id']
                                );
                                ?>

                            <?php endif; ?>
                        </p>

                    <?php endif; ?>

                </div>

            </details>

        </div>

        <div class="card">

            <details open>

                <summary>
                    <strong>
                        Comprobar lote (maximo 10 SKU)
                    </strong>
                </summary>

                <div class="inside">

                    <p>
                        Escribe un SKU por linea.
                        Se comprobaran coincidencias
                        y duplicados dentro del lote.
                    </p>

                    <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

                        <?php
                        wp_nonce_field(
                            'ccds_catalog_audit',
                            'ccds_catalog_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds_batch_skus">
                                SKU del lote
                            </label>
                        </p>

                        <p>
                            <textarea
                                id="ccds_batch_skus"
                                name="ccds_batch_skus"
                                rows="7"
                                style="width:100%;max-width:550px;"
                                required
                            ><?php echo esc_textarea($batch_text); ?></textarea>
                        </p>

                        <?php
                        submit_button(
                            'Analizar lote',
                            'secondary',
                            'ccds_batch_submit'
                        );
                        ?>

                    </form>

                    <?php if (is_array($batch)) : ?>

                        <div class="notice notice-<?php
                            echo !empty($batch['ok'])
                                ? 'info'
                                : 'error';
                        ?> inline">

                            <p>
                                <?php
                                echo esc_html(
                                    $batch['message']
                                );
                                ?>
                            </p>

                        </div>

                        <?php if (!empty($batch['ok'])) : ?>

                            <p>
                                <strong>Total:</strong>
                                <?php echo count($batch['rows']); ?> SKU.

                                <strong>Protegidos:</strong>
                                <?php
                                echo (int) (
                                    $batch['counts']['protected'] ?? 0
                                );
                                ?>.

                                <strong>Candidatos:</strong>
                                <?php
                                echo (int) (
                                    $batch['counts']['candidate'] ?? 0
                                );
                                ?>.

                                <strong>Bloqueados:</strong>
                                <?php
                                echo (int) (
                                    $batch['counts']['blocked'] ?? 0
                                );
                                ?>.
                            </p>

                            <div style="overflow-x:auto;">

                                <table class="widefat striped">

                                    <thead>
                                        <tr>
                                            <th>SKU</th>
                                            <th>Estado</th>
                                            <th>ID</th>
                                            <th>Detalle</th>
                                        </tr>
                                    </thead>

                                    <tbody>

                                        <?php foreach (
                                            $batch['rows'] as $row
                                        ) : ?>

                                            <tr>

                                                <td>
                                                    <code>
                                                        <?php
                                                        echo esc_html(
                                                            $row['sku']
                                                        );
                                                        ?>
                                                    </code>
                                                </td>

                                                <td>
                                                    <?php
                                                    echo esc_html(
                                                        $row['status']
                                                    );
                                                    ?>
                                                </td>

                                                <td>
                                                    <?php
                                                    echo $row['product_id']
                                                        ? (int) $row['product_id']
                                                        : '—';
                                                    ?>
                                                </td>

                                                <td>
                                                    <?php
                                                    echo esc_html(
                                                        $row['message']
                                                    );
                                                    ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                    <?php endif; ?>

                    <p class="description">
                        El estado candidate no autoriza
                        importar, vincular ni publicar.
                        Se requiere validacion y aprobacion.
                    </p>

                </div>

            </details>

        </div>

        <?php ccds_render_mock_dry_run_card(); ?>
        <?php ccds_render_mock_draft_card(); ?>

    </div>

    <?php
}

/**
 * Panel de simulacion de productos completos.
 */
function ccds_render_mock_dry_run_card() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $input = '';
    $result = null;

    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
        isset($_POST['ccds_mock_submit'])
    ) {

        check_admin_referer(
            'ccds_catalog_audit',
            'ccds_catalog_nonce'
        );

        $input = isset($_POST['ccds_mock_records'])
            && is_string($_POST['ccds_mock_records'])
            ? sanitize_textarea_field(
                wp_unslash($_POST['ccds_mock_records'])
            )
            : '';

        $result = ccds_preview_mock_product_lines(
            $input
        );
    }
    ?>

    <div class="card">

        <details open>

            <summary>
                <strong>
                    Simular productos completos (maximo 10)
                </strong>
            </summary>

            <div class="inside">

                <p>
                    Formato de ensayo:
                    <code>SKU|Nombre|CostoUSD|Stock</code>
                    un producto por linea.
                </p>

                <p>
                    Este formato NO es el JSON
                    oficial de Deltron.
                    Solo lectura.
                </p>

                <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

                    <?php
                    wp_nonce_field(
                        'ccds_catalog_audit',
                        'ccds_catalog_nonce'
                    );
                    ?>

                    <p>
                        <label for="ccds_mock_records">
                            Productos de prueba
                        </label>
                        <br>

                        <textarea
                            id="ccds_mock_records"
                            name="ccds_mock_records"
                            rows="7"
                            maxlength="12000"
                            required
                            style="width:100%;max-width:680px;"
                        ><?php echo esc_textarea($input); ?></textarea>
                    </p>

                    <?php
                    submit_button(
                        'Simular productos',
                        'secondary',
                        'ccds_mock_submit'
                    );
                    ?>

                </form>

                <?php if (is_array($result)) : ?>

                    <div class="notice notice-<?php
                        echo !empty($result['ok'])
                            ? 'info'
                            : 'error';
                    ?> inline">

                        <p>
                            <?php
                            echo esc_html(
                                $result['message']
                            );
                            ?>
                        </p>

                    </div>

                    <?php if (!empty($result['ok'])) : ?>

                        <p>
                            <strong>Protegidos:</strong>
                            <?php
                            echo (int) (
                                $result['counts']['protected'] ?? 0
                            );
                            ?>

                            <strong>Candidatos:</strong>
                            <?php
                            echo (int) (
                                $result['counts']['candidate'] ?? 0
                            );
                            ?>

                            <strong>Bloqueados:</strong>
                            <?php
                            echo (int) (
                                $result['counts']['blocked'] ?? 0
                            );
                            ?>
                        </p>

                        <div style="overflow-x:auto;">

                            <table class="widefat striped">

                                <thead>
                                    <tr>
                                        <th>SKU</th>
                                        <th>Producto</th>
                                        <th>Costo USD</th>
                                        <th>Stock</th>
                                        <th>Estado</th>
                                        <th>Motivo</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $result['rows'] as $row
                                    ) : ?>

                                        <tr>

                                            <td>
                                                <code>
                                                    <?php
                                                    echo esc_html(
                                                        $row['sku']
                                                    );
                                                    ?>
                                                </code>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['name']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['cost']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['stock']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <strong>
                                                    <?php
                                                    echo esc_html(
                                                        $row['status']
                                                    );
                                                    ?>
                                                </strong>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['message']
                                                );
                                                ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

                <p class="description">
                    Ni candidate ni linked autorizan
                    crear, publicar o actualizar
                    productos desde esta pantalla.
                </p>

            </div>

        </details>

    </div>

    <?php
}

/**
 * Procesar la creacion manual de borradores.
 */
add_action(
    'admin_post_ccds_create_mock_drafts',
    'ccds_handle_create_mock_drafts'
);

function ccds_handle_create_mock_drafts() {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_create_mock_drafts',
        'ccds_mock_nonce'
    );

    $confirmed = isset($_POST['ccds_mock_confirm']) &&
        $_POST['ccds_mock_confirm'] === '1';

    $text = isset($_POST['ccds_mock_import_text']) &&
        is_string($_POST['ccds_mock_import_text'])
        ? wp_unslash($_POST['ccds_mock_import_text'])
        : '';

    if (!$confirmed) {

        $result = array(
            'ok' => false,
            'message' => 'Debes confirmar la creacion manual.',
            'rows' => array()
        );

    } elseif (!function_exists('ccds_create_mock_drafts')) {

        $result = array(
            'ok' => false,
            'message' => 'El importador local no esta cargado.',
            'rows' => array()
        );

    } else {

        $result = ccds_create_mock_drafts($text);
    }

    set_transient(
        'ccds_mock_draft_result_' . get_current_user_id(),
        $result,
        10 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-catalog-audit',
                'ccds_mock_done' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

/**
 * Dibujar el formulario de borradores ficticios.
 */
function ccds_render_mock_draft_card() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $result = null;

    if (isset($_GET['ccds_mock_done'])) {

        $key = 'ccds_mock_draft_result_' .
            get_current_user_id();

        $result = get_transient($key);

        delete_transient($key);
    }
    ?>

    <div class="card">

        <details>

            <summary>
                <strong>
                    Crear borradores ficticios (solo LocalWP)
                </strong>
            </summary>

            <div class="inside">

                <p>
                    Crea productos de ensayo en borrador.
                    No asigna precios comerciales,
                    no publica productos y
                    no vincula con Deltron.
                </p>

                <?php if (
                    !function_exists('ccds_create_mock_drafts') ||
                    !ccds_mock_drafts_allowed()
                ) : ?>

                    <div class="notice notice-error inline">
                        <p>
                            Importador no disponible o sitio
                            distinto de compuciber-deltron-dev.local.
                        </p>
                    </div>

                <?php else : ?>

                    <form class="ccds-ajax-form"
                        method="post"
                        action="<?php echo esc_url(
                            admin_url('admin-post.php')
                        ); ?>"
                    >

                        <input
                            type="hidden"
                            name="action"
                            value="ccds_create_mock_drafts"
                        >

                        <?php
                        wp_nonce_field(
                            'ccds_create_mock_drafts',
                            'ccds_mock_nonce'
                        );
                        ?>

                        <p>
                            <label for="ccds_mock_import_text">
                                <strong>
                                    SKU|Nombre|CostoUSD|Stock
                                </strong>
                            </label>
                        </p>

                        <textarea
                            id="ccds_mock_import_text"
                            name="ccds_mock_import_text"
                            rows="7"
                            maxlength="12000"
                            required
                            style="width:100%;max-width:680px;"
                        ></textarea>

                        <p class="description">
                            Admite entre 1 y 10 registros.
                            Solo SKU ficticios DL-SIM-DRAFT.
                        </p>

                        <p>
                            <label>
                                <input
                                    type="checkbox"
                                    name="ccds_mock_confirm"
                                    value="1"
                                    required
                                >
                                Confirmo que creare borradores
                                ficticios en mi sitio local.
                            </label>
                        </p>

                        <?php
                        submit_button(
                            'Crear borradores de prueba',
                            'secondary'
                        );
                        ?>

                    </form>

                <?php endif; ?>

                <?php if (is_array($result)) : ?>

                    <div class="notice notice-<?php
                        echo !empty($result['ok'])
                            ? 'info'
                            : 'error';
                    ?> inline">

                        <p>
                            <?php
                            echo esc_html(
                                $result['message']
                            );
                            ?>
                        </p>

                    </div>

                    <?php if (!empty($result['rows'])) : ?>

                        <div style="overflow-x:auto;">

                            <table class="widefat striped">

                                <thead>
                                    <tr>
                                        <th>SKU</th>
                                        <th>Resultado</th>
                                        <th>ID</th>
                                        <th>Detalle</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $result['rows'] as $row
                                    ) : ?>

                                        <tr>

                                            <td>
                                                <code>
                                                    <?php
                                                    echo esc_html(
                                                        $row['sku']
                                                    );
                                                    ?>
                                                </code>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['status']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo (int) $row['id'] ?: '—';
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $row['detail']
                                                );
                                                ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </details>

    </div>

    <?php
}