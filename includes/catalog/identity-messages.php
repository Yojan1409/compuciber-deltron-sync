<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Mensajes centralizados de identidad.
 *
 * Se utilizan tanto en el panel tradicional
 * como en las respuestas AJAX.
 */
function ccds_get_identity_messages() {

    return array(

        'woocommerce_unavailable' =>
            'WooCommerce no esta disponible.',

        'invalid_input' =>
            'El ID o SKU proporcionado no es valido.',

        'product_not_found' =>
            'El producto no existe en WooCommerce.',

        'protected_product' =>
            'Producto protegido: no esta identificado como Deltron.',

        'missing_deltron_sku' =>
            'El producto figura como Deltron, pero no tiene SKU vinculado.',

        'sku_mismatch' =>
            'El SKU recibido no coincide con el SKU Deltron registrado.',

        'sku_conflict' =>
            'Conflicto: otro producto utiliza ese SKU global de WooCommerce.',

        'duplicate_deltron_link' =>
            'Conflicto: varios productos estan vinculados al mismo SKU Deltron. Requiere revision.',

        'deltron_link_owned_elsewhere' =>
            'El SKU Deltron aparece vinculado a otro producto de WooCommerce.',

        'deltron_link_unverified' =>
            'No se pudo confirmar una vinculacion unica en el catalogo. Requiere revision.',

        'registry_unavailable' =>
            'No se pudo comprobar el registro central de vinculaciones.',

        'registry_conflict' =>
            'Conflicto entre el producto, su SKU y el registro central. Requiere revision.',

        'registry_pending' =>
            'La vinculacion existe, pero todavia no esta activa o aprobada.',

        'matched' =>
            'Vinculacion activa y coherente entre WooCommerce y el registro central. No se modifico el producto.'

    );
}