<?php
/**
 * Panel de conexion API de Deltron.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {

    add_submenu_page(
        'compuciber-deltron-sync',
        'Conexion API Deltron',
        'Conexion API',
        'manage_options',
        'ccds-api-connection',
        'ccds_api_render_page'
    );
});

/**
 * Guardar credenciales protegidas.
 */
add_action('admin_post_ccds_api_save', function () {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_api_save',
        'ccds_api_nonce'
    );

    $key = (
        isset($_POST['api_key']) &&
        is_string($_POST['api_key'])
    )
        ? wp_unslash($_POST['api_key'])
        : '';

    $secret = (
        isset($_POST['api_secret']) &&
        is_string($_POST['api_secret'])
    )
        ? wp_unslash($_POST['api_secret'])
        : '';

    $saved = ccds_api_save_credentials(
        $key,
        $secret
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_api_msg' => $saved
                    ? 'saved'
                    : 'save_failed'
            ),
            admin_url('admin.php')
        )
    );

    exit;
});

/**
 * Ejecutar prueba de autenticacion.
 */
add_action('admin_post_ccds_api_test', function () {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_api_test',
        'ccds_api_nonce'
    );

    $result = ccds_api_check_connection();

    $status = $result['status'] ?? 'network';

    $allowed = array(
        'success',
        'cached',
        'missing',
        '401',
        '403',
        '422',
        '429',
        'network',
        'http_error',
        'invalid_response',
        'cache_error'
    );

    if (!in_array($status, $allowed, true)) {
        $status = 'network';
    }

    set_transient(
        'ccds_api_feedback_' . get_current_user_id(),
        array(
            'status' => $status,
            'ip' => $result['ip'] ?? ''
        ),
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_api_tested' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
});

/**
 * Mostrar panel administrativo.
 */
function ccds_api_render_page() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $stored = ccds_api_credentials() !== null;

    $msg = (
        isset($_GET['ccds_api_msg']) &&
        is_string($_GET['ccds_api_msg'])
    )
        ? sanitize_key(
            wp_unslash($_GET['ccds_api_msg'])
        )
        : '';

    $feedback = false;

    if (isset($_GET['ccds_api_tested'])) {

        $feedback_key = 'ccds_api_feedback_' .
            get_current_user_id();

        $feedback = get_transient($feedback_key);

        delete_transient($feedback_key);

        if (is_array($feedback)) {
            $msg = $feedback['status'] ?? '';
        }
    }

    $messages = array(
        'saved' =>
            'Credenciales guardadas cifradas en WordPress.',

        'save_failed' =>
            'No se guardaron las credenciales. Revisa los campos y OpenSSL.',

        'success' =>
            'Autenticacion correcta. Token guardado temporalmente.',

        'cached' =>
            'Token vigente reutilizado. No se hizo otra solicitud.',

        'missing' =>
            'Primero guarda las credenciales.',

        '401' =>
            'Error 401: API Key o API Secret incorrectos.',

        '403' =>
            'Error 403: revisa cuenta e IP autorizada.',

        '422' =>
            'Error 422: datos rechazados por Deltron.',

        '429' =>
            'Error 429: limite alcanzado. No reintentes continuamente.',

        'network' =>
            'Error de conexion HTTPS desde el servidor.',

        'http_error' =>
            'Deltron devolvio un codigo HTTP inesperado.',

        'invalid_response' =>
            'Formato de respuesta inesperado.',

        'cache_error' =>
            'Autenticacion correcta, pero fallo el almacenamiento del token.'
    );

    $ip = (
        is_array($feedback) &&
        is_string($feedback['ip'] ?? null)
    )
        ? $feedback['ip']
        : '';

    $ip = filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV4
    ) ? $ip : '';

    ?>

    <div class="wrap ccds-wrap ccds-api-wrap" id="ccds-api-shell">

        <header class="ccds-page-header">
            <div>
                <p class="ccds-eyebrow">OPERACIONES / DELTRON PARTNER API</p>
                <h1>Conexión API de Deltron</h1>
                <p>Autenticación, consultas y capturas comerciales del proveedor.</p>
            </div>
        </header>

        <p class="description">
            Autenticación desde el servidor. Esta pantalla no importa
            productos ni modifica precios o inventario de WooCommerce.
        </p>

        <?php ccds_api_render_category_feedback(); ?>

        <?php if (isset($messages[$msg])) : ?>

            <div class="notice ccds-operation-feedback <?php
                echo in_array(
                    $msg,
                    array('saved', 'success', 'cached'),
                    true
                ) ? 'notice-success' : 'notice-warning';
            ?> inline">

                <p>
                    <?php
                    echo esc_html($messages[$msg]);
                    ?>

                    <?php if ($ip) : ?>

                        IP reportada por Deltron:

                        <code>
                            <?php echo esc_html($ip); ?>
                        </code>

                    <?php endif; ?>

                </p>

            </div>

        <?php endif; ?>

        <div class="ccds-section-heading" id="ccds-api-access">
            <h2>Conexión y acceso</h2>
            <p>Configura las credenciales y comprueba la autenticación.</p>
        </div>

        <div class="ccds-tool-grid">
        <div class="card ccds-api-card" id="ccds-api-credentials">

            <h2>Credenciales protegidas</h2>

            <p>
                Estado:
                <strong>
                    <?php
                    echo $stored
                        ? 'Configuradas'
                        : 'Sin configurar';
                    ?>
                </strong>
            </p>

            <details>

                <summary>
                    <strong>
                        Guardar o reemplazar credenciales
                    </strong>
                </summary>

                <p>
                    Las claves guardadas nunca se muestran.
                    Introduce ambas para guardarlas.
                </p>

                <form class="ccds-ajax-form"
                    method="post"
                    action="<?php echo esc_url(
                        admin_url('admin-post.php')
                    ); ?>"
                    autocomplete="off"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="ccds_api_save"
                    >

                    <?php
                    wp_nonce_field(
                        'ccds_api_save',
                        'ccds_api_nonce'
                    );
                    ?>

                    <p>
                        <label for="ccds_api_key">
                            API Key
                        </label>
                        <br>

                        <input
                            id="ccds_api_key"
                            class="regular-text"
                            type="password"
                            name="api_key"
                            autocomplete="new-password"
                            required
                        >
                    </p>

                    <p>
                        <label for="ccds_api_secret">
                            API Secret
                        </label>
                        <br>

                        <input
                            id="ccds_api_secret"
                            class="regular-text"
                            type="password"
                            name="api_secret"
                            autocomplete="new-password"
                            required
                        >
                    </p>

                    <?php
                    submit_button(
                        'Guardar credenciales'
                    );
                    ?>

                </form>

            </details>

        </div>

        <div class="card ccds-api-card" id="ccds-api-authentication">

            <h2>Prueba de autenticacion</h2>

            <p>
                Solicita o reutiliza un token.
                No consulta el catalogo ni modifica
                productos de WooCommerce.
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
                    value="ccds_api_test"
                >

                <?php
                wp_nonce_field(
                    'ccds_api_test',
                    'ccds_api_nonce'
                );
                ?>

                <?php if ($stored) : ?>

                    <?php
                    submit_button(
                        'Probar conexion',
                        'secondary',
                        'submit',
                        false
                    );
                    ?>

                <?php else : ?>

                    <p>
                        Guarda las credenciales antes
                        de realizar la prueba.
                    </p>

                <?php endif; ?>

            </form>

        </div>
        </div>

        <div class="ccds-section-heading" id="ccds-api-commercial">
            <h2>Operaciones comerciales</h2>
            <p>Valida la captura diaria y compara los datos con WooCommerce.</p>
        </div>

        <?php ccds_api_render_daily_activation(); ?>
        <?php ccds_api_render_daily_preview(); ?>
        <?php ccds_api_render_promo_review(); ?>
        <?php ccds_api_render_sku_card(); ?>
        <?php ccds_render_point_probe(); ?>

        <section class="ccds-panel ccds-test-panel" id="ccds-api-tests">
            <div class="ccds-panel-title">
                <div>
                    <h2>Diagnóstico y ensayos</h2>
                    <p>Herramientas temporales de comprobación. Las capturas de ensayo no autorizan la sincronización.</p>
                </div>
                <span class="ccds-pill ccds-pill-warn">Pruebas</span>
            </div>

            <div class="ccds-tool-grid">
                <?php ccds_api_render_start_day_store_test(); ?>
                <?php ccds_api_render_start_day_probe(); ?>
                <?php ccds_api_render_start_day_save_test(); ?>
                <?php ccds_api_render_start_day_local_lookup(); ?>
            </div>

            <?php ccds_api_render_real_test_lookup(); ?>
        </section>

    </div>

    <?php
}

/**
 * PASO 61 - Procesar la consulta individual.
 */
add_action(
    'admin_post_ccds_api_sku_lookup',
    'ccds_api_handle_sku_lookup'
);

function ccds_api_handle_sku_lookup() {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_api_sku_lookup',
        'ccds_api_sku_nonce'
    );

    $sku = (
        isset($_POST['ccds_deltron_sku']) &&
        is_string($_POST['ccds_deltron_sku'])
    )
        ? trim(wp_unslash($_POST['ccds_deltron_sku']))
        : '';

    // Evitar consultas repetidas inmediatamente.
    $lock = 'ccds_api_sku_recent_' .
        get_current_user_id();

    if (get_transient($lock)) {

        $result = array(
            'ok' => false,
            'code' => 'wait',
            'message' =>
                'Ya realizaste una consulta. Espera antes de repetirla.'
        );

    } else {

        set_transient($lock, 1, 20);

        $result = ccds_api_preview_sku($sku);
    }

    set_transient(
        'ccds_api_sku_result_' . get_current_user_id(),
        $result,
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_sku_done' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
}

/**
 * Formulario de consulta de producto real.
 */
