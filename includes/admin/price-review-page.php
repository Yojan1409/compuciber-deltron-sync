<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registrar el submenu de revision de precios.
 */
add_action(
    'admin_menu',
    'ccds_register_price_review_menu'
);

function ccds_register_price_review_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Revision de precios',
        'Revision de precios',
        'manage_options',
        'ccds-price-review',
        'ccds_render_price_review_page'
    );
}

/**
 * Mostrar el simulador de cambios sospechosos.
 * No modifica productos ni realiza peticiones a Deltron.
 */
function ccds_render_price_review_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $old = '500.00';
    $new = '650.00';
    $limit = '20';
    $review = null;

    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' &&
        isset($_POST['ccds_review_submit'])
    ) {

        check_admin_referer(
            'ccds_review_price',
            'ccds_review_nonce'
        );

        $fields = array(
            'ccds_old_price' => '',
            'ccds_new_price' => '',
            'ccds_limit' => ''
        );

        foreach ($fields as $key => $unused) {

            if (
                isset($_POST[$key]) &&
                is_scalar($_POST[$key])
            ) {

                $fields[$key] = sanitize_text_field(
                    wp_unslash($_POST[$key])
                );
            }
        }

        $old = $fields['ccds_old_price'];
        $new = $fields['ccds_new_price'];
        $limit = $fields['ccds_limit'];

        $review = ccds_review_price_change(
            $old,
            $new,
            $limit
        );
    }
    ?>

    <div class="wrap" id="ccds-admin">

        <h1>Revision de precios</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Analiza cambios de precios antes de
            permitir una futura sincronizacion.
        </p>

        <p>
            <strong>Modo simulacion:</strong>
            no modifica productos ni se conecta
            con Deltron.
        </p>

        <div class="card" style="max-width:780px;">

            <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

                <?php
                wp_nonce_field(
                    'ccds_review_price',
                    'ccds_review_nonce'
                );
                ?>

                <p>
                    <label for="ccds_old_price">
                        <strong>Precio actual (S/)</strong>
                    </label>
                    <br>

                    <input
                        id="ccds_old_price"
                        name="ccds_old_price"
                        type="text"
                        inputmode="decimal"
                        required
                        value="<?php echo esc_attr($old); ?>"
                    >
                </p>

                <p>
                    <label for="ccds_new_price">
                        <strong>Precio propuesto (S/)</strong>
                    </label>
                    <br>

                    <input
                        id="ccds_new_price"
                        name="ccds_new_price"
                        type="text"
                        inputmode="decimal"
                        required
                        value="<?php echo esc_attr($new); ?>"
                    >
                </p>

                <p>
                    <label for="ccds_limit">
                        <strong>Umbral de alerta (%)</strong>
                    </label>
                    <br>

                    <input
                        id="ccds_limit"
                        name="ccds_limit"
                        type="text"
                        inputmode="decimal"
                        required
                        value="<?php echo esc_attr($limit); ?>"
                    >

                    <br>

                    <span class="description">
                        El 20 % es un valor de prueba.
                        No es una politica comercial definitiva.
                    </span>
                </p>

                <p class="description">
                    Los precios deben estar en soles
                    y tener el mismo tratamiento de IGV.
                </p>

                <?php
                submit_button(
                    'Analizar cambio',
                    'primary',
                    'ccds_review_submit'
                );
                ?>

            </form>

            <?php if ($review !== null) : ?>

                <?php
                $notice = $review['status'] === 'normal'
                    ? 'success'
                    : (
                        $review['status'] === 'review'
                        ? 'warning'
                        : 'error'
                    );
                ?>

                <div class="notice notice-<?php
                    echo esc_attr($notice);
                ?> inline">

                    <p>
                        <?php
                        echo esc_html(
                            $review['message']
                        );
                        ?>
                    </p>

                </div>

                <?php if (
                    isset($review['change_percent'])
                ) : ?>

                    <details>

                        <summary>
                            <strong>
                                Ver detalle del analisis
                            </strong>
                        </summary>

                        <p>
                            Variacion calculada:

                            <strong>
                                <?php
                                echo esc_html(
                                    number_format_i18n(
                                        $review['change_percent'],
                                        2
                                    )
                                );
                                ?> %
                            </strong>
                        </p>

                        <p>
                            Umbral utilizado:
                            <?php echo esc_html($limit); ?> %.
                        </p>

                        <p>
                            Esta prueba no aprueba ni
                            aplica cambios de precio.
                        </p>

                    </details>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    </div>

    <?php
}