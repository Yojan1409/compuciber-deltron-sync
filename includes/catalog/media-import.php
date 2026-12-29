<?php
/** Descarga segura, reutilizacion y galeria de imagenes Deltron. */
if (!defined('ABSPATH')) { exit; }

function ccds_catalog_image_url_info($url) {
    if (!is_string($url) || trim($url) === '') {
        return array('url'=>'', 'status'=>'no_image');
    }

    $url = trim($url);
    if (stripos($url, 'blanco.jpg') !== false) {
        return array('url'=>'', 'status'=>'placeholder');
    }

    $parts = wp_parse_url($url);
    $host = strtolower((string)($parts['host'] ?? ''));

    $allowed_hosts = array(
        'cdn.deltron.com',
        'cdn.deltron.com.pe',
        'imagenes.deltron.com.pe',
        'www.deltron.com.pe',
        'deltron.com.pe'
    );

    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        return array('url'=>'', 'status'=>'invalid_protocol');
    }

    if (!in_array($host, $allowed_hosts, true)) {
        return array(
            'url'    => '',
            'status' => 'invalid_host',
            'host'   => $host
        );
    }

    $ext = strtolower(pathinfo(
        (string)($parts['path'] ?? ''),
        PATHINFO_EXTENSION
    ));

    if (!in_array($ext, array('jpg','jpeg','png','webp'), true)) {
        return array('url'=>'', 'status'=>'invalid_format');
    }

    $safe_url = esc_url_raw($url);

    if (!$safe_url) {
        return array('url'=>'', 'status'=>'invalid_url');
    }

    return array(
        'url'=>$safe_url,
        'status'=>'available'
    );
}

/** Preferir listado valido, despues carrusel principal, despues otra foto valida. */
function ccds_catalog_main_image_info($item) {
    if (!is_array($item)) { return array('url'=>'', 'status'=>'invalid_item'); }
    $images = is_array($item['images'] ?? null) ? $item['images'] : array();
    $listing = ccds_catalog_image_url_info($images['image_listado'] ?? '');
    if ($listing['url']) { return $listing; }
    $carousel = is_array($images['images_carrusel'] ?? null) ? $images['images_carrusel'] : array();
    $fallback = null;
    foreach ($carousel as $image) {
        if (!is_array($image)) { continue; }
        $candidate = ccds_catalog_image_url_info($image['url'] ?? '');
        if (!$candidate['url']) { continue; }
        if (($image['is_main'] ?? false) === true || ($image['is_main'] ?? null) === 1) { return $candidate; }
        if ($fallback === null) { $fallback = $candidate; }
    }
    return $fallback ?? $listing;
}

function ccds_catalog_main_image_url($item) { return ccds_catalog_main_image_info($item)['url']; }

/** Distinct, allowed URLs; classic manual workflow retains its five-image cap. */
function ccds_media_complete_gallery_mode() {
    return function_exists('ccds_full_mode') && ccds_full_mode() && function_exists('doing_action') && doing_action('ccds_full_catalog_tick');
}
function ccds_catalog_gallery_urls($item) {
    $main = ccds_catalog_main_image_url($item);
    if (!$main) { return array(); }
    $carousel = $item['images']['images_carrusel'] ?? array();
    if (!is_array($carousel)) { return array(); }
    $urls = array();
    foreach ($carousel as $image) {
        if (!is_array($image)) { continue; }
        $url = ccds_catalog_image_url_info($image['url'] ?? '')['url'];
        if ($url && $url !== $main && !in_array($url, $urls, true)) { $urls[] = $url; }
        if (!ccds_media_complete_gallery_mode() && count($urls) >= 5) { break; }
    }
    return $urls;
}

function ccds_media_gallery_complete($item) {
    $carousel=$item['images']['images_carrusel'] ?? null;
    if (!is_array($carousel) || array_values($carousel)!==$carousel) return false;
    foreach ($carousel as $image) if (!is_array($image) || !ccds_catalog_image_url_info($image['url'] ?? '')['url']) return false;
    return true;
}

function ccds_media_gallery_state($current, $owned) {
    $current = array_values(array_map('intval', (array)$current));
    // Missing metadata means no imported gallery yet; an existing gallery is manual.
    if ($owned === '') { return empty($current); }
    return is_array($owned) && $current === array_values(array_map('intval', $owned));
}