function ccds_api_render_sku_card() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $result = false;

    if (isset($_GET['ccds_sku_done'])) {

        $key = 'ccds_api_sku_result_' .
            get_current_user_id();

        $result = get_transient($key);

        delete_transient($key);
    }
    ?>

    <div class="card ccds-api-card" id="ccds-api-sku">

        <h2>Consulta individual de Deltron</h2>
        <p class="description">Consulta directa al proveedor por SKU interno. Consume cuota de API.</p>

        <details open>

            <summary>
                <strong>
                    Consultar producto real de Deltron
                </strong>
            </summary>

            <p>
                Introduce el SKU interno de Deltron,
                no el numero de parte del fabricante.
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
                    value="ccds_api_sku_lookup"
                >

                <?php
                wp_nonce_field(
                    'ccds_api_sku_lookup',
                    'ccds_api_sku_nonce'
                );
                ?>

                <p>
                    <label for="ccds_deltron_sku">
                        <strong>SKU Deltron</strong>
                    </label>
                    <br>

                    <input
                        id="ccds_deltron_sku"
                        type="text"
                        name="ccds_deltron_sku"
                        class="regular-text"
                        maxlength="120"
                        required
                        placeholder="Codigo real de Deltron"
                    >
                </p>

                <?php
                submit_button(
                    'Consultar SKU (solo lectura)',
                    'secondary',
                    'submit',
                    false
                );
                ?>

            </form>

            <?php if (is_array($result)) : ?>

                <div class="notice <?php
                    echo !empty($result['ok'])
                        ? 'notice-success'
                        : 'notice-warning';
                ?> inline">

                    <p>
                        <?php
                        echo esc_html(
                            $result['message'] ?? 'Sin resultado.'
                        );
                        ?>
                    </p>

                </div>

                <?php if (
                    !empty($result['ok']) &&
                    is_array($result['product'] ?? null)
                ) : ?>

                    <?php $p = $result['product']; ?>
                    <?php
                    $ccds_possible_matches = function_exists(
                        'ccds_find_possible_catalog_matches'
                    )
                        ? ccds_find_possible_catalog_matches(
                            (string) ($p['part_number'] ?? ''),
                            (string) ($p['name'] ?? '')
                        )
                        : array(
                            'checked' => false,
                            'matches' => array()
                        );
                    ?>

                    <details>
                        <summary>
                            <strong>
                                Auditoria adicional de posibles duplicados
                            </strong>
                        </summary>

                        <p>
                            Se comprueba si el numero de parte del
                            fabricante ya se utiliza como SKU y si
                            existe algun producto con el mismo nombre.
                        </p>

                        <?php if (empty($ccds_possible_matches['checked'])) : ?>

                            <div class="notice notice-warning inline">
                                <p>
                                    No se pudo completar la comprobacion.
                                    No autorizar importaciones.
                                </p>
                            </div>

                        <?php elseif (empty($ccds_possible_matches['matches'])) : ?>

                            <p>
                                No se encontraron coincidencias adicionales
                                por numero de parte como SKU ni por nombre exacto.
                            </p>

                            <p>
                                Esto no garantiza que el producto no exista
                                bajo otro nombre o codigo.
                            </p>

                        <?php else : ?>

                            <div class="notice notice-warning inline">
                                <p>
                                    Se encontraron posibles coincidencias.
                                    Revisar manualmente antes de importar.
                                </p>
                            </div>

                            <table class="widefat striped">

                                <thead>
                                    <tr>
                                        <th>ID WooCommerce</th>
                                        <th>Producto existente</th>
                                        <th>Motivo</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $ccds_possible_matches['matches'] as $match
                                    ) : ?>

                                        <tr>

                                            <td>
                                                <?php
                                                echo absint($match['id']);
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html($match['name']);
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo esc_html($match['reason']);
                                                ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        <?php endif; ?>

                        <p class="description">
                            Esta auditoria es de solo lectura.
                            No autoriza vincular, crear o
                            actualizar productos.
                        </p>

                    </details>
                    <?php
                    $ccds_woo_check = function_exists('ccds_preview_catalog_sku')
                        ? ccds_preview_catalog_sku((string) $p['sku'])
                        : array(
                            'status' => 'blocked',
                            'message' => 'Comprobador no disponible.',
                            'product_id' => 0
                        );
                    ?>

                    <details open>
                        <summary>
                            <strong>Comprobacion con WooCommerce</strong>
                        </summary>

                        <p>
                            <strong>Estado:</strong>
                            <code>
                                <?php
                                echo esc_html(
                                    $ccds_woo_check['status'] ?? 'blocked'
                                );
                                ?>
                            </code>
                        </p>

                        <p>
                            <?php
                            echo esc_html(
                                $ccds_woo_check['message'] ??
                                'No se pudo evaluar la identidad.'
                            );
                            ?>
                        </p>

                        <?php if (!empty($ccds_woo_check['product_id'])) : ?>
                            <p>
                                <strong>ID WooCommerce:</strong>
                                <?php
                                echo absint($ccds_woo_check['product_id']);
                                ?>
                            </p>
                        <?php endif; ?>

                        <p class="description">
                            Comprobacion de solo lectura.
                            No autoriza vincular ni modificar productos.
                        </p>
                    </details>

                    <?php
                    $ccds_price_settings = get_option(
                        'ccds_commercial_settings',
                        array()
                    );

                    $ccds_real_price_preview = (
                        isset($p['price']) &&
                        is_numeric($p['price']) &&
                        function_exists('ccds_calculate_price_preview')
                    )
                        ? ccds_calculate_price_preview(
                            (string) $p['price'],
                            $ccds_price_settings
                        )
                        : array(
                            'ok' => false,
                            'message' => 'No hay costo o calculadora disponible.'
                        );
                    ?>

                    <details>
                        <summary>
                            <strong>Simulacion comercial en soles</strong>
                        </summary>

                        <p>
                            Esta simulacion usa el margen general.
                            No aplica reglas por producto, categoría o marca
                            hasta que exista una vinculacion validada.
                        </p>

                        <?php if (!empty($ccds_real_price_preview['ok'])) : ?>

                            <table class="widefat striped">
                                <tbody>

                                    <?php
                                    $ccds_price_rows = array(
                                        'Costo convertido a soles' => 'cost_pen',
                                        'Margen agregado' => 'added_margin',
                                        'Precio sin IGV' => 'net',
                                        'IGV calculado' => 'tax',
                                        'Precio orientativo con IGV' => 'gross'
                                    );

                                    foreach ($ccds_price_rows as $label => $key) :
                                    ?>

                                        <tr>
                                            <th>
                                                <?php echo esc_html($label); ?>
                                            </th>
                                            <td>
                                                S/
                                                <?php
                                                echo esc_html(
                                                    number_format(
                                                        (float) $ccds_real_price_preview[$key],
                                                        2,
                                                        '.',
                                                        ''
                                                    )
                                                );
                                                ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>
                            </table>

                        <?php else : ?>

                            <p>
                                <?php
                                echo esc_html(
                                    $ccds_real_price_preview['message'] ??
                                    'No se pudo calcular el precio.'
                                );
                                ?>
                            </p>

                        <?php endif; ?>

                        <p class="description">
                            Resultado orientativo.
                            No se guarda ningun precio en WooCommerce.
                            Falta validar la politica fiscal y comercial.
                        </p>
                    </details>

                    <?php
                    /**
                     * PASO 75 - Validacion previa a importacion.
                     *
                     * SOLO LECTURA.
                     * No crea productos ni autoriza sincronizaciones.
                     */

                    $ccds_import_checks = array(
                        'SKU Deltron recibido' =>
                            !empty($p['sku']),

                        'Nombre del producto recibido' =>
                            !empty($p['name']),

                        'Costo del proveedor valido' =>
                            isset($p['price']) &&
                            is_numeric($p['price']) &&
                            is_finite((float) $p['price']) &&
                            (float) $p['price'] > 0,

                        'SKU sin conflicto detectado' =>
                            ($ccds_woo_check['status'] ?? '') ===
                            'candidate',

                        'Auditoria adicional completada' =>
                            !empty($ccds_possible_matches['checked']),

                        'Sin duplicados adicionales detectados' =>
                            !empty($ccds_possible_matches['checked']) &&
                            empty($ccds_possible_matches['matches']),

                        'Categoria de WooCommerce asignada' =>
                            function_exists('ccds_deltron_category_mapping_id') &&
                            ccds_deltron_category_mapping_id(
                                (string) ($p['category'] ?? '')
                            ) > 0,

                        'Tasa fiscal base compatible con el simulador' =>
                            function_exists(
                                'ccds_api_tax_matches_simulator_policy'
                            ) &&
                            ccds_api_tax_matches_simulator_policy()
                    );

                    $ccds_import_review_ok = !in_array(
                        false,
                        $ccds_import_checks,
                        true
                    );
                    ?>

                    <details>

                        <summary>
                            <strong>Revision previa a importacion</strong>
                        </summary>

                        <p>
                            Esta comprobacion utiliza los datos
                            obtenidos de Deltron y las auditorias
                            existentes de WooCommerce.
                        </p>

                        <table class="widefat striped">

                            <thead>
                                <tr>
                                    <th>Comprobacion</th>
                                    <th>Resultado</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach (
                                    $ccds_import_checks as $label => $passed
                                ) : ?>

                                    <tr>

                                        <td>
                                            <?php echo esc_html($label); ?>
                                        </td>

                                        <td>
                                            <strong>
                                                <?php
                                                echo $passed
                                                    ? 'Correcto'
                                                    : 'Requiere revision';
                                                ?>
                                            </strong>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                        <?php if ($ccds_import_review_ok) : ?>

                            <div class="notice notice-info inline">
                                <p>
                                    Las comprobaciones preliminares
                                    terminaron sin conflictos detectados.

                                    El producto sigue pendiente
                                    de revision y aprobacion manual.
                                </p>
                            </div>

                        <?php else : ?>

                            <div class="notice notice-warning inline">
                                <p>
                                    Hay comprobaciones pendientes.
                                    No preparar la importacion
                                    hasta resolverlas.
                                </p>
                            </div>

                        <?php endif; ?>

                        <p class="description">
                            Esta revision no garantiza ausencia total
                            de duplicados.

                            Las categorias, las imagenes y la politica
                            comercial tambien deben validarse.

                            No se crean productos ni se modifica
                            WooCommerce.
                        </p>

                    </details>

                    <?php ccds_api_render_category_mapping($p['category'] ?? ''); ?>

                    <?php ccds_api_render_tax_diagnostic(); ?>

                    <?php ccds_api_render_woo_price_check($ccds_real_price_preview); ?>

                    <h3>Resultado de Deltron</h3>

                    <table class="widefat striped">

                        <tbody>

                            <tr>
                                <th>SKU Deltron</th>
                                <td><?php echo esc_html($p['sku']); ?></td>
                            </tr>

                            <tr>
                                <th>Nombre</th>
                                <td><?php echo esc_html($p['name']); ?></td>
                            </tr>

                            <tr>
                                <th>Numero de parte</th>
                                <td><?php echo esc_html($p['part_number']); ?></td>
                            </tr>

                            <tr>
                                <th>Marca</th>
                                <td><?php echo esc_html($p['brand']); ?></td>
                            </tr>

                            <tr>
                                <th>Categoria</th>
                                <td><?php echo esc_html($p['category']); ?></td>
                            </tr>

                            <tr>
                                <th>Estado en Deltron</th>
                                <td><?php echo esc_html($p['supplier_status']); ?></td>
                            </tr>

                            <tr>
                                <th>Precio USD sin IGV</th>
                                <td>
                                    <?php
                                    echo $p['price'] === null
                                        ? 'No informado'
                                        : esc_html(
                                            number_format(
                                                $p['price'],
                                                2,
                                                '.',
                                                ''
                                            )
                                        );
                                    ?>
                                </td>
                            </tr>

                            <tr>
                                <th>Promocion USD sin IGV</th>
                                <td>
                                    <?php
                                    echo $p['promo_price'] === null
                                        ? 'No informado'
                                        : esc_html(
                                            number_format(
                                                $p['promo_price'],
                                                2,
                                                '.',
                                                ''
                                            )
                                        );
                                    ?>
                                </td>
                            </tr>

                        </tbody>

                    </table>

                    <details>

                        <summary>
                            <strong>
                                Stock informado por almacen
                            </strong>
                        </summary>
                        <?php ccds_api_render_reference_stock_audit($p['warehouses'] ?? array()); ?>
                        <?php ccds_api_render_stock_policy_preview($p['warehouses'] ?? array()); ?>
                        <details>

                            <summary>
                                <strong>Ver datos originales de stock</strong>
                            </summary>

                            <?php if (empty($p['warehouses'])) : ?>

                            <p>
                                No se recibieron almacenes.
                            </p>

                        <?php else : ?>

                            <table class="widefat striped">

                                <thead>
                                    <tr>
                                        <th>Almacen</th>
                                        <th>Cantidad mostrada</th>
                                    </tr>
                                </thead>

                                <tbody>

                                    <?php foreach (
                                        $p['warehouses'] as $warehouse
                                    ) : ?>

                                        <tr>

                                            <td>
                                                <?php
                                                echo esc_html(
                                                    $warehouse['name']
                                                );
                                                ?>
                                            </td>

                                            <td>
                                                <?php
                                                echo $warehouse['quantity'] === null
                                                    ? 'No informada'
                                                    : esc_html(
                                                        (
                                                            $warehouse['more']
                                                            ? 'Al menos '
                                                            : ''
                                                        ) .
                                                        $warehouse['quantity']
                                                    );
                                                ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        <?php endif; ?>

                        </details>

                    </details>

                <?php endif; ?>

            <?php endif; ?>

            <p class="description">
                Esta consulta no crea productos,
                no aplica margenes,
                no modifica precios
                y no publica nada.
            </p>

        </details>

    </div>

    <?php
}

