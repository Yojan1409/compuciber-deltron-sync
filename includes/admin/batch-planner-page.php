<?php
/**
 * Planificador de lotes de CompuCiber Deltron Sync.
 *
 * Solo simulacion.
 * No consulta la API ni modifica WooCommerce.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action(
    'admin_menu',
    'ccds_register_batch_planner_menu'
);

function ccds_register_batch_planner_menu() {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Planificador de lotes',
        'Planificador de lotes',
        'manage_options',
        'ccds-batch-planner',
        'ccds_render_batch_planner_page'
    );
}

/**
 * Calcula lotes locales, no solicitudes a Deltron.
 */
function ccds_plan_catalog_batches($total, $size) {

    $total = (int) $total;
    $size = (int) $size;

    if (
        $total < 1 ||
        $total > 100000 ||
        !in_array($size, array(5, 10, 20, 50), true)
    ) {
        return false;
    }

    return array(
        'total' => $total,
        'size' => $size,
        'batches' => (int) ceil($total / $size),
        'last_size' => $total % $size ?: $size
    );
}

function ccds_render_batch_planner_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $total_input = '10';
    $size_input = '5';

    if (
        $_SERVER['REQUEST_METHOD'] === 'POST' &&
        isset($_POST['ccds_batch_submit'])
    ) {

        check_admin_referer(
            'ccds_batch_plan',
            'ccds_batch_nonce'
        );

        $total_input = isset($_POST['ccds_total'])
            && is_scalar($_POST['ccds_total'])
            ? trim(sanitize_text_field(
                wp_unslash($_POST['ccds_total'])
            ))
            : '';

        $size_input = isset($_POST['ccds_size'])
            && is_scalar($_POST['ccds_size'])
            ? trim(sanitize_text_field(
                wp_unslash($_POST['ccds_size'])
            ))
            : '';
    }

    $valid_total = ctype_digit($total_input)
        && strlen($total_input) <= 6;

    $valid_size = ctype_digit($size_input)
        && in_array(
            (int) $size_input,
            array(5, 10, 20, 50),
            true
        );

    $plan = ($valid_total && $valid_size)
        ? ccds_plan_catalog_batches(
            (int) $total_input,
            (int) $size_input
        )
        : false;

    ?>

    <div class="wrap">

        <h1>Planificador de lotes</h1>
        <?php ccds_render_back_to_tools(); ?>

        <p>
            Simula como se dividiria un catalogo
            para procesarlo en WordPress.

            No consulta Deltron, no crea productos
            y no modifica WooCommerce.
        </p>

        <form method="post" class="ccds-ajax-form" data-ccds-ajax-mode="preview">

            <?php
            wp_nonce_field(
                'ccds_batch_plan',
                'ccds_batch_nonce'
            );
            ?>

            <p>
                <label for="ccds_total">
                    <strong>Cantidad de productos</strong>
                </label>
            </p>

            <p>
                <input
                    id="ccds_total"
                    name="ccds_total"
                    type="number"
                    min="1"
                    max="100000"
                    step="1"
                    value="<?php echo esc_attr($total_input); ?>"
                    required
                >
            </p>

            <p>
                <label for="ccds_size">
                    <strong>Productos por lote</strong>
                </label>
            </p>

            <p>
                <select id="ccds_size" name="ccds_size">

                    <?php
                    foreach (array(5, 10, 20, 50) as $choice) :
                    ?>

                        <option
                            value="<?php echo esc_attr(
                                (string) $choice
                            ); ?>"
                            <?php
                            selected(
                                (int) $size_input,
                                $choice
                            );
                            ?>
                        >
                            <?php echo esc_html(
                                (string) $choice
                            ); ?>
                        </option>

                    <?php endforeach; ?>

                </select>
            </p>

            <?php
            submit_button(
                'Calcular lotes',
                'primary',
                'ccds_batch_submit'
            );
            ?>

        </form>

        <?php if (!$plan) : ?>

            <div class="notice notice-warning inline">
                <p>
                    Introduce entre 1 y 100000 productos
                    y selecciona lotes de 5, 10, 20 o 50.
                </p>
            </div>

        <?php else : ?>

            <h2>Resultado de la simulacion</h2>

            <p>
                <strong>Total de productos:</strong>
                <?php echo esc_html(
                    (string) $plan['total']
                ); ?>
            </p>

            <p>
                <strong>Productos por lote:</strong>
                <?php echo esc_html(
                    (string) $plan['size']
                ); ?>
            </p>

            <p>
                <strong>Cantidad de lotes:</strong>
                <?php echo esc_html(
                    (string) $plan['batches']
                ); ?>
            </p>

            <p>
                <strong>Productos del ultimo lote:</strong>
                <?php echo esc_html(
                    (string) $plan['last_size']
                ); ?>
            </p>

            <details>

                <summary>
                    Ver distribucion de lotes
                </summary>

                <table
                    class="widefat striped"
                    style="max-width:750px"
                >

                    <thead>
                        <tr>
                            <th>Lote</th>
                            <th>Desde</th>
                            <th>Hasta</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php

                        $numbers = range(
                            1,
                            min(5, $plan['batches'])
                        );

                        if ($plan['batches'] > 5) {
                            $numbers[] = $plan['batches'];
                        }

                        foreach ($numbers as $number) :

                            $from = (
                                ($number - 1) * $plan['size']
                            ) + 1;

                            $to = min(
                                $plan['total'],
                                $number * $plan['size']
                            );

                            ?>

                            <tr>

                                <td>
                                    <?php echo esc_html(
                                        (string) $number
                                    ); ?>
                                </td>

                                <td>
                                    <?php echo esc_html(
                                        (string) $from
                                    ); ?>
                                </td>

                                <td>
                                    <?php echo esc_html(
                                        (string) $to
                                    ); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <p>
                    Se muestran los primeros cinco
                    lotes y el ultimo si hay mas.
                </p>

            </details>

        <?php endif; ?>

        <details>

            <summary>
                Limites de Deltron e imagenes
            </summary>

            <p>
                Los lotes mostrados son operaciones
                locales de WordPress.

                No representan la cantidad de
                solicitudes realizadas a Deltron.
            </p>

            <p>
                Las descargas reales deberan respetar
                las cuotas de la API, gestionar
                los errores HTTP 429 y permitir
                reanudar procesos interrumpidos.
            </p>

            <p>
                Las imagenes tendran una cola
                independiente, con validacion
                y proteccion contra duplicados.
            </p>

        </details>

    </div>

    <?php
}