/** Drafts must originate here; published products require an active verified link. */
function ccds_media_get_product($row, $draft_only) {
    if (!is_array($row) || empty($row['wc_product_id']) || !in_array($row['import_status'], array('draft_created','linked','unchanged','updated'), true)) {
        return new WP_Error('product', 'Primero crea y revisa el borrador Deltron.');
    }
    if (!function_exists('wc_get_product')) { return new WP_Error('woocommerce', 'WooCommerce no disponible.'); }
    $id = (int)$row['wc_product_id'];
    $product = wc_get_product($id);
    if (!$product || !$product->is_type('simple') || !in_array($product->get_status(), array('draft','publish','pending','private'), true)
        || ($draft_only && $product->get_status() !== 'draft')
        || $product->get_meta('_ccds_source') !== 'deltron'
        || $product->get_meta('_ccds_deltron_sku') !== $row['deltron_sku']
        || ($product->get_status() !== 'publish' && $product->get_meta('_ccds_created_by_plugin') !== '1')) {
        return new WP_Error('identity', 'Producto no elegible o ajeno a Deltron.');
    }
    if (!in_array(ccds_inspect_product_identity($id, $row['deltron_sku']), $product->get_status()==='publish' ? array('matched') : array('matched','registry_pending'), true)) {
        return new WP_Error('identity', 'Vinculo Deltron no verificado.');
    }
    if ($product->get_meta('_ccds_keep_manual_image', true) === 'yes') { return new WP_Error('manual_image','Imagenes protegidas por el administrador.'); }
    if (($product->get_image_id() || $product->get_meta('_ccds_image_attachment')) &&
        (int)$product->get_meta('_ccds_image_attachment') !== (int)$product->get_image_id()) {
        return new WP_Error('manual_image', 'Imagen principal definida manualmente: se conserva intacta.');
    }
    return $product;
}

function ccds_media_pause_requested() {
    if (function_exists('ccds_full_allowed') && doing_action('ccds_full_catalog_tick') && (!ccds_full_allowed() || !ccds_full_window_open())) return true;
    return function_exists('doing_action') && (doing_action('ccds_auto_media_scan') || doing_action('ccds_auto_media_continue')) && !ccds_media_auto_allowed();
}
/** Attachment by exact source URL and content; never delete or overwrite existing media. */
function ccds_media_attachment($url, $id, $sku, &$budget, $deadline, $refresh_run=0) {
    if (ccds_catalog_image_url_info($url)['url'] !== $url) { return new WP_Error('image_url','URL de imagen no permitida.'); }
    $existing = get_posts(array('post_type'=>'attachment','post_status'=>'inherit','fields'=>'ids','posts_per_page'=>20,'orderby'=>'ID','order'=>'DESC','no_found_rows'=>true,'meta_key'=>'_ccds_source_image_url','meta_value'=>$url));
    $valid_existing=array();
    foreach ($existing as $attachment) {
        if (wp_attachment_is_image($attachment) && (string)get_post_meta($attachment,'_ccds_source_image_url',true) === $url && is_file((string)get_attached_file($attachment))) {
            $valid_existing[]=(int)$attachment;
            if (!$refresh_run || (string)get_post_meta($attachment,'_ccds_image_verified_run',true)===(string)$refresh_run) return (int)$attachment;
        }
    }
    if (ccds_media_pause_requested() || $budget <= 0 || microtime(true) >= $deadline) { return new WP_Error('image_budget','Pausa preventiva; quedan imagenes pendientes.'); }
    $budget--;
    $head = wp_safe_remote_head($url, array('timeout'=>5,'redirection'=>0,'sslverify'=>true));
    if (is_wp_error($head) || (int)wp_remote_retrieve_response_code($head) !== 200) { return new WP_Error('image_head','No se pudo comprobar la imagen remota.'); }
    $length = wp_remote_retrieve_header($head, 'content-length');
    if (!is_numeric($length) || (int)$length < 100 || (int)$length > 5*1024*1024) { return new WP_Error('image_size','La imagen no informa un tamaño valido de hasta 5 MB.'); }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam('ccds-image');
    if (!$tmp) { return new WP_Error('image_download','No se pudo preparar el archivo temporal.'); }
    try {
        $download = wp_safe_remote_get($url, array('timeout'=>10,'redirection'=>0,'sslverify'=>true,'stream'=>true,'filename'=>$tmp,'limit_response_size'=>5*1024*1024+1));
        if (is_wp_error($download) || (int)wp_remote_retrieve_response_code($download) !== 200) { return new WP_Error('image_download','No se pudo descargar la imagen.'); }
        clearstatcache(true, $tmp);
        $size = filesize($tmp);
        if ($size === false || $size > 5*1024*1024 || $size < 100) { return new WP_Error('image_size','Imagen vacia o superior a 5 MB.'); }
        $mime = function_exists('wp_get_image_mime') ? wp_get_image_mime($tmp) : '';
        $dimensions = @getimagesize($tmp);
        if (!in_array($mime,array('image/jpeg','image/png','image/webp'),true) || !$dimensions || $dimensions[0]*$dimensions[1] > 25000000) { return new WP_Error('image_mime','Imagen invalida o dimensiones excesivas.'); }
        $hash=hash_file('sha256',$tmp);
        if (!is_string($hash)) return new WP_Error('image_hash','No se pudo verificar el contenido de la imagen.');
        foreach ($valid_existing as $existing_id) {
            $saved_hash=get_post_meta($existing_id,'_ccds_source_image_sha256',true);
            // Legacy imports: compare the original file when available, not a resized thumbnail.
            if (!$saved_hash) {
                $original=function_exists('wp_get_original_image_path')?wp_get_original_image_path($existing_id):get_attached_file($existing_id);
                if ($original && is_file($original)) $saved_hash=hash_file('sha256',$original);
            }
            if (is_string($saved_hash) && hash_equals($saved_hash,$hash)) {
                update_post_meta($existing_id,'_ccds_source_image_sha256',$hash);
                if ($refresh_run) {
                    update_post_meta($existing_id,'_ccds_image_verified_run',(string)$refresh_run);
                    if ((string)get_post_meta($existing_id,'_ccds_image_verified_run',true)!==(string)$refresh_run) return new WP_Error('media','No se pudo registrar la revisión de la imagen.');
                }
                return $existing_id;
            }
        }
        $filename = sanitize_file_name(basename((string)wp_parse_url($url, PHP_URL_PATH)));
        $attachment = media_handle_sideload(array('name'=>$filename,'tmp_name'=>$tmp),$id,'Foto de catalogo Deltron para '.$sku);
        if (is_wp_error($attachment)) { return new WP_Error('media','WordPress no pudo agregar la imagen a Medios.'); }
        $tmp = '';
        update_post_meta($attachment,'_ccds_source_image_url',$url);
        update_post_meta($attachment,'_ccds_source_image_sha256',$hash);
        if ($refresh_run) update_post_meta($attachment,'_ccds_image_verified_run',(string)$refresh_run);
        if ((string)get_post_meta($attachment,'_ccds_source_image_url',true) !== $url || (string)get_post_meta($attachment,'_ccds_source_image_sha256',true)!==$hash || ($refresh_run && (string)get_post_meta($attachment,'_ccds_image_verified_run',true)!==(string)$refresh_run)) { return new WP_Error('media','Imagen guardada; no se pudo verificar su metadato de origen.'); }
        return (int)$attachment;
    } finally { if ($tmp && is_file($tmp)) { @unlink($tmp); } }
}