/**
 * PASO 68 - Evaluar el stock referencial de Deltron.
 *
 * Solo lectura. No actualiza inventario.
 */
function ccds_api_render_reference_stock_audit($warehouses) {
    ?>

    <div class="notice notice-warning inline">
        <p>
            El stock del proveedor es referencial.
            Esta tabla no autoriza publicar existencias
            ni sumar almacenes automaticamente.
        </p>
    </div>

    <?php if (
        !is_array($warehouses) ||
        empty($warehouses)
    ) : ?>

        <p>
            No se recibieron almacenes para evaluar.
        </p>

        <?php return; ?>

    <?php endif; ?>

    <table class="widefat striped">

        <thead>
            <tr>
                <th>Almacen</th>
                <th>Lectura de Deltron</th>

            </tr>
        </thead>

        <tbody>

            <?php foreach ($warehouses as $warehouse) : ?>

                <?php
                if (!is_array($warehouse)) {
                    continue;
                }

                $name = is_string(
                    $warehouse['name'] ?? null
                )
                    ? $warehouse['name']
                    : 'Almacen sin nombre';

                $quantity = $warehouse['quantity'] ?? null;

                $is_valid = is_int($quantity) &&
                    $quantity >= 0;

                $is_minimum = !empty(
                    $warehouse['more']
                );

                if ($is_valid) {

                    $prefix = $is_minimum
                        ? 'Al menos '
                        : '';

                    $reported = $prefix . $quantity;

                    $example = $prefix . max(
                        0,
                        $quantity - 2
                    );

                } else {

                    $reported = 'No determinada';
                    $example = 'No calculable';
                }
                ?>

                <tr>

                    <td>
                        <?php echo esc_html($name); ?>
                    </td>

                    <td>
                        <?php echo esc_html($reported); ?>
                    </td>



                </tr>

            <?php endforeach; ?>

        </tbody>

    </table>

    <p class="description">
        Consulta las cantidades de cada almacén. El cálculo utilizable con la reserva vigente se muestra en el apartado siguiente. La disponibilidad final se confirma con Deltron al vender.

        No se guarda ningun dato en WooCommerce.
    </p>

    <?php
}

/**
 * PASO 73 - Vista previa de la politica de stock.
 *
 * Usa los ajustes guardados en WordPress.
 * No modifica inventario de WooCommerce.
 */
function ccds_api_render_stock_policy_preview($warehouses) {
    $policy=get_option('ccds_live_stock_policy',array());
    // Probe rows are normalized with name/quantity/more; retain the original IDs where available.
    $rows=array();$ids=array('LIMA (PRINCIPAL)'=>'000','LIMA SURQUILLO'=>'005','LIMA - COMPUPLAZA'=>'007');
    foreach(is_array($warehouses)?$warehouses:array() as $w){if(!is_array($w))continue;$name=$w['name']??'';$rows[]=array('almacen_name'=>$name,'almacen_id'=>($w['id']??($ids[$name]??'')),'cantidad'=>$w['quantity']??null,'hay_mas'=>$w['more']??null);}
    $result=ccds_catalog_stock_diagnostic(array('stock'=>array('almacenes'=>$rows)));
    echo '<details><summary>Inventario según política activa (solo lectura)</summary><div class="ccds-details-body"><p>'.esc_html($result['message']).'</p><p><strong>Inventario utilizable:</strong> '.esc_html($result['quantity']??'No calculable').'</p><p class="description">La política activa es la misma que usa la sincronización diaria. Esta consulta no escribe inventario.</p></div></details>';
}

/**
 * PASO 76 - Relacion entre categorias Deltron y WooCommerce.
 *
 * Solo guarda una configuracion administrativa.
 * No crea ni modifica productos.
 */

function ccds_deltron_category_mapping_id($category) {

    if (!is_string($category) || $category === '') {
        return 0;
    }

    $maps = get_option(
        'ccds_deltron_category_map',
        array()
    );

    if (!is_array($maps)) {
        return 0;
    }

    $id = absint($maps[$category] ?? 0);

    if (!$id || !taxonomy_exists('product_cat')) {
        return 0;
    }

    $term = get_term($id, 'product_cat');

    return ($term && !is_wp_error($term))
        ? $id
        : 0;
}

add_action(
    'admin_post_ccds_save_deltron_category_map',
    'ccds_save_deltron_category_map'
);

function ccds_save_deltron_category_map() {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_save_deltron_category_map',
        'ccds_category_nonce'
    );

    $raw_category = (
        isset($_POST['ccds_deltron_category']) &&
        is_string($_POST['ccds_deltron_category'])
    )
        ? wp_unslash($_POST['ccds_deltron_category'])
        : '';

    $category = trim(
        sanitize_text_field($raw_category)
    );

    $raw_id = $_POST['ccds_wc_category_id'] ?? '';

    $term_id = is_scalar($raw_id)
        ? absint($raw_id)
        : 0;

    $status = 'error';

    if (
        $category !== '' &&
        strlen($category) <= 191 &&
        $term_id > 0 &&
        taxonomy_exists('product_cat')
    ) {

        $term = get_term($term_id, 'product_cat');

        if ($term && !is_wp_error($term)) {

            $maps = get_option(
                'ccds_deltron_category_map',
                array()
            );

            $maps = is_array($maps)
                ? $maps
                : array();

            $maps[$category] = $term_id;

            update_option(
                'ccds_deltron_category_map',
                $maps,
                false
            );

            $stored = get_option(
                'ccds_deltron_category_map',
                array()
            );

            if (
                is_array($stored) &&
                (int) ($stored[$category] ?? 0) === $term_id
            ) {
                $status = 'saved';
            }
        }
    }

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_category_status' => $status
            ),
            admin_url('admin.php')
        ) . '#ccds-category-map'
    );

    exit;
}

/**
 * Mostrar las categorias disponibles de WooCommerce.
 */
