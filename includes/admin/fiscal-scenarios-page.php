<?php
/**
 * Simulador fiscal de ensayo.
 * No modifica WooCommerce ni consulta Deltron.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action(
    'admin_menu',
    'ccds_register_fiscal_scenarios_menu'
);

function ccds_register_fiscal_scenarios_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Escenarios fiscales',
        'Escenarios fiscales',
        'manage_options',
        'ccds-fiscal-scenarios',
        'ccds_render_fiscal_scenarios_page'
    );
}

function ccds_render_fiscal_scenarios_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = get_option(
        'ccds_commercial_settings',
        array()
    );

    $settings = is_array($settings)
        ? $settings
        : array();

    $rate = isset($settings['igv'])
        && is_numeric($settings['igv'])
            ? (float) $settings['igv']
            : -1;

    $net_input = '3530.00';

    if (isset($_POST['ccds_fiscal_submit'])) {

        check_admin_referer(
            'ccds_fiscal_test',
            'ccds_fiscal_nonce'
        );

        $net_input = isset($_POST['ccds_net'])
            && is_scalar($_POST['ccds_net'])
                ? sanitize_text_field(
                    wp_unslash($_POST['ccds_net'])
                )
                : '';
    }

    $net_input = trim($net_input);

    $valid_net = (bool) preg_match(
        '/^\d+(?:[.,]\d{1,2})?$/',
        $net_input
    );

    $net = $valid_net
        ? (float) str_replace(',', '.', $net_input)
        : 0;

    $valid = $valid_net
        && is_finite($net)
        && $net > 0
        && $net <= 100000000
        && is_finite($rate)
        && $rate >= 0
        && $rate <= 100;

    $currency = function_exists(
        'get_woocommerce_currency'
    )
        ? get_woocommerce_currency()
        : 'Sin WooCommerce';

    $taxes_on = get_option(
        'woocommerce_calc_taxes',
        'no'
    ) === 'yes';

    $price_mode = get_option(
        'woocommerce_prices_include_tax',
        'no'
    ) === 'yes';

    ?>

    <div class="wrap">

        <h1>Escenarios fiscales de ensayo</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Comparacion matematica de escenarios
            hipoteticos. No consulta Deltron,
            no modifica productos ni cambia impuestos.
        </p>

        <details>

            <summary>
                <strong>
                    Configuracion detectada en esta tienda
                </strong>
            </summary>

            <p>
                Moneda:
                <?php echo esc_html($currency); ?>
            </p>

            <p>
                Impuestos:
                <?php
                echo $taxes_on
                    ? 'Activados'
                    : 'Desactivados';
                ?>
            </p>

            <p>
                Precios introducidos:
                <?php
                echo $price_mode
                    ? 'Con impuestos'
                    : 'Sin impuestos';
                ?>
            </p>

            <p>
                Estos datos son informativos.
                Los escenarios no cambian
                la configuracion de la tienda.
            </p>

        </details>

        <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

            <?php
            wp_nonce_field(
                'ccds_fiscal_test',
                'ccds_fiscal_nonce'
            );
            ?>

            <p>
                <label for="ccds_net">
                    <strong>
                        Precio comercial de ensayo
                        sin IGV (S/)
                    </strong>
                </label>
            </p>

            <p>
                <input
                    id="ccds_net"
                    name="ccds_net"
                    type="text"
                    inputmode="decimal"
                    value="<?php echo esc_attr($net_input); ?>"
                    required
                >
            </p>

            <p>
                IGV del plugin:
                <?php
                echo $rate >= 0 && $rate <= 100
                    ? esc_html(number_format($rate, 2)) . ' %'
                    : 'No configurado';
                ?>
            </p>

            <?php
            submit_button(
                'Comparar escenarios',
                'primary',
                'ccds_fiscal_submit'
            );
            ?>

        </form>

        <?php if (!$valid) : ?>

            <div class="notice notice-warning inline">
                <p>
                    Introduce un precio positivo valido
                    y configura un IGV entre 0 y 100 %
                    en Deltron Sync.
                </p>
            </div>

        <?php else : ?>

            <?php

            $tax = round(
                $net * $rate / 100,
                2
            );

            $gross = round(
                $net + $tax,
                2
            );

            $extra = round(
                $gross * $rate / 100,
                2
            );

            $money = static function ($amount) {

                return 'S/ ' . number_format(
                    $amount,
                    2,
                    '.',
                    ','
                );
            };

            ?>

            <h2>Comparacion de escenarios</h2>

            <table class="widefat striped"
                   style="max-width:1000px">

                <thead>
                    <tr>
                        <th>Escenario</th>
                        <th>Precio ingresado</th>
                        <th>Impuesto simulado</th>
                        <th>Total del producto</th>
                    </tr>
                </thead>

                <tbody>

                    <tr>
                        <td>
                            A. Precio sin IGV,
                            con impuesto aplicado
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($net));
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($tax));
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($gross));
                            ?>
                        </td>
                    </tr>

                    <tr>
                        <td>
                            B. Sin tasa fiscal aplicable
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($net));
                            ?>
                        </td>

                        <td>S/ 0.00</td>

                        <td>
                            <?php
                            echo esc_html($money($net));
                            ?>
                        </td>
                    </tr>

                    <tr>
                        <td>
                            C. Precio con IGV incluido,
                            con tasa equivalente
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($gross));
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($tax));
                            ?>
                            incluido
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($gross));
                            ?>
                        </td>
                    </tr>

                    <tr>
                        <td>
                            D. ERROR: Precio con IGV
                            ingresado como sin IGV
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($gross));
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html($money($extra));
                            ?>
                        </td>

                        <td>
                            <?php
                            echo esc_html(
                                $money(
                                    round(
                                        $gross + $extra,
                                        2
                                    )
                                )
                            );
                            ?>
                        </td>
                    </tr>

                </tbody>

            </table>

            <div class="notice notice-warning inline">

                <p>
                    Estos escenarios son ejemplos
                    matematicos, no pruebas del
                    checkout real.

                    No autorizan importar ni
                    actualizar precios.

                    La tasa final depende del producto,
                    la ubicacion y las reglas fiscales.
                </p>

            </div>

        <?php endif; ?>

    </div>

    <?php
}