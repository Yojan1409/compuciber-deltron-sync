<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tabla independiente de copias de precios.
 */
function ccds_price_history_table() {
    global $wpdb;

    return $wpdb->prefix . 'ccds_price_history';
}

/**
 * Comprobar si existe la tabla.
 */
function ccds_price_history_ready() {
    global $wpdb;

    $table = ccds_price_history_table();

    return $wpdb->get_var(
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table)
        )
    ) === $table;
}

/**
 * Preparar almacenamiento.
 * Nunca modifica productos.
 */
function ccds_install_price_history() {

    if (!current_user_can('manage_options')) {
        return;
    }

    if (ccds_price_history_ready()) {
        return;
    }

    global $wpdb;

    $table = ccds_price_history_table();
    $collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        wc_product_id bigint(20) unsigned NOT NULL,
        snapshot_type varchar(20) NOT NULL,
        deltron_sku varchar(191) NOT NULL DEFAULT '',
        snapshot_json longtext NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY product_history (wc_product_id,id)
    ) $collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta($sql);
}

add_action(
    'admin_init',
    'ccds_install_price_history'
);

/**
 * Guardar una copia sin alterar WooCommerce.
 *
 * test: copia ficticia de ensayo.
 * before_sync: copia previa a una futura sincronizacion.
 */
function ccds_capture_price_snapshot(
    $product_id,
    $type = 'test',
    $sku = ''
) {

    if (
        !ccds_price_history_ready() ||
        !function_exists('wc_get_product')
    ) {
        return new WP_Error(
            'unavailable',
            'Historial o WooCommerce no disponible.'
        );
    }

    $id = absint($product_id);
    $product = $id ? wc_get_product($id) : false;

    if (!$product || !$product->is_type('simple')) {
        return new WP_Error(
            'invalid_product',
            'Elige un producto simple existente.'
        );
    }

    if ($type === 'test') {

        if (!current_user_can('manage_options')) {
            return new WP_Error(
                'forbidden',
                'No tienes permiso.'
            );
        }

        $sku = '';

    } elseif ($type === 'before_sync') {

        if (
            !is_string($sku) ||
            $sku === '' ||
            !function_exists('ccds_product_matches_deltron') ||
            !ccds_product_matches_deltron($id, $sku)
        ) {
            return new WP_Error(
                'protected',
                'Producto sin vinculacion Deltron activa.'
            );
        }

    } else {

        return new WP_Error(
            'invalid_type',
            'Tipo de copia invalido.'
        );
    }

    $from = $product->get_date_on_sale_from('edit');
    $to = $product->get_date_on_sale_to('edit');

    $snapshot = array(
        'regular_price' => (string) $product->get_regular_price('edit'),
        'sale_price' => (string) $product->get_sale_price('edit'),
        'active_price' => (string) $product->get_price('edit'),

        'sale_from_utc' => $from
            ? gmdate('Y-m-d H:i:s', $from->getTimestamp())
            : '',

        'sale_to_utc' => $to
            ? gmdate('Y-m-d H:i:s', $to->getTimestamp())
            : '',

        'tax_status' => (string) $product->get_tax_status('edit'),
        'tax_class' => (string) $product->get_tax_class('edit'),
        'currency' => get_woocommerce_currency()
    );

    $json = wp_json_encode($snapshot);

    if (!$json) {
        return new WP_Error(
            'encode_failed',
            'No se pudo preparar la copia.'
        );
    }

    global $wpdb;

    $saved = $wpdb->insert(
        ccds_price_history_table(),
        array(
            'wc_product_id' => $id,
            'snapshot_type' => $type,
            'deltron_sku' => $sku,
            'snapshot_json' => $json,
            'created_at' => current_time('mysql', true)
        ),
        array('%d', '%s', '%s', '%s', '%s')
    );

    return $saved === 1
        ? (int) $wpdb->insert_id
        : new WP_Error(
            'save_failed',
            'No se pudo guardar la copia.'
        );
}

/**
 * Consultar las ultimas 20 copias de un producto.
 */
function ccds_get_price_snapshots($product_id) {

    if (!ccds_price_history_ready()) {
        return array();
    }

    global $wpdb;

    $table = ccds_price_history_table();

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, wc_product_id, snapshot_type, deltron_sku, snapshot_json, created_at
             FROM $table
             WHERE wc_product_id = %d
             ORDER BY id DESC
             LIMIT 20",
            absint($product_id)
        ),
        ARRAY_A
    );

    return is_array($rows) ? $rows : array();
}

/**
 * Auditar una copia historica.
 *
 * Solo lectura. Nunca restaura precios.
 */
