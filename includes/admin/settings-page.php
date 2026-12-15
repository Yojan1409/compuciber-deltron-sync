<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registrar las opciones comerciales.
 */
add_action('admin_init', 'ccds_register_commercial_settings');

function ccds_register_commercial_settings() {
    register_setting(
        'ccds_commercial_group',
        'ccds_commercial_settings',
        array(
            'type' => 'array',
            'sanitize_callback' => 'ccds_validate_commercial_settings',
            'default' => array()
        )
    );

    register_setting('ccds_commercial_group', 'ccds_availability_policy', array(
        'type' => 'string', 'sanitize_callback' => 'ccds_validate_availability_policy', 'default' => 'retain'
    ));

    // Guardar si la sincronizacion esta pausada.
    register_setting(
        'ccds_commercial_group',
        'ccds_sync_paused',
        array(
            'type' => 'boolean',
            'sanitize_callback' => 'ccds_sanitize_paused',
            'default' => 1
        )
    );
}

function ccds_sanitize_paused($value) {
    return ((string) $value === '0') ? 0 : 1;
}

/**
 * Validar los datos antes de guardarlos.
 */
function ccds_validate_commercial_settings($input) {
    $previous = get_option('ccds_commercial_settings', array());
    $previous = is_array($previous) ? $previous : array();

    if (!is_array($input)) {
        return $previous;
    }

    $type = $input['margin_type'] ?? 'percentage';

    if (!in_array($type, array('percentage', 'fixed'), true)) {
        add_settings_error(
            'ccds_commercial_settings',
            'invalid_margin_type',
            'El tipo de margen no es valido.',
            'error'
        );
        return $previous;
    }

    $result = array('margin_type' => $type);
    $rounding = $input['rounding'] ?? 'cent';
    if (!in_array($rounding, array('cent', 'up_010', 'up_100'), true)) {
        add_settings_error('ccds_commercial_settings', 'invalid_rounding', 'Regla de redondeo no válida.', 'error');
        return $previous;
    }
    $result['rounding'] = $rounding;
    $source = $input['exchange_source'] ?? '';
    $result['exchange_source'] = is_string($source) ? sanitize_text_field(substr($source, 0, 160)) : '';


    $fields = array(
        'exchange_rate' => 'tipo de cambio',
        'margin_value' => 'margen general',
        'igv' => 'IGV',
        'fee_percent' => 'comisión sobre costo',
        'fee_fixed' => 'comisión fija',
        'minimum_net' => 'precio mínimo sin IGV'
    );

    foreach ($fields as $key => $label) {
        $value = $input[$key] ?? '';

        if (!is_scalar($value)) {
            $value = '';
        }

        $value = trim(str_replace(',', '.', (string) $value));

        // Permitir campos vacios hasta definir las reglas.
        if ($value === '') {
            $result[$key] = '';
            continue;
        }

        if (
            !preg_match('/^\d+(?:\.\d+)?$/D', $value) ||
            !is_finite((float) $value)
        ) {
            add_settings_error(
                'ccds_commercial_settings',
                'invalid_' . $key,
                'Valor no valido para ' . $label . '.',
                'error'
            );
            return $previous;
        }

        $number = (float) $value;

        if (
            ($key === 'exchange_rate' && $number <= 0) ||
            (in_array($key, array('igv', 'fee_percent'), true) && $number > 100)
            || (in_array($key, array('fee_fixed', 'minimum_net', 'margin_value'), true) && $number > 1000000)
        ) {
            add_settings_error(
                'ccds_commercial_settings',
                'range_' . $key,
                'Valor fuera del rango permitido: ' . $label . '.',
                'error'
            );
            return $previous;
        }

        $decimals = ($key === 'exchange_rate') ? 4 : 2;

        $result[$key] = number_format(
            $number,
            $decimals,
            '.',
            ''
        );
    }

// Confirmar que los valores comerciales son validos.
    add_settings_error(
        'ccds_commercial_settings',
        'ccds_saved_successfully',
        'Los cambios de configuracion se guardaron correctamente.',
        'success'
    );

    return $result;
}

/**
 * Pantalla de configuracion comercial.
 */
