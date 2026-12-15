<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Determinar el margen comercial aplicable.
 *
 * Prioridad:
 * Producto > Categoria > General.
 *
 * Solo lectura. No modifica productos.
 */
function ccds_resolve_product_margin($raw_product_id) {

    $raw_product_id = trim((string) $raw_product_id);

    if ($raw_product_id === '') {
        return array(
            'ok' => true,
            'origin' => 'general',
            'rule' => null,
            'note' => 'Sin producto seleccionado: margen general.'
        );
    }

    if (!preg_match('/^[1-9][0-9]*$/D', $raw_product_id)) {
        return array(
            'ok' => false,
            'message' => 'Introduce un ID de producto valido.'
        );
    }

    if (!function_exists('wc_get_product')) {
        return array(
            'ok' => false,
            'message' => 'WooCommerce no esta disponible.'
        );
    }

    $product = wc_get_product(absint($raw_product_id));

    if (!$product) {
        return array(
            'ok' => false,
            'message' => 'El producto indicado no existe.'
        );
    }

    $product_id = $product->get_id();

    // Prioridad 1: margen individual.
    $individual = ccds_get_specific_margin_rule(
        'product',
        $product_id
    );

    if ($individual !== null) {
        return array(
            'ok' => true,
            'origin' => 'producto',
            'rule' => $individual,
            'note' => 'Margen individual del producto ID ' . $product_id
        );
    }

    // Las variaciones usan las categorias del padre.
    $category_product_id = $product->is_type('variation')
        ? $product->get_parent_id()
        : $product_id;

    $categories = wp_get_post_terms(
        $category_product_id,
        'product_cat',
        array('fields' => 'ids')
    );

    if (is_wp_error($categories)) {
        return array(
            'ok' => false,
            'message' => 'No se pudieron consultar las categorias.'
        );
    }

    // Prioridad 2: margen por categoria.
    $matching = array();

    foreach ($categories as $category_id) {

        $rule = ccds_get_specific_margin_rule(
            'category',
            (int) $category_id
        );

        if ($rule !== null) {
            $matching[(int) $category_id] = $rule;
        }
    }

    // No elegir arbitrariamente entre varias reglas.
    if (count($matching) > 1) {
        return array(
            'ok' => false,
            'message' =>
                'El producto tiene varias categorias con margen. ' .
                'Se necesita definir cual tiene prioridad.'
        );
    }

    if (count($matching) === 1) {

        $category_id = (int) array_key_first($matching);

        return array(
            'ok' => true,
            'origin' => 'categoria',
            'rule' => $matching[$category_id],
            'note' => 'Margen de categoria ID ' . $category_id
        );
    }

    // Prioridad 3: marca, después de categoría (prioridad histórica).
    if (taxonomy_exists('product_brand')) {
        $brands = wp_get_post_terms($category_product_id, 'product_brand', array('fields'=>'ids'));
        if (is_wp_error($brands)) { return array('ok'=>false,'message'=>'No se pudieron consultar las marcas.'); }
        $matching = array();
        foreach ($brands as $brand_id) {
            $rule = ccds_get_specific_margin_rule('brand', (int)$brand_id);
            if ($rule !== null) { $matching[(int)$brand_id] = $rule; }
        }
        if (count($matching) > 1) { return array('ok'=>false,'message'=>'Varias marcas con utilidad configurada; requiere revisión.'); }
        if (count($matching) === 1) {
            $brand_id = array_key_first($matching);
            return array('ok'=>true,'origin'=>'marca','rule'=>$matching[$brand_id], 'note'=>'Utilidad por marca ID ' . $brand_id);
        }
    }
    // Prioridad 4: margen general.
    return array(
        'ok' => true,
        'origin' => 'general',
        'rule' => null,
        'note' => 'Sin margen particular: se utiliza el general.'
    );
}