function ccds_audit_history_row($product, $row) {

    $result = array(
        'label' => 'No verificada',
        'message' => 'No se pudo verificar esta copia.',
        'differences' => array(),
        'can_restore' => false
    );

    if (!is_object($product) || !is_array($row)) {
        return $result;
    }

    $data = json_decode(
        (string) ($row['snapshot_json'] ?? ''),
        true
    );

    if (!is_array($data)) {
        $result['message'] =
            'La copia contiene datos ilegibles.';

        return $result;
    }

    $fields = array(
        'regular_price' => 'Precio normal',
        'sale_price' => 'Precio de oferta',
        'active_price' => 'Precio activo'
    );

    $current = array(
        'regular_price' =>
            (string) $product->get_regular_price('edit'),

        'sale_price' =>
            (string) $product->get_sale_price('edit'),

        'active_price' =>
            (string) $product->get_price('edit')
    );

    foreach ($fields as $key => $label) {

        if (
            !isset($data[$key]) ||
            !is_string($data[$key])
        ) {
            $result['message'] =
                'Falta un dato obligatorio: ' . $label;

            return $result;
        }

        $saved = $data[$key];
        $actual = $current[$key];

        if ($saved !== '' && !is_numeric($saved)) {

            $result['message'] =
                'Precio historico invalido: ' . $label;

            return $result;
        }

        if ($saved === '' || $actual === '') {

            $different = $saved !== $actual;

        } else {

            $different = abs(
                round((float) $saved, 2) -
                round((float) $actual, 2)
            ) >= 0.005;
        }

        if ($different) {
            $result['differences'][] = $label;
        }
    }

    $currency = $data['currency'] ?? null;

    if (
        !is_string($currency) ||
        $currency !== get_woocommerce_currency()
    ) {

        $result['label'] = 'Revisar moneda';

        $result['message'] =
            'La moneda actual no coincide con la copia.';

        return $result;
    }

    $type = $row['snapshot_type'] ?? '';

    if (
        !in_array(
            $type,
            array('test', 'before_sync'),
            true
        )
    ) {

        $result['message'] =
            'Tipo de copia no reconocido.';

        return $result;
    }

    $result['label'] = empty($result['differences'])
        ? 'Precios coinciden'
        : 'Precios diferentes';

    $result['message'] = empty($result['differences'])
        ? 'Los tres importes registrados coinciden con los actuales.'
        : 'Cambios detectados en: ' .
          implode(', ', $result['differences']) . '.';

    if ($type === 'test') {

        $result['message'] .=
            ' Copia de ensayo: no se puede restaurar.';

    } else {

        $result['message'] .=
            ' La restauracion requiere accion y confirmacion manual del administrador.';
    }

    return $result;
}

/**
 * Comprobar las condiciones de una futura restauracion.
 *
 * SOLO LECTURA.
 * No modifica WooCommerce ni restaura precios.
 */
function ccds_check_snapshot_restore_policy($product, $row) {

    $blocked = static function ($message) {
        return array(
            'label' => 'Recuperacion bloqueada',
            'message' => $message
        );
    };

    if (
        !is_object($product) ||
        !method_exists($product, 'get_id') ||
        !is_array($row)
    ) {
        return $blocked('Producto o copia no validos.');
    }

    // Las copias de ensayo nunca son restaurables.
    if (($row['snapshot_type'] ?? '') === 'test') {
        return $blocked(
            'Es una copia de prueba. Nunca se usara para restaurar.'
        );
    }

    if (($row['snapshot_type'] ?? '') !== 'before_sync') {
        return $blocked('Tipo de copia no autorizado.');
    }

    // Comprobar que pertenece al mismo producto.
    if (
        (int) ($row['wc_product_id'] ?? 0) !==
        (int) $product->get_id()
    ) {
        return $blocked(
            'La copia no pertenece a este producto.'
        );
    }

    if (
        !method_exists($product, 'is_type') ||
        !$product->is_type('simple')
    ) {
        return $blocked(
            'Solo se admiten productos simples.'
        );
    }

    $sku = isset($row['deltron_sku'])
        && is_string($row['deltron_sku'])
        ? $row['deltron_sku']
        : '';

    // Exigir una vinculacion Deltron confirmada.
    if (
        $sku === '' ||
        !function_exists('ccds_product_matches_deltron') ||
        !ccds_product_matches_deltron(
            $product->get_id(),
            $sku
        )
    ) {
        return $blocked(
            'No hay vinculacion Deltron activa y verificada.'
        );
    }

    $data = json_decode(
        (string) ($row['snapshot_json'] ?? ''),
        true
    );

    if (!is_array($data)) {
        return $blocked(
            'La copia no contiene datos validos.'
        );
    }

    // Verificar los tres importes historicos.
    foreach (
        array(
            'regular_price',
            'sale_price',
            'active_price'
        ) as $field
    ) {

        if (
            !isset($data[$field]) ||
            !is_string($data[$field])
        ) {
            return $blocked(
                'La copia tiene campos incompletos.'
            );
        }

        if (
            $data[$field] !== '' &&
            (
                !is_numeric($data[$field]) ||
                !is_finite((float) $data[$field]) ||
                (float) $data[$field] < 0
            )
        ) {
            return $blocked(
                'La copia contiene importes invalidos.'
            );
        }
    }

    if (
        !isset($data['currency']) ||
        !is_string($data['currency']) ||
        $data['currency'] !== get_woocommerce_currency()
    ) {
        return $blocked(
            'La moneda de la copia no coincide.'
        );
    }

    // No existe restauracion automatica: solo accion manual con nonce.
    return array(
        'label' => 'Apta para revision manual',
        'message' => 'La copia supera los controles preliminares. Solo el administrador puede restaurarla con confirmacion expresa. El precio actual se guarda antes del cambio.'
    );
}