function ccds_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = get_option('ccds_commercial_settings', array());
    $settings = is_array($settings) ? $settings : array();

    $exchange_rate = $settings['exchange_rate'] ?? '';
    $margin_type = $settings['margin_type'] ?? 'percentage';
    $margin_value = $settings['margin_value'] ?? '';
    $igv = $settings['igv'] ?? '';
    ?>

    <div class="wrap ccds-wrap">
        <h1>Configuracion de Deltron Sync</h1>

        <p>
            Configura los parametros comerciales de CompuCiber.
            Los valores se aplican durante la sincronizacion de productos vinculados y aprobados, sujetos a los controles comerciales.
        </p>

        <?php settings_errors('ccds_commercial_settings'); ?>

        <form method="post" action="options.php" class="ccds-ajax-form" data-ccds-ajax-mode="settings">

            <?php settings_fields('ccds_commercial_group'); ?>

            <h2>Parametros comerciales</h2>

            <table class="form-table">

                <tr>
                    <th scope="row">
                        <label for="ccds_exchange_rate">
                            Tipo de cambio USD/PEN
                        </label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ccds_exchange_rate"
                            name="ccds_commercial_settings[exchange_rate]"
                            value="<?php echo esc_attr($exchange_rate); ?>"
                            min="0.0001"
                            step="0.0001"
                            class="regular-text"
                        >
                        <p class="description">
                            Soles por cada dolar estadounidense.
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        Tipo de utilidad general (margen)
                    </th>
                    <td>
                        <select
                            name="ccds_commercial_settings[margin_type]"
                        >
                            <option
                                value="percentage"
                                <?php selected($margin_type, 'percentage'); ?>
                            >
                                Porcentaje sobre costo (%)
                            </option>

                            <option
                                value="fixed"
                                <?php selected($margin_type, 'fixed'); ?>
                            >
                                Monto fijo por unidad (S/)
                            </option>
                        </select>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ccds_margin_value">
                            Utilidad general
                        </label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ccds_margin_value"
                            name="ccds_commercial_settings[margin_value]"
                            value="<?php echo esc_attr($margin_value); ?>"
                            min="0"
                            step="0.01"
                            class="regular-text"
                        >
                        <p class="description">
                            Porcentaje o monto fijo, segun el tipo elegido.
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="ccds_igv">
                            IGV (%)
                        </label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="ccds_igv"
                            name="ccds_commercial_settings[igv]"
                            value="<?php echo esc_attr($igv); ?>"
                            min="0"
                            max="100"
                            step="0.01"
                            class="regular-text"
                        >
                        <p class="description">
                            Se aplicara segun la politica fiscal aprobada.
                        </p>
                    </td>
                </tr>

            </table>

            <section class="ccds-panel ccds-commercial-extra">
                <h2>Política de precio y utilidad</h2>
                <p>La utilidad se calcula sobre el costo convertido, no sobre el precio final. Los gastos y comisiones se añaden al costo y no sustituyen la utilidad. Los cambios se aplican en futuras sincronizaciones autorizadas, sujetos a la revisión de precios.</p>
                <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ccds-margin-rules')); ?>">Utilidad por producto, categoría y marca</a> <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ccds-price-preview')); ?>">Simular precio</a></p>
                <div class="ccds-config-grid">
                    <label>Fuente del tipo de cambio (referencia manual)<input type="text" maxlength="160" name="ccds_commercial_settings[exchange_source]" value="<?php echo esc_attr($settings['exchange_source'] ?? ''); ?>" placeholder="Ej. tipo de cambio comercial del día"></label>
                    <?php foreach (array('fee_percent'=>array('Comisión sobre costo (%)',100), 'fee_fixed'=>array('Comisión fija por unidad (S/)',1000000), 'minimum_net'=>array('Precio mínimo sin IGV (S/)',1000000)) as $field => $spec): ?>
                        <label><?php echo esc_html($spec[0]); ?><input type="number" min="0" max="<?php echo (int) $spec[1]; ?>" step="0.01" name="ccds_commercial_settings[<?php echo esc_attr($field); ?>]" value="<?php echo esc_attr($settings[$field] ?? '0'); ?>"></label>
                    <?php endforeach; ?>
                    <label>Redondeo del precio sin IGV<select name="ccds_commercial_settings[rounding]">
                        <?php foreach (array('cent'=>'Al céntimo más cercano', 'up_010'=>'Hacia arriba a S/ 0.10', 'up_100'=>'Hacia arriba a S/ 1.00') as $key=>$label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($settings['rounding'] ?? 'cent',$key); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                </div>
                <p class="description">Tipo de cambio manual: actualizar según la fuente acordada. Comisiones y mínimo en cero no cambian el cálculo anterior. WooCommerce recibe el precio sin IGV cuando su configuración fiscal es compatible.</p>
            </section>
            <section class="ccds-panel">
                <h2>Disponibilidad y datos antiguos</h2>
                <p>El inventario de Deltron es referencial. La disponibilidad final se confirma al realizar el pedido. Los productos que desaparecen no se eliminan.</p>
                <label for="ccds_availability_policy">Acción si falta el producto o la captura comercial no está vigente</label>
                <select id="ccds_availability_policy" name="ccds_availability_policy">
                    <option value="retain" <?php selected(get_option('ccds_availability_policy','retain'),'retain'); ?>>Conservar datos y mostrar advertencia</option>
                    <option value="block" <?php selected(get_option('ccds_availability_policy','retain'),'block'); ?>>Impedir compra hasta contar con datos válidos</option>
                </select>
                <p class="description">Solo productos con origen Deltron y vínculo activo verificado. No cambia inventario, visibilidad ni precio guardado.</p>
            </section>
            <h2>Control de sincronizacion</h2>

            <input
                type="hidden"
                name="ccds_sync_paused"
                value="0"
            >

            <label>
                <input
                    type="checkbox"
                    name="ccds_sync_paused"
                    value="1"
                    <?php checked(
                        (int) get_option('ccds_sync_paused', 1),
                        1
                    ); ?>
                >

                Mantener sincronizacion pausada
            </label>

            <p class="description">
                Esta opcion conservara el estado de pausa.
                La pausa bloquea las descargas programadas y la actualizacion comercial de productos.
            </p>

            <?php submit_button('Guardar configuracion'); ?>

        </form>

        <h2>Almacenes y reserva</h2><p>La política activa y su autorización se administran en un único lugar.</p><p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ccds-catalog-manager')); ?>">Configurar almacenes y reserva</a></p>
        <?php ccds_render_quota_settings(); ?>

        <hr>

        <h2>Estado del sistema</h2>
        <?php
        $ccds_connection_status = 'Sin configurar';

        if (
            function_exists('ccds_api_credentials') &&
            ccds_api_credentials() !== null
        ) {
            $ccds_connection_status =
                'Credenciales configuradas. Token no vigente o no comprobado.';

            if (function_exists('ccds_api_decrypt')) {

                $ccds_sealed_token = get_transient(
                    'ccds_deltron_token'
                );

                $ccds_plain_token = is_string($ccds_sealed_token)
                    ? ccds_api_decrypt($ccds_sealed_token)
                    : false;

                $ccds_token_info = is_string($ccds_plain_token)
                    ? json_decode($ccds_plain_token, true)
                    : null;

                if (
                    is_array($ccds_token_info) &&
                    !empty($ccds_token_info['token']) &&
                    (int) ($ccds_token_info['valid_until'] ?? 0) > time()
                ) {
                    $ccds_connection_status =
                        'Credenciales configuradas y token vigente.';
                }
            }
        }
        ?>

        <p>
            Conexion con Deltron:
            <strong>
                <?php echo esc_html($ccds_connection_status); ?>
            </strong>
        </p>
        <p>Descarga automática: <strong><?php echo get_option('ccds_auto_catalog_enabled') === 'yes' ? 'Habilitada' : 'Desactivada'; ?></strong>.</p>
        <p>Actualización automática: <strong><?php echo get_option('ccds_auto_sync_enabled') === 'yes' ? 'Autorizada' : 'Desactivada'; ?></strong>. Pausa: <strong><?php echo (int) get_option('ccds_sync_paused', 1) === 1 ? 'Activa' : 'Desactivada'; ?></strong>.</p>

    </div>

    <?php
}