function ccds_api_render_category_mapping($raw_category) {

    $category = is_string($raw_category)
        ? trim(sanitize_text_field($raw_category))
        : '';

    ?>

    <details id="ccds-category-map" open>

        <summary>
            <strong>
                Asignar categoria WooCommerce (borrador)
            </strong>
        </summary>

        <p>
            Categoria recibida de Deltron:
            <strong>
                <?php
                echo esc_html(
                    $category ?: 'No informada'
                );
                ?>
            </strong>
        </p>

        <?php

        if (
            !current_user_can('manage_options') ||
            !taxonomy_exists('product_cat') ||
            $category === ''
        ) {

            echo '<p>No se puede configurar la categoria. No autorizar importaciones.</p>';
            return;
        }

        $terms = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC'
        ));

        if (is_wp_error($terms) || empty($terms)) {

            echo '<p>No hay categorias disponibles en WooCommerce.</p>';
            return;
        }

        $mapped_id = ccds_deltron_category_mapping_id(
            $category
        );

        ?>

        <p>
            <strong>Estado:</strong>

            <?php
            echo $mapped_id
                ? 'Categoria asignada. Importacion no autorizada.'
                : 'Pendiente de asignacion.';
            ?>
        </p>

        <form class="ccds-ajax-form"
            method="post"
            action="<?php
                echo esc_url(admin_url('admin-post.php'));
            ?>"
        >

            <input
                type="hidden"
                name="action"
                value="ccds_save_deltron_category_map"
            >

            <input
                type="hidden"
                name="ccds_deltron_category"
                value="<?php echo esc_attr($category); ?>"
            >

            <?php
            wp_nonce_field(
                'ccds_save_deltron_category_map',
                'ccds_category_nonce'
            );
            ?>

            <p>
                <label for="ccds_wc_category_id">
                    Categoria de WooCommerce
                </label>
                <br>

                <select
                    id="ccds_wc_category_id"
                    name="ccds_wc_category_id"
                    required
                >

                    <option value="">
                        Seleccionar categoria existente...
                    </option>

                    <?php foreach ($terms as $term) : ?>

                        <option
                            value="<?php
                                echo absint($term->term_id);
                            ?>"
                            <?php
                            selected(
                                $mapped_id,
                                (int) $term->term_id
                            );
                            ?>
                        >

                            <?php
                            echo esc_html(
                                $term->name .
                                ' (ID ' .
                                $term->term_id .
                                ')'
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </p>

            <?php
            submit_button(
                'Guardar asignacion (no importar)',
                'secondary',
                'submit',
                false
            );
            ?>

        </form>

        <p class="description">
            Esta asignacion solamente guarda
            una preferencia de clasificacion.

            No crea borradores, no vincula productos
            y no activa la sincronizacion.
        </p>

    </details>

    <?php
}

/**
 * Mostrar el resultado de guardar la asignacion.
 */
function ccds_api_render_category_feedback() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $page = (
        isset($_GET['page']) &&
        is_string($_GET['page'])
    )
        ? sanitize_key(wp_unslash($_GET['page']))
        : '';

    if ($page !== 'ccds-api-connection') {
        return;
    }

    $status = (
        isset($_GET['ccds_category_status']) &&
        is_string($_GET['ccds_category_status'])
    )
        ? sanitize_key(
            wp_unslash($_GET['ccds_category_status'])
        )
        : '';

    if ($status === 'saved') {

        echo '<div class="notice notice-success inline ccds-operation-feedback">';
        echo '<p>Categoria guardada. No se modificaron productos. Consulta el SKU nuevamente para actualizar la revision.</p>';
        echo '</div>';

    } elseif ($status === 'error') {

        echo '<div class="notice notice-error inline ccds-operation-feedback">';
        echo '<p>No se pudo guardar la categoria seleccionada.</p>';
        echo '</div>';
    }
}

/**
 * PASO 80 - Diagnostico fiscal de WooCommerce.
 * Solo lectura. No modifica opciones ni productos.
 */
function ccds_api_render_tax_diagnostic() {

    if (!current_user_can('manage_options')) {
        return;
    }

    if (!function_exists('get_woocommerce_currency')) {
        echo '<p>WooCommerce no esta disponible.</p>';
        return;
    }

    $currency = (string) get_woocommerce_currency();

    $taxes_enabled = (
        get_option('woocommerce_calc_taxes', 'no') === 'yes'
    );

    $prices_include_tax = (
        get_option('woocommerce_prices_include_tax', 'no') === 'yes'
    );

    if (!$taxes_enabled) {

        $entry_mode = 'Calculo de impuestos desactivado';

    } elseif ($prices_include_tax) {

        $entry_mode =
            'Los precios introducidos incluyen impuestos';

    } else {

        $entry_mode =
            'Los precios introducidos no incluyen impuestos';
    }

    ?>

    <details>

        <summary>
            <strong>
                Diagnostico fiscal de WooCommerce (solo lectura)
            </strong>
        </summary>

        <p>
            <strong>Moneda de la tienda:</strong>

            <?php echo esc_html($currency); ?>
        </p>

        <p>
            <strong>Calculo de impuestos:</strong>

            <?php
            echo $taxes_enabled
                ? 'Activado'
                : 'Desactivado';
            ?>
        </p>

        <p>
            <strong>
                Como interpreta los precios WooCommerce:
            </strong>

            <?php echo esc_html($entry_mode); ?>
        </p>

        <?php if (
            $currency !== 'PEN' ||
            !$taxes_enabled
        ) : ?>

            <div class="notice notice-warning inline">
                <p>
                    La moneda o la configuracion fiscal
                    requieren revision antes de importar
                    precios.
                </p>
            </div>

        <?php else : ?>

            <div class="notice notice-info inline">
                <p>
                    Revisar que la tasa, clase fiscal
                    y forma de introducir precios
                    sean coherentes con el simulador.

                    Esto no equivale a una
                    aprobacion fiscal.
                </p>
            </div>

        <?php endif; ?>

        <p class="description">
            La configuracion fiscal de WooCommerce
            determina si el importe guardado ya
            incluye impuestos o no.

            No se ha modificado ninguna opcion
            ni producto.
        </p>

    </details>

    <?php
}

/**
 * PASO 82 - Comparar el simulador con el impuesto de WooCommerce.
 * Solo lectura; no guarda ningun precio.
 */
function ccds_api_render_woo_price_check($calculation) {

    if (!current_user_can('manage_options')) {
        return;
    }

    $valid = is_array($calculation)
        && !empty($calculation['ok'])
        && isset(
            $calculation['net'],
            $calculation['tax'],
            $calculation['gross']
        )
        && is_numeric($calculation['net'])
        && is_numeric($calculation['tax'])
        && is_numeric($calculation['gross']);

    $currency = function_exists('get_woocommerce_currency')
        ? get_woocommerce_currency()
        : '';

    $taxes_on = function_exists('wc_tax_enabled')
        && wc_tax_enabled();

    $prices_exclude_tax = get_option(
        'woocommerce_prices_include_tax',
        'no'
    ) === 'no';

    $net = $valid
        ? (float) $calculation['net']
        : 0;

    $sim_tax = $valid
        ? (float) $calculation['tax']
        : 0;

    $sim_gross = $valid
        ? (float) $calculation['gross']
        : 0;

    // Tasas de la clase estandar para la sede de la tienda.
    $rates = ($taxes_on && class_exists('WC_Tax'))
        ? WC_Tax::get_base_tax_rates('')
        : array();

    $has_rates = is_array($rates) && !empty($rates);

    $base_tax = ($valid && $has_rates)
        ? round(
            array_sum(
                WC_Tax::calc_tax($net, $rates, false)
            ),
            2
        )
        : null;

    $matches = $base_tax !== null
        && abs($base_tax - $sim_tax) <= 0.02;

    $basic_settings_ok = $valid
        && $currency === 'PEN'
        && $taxes_on
        && $prices_exclude_tax;

    $basis = (string) get_option(
        'woocommerce_tax_based_on',
        'shipping'
    );

    $basis_labels = array(
        'shipping' => 'Direccion de envio del cliente',
        'billing' => 'Direccion de facturacion del cliente',
        'base' => 'Direccion base de la tienda'
    );
    ?>

    <details>

        <summary>
            <strong>
                Comprobacion de precio WooCommerce (solo lectura)
            </strong>
        </summary>

        <?php if (!$valid) : ?>

            <p>
                No hay un calculo comercial valido para comparar.
            </p>

        <?php else : ?>

            <p>
                <strong>
                    Precio normal potencial, sin IGV:
                </strong>

                S/
                <?php
                echo esc_html(
                    number_format($net, 2, '.', '')
                );
                ?>
            </p>

            <p>
                <strong>IGV del simulador:</strong>

                S/
                <?php
                echo esc_html(
                    number_format($sim_tax, 2, '.', '')
                );
                ?>
            </p>

            <p>
                <strong>Total orientativo del simulador:</strong>

                S/
                <?php
                echo esc_html(
                    number_format($sim_gross, 2, '.', '')
                );
                ?>
            </p>

            <p>
                <strong>
                    Base usada por WooCommerce para calcular impuestos:
                </strong>

                <?php
                echo esc_html(
                    $basis_labels[$basis] ?? 'Otra configuracion'
                );
                ?>
            </p>

            <p>
                <strong>
                    Impuesto calculado con tasas estandar
                    en la sede de la tienda:
                </strong>

                <?php
                echo $base_tax === null
                    ? 'No se encontro una tasa aplicable para esta comparacion'
                    : 'S/ ' . esc_html(
                        number_format($base_tax, 2, '.', '')
                    );
                ?>
            </p>

            <?php if (
                !$basic_settings_ok ||
                !$matches
            ) : ?>

                <div class="notice notice-warning inline">
                    <p>
                        La configuracion fiscal o las tasas
                        no coinciden con la simulacion.

                        No autorizar cambios de precios.
                    </p>
                </div>

            <?php else : ?>

                <div class="notice notice-info inline">
                    <p>
                        La simulacion coincide con las tasas
                        estandar para la sede de la tienda.

                        Aun falta aprobar la politica fiscal
                        y comprobar los impuestos del cliente.
                    </p>
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <p class="description">
            No se guarda ningun precio.

            La tasa final puede variar por ubicacion,
            clase fiscal y configuracion de WooCommerce.
        </p>

    </details>

    <?php
}

/**
 * PASO 88 - Compatibilidad fiscal preliminar.
 *
 * Solo lectura.
 * No cambia impuestos, precios ni productos.
 */
