<?php
/**
 * Importacion local de borradores ficticios.
 * No utiliza ni vincula la API de Deltron.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Restringir el importador al sitio LocalWP.
 */
function ccds_mock_drafts_allowed() {

    $host = strtolower(
        (string) wp_parse_url(
            home_url(),
            PHP_URL_HOST
        )
    );

    return $host === 'compuciber-deltron-dev.local';
}

/**
 * Crear borradores ficticios.
 * No modifica productos existentes.
 */
function ccds_create_mock_drafts($text) {

    $result = array(
        'ok' => false,
        'message' => '',
        'rows' => array()
    );

    if (
        !current_user_can('manage_options') ||
        !ccds_mock_drafts_allowed()
    ) {
        $result['message'] =
            'Operacion permitida solo al administrador del sitio local.';

        return $result;
    }

    if (
        !class_exists('WC_Product_Simple') ||
        !function_exists('ccds_preview_mock_product_lines')
    ) {
        $result['message'] =
            'WooCommerce o el simulador no estan disponibles.';

        return $result;
    }

    $batch = ccds_preview_mock_product_lines($text);

    if (empty($batch['ok'])) {

        $result['message'] =
            $batch['message'] ?? 'Lote invalido.';

        return $result;
    }

    $result['ok'] = true;
    $result['message'] =
        'Proceso local finalizado. Solo borradores ficticios.';

    foreach ($batch['rows'] as $row) {

        $sku = (string) $row['sku'];
        $status = 'omitido';
        $detail = '';
        $id = 0;

        // Solo aceptar los SKU reservados para ensayos.
        if (
            !preg_match(
                '/^DL-SIM-DRAFT-[0-9]{3}$/D',
                $sku
            ) ||
            substr($sku, -3) === '000'
        ) {

            $detail =
                'Utiliza un SKU entre DL-SIM-DRAFT-001 y 999.';

        } elseif (
            ($row['status'] ?? '') === 'blocked'
        ) {

            $detail = (string) $row['message'];

        } else {

            // Comprobar si WooCommerce ya conoce el SKU.
            $existing_id = absint(
                wc_get_product_id_by_sku($sku)
            );

            if ($existing_id) {

                $existing = wc_get_product($existing_id);

                $is_mock = $existing &&
                    $existing->get_meta(
                        '_ccds_source',
                        true
                    ) === 'deltron_mock' &&
                    $existing->get_meta(
                        '_ccds_mock_sku',
                        true
                    ) === $sku &&
                    $existing->get_status() === 'draft';

                $status = $is_mock
                    ? 'ya_existia'
                    : 'protegido';

                $detail = $is_mock
                    ? 'Borrador de ensayo ya existente.'
                    : 'SKU utilizado por otro producto.';

                $id = $existing_id;

            } else {

                $check = ccds_preview_catalog_sku($sku);

                if (
                    ($row['status'] ?? '') !== 'candidate' ||
                    ($check['status'] ?? '') !== 'candidate'
                ) {

                    $detail =
                        'La comprobacion de seguridad no permite crear este SKU.';

                } else {

                    try {

                        $product = new WC_Product_Simple();

                        $product->set_name(
                            '[PRUEBA LOCAL] ' .
                            sanitize_text_field($row['name'])
                        );

                        $product->set_sku($sku);
                        $product->set_status('draft');

                        $product->set_catalog_visibility(
                            'hidden'
                        );

                        $product->set_description(
                            'Producto ficticio de prueba. ' .
                            'No proviene de Deltron.'
                        );

                        // Sin precio comercial.
                        $product->set_regular_price('');

                        // Sin inventario comercial.
                        $product->set_manage_stock(false);
                        $product->set_stock_status('outofstock');

                        // Identidad exclusivamente ficticia.
                        $product->update_meta_data(
                            '_ccds_source',
                            'deltron_mock'
                        );

                        $product->update_meta_data(
                            '_ccds_mock_sku',
                            $sku
                        );

                        $product->update_meta_data(
                            '_ccds_mock_cost_usd',
                            (string) $row['cost']
                        );

                        $product->update_meta_data(
                            '_ccds_mock_stock',
                            absint($row['stock'])
                        );

                        $id = absint($product->save());

                        $status = (
                            $id &&
                            $product->get_status() === 'draft'
                        )
                            ? 'creado'
                            : 'revisar';

                        $detail = $status === 'creado'
                            ? 'Borrador creado, sin precio ni stock comercial.'
                            : 'Revisar el guardado del producto.';

                    } catch (Throwable $error) {

                        $status = 'error';
                        $detail =
                            'WooCommerce rechazo el registro. Revisar logs.';
                    }
                }
            }
        }

        $result['rows'][] = array(
            'sku' => $sku,
            'status' => $status,
            'id' => $id,
            'detail' => $detail
        );
    }

    return $result;
}