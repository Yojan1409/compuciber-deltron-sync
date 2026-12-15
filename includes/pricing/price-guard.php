<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Revisar una variacion de precio sin modificar WooCommerce.
 * Los precios deben tener el mismo tratamiento de IGV.
 */
function ccds_review_price_change($previous, $proposed, $limit_percent) {

    $parse = static function ($value) {

        if (!is_scalar($value)) {
            return false;
        }

        $text = trim(
            str_replace(',', '.', (string) $value)
        );

        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $text)) {
            return false;
        }

        $number = (float) $text;

        return is_finite($number) ? $number : false;
    };

    $old = $parse($previous);
    $new = $parse($proposed);
    $limit = $parse($limit_percent);

    if ($old === false || $new === false || $limit === false) {

        return array(
            'status' => 'blocked',
            'message' =>
                'Introduce importes validos, con hasta dos decimales.'
        );
    }

    if (
        $old <= 0 ||
        $new <= 0 ||
        $limit <= 0 ||
        $limit > 100
    ) {

        return array(
            'status' => 'blocked',
            'message' =>
                'Los precios deben ser mayores que cero y el umbral debe estar entre 0 y 100 %.'
        );
    }

    // Calcular la variacion porcentual.
    $change = round(
        (($new - $old) / $old) * 100,
        2
    );

    $requires_review = abs($change) >= $limit;

    return array(
        'status' => $requires_review ? 'review' : 'normal',

        'change_percent' => $change,

        'message' => $requires_review
            ? 'Cambio inusual: detener la actualizacion y solicitar revision.'
            : 'Variacion dentro del umbral de prueba. No autoriza una actualizacion.'
    );
}