function ccds_api_tax_matches_simulator_policy($tax_class = '') {

    if (
        !function_exists('wc_tax_enabled') ||
        !function_exists('get_woocommerce_currency') ||
        !class_exists('WC_Tax')
    ) {
        return false;
    }

    if (
        get_woocommerce_currency() !== 'PEN' ||
        !wc_tax_enabled() ||
        get_option(
            'woocommerce_prices_include_tax',
            'no'
        ) !== 'no'
    ) {
        return false;
    }

    $settings = get_option(
        'ccds_commercial_settings',
        array()
    );

    if (!is_array($settings)) {
        return false;
    }

    $configured_igv = $settings['igv'] ?? null;

    if (
        !is_numeric($configured_igv) ||
        !is_finite((float) $configured_igv)
    ) {
        return false;
    }

    $igv = (float) $configured_igv;

    if ($igv < 0 || $igv > 100) {
        return false;
    }

    $tax_class = sanitize_title((string) $tax_class);

    $rates = WC_Tax::get_base_tax_rates($tax_class);

    if (!is_array($rates) || empty($rates)) {
        return false;
    }

    // Comparar el impuesto sobre una base de S/ 100.
    $calculated = WC_Tax::calc_tax(
        100,
        $rates,
        false
    );

    if (!is_array($calculated)) {
        return false;
    }

    $tax_amount = round(
        array_sum($calculated),
        2
    );

    return abs($tax_amount - $igv) <= 0.02;
}

/**
 * Consulta manual de /api/inicio-dia.
 * No modifica productos ni datos comerciales.
 */
add_action('admin_post_ccds_start_day_probe', function () {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_start_day_probe',
        'ccds_start_day_nonce'
    );

    $result = function_exists('ccds_start_day_probe')
        ? ccds_start_day_probe()
        : new WP_Error(
            'start_day_missing',
            'La funcion de diagnostico no esta disponible.'
        );

    $feedback = is_wp_error($result)
        ? array(
            'ok' => false,
            'message' => $result->get_error_message()
        )
        : array(
            'ok' => true,
            'data' => $result
        );

    set_transient(
        'ccds_start_day_feedback_' . get_current_user_id(),
        $feedback,
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_start_day_done' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
});

/**
 * Interfaz del diagnostico de inicio del dia.
 */
function ccds_api_render_start_day_probe() {

    $key = 'ccds_start_day_feedback_' . get_current_user_id();

    $feedback = isset($_GET['ccds_start_day_done'])
        ? get_transient($key)
        : false;

    if (isset($_GET['ccds_start_day_done'])) {
        delete_transient($key);
    }
    ?>

    <div class="card ccds-api-card" id="ccds-api-day-probe">

        <h2>Diagnostico de inicio del dia</h2>

        <p>
            Consulta /api/inicio-dia para identificar
            la estructura de precios e inventarios.
        </p>

        <p>
            Esta consulta consume cuota de Deltron.
            No modifica WooCommerce.
        </p>

        <form
            method="post"
            action="<?php echo esc_url(
                admin_url('admin-post.php')
            ); ?>"
        >

            <input
                type="hidden"
                name="action"
                value="ccds_start_day_probe"
            >

            <?php
            wp_nonce_field(
                'ccds_start_day_probe',
                'ccds_start_day_nonce'
            );
            ?>

            <?php
            submit_button(
                'Consultar estructura de inicio del dia',
                'secondary',
                'submit',
                false
            );
            ?>

        </form>

        <?php if (is_array($feedback)) : ?>

            <?php if (empty($feedback['ok'])) : ?>

                <div class="notice notice-warning inline">
                    <p>
                        <?php echo esc_html(
                            (string) (
                                $feedback['message']
                                ?? 'Consulta no completada.'
                            )
                        ); ?>
                    </p>
                </div>

            <?php elseif (is_array($feedback['data'] ?? null)) : ?>

                <?php $data = $feedback['data']; ?>

                <div class="notice notice-success inline">
                    <p>
                        Consulta completada.
                        Solo se muestran nombres de campos.
                    </p>
                </div>

                <p>
                    <strong>Campos principales:</strong>
                    <code><?php echo esc_html(
                        implode(', ', (array) (
                            $data['root_keys'] ?? array()
                        ))
                    ); ?></code>
                </p>

                <p>
                    <strong>Tipo de resultado:</strong>
                    <?php echo esc_html(
                        (string) ($data['result_type'] ?? '')
                    ); ?>
                </p>

                <p>
                    <strong>Elementos en primer nivel:</strong>
                    <?php echo isset($data['result_count'])
                        ? (int) $data['result_count']
                        : 'No aplica'; ?>
                </p>

                <p>
                    <strong>Tipo del primer elemento:</strong>
                    <?php echo esc_html(
                        (string) ($data['first_record_type'] ?? '')
                    ); ?>
                </p>

                <p>
                    <strong>Campos del primer elemento:</strong>
                    <code><?php echo esc_html(
                        implode(', ', (array) (
                            $data['first_record_keys'] ?? array()
                        ))
                    ); ?></code>
                </p>

        <?php if (!empty($data['result_structure'])) : ?>

        <?php if (!empty($data['item_shape'])) : ?>

            <h3>Estructura del primer producto</h3>

            <p>
                Solo se muestran tipos de datos y nombres
                de campos. No se muestran valores.
            </p>

            <pre style="
                white-space:pre-wrap;
                overflow-wrap:anywhere;
                max-height:400px;
                overflow:auto;
                background:#f6f7f7;
                padding:12px;
            "><?php
                echo esc_html(
                    wp_json_encode(
                        $data['item_shape'],
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    )
                );
            ?></pre>

        <?php endif; ?>
            
            <h3>Estructura interna de result</h3>

            <p>
                Solo se muestran nombres de campos,
                tipos y cantidades. No se muestran valores.
            </p>

            <pre style="
                white-space:pre-wrap;
                overflow-wrap:anywhere;
                max-height:400px;
                overflow:auto;
                background:#f6f7f7;
                padding:12px;
            "><?php
                echo esc_html(
                    wp_json_encode(
                        $data['result_structure'],
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    )
                );
            ?></pre>

        <?php endif; ?>                

            <?php endif; ?>

        <?php endif; ?>

    </div>

    <?php
}

/**
 * Guardar una respuesta real de inicio-dia como prueba.
 * No activa la captura comercial ni modifica WooCommerce.
 */
add_action('admin_post_ccds_start_day_save_test', function () {

    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.');
    }

    check_admin_referer(
        'ccds_start_day_save_test',
        'ccds_start_day_save_test_nonce'
    );

    $feedback = array(
        'ok' => false,
        'message' => 'No se completo la prueba.'
    );

    if (
        !function_exists('ccds_start_day_probe')
        || !function_exists('ccds_start_day_storage_ready')
        || !ccds_start_day_storage_ready()
    ) {
        $feedback['message'] =
            'El almacenamiento comercial no esta disponible.';
    } else {

        $before = ccds_start_day_latest_ready();
        $before_id = (int) ($before['id'] ?? 0);

        $result = ccds_start_day_probe(true, true);

        if (is_wp_error($result)) {
            $feedback['message'] = $result->get_error_message();

        } elseif (
            !is_array($result)
            || empty($result['test_only'])
        ) {
            $feedback['message'] =
                'La consulta no confirmo el modo de ensayo.';

        } else {

            global $wpdb;

            $run_id = absint($result['run_id'] ?? 0);
            $expected = absint($result['count'] ?? 0);

            $run = $wpdb->get_row(
                $wpdb->prepare(
                    'SELECT status, item_count FROM '
                    . ccds_start_day_runs_table()
                    . ' WHERE id = %d',
                    $run_id
                ),
                ARRAY_A
            );

            $actual = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM '
                    . ccds_start_day_items_table()
                    . ' WHERE run_id = %d',
                    $run_id
                )
            );

            $after = ccds_start_day_latest_ready();
            $after_id = (int) ($after['id'] ?? 0);

            $passed = $run_id > 0
                && $expected > 0
                && is_array($run)
                && ($run['status'] ?? '') === 'test_real'
                && (int) $run['item_count'] === $expected
                && $actual === $expected
                && $before_id === $after_id
                && $wpdb->last_error === '';

            $feedback = array(
                'ok' => $passed,
                'message' => $passed
                    ? 'Captura real guardada como test_real: '
                        . $expected
                        . ' registros. Productos con advertencias: '
                        . (int) ($result['warning_count'] ?? 0)
                        . '. Ejemplos: '
                        . wp_json_encode(
                            array_slice(
                                (array) ($result['warnings'] ?? array()),
                                0,
                                5
                            ),
                            JSON_UNESCAPED_UNICODE
                        )
                        . '. No se activo la captura comercial.'
                    : 'La comprobacion del guardado fallo. No repetir sin revisar.'
            );
        }
    }

    set_transient(
        'ccds_start_day_save_test_feedback_'
            . get_current_user_id(),
        $feedback,
        5 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect(
        add_query_arg(
            array(
                'page' => 'ccds-api-connection',
                'ccds_start_day_save_test_done' => '1'
            ),
            admin_url('admin.php')
        )
    );

    exit;
});

/**
 * Mostrar el boton en Conexion API.
 */
function ccds_api_render_start_day_save_test() {

    if (
        !current_user_can('manage_options')
        || !isset($_GET['page'])
        || !is_string($_GET['page'])
        || sanitize_key(wp_unslash($_GET['page']))
            !== 'ccds-api-connection'
    ) {
        return;
    }

    $feedback = false;

    if (isset($_GET['ccds_start_day_save_test_done'])) {

        $key = 'ccds_start_day_save_test_feedback_'
            . get_current_user_id();

        $feedback = get_transient($key);
        delete_transient($key);
    }
    ?>

    <div class="card ccds-api-card" id="ccds-api-save-test">

        <h3>Guardar inicio del dia como prueba</h3>

        <p>
            Consulta la API y guarda los registros
            con estado test_real. No activa datos comerciales
            ni modifica WooCommerce.
        </p>

        <form method="post"
              action="<?php echo esc_url(
                  admin_url('admin-post.php')
              ); ?>">

            <input type="hidden"
                   name="action"
                   value="ccds_start_day_save_test">

            <?php
            wp_nonce_field(
                'ccds_start_day_save_test',
                'ccds_start_day_save_test_nonce'
            );
            ?>

            <?php
            submit_button(
                'Consultar y guardar en modo prueba (consume API)',
                'secondary',
                'submit',
                false
            );
            ?>

        </form>

        <?php if (is_array($feedback)) : ?>

            <div class="notice <?php
                echo !empty($feedback['ok'])
                    ? 'notice-success'
                    : 'notice-error';
            ?> inline">

                <p><?php echo esc_html(
                    (string) ($feedback['message'] ?? '')
                ); ?></p>

            </div>

        <?php endif; ?>

    </div>

    <?php
}

