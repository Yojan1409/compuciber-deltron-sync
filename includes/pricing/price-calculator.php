<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Simula un precio; NUNCA modifica WooCommerce.
 * Los porcentajes se aplican sobre el costo (regla provisional).
 * Prioridad: producto > categoria > marca > general.
 */
function ccds_calculate_price_preview($usd, $settings, $category_rule = null, $product_rule = null, $brand_rule = null) {
    $error = static function ($message) {
        return array('ok' => false, 'message' => $message);
    };

    if (!is_array($settings)) {
        return $error('No hay configuracion comercial valida.');
    }

    $values = array(
        'costo USD' => $usd,
        'tipo de cambio' => $settings['exchange_rate'] ?? '',
        'IGV' => $settings['igv'] ?? '',
    );

    foreach ($values as $label => $value) {
        if (!is_scalar($value)) {
            return $error('Valor no valido: ' . $label . '.');
        }
        $text = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d+(?:\.\d+)?$/D', $text) || !is_finite((float) $text)) {
            return $error('Valor no valido o incompleto: ' . $label . '.');
        }
        $values[$label] = (float) $text;
    }

    $cost = $values['costo USD'];
    $rate = $values['tipo de cambio'];
    $igv = $values['IGV'];

    if ($cost <= 0 || $rate <= 0 || $igv < 0 || $igv > 100) {
        return $error('Revisa costo, tipo de cambio e IGV.');
    }

    $rule = array(
        'type' => $settings['margin_type'] ?? '',
        'value' => $settings['margin_value'] ?? '',
    );
    $origin = 'general';
    if ($product_rule !== null) {
        $rule = $product_rule;
        $origin = 'producto';
    } elseif ($category_rule !== null) {
        $rule = $category_rule;
        $origin = 'categoria';
    } elseif ($brand_rule !== null) {
        $rule = $brand_rule;
        $origin = 'marca';
    }

    if (!is_array($rule) || !in_array($rule['type'] ?? '', array('percentage', 'fixed'), true)) {
        return $error('Falta definir un tipo de margen valido.');
    }
    $margin_text = is_scalar($rule['value'] ?? null)
        ? trim(str_replace(',', '.', (string) $rule['value'])) : '';
    if (!preg_match('/^\d+(?:\.\d+)?$/D', $margin_text) || !is_finite((float) $margin_text)) {
        return $error('Falta definir un margen comercial valido.');
    }

    $cost_pen = round($cost * $rate, 2);
    $margin = (float) $margin_text;
    $added = $rule['type'] === 'percentage'
        ? round($cost_pen * $margin / 100, 2)
        : round($margin, 2);
    $extras = array();
    foreach (array('fee_percent'=>100, 'fee_fixed'=>1000000, 'minimum_net'=>1000000) as $key => $max) {
        $raw = $settings[$key] ?? 0;
        $raw = $raw === '' ? 0 : $raw;
        if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0 || (float)$raw > $max) {
            return $error('Ajuste de comisión o precio mínimo no válido.');
        }
        $extras[$key] = (float)$raw;
    }
    $fees = round($cost_pen * $extras['fee_percent'] / 100, 2) + round($extras['fee_fixed'], 2);
    $net = round(max($cost_pen + $added + $fees, $extras['minimum_net']), 2);
    $rounding = $settings['rounding'] ?? 'cent';
    if (!in_array($rounding, array('cent','up_010','up_100'), true)) {
        return $error('Regla de redondeo no válida.');
    }
    if ($rounding !== 'cent') {
        $step = $rounding === 'up_010' ? 10 : 100;
        $net = round(ceil(round($net * 100) / $step) * $step / 100, 2);
    }
    $tax = round($net * $igv / 100, 2);
    $gross = round($net + $tax, 2);

    if (!is_finite($gross)) {
        return $error('El resultado es demasiado grande.');
    }

    return array(
        'ok' => true,
        'origin' => $origin,
        'cost_pen' => $cost_pen,
        'added_margin' => $added,
        'fees' => round($fees, 2),
        'minimum_net' => $extras['minimum_net'],
        'rounding' => $rounding,
        'net' => $net,
        'tax' => $tax,
        'gross' => $gross,
    );
}