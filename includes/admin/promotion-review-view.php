<?php
/** Vista del diagnostico comercial, dentro de la tarjeta de promociones existente. */
if (!defined('ABSPATH')) { exit; }

function ccds_render_promo_local_review($detail, $point = null, $fresh = false) {
    if (!current_user_can('manage_options') || !is_array($detail)) { return; }
    $review = ccds_promo_review_local($detail);
    $labels = array('individual'=>'Descuento individual (estructura compatible)', 'individual_gift'=>'Compra individual con regalo gratuito comprobado', 'combined'=>'Promocion con varios articulos',
        'volume'=>'Promocion por cantidad', 'other'=>'Tipo de articulo no compatible', 'inconsistent'=>'Precios inconsistentes', 'incomplete'=>'Estructura incompleta');
    $expiry = array('future'=>'Fecha posterior a ahora', 'expired'=>'Fecha alcanzada o vencida', 'invalid'=>'Fecha no verificable');
    $money = static function ($value) { return is_numeric($value) ? number_format_i18n((float)$value, 2) : 'No disponible'; };
    ?>
    <section class="ccds-commercial-comparison">
        <h4>Evaluacion comercial de la promocion (solo lectura)</h4>
        <p><strong><?php echo esc_html($labels[$review['type']]); ?></strong> — <?php echo esc_html($expiry[$review['expiry']]); ?>.</p>
        <p class="description">Vencimiento interpretado provisionalmente en America/Lima. La zona horaria oficial aun no esta confirmada. Ninguna evaluacion autoriza una oferta.</p>
        <h4>Comparacion con capturas guardadas (USD sin IGV)</h4>
        <?php if (!empty($review['sources'])): ?>
            <table class="widefat striped">
                <thead><tr><th>Fuente</th><th>Regular</th><th>Promocional</th><th>Detalle especifico</th><th>Coincidencia</th></tr></thead>
                <tbody>
                <?php foreach ($review['sources'] as $key=>$row): ?>
                    <tr><td><?php echo esc_html(($key === 'ready' ? 'Comercial vigente' : 'Ensayo no autorizado') . ' #' . $row['id'] . ' — ' . $row['date']); ?></td>
                        <td><?php echo esc_html($money($row['regular'])); ?></td><td><?php echo esc_html($money($row['promo'])); ?></td>
                        <td><?php echo esc_html($money($detail['precio_promocion'] ?? null)); ?></td>
                        <td><?php echo esc_html($row['match'] ? 'Coincide' : 'No coincide o no es verificable'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?><p>No existe una captura local utilizable para comparar este SKU.</p><?php endif; ?>
        <?php $catalog = $review['catalog'] ?? array('message'=>'SKU no verificable.'); ?>
        <details><summary>Promociones del catalogo guardado</summary>
            <?php if (isset($catalog['message'])): ?><p><?php echo esc_html($catalog['message']); ?></p><?php else: ?>
                <p>Catalogo #<?php echo (int)$catalog['run_id']; ?> — <?php echo esc_html($catalog['completed_at']); ?> UTC. Registros informados: <?php echo (int)$catalog['total']; ?>. Hasta 100 examinados; invalidos omitidos: <?php echo (int)$catalog['invalid']; ?>.</p>
                <table class="widefat striped"><thead><tr><th>ID de promocion</th><th>Costo USD sin IGV</th></tr></thead><tbody>
                    <?php foreach ($catalog['rows'] as $row): ?><tr><td><?php echo esc_html($row['id']); ?></td><td><?php echo esc_html($money($row['price'])); ?></td></tr><?php endforeach; ?>
                </tbody></table>
                <p class="description">Es una referencia guardada, no una comprobacion actual de vigencia ni acumulabilidad.</p>
            <?php endif; ?>
        </details>
        <?php if (isset($review['sources']['ready'])):
            $ready = $review['sources']['ready'];
            ccds_render_promo_reconciliation(ccds_promo_reconcile($ready['regular'], $ready['promo'], $catalog, $detail));
        endif; ?>
        <?php if (isset($review['stock'])): ?>
            <h4>Disponibilidad segun politica autorizada</h4>
            <p><?php echo esc_html($review['stock']['message']); ?> Cantidad calculada: <strong><?php echo esc_html($review['stock']['quantity'] === null ? 'No verificable' : (string)$review['stock']['quantity']); ?></strong>.</p>
        <?php endif; ?>
        <?php if (isset($review['simulation'])): $sim = $review['simulation']; ?>
            <h4>Simulacion de precio de venta (PEN)</h4>
            <?php if (isset($sim['message'])): ?><p><?php echo esc_html($sim['message']); ?></p><?php else: ?>
                <p><?php echo esc_html($sim['product_id'] ? 'Producto ID ' . $sim['product_id'] . ' — margen: ' . $sim['origin'] : 'Sin vinculo encontrado: simulacion hipotetica con margen general.'); ?></p>
                <table class="widefat striped"><thead><tr><th>Calculo</th><th>Sin IGV</th><th>Con IGV</th></tr></thead><tbody>
                    <tr><td>Precio regular</td><td>S/ <?php echo esc_html($money($sim['regular']['net'])); ?></td><td>S/ <?php echo esc_html($money($sim['regular']['gross'])); ?></td></tr>
                    <tr><td>Precio de la promocion especifica</td><td>S/ <?php echo esc_html($money($sim['promo']['net'])); ?></td><td>S/ <?php echo esc_html($money($sim['promo']['gross'])); ?></td></tr>
                </tbody></table>
            <?php endif; ?>
            <p class="description">Simulacion matematica, incluso si los precios no coinciden o no hay stock. No modifica precios, impuestos ni inventario de WooCommerce.</p>
        <?php endif; ?>
        <?php if (function_exists('ccds_render_promo_evidence_table')) { ccds_render_promo_evidence_table($detail,$review,$point,$fresh); } ?>
        <div class="notice notice-warning inline"><p><strong>Retenida para revision.</strong> Esta vista es de solo lectura. La aplicación requiere el motor de ofertas, vigencia, condiciones, disponibilidad, protecciones comerciales y autorización.</p></div>
    </section>
    <?php
}

/** Local comparison; not a rule for selecting or applying discounts. */
function ccds_render_promo_reconciliation($result) {
    $labels = array('unverifiable'=>'Catalogo incompleto, duplicado o no verificable.',
        'no_general_promo'=>'No hay precio promocional general informado.', 'invalid_general_price'=>'Precio general no utilizable.',
        'unique_numeric_match'=>'Una coincidencia numerica con el precio general.',
        'multiple_numeric_matches'=>'Varias coincidencias numericas: no se puede identificar una campana unica.',
        'no_numeric_match'=>'Ninguna campana del catalogo coincide con el precio general.');
    $money = static function($n) { return is_numeric($n) ? number_format_i18n($n, 2) : 'Sin precio general comparable'; };
    echo '<h4>Conciliacion de promociones por ID (solo lectura)</h4><p>'.esc_html($labels[$result['state']]).'</p>';
    if ($result['rows']) {
        echo '<table class="widefat striped"><thead><tr><th>ID de promocion</th><th>Precio catalogo USD</th><th>Diferencia frente al general USD</th><th>Detalle consultado USD</th><th>Detalle menos catalogo USD</th></tr></thead><tbody>';
        foreach ($result['rows'] as $row) {
            echo '<tr><td>'.esc_html($row['id']).'</td><td>'.esc_html($money($row['price'])).'</td><td>'.esc_html($money($row['delta_general'])).'</td><td>'.esc_html(isset($row['detail']) ? $money($row['detail']) : 'Sin importe de detalle para este ID').'</td><td>'.esc_html(isset($row['delta_detail']) ? $money($row['delta_detail']) : 'Sin comparación numérica').'</td></tr>';
        }
        echo '</tbody></table>';
    }
    if ($result['detail_delta'] !== null && abs($result['detail_delta']) > 0) {
        echo '<p><strong>Discrepancia entre fuentes para el mismo ID. Retenida para revision; no se presume un desfase temporal ni se ajusta el costo.</strong></p>';
    }
    echo '<p class="description">No determina prioridad, acumulabilidad, vigencia, impuestos ni disponibilidad. No selecciona ni activa ofertas.</p>';
}