/**
 * Consulta local de capturas comerciales.
 * Solo lectura: no consulta Deltron ni modifica WooCommerce.
 */
function ccds_api_render_start_day_local_lookup() {

    if (!current_user_can('manage_options')) {
        return;
    }

    ?>
    <div class="card ccds-api-card" id="ccds-api-local-lookup">

        <h2>Consulta local de datos comerciales</h2>

        <p>
            Permite comprobar si un SKU figura en la
            ultima captura de prueba almacenada.
            No consulta la API de Deltron.
        </p>

        <?php
        if (
            !function_exists('ccds_start_day_storage_ready')
            || !ccds_start_day_storage_ready()
        ) {
            echo '<p>Las tablas comerciales no estan disponibles.</p>';
            echo '</div>';
            return;
        }

        global $wpdb;

        $runs_table = ccds_start_day_runs_table();
        $items_table = ccds_start_day_items_table();

        $latest_test = $wpdb->get_row(
            "SELECT id, item_count, source_date
             FROM {$runs_table}
             WHERE status = 'test'
             ORDER BY id DESC
             LIMIT 1",
            ARRAY_A
        );

        $latest_ready = ccds_start_day_latest_ready();

        $sku = isset($_GET['ccds_local_sku'])
            && is_string($_GET['ccds_local_sku'])
                ? trim(sanitize_text_field(
                    wp_unslash($_GET['ccds_local_sku'])
                ))
                : '';

        $valid_sku = $sku === ''
            || preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku);
        ?>

        <p>
            <strong>Ultima captura de prueba:</strong>
            <?php echo $latest_test
                ? esc_html(
                    '#' . (int) $latest_test['id']
                    . ' - '
                    . (int) $latest_test['item_count']
                    . ' registros'
                )
                : 'No existe'; ?>
        </p>

        <p>
            <strong>Captura comercial activa:</strong>
            <?php echo $latest_ready
                ? esc_html('#' . (int) $latest_ready['id'])
                : 'No existe'; ?>
        </p>

        <form method="get"
              action="<?php echo esc_url(admin_url('admin.php')); ?>">

            <input type="hidden"
                   name="page"
                   value="ccds-api-connection">

            <p>
                <label for="ccds_local_sku">
                    <strong>SKU para consulta local</strong>
                </label>
            </p>

            <input
                type="text"
                id="ccds_local_sku"
                name="ccds_local_sku"
                value="<?php echo esc_attr($sku); ?>"
                maxlength="120"
                class="regular-text"
                placeholder="Ingresar SKU"
            >

            <?php submit_button(
                'Consultar SKU almacenado',
                'secondary',
                'submit',
                false
            ); ?>

        </form>

        <?php if ($sku !== '') : ?>

            <?php if (!$valid_sku) : ?>

                <p>El formato del SKU no es valido.</p>

            <?php elseif (!$latest_test) : ?>

                <p>No existe una captura de prueba para consultar.</p>

            <?php else : ?>

                <?php
                $found = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id
                         FROM {$items_table}
                         WHERE run_id = %d
                           AND deltron_sku = %s
                         LIMIT 1",
                        (int) $latest_test['id'],
                        $sku
                    )
                );
                ?>

                <?php if ($wpdb->last_error !== '') : ?>

                    <p>Error al consultar el almacenamiento local.</p>

                <?php elseif ($found) : ?>

                    <p>
                        <strong>SKU encontrado:</strong>
                        <?php echo esc_html($sku); ?>
                    </p>

                    <p>
                        El registro pertenece a una captura
                        de prueba. No esta autorizado para
                        actualizar WooCommerce.
                    </p>

                <?php else : ?>

                    <p>
                        SKU no encontrado en la ultima captura
                        de prueba. Esto no significa que
                        no exista en Deltron.
                    </p>

                <?php endif; ?>

            <?php endif; ?>

        <?php endif; ?>

    </div>
    <?php
}

