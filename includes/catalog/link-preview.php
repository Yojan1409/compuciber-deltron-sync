<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Simular una vinculacion entre WooCommerce y Deltron.
 *
 * SOLO LECTURA: no crea ni modifica vinculaciones.
 */
function ccds_preview_deltron_link($product_id, $sku) {

    if (
        !function_exists('wc_get_product') ||
        !function_exists('wc_get_product_id_by_sku')
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'WooCommerce no esta disponible.'
        );
    }

    $product_id = absint($product_id);
    $sku = is_string($sku) ? trim($sku) : '';

    if (
        $product_id < 1 ||
        $sku === '' ||
        strlen($sku) > 191
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'El ID o SKU no es valido para el registro.'
        );
    }

    if (!ccds_link_registry_table_exists()) {
        return array(
            'status' => 'blocked',
            'message' => 'El registro de vinculaciones no esta disponible.'
        );
    }

    $product = wc_get_product($product_id);

    if (!$product) {
        return array(
            'status' => 'blocked',
            'message' => 'No se puede vincular: el producto no existe.'
        );
    }

    // Por ahora, evaluar solo productos simples.
    if (
        !$product->is_type('simple') ||
        $product->get_status() === 'trash'
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'Esta prueba solo admite productos simples que no esten en la papelera.'
        );
    }

    $source = (string) $product->get_meta(
        '_ccds_source',
        true
    );

    $saved_sku = (string) $product->get_meta(
        '_ccds_deltron_sku',
        true
    );

    // Proteger productos sin origen Deltron confirmado.
    // No asumir que un producto sin origen es de Deltron.
    if ($source !== 'deltron') {

        return array(
            'status' => 'blocked',
            'message' =>
                'Producto protegido: no tiene un origen Deltron confirmado. ' .
                'La vinculacion ordinaria no esta permitida. ' .
                'Se necesitara un procedimiento de aprobacion manual.'
        );
    }

    if ($saved_sku !== '' && $saved_sku !== $sku) {
        return array(
            'status' => 'blocked',
            'message' => 'El producto ya tiene registrado otro SKU Deltron. Requiere revision.'
        );
    }

    global $wpdb;

    $table = ccds_link_registry_table_name();

    // Buscar una vinculacion por ID de WooCommerce.
    $by_product = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT wc_product_id, deltron_sku, link_status
             FROM {$table}
             WHERE wc_product_id = %d
             LIMIT 1",
            $product_id
        ),
        ARRAY_A
    );

    if ($wpdb->last_error) {
        return array(
            'status' => 'blocked',
            'message' => 'No se pudo consultar el registro.'
        );
    }

    // Buscar una vinculacion por SKU Deltron.
    $by_sku = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT wc_product_id, deltron_sku, link_status
             FROM {$table}
             WHERE deltron_sku = %s
             LIMIT 1",
            $sku
        ),
        ARRAY_A
    );

    if ($wpdb->last_error) {
        return array(
            'status' => 'blocked',
            'message' => 'No se pudo consultar el registro.'
        );
    }

    if (
        $by_product &&
        $by_product['deltron_sku'] !== $sku
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'Conflicto: ese producto ya esta asociado a otro SKU.'
        );
    }

    if (
        $by_sku &&
        (int) $by_sku['wc_product_id'] !== $product_id
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'Conflicto: el SKU ya pertenece a otro producto en el registro.'
        );
    }

    // Comprobar colisiones del SKU global.
    $woo_owner = (int) wc_get_product_id_by_sku($sku);

    if (
        $woo_owner > 0 &&
        $woo_owner !== $product_id
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'Posible colision: otro producto utiliza ese SKU en WooCommerce.'
        );
    }

    // Comprobar las vinculaciones de metadatos.
    $meta_ids = ccds_find_deltron_linked_product_ids($sku);

    if (
        count($meta_ids) > 1 ||
        (
            count($meta_ids) === 1 &&
            (int) $meta_ids[0] !== $product_id
        )
    ) {
        return array(
            'status' => 'blocked',
            'message' => 'Conflicto: el SKU aparece vinculado a otro producto.'
        );
    }

    // Ya existe una relacion en el registro.
    if ($by_product || $by_sku) {

        if (
            $source === 'deltron' &&
            $saved_sku === $sku &&
            $by_product &&
            $by_sku &&
            $by_product['link_status'] === 'active' &&
            ccds_inspect_product_identity(
                $product_id,
                $sku
            ) === 'matched'
        ) {
            return array(
                'status' => 'linked',
                'message' => 'Vinculacion existente y coherente. No se realizo ningun cambio.'
            );
        }

        return array(
            'status' => 'review',
            'message' => 'Existe un registro, pero necesita conciliacion o aprobacion.'
        );
    }

    // Metadatos que todavia no tienen registro.
    if ($source === 'deltron' || $saved_sku !== '') {
        return array(
            'status' => 'review',
            'message' => 'Hay datos Deltron en el producto, pero no figuran en el registro. Requiere revision.'
        );
    }

    // No se encontraron conflictos evidentes.
    return array(
        'status' => 'review',
        'message' => 'No se detectaron conflictos evidentes. La vinculacion requiere aprobacion manual y no se ha guardado.'
    );
}