/** Caller holds the catalog lock. Replace only an owned gallery with a complete verified carousel. */
function ccds_media_process_row($row, $gallery, $draft_only, &$budget, $deadline, $refresh_run=0) {
    $product = ccds_media_get_product($row, $draft_only);
    if (is_wp_error($product)) { return $product; }
    $item = ccds_catalog_item_from_row($row);
    $url = ccds_catalog_main_image_url($item);
    if (!$url) { return new WP_Error('image_url','No hay una imagen principal permitida; blanco.jpg no se importa.'); }
    $id = $product->get_id();
    $main = (int)$product->get_image_id();
    $changed = false;
    if ($refresh_run || !$main || (string)$product->get_meta('_ccds_image_url') !== $url || !wp_attachment_is_image($main) || !is_file((string)get_attached_file($main))) {
        $attachment = ccds_media_attachment($url,$id,$row['deltron_sku'],$budget,$deadline,$refresh_run);
        if (is_wp_error($attachment)) { return $attachment; }
        if (ccds_media_pause_requested()) return new WP_Error('image_budget','Pausa solicitada; la imagen queda pendiente.');
        if (function_exists('clean_post_cache')) clean_post_cache($id);
        $product = ccds_media_get_product($row,$draft_only);
        if (is_wp_error($product)) { return $product; }
        if ((int)$product->get_image_id() !== $main) { return new WP_Error('manual_image','La imagen cambio durante la descarga.'); }
        if ($attachment !== $main || (string)$product->get_meta('_ccds_image_url') !== $url) {
        $product->set_image_id($attachment);
        $product->update_meta_data('_ccds_image_url',$url);
        $product->update_meta_data('_ccds_image_attachment',(string)$attachment);
        if ((int)$product->save()!==$id) return new WP_Error('media','No se pudo guardar la imagen principal.');
        $main = $attachment;
        $changed = true;
        }
    }
    $result = array('status'=>$changed?'added':'exists','attachment_id'=>$main,'gallery_added'=>0,'partial'=>false,'gallery_protected'=>false,'gallery_error'=>'');
    if (!$gallery) { return $result; }
    $product=ccds_media_get_product($row,$draft_only);
    if (is_wp_error($product)) return $product;
    $current=array_values(array_map('intval',$product->get_gallery_image_ids()));
    if (!ccds_media_gallery_state($current,$product->get_meta('_ccds_gallery_owned',true))) { $result['gallery_protected']=true; return $result; }
    $urls=ccds_catalog_gallery_urls($item);
    // Only an explicit, structurally valid carousel can replace an owned gallery.
    $complete=ccds_media_gallery_complete($item);
    $target=$complete?array():$current;
    foreach ($urls as $extra) {
        $attachment=0;
        if (!$refresh_run) foreach ($current as $existing) {
            if ((string)get_post_meta($existing,'_ccds_source_image_url',true)===$extra && wp_attachment_is_image($existing) && is_file((string)get_attached_file($existing))) { $attachment=$existing; break; }
        }
        if (!$attachment) $attachment=ccds_media_attachment($extra,$id,$row['deltron_sku'],$budget,$deadline,$refresh_run);
        if (is_wp_error($attachment)) {
            if ($attachment->get_error_code()==='image_budget') $result['partial']=true;
            else $result['gallery_error']=$attachment->get_error_message();
            return $result; // Never remove a working gallery after an incomplete download.
        }
        if (!$complete) {
            // An invalid/missing carousel is not evidence of removal. Do replace an old copy of the same URL.
            foreach ($target as $index=>$existing) if ((string)get_post_meta($existing,'_ccds_source_image_url',true)===$extra) $target[$index]=$attachment;
        }
        if ($attachment!==$main && !in_array($attachment,$target,true) && (ccds_media_complete_gallery_mode() || count($target)<5)) $target[]=$attachment;
    }
    $target=array_values(array_unique(array_filter($target,static function($id) use($main){return $id!==$main;})));
    if (ccds_media_pause_requested()) { $result['partial']=true; return $result; }
    if (function_exists('clean_post_cache')) clean_post_cache($id);
    $product=ccds_media_get_product($row,$draft_only);
    if (is_wp_error($product)) return $product;
    $now=array_values(array_map('intval',$product->get_gallery_image_ids()));
    if ($now!==$current || !ccds_media_gallery_state($now,$product->get_meta('_ccds_gallery_owned',true))) { $result['gallery_protected']=true; return $result; }
    if ((int)$product->get_image_id()!==$main) return new WP_Error('manual_image','La imagen principal cambió durante la descarga.');
    if ($target!==$current) {
        $product->set_gallery_image_ids($target);
        $product->update_meta_data('_ccds_gallery_owned',$target);
        if ((int)$product->save()!==$id) return new WP_Error('media','No se pudo guardar la galería.');
        $result['gallery_added']=count(array_diff($target,$current));
        $result['status']='added';
    }
    return $result;
}

