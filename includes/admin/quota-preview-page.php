<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action(
    'admin_menu',
    'ccds_register_quota_preview_menu'
);

function ccds_register_quota_preview_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Simulador de cuotas API',
        'Cuotas API',
        'manage_options',
        'ccds-quota-preview',
        'ccds_render_quota_preview_page'
    );
}

function ccds_render_quota_preview_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $rules = ccds_quota_effective_rules();

    $api = 'catalog';
    $requested_raw = '1';

    $raw_used = array(
        'day' => '0',
        'four_hours' => '0',
        'hour' => '0',
        'minute' => '0'
    );

    $result = null;

    if (isset($_POST['ccds_quota_submit'])) {

        check_admin_referer(
            'ccds_quota_preview',
            'ccds_quota_nonce'
        );

        $api_value = isset($_POST['ccds_quota_api'])
            && is_scalar($_POST['ccds_quota_api'])
            ? sanitize_text_field(
                wp_unslash($_POST['ccds_quota_api'])
            )
            : '';

        $api = isset($rules[$api_value])
            ? $api_value
            : '';

        $requested_raw = isset($_POST['ccds_quota_requests'])
            && is_scalar($_POST['ccds_quota_requests'])
            ? trim(sanitize_text_field(
                wp_unslash($_POST['ccds_quota_requests'])
            ))
            : '';

        foreach ($raw_used as $window => $value) {

            $key = 'ccds_quota_' . $window;

            $raw_used[$window] = isset($_POST[$key])
                && is_scalar($_POST[$key])
                ? trim(sanitize_text_field(
                    wp_unslash($_POST[$key])
                ))
                : '';
        }

        $valid_numbers = ctype_digit($requested_raw)
            && strlen($requested_raw) <= 3;

        $used = array();

        foreach ($raw_used as $window => $value) {

            if (
                !ctype_digit($value) ||
                strlen($value) > 7
            ) {
                $valid_numbers = false;
            }

            $used[$window] = ctype_digit($value)
                && strlen($value) <= 7
                ? (int) $value
                : -1;
        }

        $result = $valid_numbers
            ? ccds_quota_evaluate_preview(
                $api,
                $used,
                (int) $requested_raw
            )
            : array(
                'valid' => false,
                'allowed' => false,
                'rows' => array()
            );
    }

    $window_labels = array(
        'day' => 'Consultas usadas hoy',
        'four_hours' => 'Consultas usadas en las ultimas 4 horas',
        'hour' => 'Consultas usadas en la ultima hora',
        'minute' => 'Consultas usadas en el ultimo minuto'
    );

    ?>

    <div class="wrap">

        <h1>Simulador de cuotas de Deltron</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Los limites son referencias de las
            capturas del portal API y pueden cambiar.

            Los consumos introducidos son ficticios.
            No se consulta Deltron.
        </p>

        <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

            <?php
            wp_nonce_field(
                'ccds_quota_preview',
                'ccds_quota_nonce'
            );
            ?>

            <p>
                <label for="ccds_quota_api">
                    <strong>API a simular</strong>
                </label>
            </p>

            <select
                name="ccds_quota_api"
                id="ccds_quota_api"
            >

                <?php foreach ($rules as $key => $rule) : ?>

                    <option
                        value="<?php echo esc_attr($key); ?>"
                        <?php selected($api, $key); ?>
                    >
                        <?php
                        echo esc_html($rule['label']);
                        ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <p>
                <label for="ccds_quota_requests">
                    <strong>
                        Solicitudes nuevas que se quieren hacer
                    </strong>
                </label>
            </p>

            <input
                type="number"
                id="ccds_quota_requests"
                name="ccds_quota_requests"
                min="1"
                max="100"
                step="1"
                value="<?php echo esc_attr($requested_raw); ?>"
                required
            >

            <details open>

                <summary>
                    <strong>
                        Consumo hipotetico por periodo
                    </strong>
                </summary>

                <p>
                    Introduce los valores del escenario.
                    Solo se evaluan los periodos que
                    correspondan a la API elegida.
                </p>

                <?php
                foreach ($window_labels as $window => $label) :
                ?>

                    <p>
                        <label
                            for="ccds_quota_<?php
                            echo esc_attr($window);
                            ?>"
                        >
                            <?php echo esc_html($label); ?>
                        </label>
                    </p>

                    <p>
                        <input
                            type="number"
                            min="0"
                            max="1000000"
                            step="1"
                            id="ccds_quota_<?php
                            echo esc_attr($window);
                            ?>"
                            name="ccds_quota_<?php
                            echo esc_attr($window);
                            ?>"
                            value="<?php
                            echo esc_attr($raw_used[$window]);
                            ?>"
                            required
                        >
                    </p>

                <?php endforeach; ?>

            </details>

            <?php
            submit_button(
                'Simular solicitud',
                'primary',
                'ccds_quota_submit'
            );
            ?>

        </form>

        <?php if ($result !== null) : ?>

            <?php if (empty($result['valid'])) : ?>

                <div class="notice notice-error inline">
                    <p>
                        Los datos del escenario no son
                        validos. Revisa los numeros.
                    </p>
                </div>

            <?php else : ?>

                <div class="notice <?php
                    echo $result['allowed']
                        ? 'notice-info'
                        : 'notice-warning';
                    ?> inline"
                >

                    <p>
                        <strong>
                            <?php
                            echo esc_html(
                                $result['allowed']
                                    ? 'Permitida en este escenario matematico.'
                                    : 'Bloqueada en este escenario matematico: limite excedido.'
                            );
                            ?>
                        </strong>
                    </p>

                </div>

                <table
                    class="widefat striped"
                    style="max-width:850px"
                >

                    <thead>
                        <tr>
                            <th>Periodo</th>
                            <th>Limite</th>
                            <th>Usadas</th>
                            <th>Disponibles</th>
                            <th>Resultado</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($result['rows'] as $row) : ?>

                            <tr>

                                <td>
                                    <?php
                                    echo esc_html(
                                        $window_labels[$row['window']]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo esc_html(
                                        (string) $row['limit']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo esc_html(
                                        (string) $row['used']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo esc_html(
                                        (string) $row['remaining']
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo $row['passes']
                                        ? 'Dentro del limite'
                                        : 'Excede el limite';
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php endif; ?>

        <?php endif; ?>

        <details>

            <summary>
                <strong>
                    Que falta para controlar cuotas reales
                </strong>
            </summary>

            <p>
                Este simulador no registra el consumo
                real ni bloquea otras pantallas.

                El cliente API debera usar estas
                reglas antes de cada llamada,
                registrar los consumos y respetar
                Retry-After ante errores HTTP 429.
            </p>

            <p>
                No se consulta Deltron, no se guardan
                credenciales y no se modifica WooCommerce.
            </p>

        </details>

    </div>

    <?php
}