/**
 * Evaluar un SKU antes de una futura importacion.
 *
 * SOLO LECTURA.
 * No crea, vincula ni modifica productos.
 */
function ccds_preview_catalog_sku($raw_sku) {

    $answer = static function(
        $status,
        $message,
        $product_id = 0
    ) {
        return array(
            'status' => $status,
            'message' => $message,
            'product_id' => (int) $product_id
        );
    };

    if (!is_string($raw_sku)) {
        return $answer(
            'blocked',
            'El SKU debe ser texto.'
        );
    }

    $sku = trim($raw_sku);

    if (
        $sku === '' ||
        strlen($sku) > 191 ||
        preg_match('/[\x00-\x1F\x7F]/', $sku)
    ) {
        return $answer(
            'blocked',
            'SKU vacio, demasiado largo o invalido.'
        );
    }

    if (
        !function_exists('wc_get_product_id_by_sku') ||
        !function_exists('ccds_find_deltron_linked_product_ids') ||
        !function_exists('ccds_link_registry_table_exists') ||
        !ccds_link_registry_table_exists()
    ) {
        return $answer(
            'blocked',
            'WooCommerce o el registro Deltron no estan listos.'
        );
    }

    // Buscar si el SKU global ya existe.
    $woo_id = absint(
        wc_get_product_id_by_sku($sku)
    );

    // Buscar productos identificados como Deltron.
    $meta_ids = ccds_find_deltron_linked_product_ids(
        $sku
    );

    if (count($meta_ids) > 1) {
        return $answer(
            'blocked',
            'Conflicto: varios productos tienen este SKU Deltron.'
        );
    }

    // Consultar el registro central.
    global $wpdb;

    $table = str_replace(
        '`',
        '``',
        ccds_link_registry_table_name()
    );

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT wc_product_id, link_status
             FROM `{$table}`
             WHERE deltron_sku = %s
             LIMIT 2",
            $sku
        ),
        ARRAY_A
    );

    if (
        !is_array($rows) ||
        $wpdb->last_error !== ''
    ) {
        return $answer(
            'blocked',
            'No se pudo consultar el registro central.'
        );
    }

    if (count($rows) > 1) {
        return $answer(
            'blocked',
            'Conflicto: SKU duplicado en el registro central.'
        );
    }

    // Ya existe una relacion en el registro.
    if (count($rows) === 1) {

        $linked_id = absint(
            $rows[0]['wc_product_id']
        );

        if (
            $woo_id > 0 &&
            $woo_id !== $linked_id
        ) {
            return $answer(
                'blocked',
                'El SKU global pertenece a otro producto.',
                $woo_id
            );
        }

        if (
            count($meta_ids) !== 1 ||
            absint($meta_ids[0]) !== $linked_id
        ) {
            return $answer(
                'review',
                'Registro y metadatos no coinciden; revisar.',
                $linked_id
            );
        }

        if (
            function_exists('ccds_product_matches_deltron') &&
            ccds_product_matches_deltron(
                $linked_id,
                $sku
            )
        ) {
            return $answer(
                'linked',
                'Vinculacion activa verificada. Sin cambios.',
                $linked_id
            );
        }

        return $answer(
            'review',
            'Vinculacion pendiente o inconsistente.',
            $linked_id
        );
    }

    // Metadatos Deltron sin registro central.
    if (!empty($meta_ids)) {
        return $answer(
            'review',
            'Hay metadatos Deltron sin registro central.',
            absint($meta_ids[0])
        );
    }

    // Proteger productos existentes de otros origenes.
    if ($woo_id > 0) {
        return $answer(
            'protected',
            'El SKU ya existe en WooCommerce. No importar ni vincular automaticamente.',
            $woo_id
        );
    }

    // No hay coincidencias conocidas.
    // Esto NO autoriza la creacion del producto.
    return $answer(
        'candidate',
        'SKU sin coincidencias detectadas. Solo candidato a borrador; requiere validacion y aprobacion.'
    );
}