function ccds_api_render_daily_preview() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $product_id = isset($_GET['ccds_daily_product_id'])
        && is_scalar($_GET['ccds_daily_product_id'])
        ? absint($_GET['ccds_daily_product_id'])
        : 0;

    $sku = isset($_GET['ccds_daily_sku'])
        && is_string($_GET['ccds_daily_sku'])
        ? sanitize_text_field(
            wp_unslash($_GET['ccds_daily_sku'])
        )
        : '';

    ?>

    <div class="card ccds-api-card" id="ccds-api-daily-comparison">

        <h2 id="ccds-daily-preview">Vista previa comercial diaria</h2>

        <p>
            Consulta datos comerciales validados.
            No modifica WooCommerce ni consume API.
        </p>

        <form method="get"
              action="<?php echo esc_url(admin_url('admin.php')); ?>">

            <input type="hidden"
                   name="page"
                   value="ccds-api-connection">

            <input type="hidden"
                   name="ccds_daily_preview"
                   value="1">

            <p><strong>ID de WooCommerce</strong></p>

            <input type="number"
                   name="ccds_daily_product_id"
                   min="1"
                   required
                   value="<?php echo esc_attr(
                       $product_id ?: ''
                   ); ?>">

            <p><strong>SKU Deltron</strong></p>

            <input type="text"
                   name="ccds_daily_sku"
                   maxlength="120"
                   required
                   class="regular-text"
                   value="<?php echo esc_attr($sku); ?>">

            <p>
                <label>
                    <input
                        type="checkbox"
                        name="ccds_daily_test_only"
                        value="1"
                        <?php checked(
                            isset($_GET['ccds_daily_test_only'])
                        ); ?>
                    >
                    Utilizar datos reales de ensayo
                    (solo simulacion)
                </label>
            </p>

            <p>
                <?php submit_button(
                    'Calcular vista previa diaria',
                    'secondary',
                    'submit',
                    false
                ); ?>
            </p>

        </form>

        <?php

        if (isset($_GET['ccds_daily_preview'])) {

            if (
                !$product_id
                || !preg_match('/^[A-Za-z0-9._-]{1,120}$/D', $sku)
                || !function_exists(
                    'ccds_catalog_preview_daily_for_product'
                )
            ) {
                $result = new WP_Error(
                    'daily_preview_invalid',
                    'Producto o SKU invalido.'
                );
            } else {
                $result = ccds_catalog_preview_daily_for_product(
                    $product_id,
                    $sku,
                    isset($_GET['ccds_daily_test_only'])
                );
            }

            if (is_wp_error($result)) {

                echo '<div class="notice notice-warning inline"><p>';
                echo esc_html($result->get_error_message());
                echo '</p></div>';

            } else {

                $calc = $result['price_calculation'];
                $stock = $result['stock_diagnostic'];
                ccds_render_price_approval($product_id,$sku,$result);

                ?>

                <?php if (!empty($result['test_only'])) : ?>

                    <div class="notice notice-warning inline">
                        <p>
                            Simulacion con datos reales de ensayo.
                            No autorizados para sincronizar WooCommerce.
                            Los datos pueden estar desactualizados.
                        </p>
                    </div>

                <?php endif; ?>

                <p>
                    <strong>Captura comercial:</strong>
                    <?php echo (int) $result['run_id']; ?>
                </p>

                <p>
                    <strong>Fecha informada por Deltron:</strong>
                    <?php echo esc_html($result['source_date']); ?>
                </p>

                <p>
                    <strong>Origen:</strong>
                    <?php echo !empty($result['test_only'])
                        ? 'Captura real de ensayo'
                        : 'Captura comercial validada'; ?>
                </p>

                <p>
                    Calculo orientativo bajo la configuracion
                    comercial de moneda e impuestos del plugin.
                </p>

                <p>
                    <strong>Precio simulado sin IGV:</strong>
                    S/ <?php echo esc_html(number_format_i18n(
                        (float) $calc['net'], 2
                    )); ?>
                </p>

                <p>
                    <strong>Total simulado con IGV:</strong>
                    S/ <?php echo esc_html(number_format_i18n(
                        (float) $calc['gross'], 2
                    )); ?>
                </p>

                <p>
                    <strong>Fiscalidad compatible:</strong>
                    <?php echo !empty($result['tax_compatible'])
                        ? 'Si' : 'No'; ?>
                </p>

                <p>
                    <strong>Producto aprobado:</strong>
                    <?php echo !empty($result['approved'])
                        ? 'Si' : 'No'; ?>
                </p>

                <p>
                    <strong>Inventario:</strong>
                    <?php echo esc_html(
                        $stock['message'] ?? 'Sin diagnostico'
                    ); ?>
                </p>

                <p>
                    <strong>Cantidad aplicable:</strong>
                    <?php echo isset($stock['quantity'])
                        ? (int) $stock['quantity']
                        : 'No disponible'; ?>
                </p>

                <?php
                $ccds_wc = wc_get_product($product_id);

                if ($ccds_wc) :

                    $ccds_settings = get_option(
                        'ccds_commercial_settings',
                        array()
                    );

                    $ccds_policy = get_option(
                        'ccds_live_stock_policy',
                        array()
                    );

                    $ccds_current_price = $ccds_wc->get_regular_price('edit');
                    $ccds_current_stock = $ccds_wc->get_stock_quantity('edit');

                    $ccds_money = static function ($value) {
                        return is_numeric($value)
                            ? 'S/ ' . number_format_i18n((float) $value, 2)
                            : 'Sin precio guardado';
                    };

                    $ccds_price_matches =
                        is_numeric($ccds_current_price)
                        && is_numeric($calc['net'] ?? null)
                        && abs(
                            (float) $ccds_current_price
                            - (float) $calc['net']
                        ) < 0.005
                        && !empty($result['tax_compatible']);

                    $ccds_stock_matches =
                        $ccds_wc->get_manage_stock('edit')
                        && $ccds_current_stock !== null
                        && isset($stock['quantity'])
                        && (float) $ccds_current_stock
                            === (float) $stock['quantity'];
                ?>

                <div class="ccds-commercial-comparison">

                    <h2>Comparacion comercial del producto</h2>

                    <h3><?php echo esc_html(
                        $ccds_wc->get_name()
                    ); ?></h3>

                    <p>
                        SKU: <code><?php echo esc_html($sku); ?></code>
                        | WooCommerce: #<?php echo (int) $product_id; ?>
                    </p>

                    <table class="widefat striped">

                        <thead>
                            <tr>
                                <th>Concepto</th>
                                <th>Resultado</th>
                            </tr>
                        </thead>

                        <tbody>

                            <tr>
                                <td>Costo Deltron sin IGV</td>
                                <td>USD <?php echo esc_html(
                                    number_format_i18n(
                                        (float) $result['price_usd'], 2
                                    )
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Tipo de cambio configurado</td>
                                <td><?php echo esc_html(
                                    $ccds_settings['exchange_rate'] ?? ''
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Costo convertido a soles</td>
                                <td><?php echo esc_html(
                                    $ccds_money($calc['cost_pen'])
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Margen agregado</td>
                                <td><?php echo esc_html(
                                    $ccds_money($calc['added_margin'])
                                    . ' (' . ($calc['origin'] ?? '') . ')'
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>IGV calculado</td>
                                <td><?php echo esc_html(
                                    $ccds_money($calc['tax'])
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Precio final calculado con IGV</td>
                                <td><strong><?php echo esc_html(
                                    $ccds_money($calc['gross'])
                                ); ?></strong></td>
                            </tr>

                            <tr>
                                <td>Precio normal calculado sin IGV</td>
                                <td><?php echo esc_html(
                                    $ccds_money($calc['net'])
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Precio normal guardado en WooCommerce</td>
                                <td><strong><?php echo esc_html(
                                    $ccds_money($ccds_current_price)
                                ); ?></strong></td>
                            </tr>

                            <tr>
                                <td>Comparacion de precio</td>
                                <td><?php echo $ccds_price_matches
                                    ? 'Coincide con el calculo'
                                    : 'Diferente o no verificable'; ?></td>
                            </tr>

                            <tr>
                                <td>Almacen seleccionado</td>
                                <td><?php echo esc_html(
                                    $ccds_policy['warehouse']
                                        ?? 'No seleccionado'
                                ); ?></td>
                            </tr>

                            <tr>
                                <td>Reserva de seguridad</td>
                                <td><?php echo absint(
                                    $ccds_policy['reserve'] ?? 0
                                ); ?> unidades</td>
                            </tr>

                            <tr>
                                <td>Inventario calculado</td>
                                <td><?php echo isset($stock['quantity'])
                                    ? (int) $stock['quantity']
                                    : 'No disponible'; ?></td>
                            </tr>

                            <tr>
                                <td>Inventario guardado en WooCommerce</td>
                                <td><?php echo $ccds_current_stock !== null
                                    ? esc_html((string) $ccds_current_stock)
                                    : 'No disponible'; ?></td>
                            </tr>

                            <tr>
                                <td>Comparacion de inventario</td>
                                <td><?php echo $ccds_stock_matches
                                    ? 'Coincide con el calculo'
                                    : 'Diferente o no verificable'; ?></td>
                            </tr>

                            <tr>
                                <td>Producto aprobado</td>
                                <td><?php echo !empty($result['approved'])
                                    ? 'Si'
                                    : 'No'; ?></td>
                            </tr>

                            <tr>
                                <td>Proteccion manual de precio</td>
                                <td><?php echo $ccds_wc->get_meta(
                                    '_ccds_keep_manual_price', true
                                ) === 'yes' ? 'Activa' : 'Inactiva'; ?></td>
                            </tr>

                            <tr>
                                <td>Proteccion manual de inventario</td>
                                <td><?php echo $ccds_wc->get_meta(
                                    '_ccds_keep_manual_stock', true
                                ) === 'yes' ? 'Activa' : 'Inactiva'; ?></td>
                            </tr>

                        </tbody>

                    </table>

                    <?php

                    $ccds_selected_warehouse = (string) (
                        $ccds_policy['warehouse'] ?? ''
                    );

                    $ccds_received_stock = 'No disponible';
                    $ccds_warehouse_matches = array();

                    foreach (
                        ($result['source_warehouses'] ?? array())
                        as $ccds_warehouse
                    ) {

                        if (
                            is_array($ccds_warehouse)
                            && ($ccds_warehouse['almacen_name'] ?? '')
                                === $ccds_selected_warehouse
                        ) {
                            $ccds_warehouse_matches[] = $ccds_warehouse;
                        }
                    }

                    if (count($ccds_warehouse_matches) === 1) {

                        $ccds_warehouse = $ccds_warehouse_matches[0];
                        $ccds_quantity = $ccds_warehouse['cantidad'] ?? null;

                        if (
                            is_numeric($ccds_quantity)
                            && is_finite((float) $ccds_quantity)
                            && (float) $ccds_quantity >= 0
                            && floor((float) $ccds_quantity)
                                === (float) $ccds_quantity
                        ) {

                            $ccds_received_stock = (string) $ccds_quantity;

                            if (($ccds_warehouse['hay_mas'] ?? null) === true) {
                                $ccds_received_stock .= '+ (cantidad aproximada)';
                            } elseif (
                                ($ccds_warehouse['hay_mas'] ?? null) !== false
                            ) {
                                $ccds_received_stock .= ' (exactitud no confirmada)';
                            }
                        }
                    }

                    if (ccds_stock_combined_policy($ccds_policy)) { $ccds_combined=ccds_combined_stock($result['source_warehouses']??null,null,0); $ccds_received_stock=$ccds_combined===null?'No disponible':(string)$ccds_combined['total'].($ccds_combined['lower']?' (referencia conservadora)':''); }

                    $ccds_promo = $result['price_promo_usd'] ?? null;

                    $ccds_promo_text = $ccds_promo === null
                        ? 'Sin promocion informada'
                        : (
                            is_numeric($ccds_promo)
                            && is_finite((float) $ccds_promo)
                            && (float) $ccds_promo > 0
                                ? 'USD ' . number_format_i18n(
                                    (float) $ccds_promo, 2
                                )
                                : 'Dato promocional no valido'
                        );

                    $ccds_threshold = max(
                        1,
                        min(
                            100,
                            (float) get_option(
                                'ccds_live_price_threshold',
                                20
                            )
                        )
                    );

                    $ccds_variation = 'Sin precio anterior comparable';

                    if (
                        is_numeric($ccds_current_price)
                        && (float) $ccds_current_price > 0
                        && is_numeric($calc['net'] ?? null)
                    ) {

                        $ccds_review = ccds_review_price_change(
                            $ccds_current_price,
                            $calc['net'],
                            $ccds_threshold
                        );

                        $ccds_variation =
                            $ccds_review['message'] ?? 'No disponible';

                        if (isset($ccds_review['change_percent'])) {

                            $ccds_variation =
                                number_format_i18n(
                                    $ccds_review['change_percent'], 2
                                )
                                . '% - '
                                . $ccds_variation;
                        }
                    }

                    $ccds_controls = array(
                        'Captura comercial validada' =>
                            empty($result['test_only']),

                        'Producto publicado y aprobado' =>
                            !empty($result['approved']),

                        'Sincronizacion general habilitada' =>
                            (int) get_option('ccds_sync_paused', 1) === 0,

                        'Actualizacion de precios autorizada' =>
                            get_option('ccds_live_price_updates') === 'yes',

                        'Fiscalidad compatible' =>
                            !empty($result['tax_compatible']),

                        'Precio sin proteccion manual' =>
                            $ccds_wc->get_meta(
                                '_ccds_keep_manual_price', true
                            ) !== 'yes',

                        'Inventario autorizado' =>
                            !empty($ccds_policy['enabled']),

                        'Inventario sin proteccion manual' =>
                            $ccds_wc->get_meta(
                                '_ccds_keep_manual_stock', true
                            ) !== 'yes',

                        'Cantidad de inventario calculable' =>
                            isset($stock['quantity'])
                    );

                    ?>

                    <h3>Datos originales y variacion comercial</h3>

                    <table class="widefat striped">

                        <tbody>

                            <tr>
                                <td>Precio promocional de Deltron</td>
                                <td><?php echo esc_html($ccds_promo_text); ?></td>
                            </tr>

                            <tr>
                                <td>Existencias informadas por el almacen</td>
                                <td><strong><?php echo esc_html(
                                    $ccds_received_stock
                                ); ?></strong></td>
                            </tr>

                            <tr>
                                <td>Umbral de revision de precio</td>
                                <td><?php echo esc_html(
                                    number_format_i18n($ccds_threshold, 2)
                                ); ?>%</td>
                            </tr>

                            <tr>
                                <td>Variacion frente al precio actual</td>
                                <td><?php echo esc_html(
                                    $ccds_variation
                                ); ?></td>
                            </tr>

                        </tbody>

                    </table>

                    <p class="description">
                        Las promociones se muestran como informacion
                        del proveedor. Esta vista no aplica ofertas. La gestión automática autorizada se configura en Términos y ofertas.
                    </p>

                    <h3>Controles de sincronizacion</h3>

                    <table class="widefat striped">

                        <tbody>

                            <?php foreach (
                                $ccds_controls as $ccds_label => $ccds_pass
                            ) : ?>

                                <tr>

                                    <td><?php echo esc_html(
                                        $ccds_label
                                    ); ?></td>

                                    <td>

                                        <strong style="color:<?php
                                            echo $ccds_pass
                                                ? '#008a20'
                                                : '#996800';
                                        ?>;">

                                            <?php echo $ccds_pass
                                                ? 'Cumple'
                                                : 'No cumple'; ?>

                                        </strong>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                    <p class="description">
                        Diagnostico informativo. Estos controles no
                        sustituyen todas las validaciones del motor
                        ni autorizan una actualizacion.
                    </p>
                    <div class="ccds-button-row">
                        <a class="button button-primary"
                        href="<?php echo esc_url(
                            get_edit_post_link($product_id)
                        ); ?>">
                            Abrir producto en WooCommerce
                        </a>

                        <a class="button button-secondary"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array(
                                    'page' => 'ccds-price-history',
                                    'product_id' => $product_id
                                ),
                                admin_url('admin.php')
                            )
                        ); ?>">
                            Consultar historial de precios
                        </a>

                        <a class="button button-secondary"
                        href="<?php echo esc_url(
                            add_query_arg(
                                array(
                                    'page' => 'ccds-catalog-manager',
                                    'ccds_search_sku' => $sku
                                ),
                                admin_url('admin.php')
                            )
                        ); ?>">
                            Volver al catalogo
                        </a>
                    </div>

                    <p class="description">
                        La comparacion no ejecuta una sincronizacion.
                        El inventario puede variar por ventas o cambios manuales.
                        La disponibilidad final se confirma con Deltron.
                    </p>

                </div>

                <?php endif; ?>

                <p>No se aplicaron cambios en WooCommerce.</p>

                <?php
            }
        }
        ?>

    </div>

    <?php
}

function ccds_api_render_real_test_lookup() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $sku = isset($_GET['ccds_real_test_sku'])
        && is_string($_GET['ccds_real_test_sku'])
        ? sanitize_text_field(
            wp_unslash($_GET['ccds_real_test_sku'])
        )
        : '';

    ?>

    <div class="card ccds-api-card" id="ccds-api-real-lookup">

        <h2>Consultar datos reales de ensayo</h2>

        <p>
            Consulta precios y almacenes guardados.
            No consume API ni modifica WooCommerce.
        </p>

        <form method="get"
              action="<?php echo esc_url(admin_url('admin.php')); ?>">

            <input type="hidden"
                   name="page"
                   value="ccds-api-connection">

            <input type="text"
                   name="ccds_real_test_sku"
                   placeholder="SKU Deltron"
                   maxlength="120"
                   class="regular-text"
                   required
                   value="<?php echo esc_attr($sku); ?>">

            <?php submit_button(
                'Consultar datos reales',
                'secondary',
                'submit',
                false
            ); ?>

        </form>

        <?php

        if ($sku !== '') {

            $result = ccds_start_day_get_real_test_item($sku);

            if (is_wp_error($result)) {

                echo '<div class="notice notice-warning inline"><p>';
                echo esc_html($result->get_error_message());
                echo '</p></div>';

            } else {

                $run = $result['run'];
                $item = $result['item'];

                $warehouses = is_array(
                    $item['stock']['almacenes'] ?? null
                )
                    ? $item['stock']['almacenes']
                    : array();

                $summary = array(
                    'captura' => (int) $run['id'],
                    'fecha_deltron' => $run['source_date'],
                    'productos_recibidos' => (int) $run['item_count'],
                    'sku' => $item['sku'],
                    'nombre' => $item['name'] ?? '',
                    'precio_original' => $item['price'] ?? null,
                    'precio_promocional' => $item['price_promo'] ?? null,
                    'cantidad_almacenes' => count($warehouses),
                    'almacenes' => array_slice($warehouses, 0, 20),
                    'autorizado_para_sincronizar' => false
                );

                ?>

                <div class="notice notice-info inline">
                    <p>
                        Datos reales de ensayo.
                        Precios originales sin conversion
                        ni aplicacion de impuestos.
                    </p>
                </div>

                <pre style="
                    white-space:pre-wrap;
                    overflow-wrap:anywhere;
                    max-height:500px;
                    overflow:auto;
                    background:#f6f7f7;
                    padding:12px;
                "><?php
                    echo esc_html(wp_json_encode(
                        $summary,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                    ));
                ?></pre>

                <?php
            }
        }
        ?>

    </div>

    <?php
}