function ccds_catalog_import_main_image($item_id, $run_id, $gallery=false) {
    if (!current_user_can('manage_options')) { return new WP_Error('forbidden','Acceso denegado.'); }
    $lock = ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) { return $lock; }
    try { return ccds_catalog_import_main_image_locked($item_id,$run_id,$gallery); }
    catch (Throwable $e) { return new WP_Error('media','Error de procesamiento de imagenes. Revisa el producto antes de repetir.'); }
    finally { ccds_catalog_release_sync_lock($lock); }
}
function ccds_catalog_import_main_image_locked($item_id,$run_id,$gallery=false) {
    if (!current_user_can('manage_options')) { return new WP_Error('forbidden','Acceso denegado.'); }
    $guard=ccds_catalog_draft_snapshot_guard(ccds_catalog_active_run(),$run_id);
    if (is_wp_error($guard)) { return $guard; }
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.ccds_catalog_items_table().' WHERE id=%d AND run_id=%d',absint($item_id),absint($run_id)),ARRAY_A);
    if ($wpdb->last_error !== '') { return new WP_Error('media_read','No se pudo leer el candidato.'); }
    $budget=$gallery?2:1;
    return ccds_media_process_row($row,$gallery,false,$budget,microtime(true)+12,(int)$run_id);
}