/**
 * Vista previa de hasta 10 SKU.
 *
 * Solo lectura: no crea ni modifica productos.
 */
function ccds_preview_catalog_batch($raw_text) {

    $fail = static function ($message) {
        return array(
            'ok' => false,
            'message' => $message,
            'rows' => array()
        );
    };

    if (
        !is_string($raw_text) ||
        strlen($raw_text) > 3000
    ) {
        return $fail(
            'El lote debe ser texto de hasta 3000 caracteres.'
        );
    }

    $lines = preg_split(
        '/\r\n|\r|\n/',
        $raw_text
    );

    $skus = array();

    foreach ($lines as $line) {

        $sku = trim($line);

        if ($sku !== '') {
            $skus[] = $sku;
        }
    }

    if (
        count($skus) < 1 ||
        count($skus) > 10
    ) {
        return $fail(
            'Introduce entre 1 y 10 SKU, uno por linea.'
        );
    }

    // Detectar SKU duplicados dentro del lote.
    $frequency = array();

    foreach ($skus as $sku) {

        $key = strtolower($sku);

        $frequency[$key] =
            ($frequency[$key] ?? 0) + 1;
    }

    $rows = array();
    $counts = array();

    foreach ($skus as $sku) {

        // Todos los ejemplares repetidos se bloquean.
        if ($frequency[strtolower($sku)] > 1) {

            $result = array(
                'status' => 'blocked',
                'message' => 'SKU repetido dentro del lote.',
                'product_id' => 0
            );

        } else {

            // Reutilizar el comprobador del paso 48.
            $result = ccds_preview_catalog_sku($sku);
        }

        $status = (string) (
            $result['status'] ?? 'blocked'
        );

        $counts[$status] =
            ($counts[$status] ?? 0) + 1;

        $rows[] = array(
            'sku' => $sku,
            'status' => $status,
            'message' => (string) (
                $result['message'] ?? 'Sin resultado.'
            ),
            'product_id' => absint(
                $result['product_id'] ?? 0
            )
        );
    }

    return array(
        'ok' => true,
        'message' => 'Analisis de solo lectura completado.',
        'rows' => $rows,
        'counts' => $counts
    );
}

/**
 * Simular un lote de productos con datos comerciales.
 *
 * Formato interno de prueba:
 * SKU|Nombre|CostoUSD|Stock
 *
 * SOLO LECTURA.
 * No es el formato oficial de la API Deltron.
 */