/**
 * PASO 70 - Politica de stock en borrador.
 *
 * Guarda preferencias administrativas.
 * NO actualiza stock de WooCommerce.
 */

function ccds_stock_policy_draft_catalog() {
    return array(
        'LIMA (PRINCIPAL)',
        'LIMA SURQUILLO',
        'LIMA - COMPUPLAZA',
        'CHICLAYO',
        'TRUJILLO',
        'PIURA',
        'AREQUIPA',
        'AREQUIPA - COMPUPLAZA',
        'CUSCO',
        'HUANCAYO',
        'JULIACA',
        'TARAPOTO',
        'TACNA'
    );
}

add_action(
    'admin_init',
    'ccds_stock_policy_draft_register'
);

function ccds_stock_policy_draft_register() {

    register_setting(
        'ccds_stock_policy_draft_group',
        'ccds_stock_policy_draft',
        array(
            'type' => 'array',
            'sanitize_callback' =>
                'ccds_stock_policy_draft_validate',
            'default' => array(
                'reserve' => 0,
                'warehouses' => array()
            )
        )
    );
}

function ccds_stock_policy_draft_validate($input) {

    $previous = get_option(
        'ccds_stock_policy_draft',
        array()
    );

    $previous = is_array($previous)
        ? $previous
        : array(
            'reserve' => 0,
            'warehouses' => array()
        );

    $invalid = static function ($message) use ($previous) {

        add_settings_error(
            'ccds_stock_policy_draft',
            'invalid_stock',
            $message,
            'error'
        );

        return $previous;
    };

    if (!is_array($input)) {
        return $invalid(
            'La configuracion de stock no es valida.'
        );
    }

    $raw_reserve = $input['reserve'] ?? null;

    if (!is_scalar($raw_reserve)) {
        return $invalid(
            'Indica una reserva de seguridad valida.'
        );
    }

    $raw_reserve = trim((string) $raw_reserve);

    if (
        !preg_match('/^\d{1,4}$/D', $raw_reserve) ||
        (int) $raw_reserve > 1000
    ) {
        return $invalid(
            'La reserva debe ser un entero entre 0 y 1000.'
        );
    }

    $requested = $input['warehouses'] ?? array();

    if (!is_array($requested)) {
        return $invalid(
            'Los almacenes seleccionados no son validos.'
        );
    }

    $allowed = ccds_stock_policy_draft_catalog();

    foreach ($requested as $warehouse) {

        if (
            !is_string($warehouse) ||
            !in_array($warehouse, $allowed, true)
        ) {
            return $invalid(
                'Se recibio un almacen no reconocido.'
            );
        }
    }

    add_settings_error(
        'ccds_stock_policy_draft',
        'stock_draft_saved',
        'Borrador de stock guardado. No activa sincronizacion.',
        'success'
    );

    return array(
        'reserve' => (int) $raw_reserve,
        'warehouses' => array_values(
            array_intersect($allowed, $requested)
        )
    );
}