/**
 * Activacion administrativa de una captura comercial.
 * No consulta Deltron ni modifica WooCommerce.
 */
add_action(
    'admin_post_ccds_start_day_activate',
    function () {

        if (!current_user_can('manage_options')) {
            wp_die('Acceso denegado.');
        }

        check_admin_referer(
            'ccds_start_day_activate',
            'ccds_start_day_activate_nonce'
        );

        $run_id = isset($_POST['ccds_daily_run_id'])
            && is_scalar($_POST['ccds_daily_run_id'])
            ? absint($_POST['ccds_daily_run_id'])
            : 0;

        if (
            !$run_id
            || empty($_POST['ccds_confirm_daily_activation'])
        ) {
            $result = new WP_Error(
                'daily_confirmation',
                'Debe confirmar expresamente la activacion.'
            );
        } else {
            $result = ccds_start_day_activate_real_test(
                $run_id
            );
        }

        if (is_wp_error($result)) {

            $feedback = array(
                'ok' => false,
                'message' => $result->get_error_message()
            );

        } else {

            $feedback = array(
                'ok' => true,
                'message' =>
                    'Captura comercial habilitada #'
                    . (int) $result['run_id']
                    . '. Registros recibidos: '
                    . (int) $result['received_count']
                    . '. Registros aceptados: '
                    . (int) $result['count']
                    . '. Registros excluidos: '
                    . (int) $result['excluded_count']
                    . '. WooCommerce no fue modificado.'
            );
        }

        set_transient(
            'ccds_daily_activation_feedback_'
                . get_current_user_id(),
            $feedback,
            5 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => 'ccds-api-connection',
                    'ccds_daily_activation_done' => '1'
                ),
                admin_url('admin.php')
            )
        );

        exit;
    }
);

/**
 * Interfaz de activacion comercial.
 */
function ccds_api_render_daily_activation() {

    if (!current_user_can('manage_options')) {
        return;
    }

    if (!ccds_start_day_storage_ready()) {
        return;
    }

    global $wpdb;

    $runs = ccds_start_day_runs_table();

    $latest_test = $wpdb->get_row(
        "SELECT id, source_date, item_count, completed_at
         FROM {$runs}
         WHERE status = 'test_real'
         ORDER BY id DESC
         LIMIT 1",
        ARRAY_A
    );

    $ready = ccds_start_day_latest_ready();

    $now = time();
    $utc = new DateTimeImmutable('@' . $now);
    $lima = $utc->setTimezone(new DateTimeZone('America/Lima'));
    $activation_guard = null;
    if (is_array($latest_test)) {
        $candidate = $latest_test;
        $candidate['status'] = 'ready';
        $activation_guard = ccds_start_day_ready_guard($candidate, $now);
    }

    $paused = (int) get_option(
        'ccds_sync_paused',
        1
    ) === 1;

    $feedback = false;

    if (isset($_GET['ccds_daily_activation_done'])) {

        $key = 'ccds_daily_activation_feedback_'
            . get_current_user_id();

        $feedback = get_transient($key);
        delete_transient($key);
    }

    ?>

    <div class="card ccds-api-card" id="ccds-api-activation">

        <h2>Activacion comercial diaria</h2>

        <p>
            Valida los datos reales almacenados y
            habilita los registros comerciales elegibles.
            No modifica productos de WooCommerce.
        </p>

        <?php if (is_array($feedback)) : ?>

            <div class="notice <?php
                echo !empty($feedback['ok'])
                    ? 'notice-success'
                    : 'notice-error';
            ?> inline">

                <p><?php echo esc_html(
                    $feedback['message'] ?? ''
                ); ?></p>

            </div>

        <?php endif; ?>

        <p>
            <strong>Captura comercial activa:</strong>

            <?php echo is_array($ready)
                ? esc_html(
                    '#' . (int) $ready['id']
                    . ' - '
                    . (int) $ready['item_count']
                    . ' registros'
                )
                : 'No existe'; ?>
        </p>

        <?php if (!$latest_test) : ?>

            <p>No existe una captura real de ensayo.</p>

        <?php elseif (!$paused) : ?>

            <div class="notice notice-warning inline">
                <p>
                    Debe pausar la sincronizacion
                    antes de activar una captura.
                </p>
            </div>

        <?php else : ?>

            <p>
                <strong>Captura real de ensayo:</strong>
                #<?php echo (int) $latest_test['id']; ?>
            </p>

            <p>
                <strong>Fecha de Deltron:</strong>
                <?php echo esc_html(
                    $latest_test['source_date']
                ); ?>
            </p>

            <p>
                <strong>Registros recibidos:</strong>
                <?php echo (int) $latest_test['item_count']; ?>
            </p>

            <p><strong>Hora comercial de referencia (Lima):</strong>
                <?php echo esc_html($lima->format('d/m/Y H:i:s')); ?>
                &nbsp; | &nbsp; <strong>UTC:</strong>
                <?php echo esc_html($utc->format('d/m/Y H:i:s')); ?>
            </p>

            <?php if (is_wp_error($activation_guard)) : ?>
                <div class="notice notice-warning inline">
                    <p><?php echo esc_html($activation_guard->get_error_message()); ?></p>
                    <p>La captura de ensayo se conserva. Actualiza esta pagina para comprobar su vigencia; no se consume API.</p>
                </div>
            <?php else : ?>

            <form method="post"
                  action="<?php echo esc_url(
                      admin_url('admin-post.php')
                  ); ?>">

                <input type="hidden"
                       name="action"
                       value="ccds_start_day_activate">

                <input type="hidden"
                       name="ccds_daily_run_id"
                       value="<?php echo (int) $latest_test['id']; ?>">

                <?php wp_nonce_field(
                    'ccds_start_day_activate',
                    'ccds_start_day_activate_nonce'
                ); ?>

                <p>
                    <label>
                        <input type="checkbox"
                               name="ccds_confirm_daily_activation"
                               value="1"
                               required>

                        Confirmo la activacion de los
                        datos comerciales elegibles.
                    </label>
                </p>

                <?php submit_button(
                    'Validar y activar captura comercial',
                    'secondary',
                    'submit',
                    false
                ); ?>

            </form>

            <?php endif; ?>

        <?php endif; ?>

    </div>

    <?php
}