function ccds_preview_mock_product_lines($raw_text) {

    $fail = static function($message) {
        return array(
            'ok' => false,
            'message' => $message,
            'rows' => array(),
            'counts' => array()
        );
    };

    if (
        !is_string($raw_text) ||
        strlen($raw_text) > 12000
    ) {
        return $fail(
            'El texto supera el limite permitido.'
        );
    }

    $lines = preg_split(
        '/\r\n|\n|\r/',
        $raw_text
    );

    $lines = array_values(
        array_filter(
            $lines,
            static function($line) {
                return trim($line) !== '';
            }
        )
    );

    if (
        count($lines) < 1 ||
        count($lines) > 10
    ) {
        return $fail(
            'Introduce entre 1 y 10 productos, uno por linea.'
        );
    }

    // Contar repeticiones dentro del mismo lote.
    $frequency = array();

    foreach ($lines as $line) {

        $parts = explode('|', $line);

        if (count($parts) === 4) {

            $sku = trim($parts[0]);

            if ($sku !== '') {

                $key = strtolower($sku);

                $frequency[$key] =
                    ($frequency[$key] ?? 0) + 1;
            }
        }
    }

    $rows = array();
    $counts = array();

    foreach ($lines as $line) {

        $parts = array_map(
            'trim',
            explode('|', $line)
        );

        $sku = $parts[0] ?? '';
        $name = $parts[1] ?? '';
        $cost = $parts[2] ?? '';
        $stock = $parts[3] ?? '';

        $status = 'blocked';

        $message =
            'Formato invalido. Usa SKU|Nombre|CostoUSD|Stock.';

        $product_id = 0;

        // Validar la estructura y sus valores.
        if (
            count($parts) === 4 &&
            $sku !== '' &&
            strlen($sku) <= 191 &&
            !preg_match('/[\x00-\x1F\x7F]/', $sku) &&
            strlen($name) >= 3 &&
            strlen($name) <= 180 &&
            preg_match(
                '/^\d+(?:\.\d{1,2})?$/D',
                $cost
            ) &&
            (float) $cost > 0 &&
            (float) $cost <= 10000000 &&
            preg_match(
                '/^(?:0|[1-9][0-9]{0,5})$/D',
                $stock
            )
        ) {

            // Bloquear todos los SKU repetidos.
            if (
                ($frequency[strtolower($sku)] ?? 0) > 1
            ) {

                $message =
                    'SKU repetido dentro del lote.';

            } elseif (
                function_exists('ccds_preview_catalog_sku')
            ) {

                // Reutilizar las protecciones anteriores.
                $check = ccds_preview_catalog_sku(
                    $sku
                );

                $status = $check['status'] ?? 'blocked';

                $message = $check['message'] ??
                    'No se pudo comprobar el SKU.';

                $product_id = absint(
                    $check['product_id'] ?? 0
                );

            } else {

                $message =
                    'Comprobador de SKU no disponible.';
            }
        }

        $counts[$status] =
            ($counts[$status] ?? 0) + 1;

        $rows[] = array(
            'sku' => $sku,
            'name' => $name,
            'cost' => $cost,
            'stock' => $stock,
            'status' => $status,
            'message' => $message,
            'product_id' => $product_id
        );
    }

    return array(
        'ok' => true,
        'message' =>
            'Simulacion terminada. Ningun producto fue modificado.',
        'rows' => $rows,
        'counts' => $counts
    );
}

/**
 * Buscar posibles productos duplicados en WooCommerce.
 *
 * Compara:
 * - Numero de parte del fabricante como SKU.
 * - Nombre exactamente igual.
 *
 * SOLO LECTURA.
 * No autoriza importaciones ni vinculaciones.
 */
function ccds_find_possible_catalog_matches($part_number, $name, $background = false) {

    if (
        ($background ? !ccds_auto_drafts_allowed() : !current_user_can('manage_options')) ||
        !function_exists('wc_get_product_id_by_sku')
    ) {
        return array(
            'checked' => false,
            'matches' => array()
        );
    }

    $part_number = is_string($part_number)
        ? trim($part_number)
        : '';

    $name = is_string($name)
        ? trim($name)
        : '';

    $matches = array();

    // Comprobar si el numero de parte ya es un SKU WooCommerce.
    if (
        $part_number !== '' &&
        strlen($part_number) <= 191
    ) {

        $id = absint(
            wc_get_product_id_by_sku($part_number)
        );

        if ($id > 0) {

            $matches[$id] = array(
                'id' => $id,
                'name' => get_the_title($id),
                'reason' =>
                    'Numero de parte usado como SKU en WooCommerce'
            );
        }
    }

    // Buscar productos cuyo nombre sea exactamente igual.
    if (
        $name !== '' &&
        strlen($name) <= 200
    ) {

        $ids = get_posts(array(
            'post_type' => 'product',
            'post_status' => array(
                'publish',
                'draft',
                'pending',
                'private'
            ),
            'title' => $name,
            'fields' => 'ids',
            'posts_per_page' => 5,
            'no_found_rows' => true,
            'suppress_filters' => false
        ));

        foreach ($ids as $id) {

            $id = absint($id);

            if ($id < 1) {
                continue;
            }

            if (isset($matches[$id])) {

                $matches[$id]['reason'] .=
                    ' y nombre exacto';

            } else {

                $matches[$id] = array(
                    'id' => $id,
                    'name' => get_the_title($id),
                    'reason' => 'Nombre exactamente igual'
                );
            }
        }
    }

    return array(
        'checked' => true,
        'matches' => array_values($matches)
    );
}