/**
 * PASO 71 - Formulario de politica de stock.
 *
 * Configuracion en borrador.
 * No autoriza actualizaciones automaticas.
 */
function ccds_stock_policy_draft_form() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = get_option(
        'ccds_stock_policy_draft',
        array()
    );

    $settings = is_array($settings)
        ? $settings
        : array();

    $reserve = (int) ($settings['reserve'] ?? 0);

    $selected = is_array(
        $settings['warehouses'] ?? null
    )
        ? $settings['warehouses']
        : array();

    ?>

    <hr>

    <h2>
        Politica de stock (borrador, sin activar)
    </h2>

    <?php settings_errors('ccds_stock_policy_draft'); ?>

    <p>
        Almacenes seleccionados:
        <strong><?php echo count($selected); ?></strong>.

        Reserva de ensayo:
        <strong>
            <?php echo esc_html($reserve); ?>
        </strong>
        unidades.
    </p>

    <details>

        <summary>
            <strong>
                Editar almacenes y reserva de seguridad
            </strong>
        </summary>

        <p class="description">
            Lista inicial basada en los almacenes
            observados en Deltron.

            La politica definitiva requiere aprobacion.
            Estos ajustes no modifican WooCommerce.
        </p>

        <form class="ccds-ajax-form" data-ccds-ajax-mode="settings"
            method="post"
            action="<?php echo esc_url(
                admin_url('options.php')
            ); ?>"
        >

            <?php
            settings_fields(
                'ccds_stock_policy_draft_group'
            );
            ?>

            <p>
                <label for="ccds_stock_reserve">
                    <strong>
                        Reserva de seguridad por almacen
                    </strong>
                </label>

                <br>

                <input
                    id="ccds_stock_reserve"
                    type="number"
                    name="ccds_stock_policy_draft[reserve]"
                    value="<?php echo esc_attr($reserve); ?>"
                    min="0"
                    max="1000"
                    step="1"
                    required
                >
            </p>

            <fieldset>

                <legend>
                    <strong>Almacenes considerados</strong>
                </legend>

                <?php foreach (
                    ccds_stock_policy_draft_catalog()
                    as $warehouse
                ) : ?>

                    <label
                        style="display:block;margin:8px 0;"
                    >

                        <input
                            type="checkbox"
                            name="ccds_stock_policy_draft[warehouses][]"
                            value="<?php
                                echo esc_attr($warehouse);
                            ?>"
                            <?php
                            checked(
                                in_array(
                                    $warehouse,
                                    $selected,
                                    true
                                )
                            );
                            ?>
                        >

                        <?php
                        echo esc_html($warehouse);
                        ?>

                    </label>

                <?php endforeach; ?>

            </fieldset>

            <?php
            submit_button(
                'Guardar borrador de stock'
            );
            ?>

        </form>

    </details>

    <?php
}

