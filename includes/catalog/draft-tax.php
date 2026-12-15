<?php
/** Fiscal policy for plugin-owned drafts only. Never creates global tax rates. */
if (!defined('ABSPATH')) { exit; }

function ccds_draft_tax_target() {
    $slug = 'igv-deltron'; // Existing class confirmed by the administrator.
    if (!class_exists('WC_Tax') || !is_callable(array('WC_Tax','get_tax_class_slugs')) ||
        !in_array($slug, WC_Tax::get_tax_class_slugs(), true) ||
        !function_exists('ccds_api_tax_matches_simulator_policy') ||
        !ccds_api_tax_matches_simulator_policy($slug)) {
        return new WP_Error('draft_tax_policy','La clase IGV Deltron no existe o no coincide con la politica fiscal configurada. No se cambian impuestos globales.');
    }
    return $slug;
}

function ccds_draft_tax_set_new($product) {
    $target = ccds_draft_tax_target();
    if (!is_wp_error($target)) {
        $product->set_tax_class($target);
    }
}

/** Read eligibility before any save; preserve nonstandard tax classes and manual prices. */
function ccds_draft_tax_candidate($row, $target) {
    $id = (int)($row['wc_product_id'] ?? 0);
    $sku = (string)($row['deltron_sku'] ?? '');
    $p = $id > 0 ? wc_get_product($id) : false;
    if (!$p || $sku === '' || ($row['import_status'] ?? '') !== 'draft_created' ||
        !$p->is_type('simple') || $p->get_status('edit') !== 'draft' ||
        $p->get_catalog_visibility('edit') !== 'hidden' ||
        $p->get_meta('_ccds_source',true) !== 'deltron' ||
        $p->get_meta('_ccds_created_by_plugin',true) !== '1' ||
        $p->get_meta('_ccds_deltron_sku',true) !== $sku || $p->get_sku('edit') !== $sku ||
        ccds_inspect_product_identity($id,$sku) !== 'registry_pending') {
        return 'identity';
    }
    if ($p->get_tax_class('edit') === $target && $p->get_tax_status('edit') === 'taxable') { return 'unchanged'; }
    if ($p->get_tax_status('edit') !== 'taxable' || $p->get_tax_class('edit') !== '' ||
        $p->get_meta('_ccds_keep_manual_price',true) === 'yes' ||
        $p->get_regular_price('edit') !== '' || $p->get_sale_price('edit') !== '' || $p->get_price('edit') !== '') {
        return 'protected';
    }
    return $p;
}

function ccds_draft_tax_cursor($run_id) {
    $s = get_option('ccds_draft_tax_scan',array());
    return is_array($s) && (int)($s['run_id'] ?? 0) === (int)$run_id ? max(0,(int)($s['cursor'] ?? 0)) : 0;
}
function ccds_draft_tax_progress($run_id) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN id<=%d THEN 1 ELSE 0 END) AS scanned FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND import_status=%s AND wc_product_id>0',ccds_draft_tax_cursor($run_id),absint($run_id),'draft_created'),ARRAY_A);
    return $wpdb->last_error === '' && is_array($row) ? array('total'=>(int)$row['total'],'scanned'=>(int)$row['scanned']) : null;
}
function ccds_draft_tax_save_cursor($run_id,$cursor) {
    $s = array('run_id'=>(int)$run_id,'cursor'=>(int)$cursor);
    update_option('ccds_draft_tax_scan',$s,false);
    return get_option('ccds_draft_tax_scan') === $s;
}
function ccds_draft_tax_batch($run_id,$count,$reset=false) {
    if (!current_user_can('manage_options') || !current_user_can('manage_woocommerce')) { return new WP_Error('forbidden','Acceso denegado.'); }
    if (!function_exists('wc_get_product')) { return new WP_Error('woocommerce','WooCommerce no disponible.'); }
    $lock = ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { return $lock; }
    try {
        $guard = ccds_catalog_draft_snapshot_guard(ccds_catalog_active_run(),$run_id);
        if (is_wp_error($guard)) { return $guard; }
        $target = ccds_draft_tax_target();
        if (is_wp_error($target)) { return $target; }
        $cursor = $reset ? 0 : ccds_draft_tax_cursor($run_id);
        if ($reset && !ccds_draft_tax_save_cursor($run_id,0)) { return new WP_Error('cursor','No se pudo reiniciar el recorrido fiscal.'); }
        global $wpdb;
        $count = max(1,min(50,(int)$count));
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id,wc_product_id,deltron_sku,import_status FROM '.ccds_catalog_items_table().' WHERE run_id=%d AND id>%d AND import_status=%s AND wc_product_id>0 ORDER BY id ASC LIMIT %d',absint($run_id),$cursor,'draft_created',$count),ARRAY_A);
        if ($wpdb->last_error !== '' || !is_array($rows)) { return new WP_Error('draft_tax_read','No se pudo leer la cola fiscal.'); }
        $summary = array('updated'=>0,'unchanged'=>0,'protected'=>0,'identity'=>0,'errors'=>0,'processed'=>0,'done'=>false);
        $deadline = microtime(true)+10;
        foreach ($rows as $row) {
            if (microtime(true) >= $deadline) { break; }
            try {
                $candidate = ccds_draft_tax_candidate($row,$target);
                if (is_string($candidate)) { $summary[$candidate]++; }
                else {
                    $candidate->set_tax_class($target);
                    if ((int)$candidate->save() !== (int)$row['wc_product_id']) { throw new RuntimeException('save'); }
                    $summary['updated']++;
                }
            } catch (Throwable $e) { $summary['errors']++; }
            if (!ccds_draft_tax_save_cursor($run_id,(int)$row['id'])) { return new WP_Error('cursor','No se pudo guardar el avance fiscal. Repetir es seguro para clases ya asignadas.'); }
            $summary['processed']++;
        }
        $summary['done'] = $summary['processed'] === count($rows) && count($rows) < $count;
        return $summary;
    } finally { ccds_catalog_release_sync_lock($lock); }
}