add_action('admin_init', function () {
    register_setting('ccds_quota_group','ccds_quota_limits',array('type'=>'array','sanitize_callback'=>'ccds_validate_quota_limits','default'=>array()));
});

function ccds_render_quota_settings() {
    $rules = ccds_quota_effective_rules();
    $labels = array('day'=>'24 horas','four_hours'=>'4 horas','hour'=>'1 hora','minute'=>'1 minuto');
    $reference = ccds_quota_reference_rules();
    ?>
    <section class="ccds-panel ccds-quota-settings">
        <h2>Cuotas reales de API (límites locales)</h2>
        <p>Configura los límites vigentes de Credenciales API de Deltron. Cero bloquea el endpoint. No cambia la cuota del proveedor ni elimina el historial o un bloqueo HTTP 429. Las llamadas de otras instalaciones no se contabilizan aquí.</p>
        <?php settings_errors('ccds_quota_limits'); ?>
        <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" class="ccds-ajax-form" data-ccds-ajax-mode="settings">
            <?php settings_fields('ccds_quota_group'); ?>
            <div class="ccds-table-scroll"><table class="widefat striped"><thead><tr><th>Operación</th><th>Ventana móvil</th><th>Referencia</th><th>Límite local</th></tr></thead><tbody>
            <?php foreach ($rules as $endpoint=>$rule): foreach ($rule['limits'] as $window=>$limit): ?>
                <tr><th scope="row"><?php echo esc_html($rule['label']); ?></th><td><?php echo esc_html($labels[$window]); ?></td><td><?php echo (int)$reference[$endpoint]['limits'][$window]; ?></td>
                <td><input aria-label="<?php echo esc_attr($rule['label'].' / '.$labels[$window]); ?>" type="number" min="0" max="999999" step="1" required name="ccds_quota_limits[<?php echo esc_attr($endpoint); ?>][<?php echo esc_attr($window); ?>]" value="<?php echo (int)$limit; ?>"></td></tr>
            <?php endforeach; endforeach; ?></tbody></table></div>
            <?php submit_button('Guardar límites de API'); ?>
        </form>
    </section>
    <?php
}

function ccds_validate_availability_policy($input) {
    return in_array($input, array('retain','block'), true) ? $input : 'retain';
}
