<?php
/** Full catalogue mode. Opt-in, isolated from legacy automatic writers. */
if (!defined('ABSPATH')) exit;

function ccds_full_mode() { return get_option('ccds_full_catalog_mode','no')==='yes'; }
function ccds_full_time_valid($value) { return is_string($value) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$value); }
function ccds_full_in_window($clock,$start,$end) {
    if (!ccds_full_time_valid($clock)||!ccds_full_time_valid($start)||!ccds_full_time_valid($end)) return false;
    if ($start===$end) return true;
    return $start<$end ? ($clock>=$start && $clock<$end) : ($clock>=$start || $clock<$end);
}
function ccds_full_window_open() {
    return ccds_full_in_window(ccds_daily_lima_now()->format('H:i'),get_option('ccds_full_window_start','00:00'),get_option('ccds_full_window_end','00:00'));
}
function ccds_full_allowed() {
    return ccds_full_mode() && get_option('ccds_auto_catalog_enabled')==='yes'
        && get_option('ccds_auto_sync_enabled')==='yes' && (int)get_option('ccds_sync_paused',1)===0;
}
function ccds_full_table() { global $wpdb; return $wpdb->prefix.'ccds_full_results'; }
function ccds_full_storage_ready() {
    global $wpdb; $t=ccds_full_table();
    return get_option('ccds_full_schema')==='1' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))===$t;
}
function ccds_full_install() {
    if (!current_user_can('manage_options') || ccds_full_storage_ready()) return;
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $t=ccds_full_table(); $collate=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $t (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        run_id bigint(20) unsigned NOT NULL,
        daily_id bigint(20) unsigned NOT NULL,
        item_id bigint(20) unsigned NOT NULL,
        sku varchar(120) NOT NULL,
        product_id bigint(20) unsigned NOT NULL DEFAULT 0,
        status varchar(32) NOT NULL,
        reason varchar(191) NOT NULL DEFAULT '',
        changes varchar(512) NOT NULL DEFAULT '',
        before_json longtext NOT NULL,
        after_json longtext NOT NULL,
        gallery_pending tinyint unsigned NOT NULL DEFAULT 0,
        gallery_attempts int unsigned NOT NULL DEFAULT 0,
        at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY cycle_item (run_id,daily_id,item_id),
        KEY cycle_status (run_id,daily_id,status),
        KEY cycle_gallery (run_id,daily_id,gallery_pending,id),
        KEY sku_date (sku,at)
    ) $collate;");
    $indexes=$wpdb->get_results("SHOW INDEX FROM $t",ARRAY_A);
    $unique=array();
    foreach ((array)$indexes as $ix) if (($ix['Key_name']??'')==='cycle_item' && (int)$ix['Non_unique']===0) $unique[(int)$ix['Seq_in_index']]=$ix['Column_name'];
    ksort($unique);
    if ($wpdb->last_error==='' && array_values($unique)===array('run_id','daily_id','item_id') && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))===$t) update_option('ccds_full_schema','1',false);
}
add_action('admin_init','ccds_full_install');

/** Existing taxonomy terms are reused; no global taxonomy or tax changes. */
function ccds_full_term($name,$taxonomy) {
    $name=trim(sanitize_text_field((string)$name));
    if ($name==='' || !taxonomy_exists($taxonomy)) return 0;
    $found=get_term_by('name',$name,$taxonomy);
    if ($found && !is_wp_error($found)) return (int)$found->term_id;
    $new=wp_insert_term($name,$taxonomy);
    if (is_wp_error($new)) {
        $existing=$new->get_error_data('term_exists');
        return is_numeric($existing)?(int)$existing:0;
    }
    return (int)($new['term_id']??0);
}
function ccds_full_product($id,$sku) {
    if (!$id || !function_exists('wc_get_product')) return false;
    $p=wc_get_product($id);
    if (!$p || !$p->is_type('simple') || !in_array($p->get_status('edit'),array('draft','pending','private','publish'),true)
        || $p->get_meta('_ccds_source',true)!=='deltron'
        || (string)$p->get_meta('_ccds_deltron_sku',true)!==$sku || $p->get_sku('edit')!==$sku
        || !in_array(ccds_inspect_product_identity($id,$sku),array('matched','registry_pending'),true)) return false;
    // A manually linked published Deltron product can be updated, never auto-publish a foreign draft.
    if ($p->get_status('edit')!=='publish' && $p->get_meta('_ccds_created_by_plugin',true)!=='1') return false;
    return $p;
}
function ccds_full_image_valid($id) {
    return $id>0 && wp_attachment_is_image($id) && is_file((string)get_attached_file($id));
}
function ccds_full_snapshot($p) {
    if (!$p) return array();
    $brand=taxonomy_exists('product_brand')?wp_get_post_terms($p->get_id(),'product_brand',array('fields'=>'ids')):array();
    $cats=array_map('intval',$p->get_category_ids()); sort($cats);
    $brand=is_array($brand)?array_map('intval',$brand):array(); sort($brand);
    return array('nombre'=>$p->get_name('edit'),'descripcion'=>$p->get_description('edit'),
        'descripcion_corta'=>$p->get_short_description('edit'),'categoria'=>$cats,'marca'=>$brand,
        'nombre_marca'=>(string)$p->get_meta('_ccds_brand_name',true),'parte'=>(string)$p->get_meta('_ccds_part_number',true),
        'precio_regular_sin_igv'=>(string)$p->get_regular_price('edit'),'oferta_sin_igv'=>(string)$p->get_sale_price('edit'),
        'stock'=>$p->get_stock_quantity('edit'),'gestiona_stock'=>(bool)$p->get_manage_stock('edit'),'estado_stock'=>$p->get_stock_status('edit'),
        'imagen'=>(int)$p->get_image_id(),'galeria'=>array_map('intval',$p->get_gallery_image_ids()),
        'publicacion'=>$p->get_status('edit'),'visibilidad'=>$p->get_catalog_visibility('edit'),'clase_fiscal'=>$p->get_tax_class('edit'));
}
function ccds_full_changes($before,$after) {
    $out=array();
    foreach ($after as $key=>$value) if (!array_key_exists($key,$before)||$before[$key]!==$value) $out[]=$key;
    return $out;
}
function ccds_full_record($id,$data) {
    global $wpdb;
    if ($wpdb->update(ccds_full_table(),$data,array('id'=>(int)$id))===false) throw new RuntimeException('No se pudo confirmar el historial del catálogo completo.');
}
function ccds_full_create($item,$run,$category) {
    global $wpdb;
    $sku=$item['sku'];
    if ((ccds_preview_catalog_sku($sku)['status']??'')!=='candidate') return new WP_Error('identity','El SKU ya existe; no se crea un duplicado.');
    $p=new WC_Product_Simple();
    $p->set_name(sanitize_text_field($item['name'])); $p->set_sku($sku);
    $p->set_status('draft'); $p->set_catalog_visibility('hidden');
    $p->set_category_ids(array($category)); $p->set_stock_status('outofstock'); $p->set_manage_stock(false);
    ccds_draft_tax_set_new($p);
    $p->update_meta_data('_ccds_source','deltron'); $p->update_meta_data('_ccds_deltron_sku',$sku);
    $p->update_meta_data('_ccds_created_by_plugin','1'); $p->update_meta_data('_ccds_import_run',(string)$run);
    $id=(int)$p->save();
    if ($id<1) return new WP_Error('woo_save','No se pudo crear la ficha oculta.');
    // A failed insert must NOT auto-adopt or delete the new product; retain for identity review.
    $ok=$wpdb->insert(ccds_link_registry_table_name(),array('wc_product_id'=>$id,'deltron_sku'=>$sku,'link_status'=>'pending','created_at'=>current_time('mysql',true),'updated_at'=>current_time('mysql',true)));
    if ($ok!==1 || !ccds_full_product($id,$sku)) return new WP_Error('registry','Ficha oculta creada; verificar el registro antes de publicar.');
    return $id;
}
function ccds_full_update_content($p,$item,$category) {
    $p->set_name(sanitize_text_field((string)$item['name']));
    foreach (array('description_large'=>'set_description','description_small'=>'set_short_description') as $field=>$setter) {
        // Absent fields are not an instruction to erase an existing description.
        if (isset($item[$field]) && is_string($item[$field]) && trim($item[$field])!=='') $p->$setter(ccds_catalog_clean_description($item[$field]));
    }
    if ($category && array_map('intval',$p->get_category_ids())!==array($category)) $p->set_category_ids(array($category));
    $meta_changed=false;
    foreach (array('brand_name'=>'_ccds_brand_name','part_number'=>'_ccds_part_number') as $field=>$meta) {
        if (isset($item[$field]) && is_scalar($item[$field]) && trim((string)$item[$field])!=='') {
            $value=sanitize_text_field((string)$item[$field]);
            if ((string)$p->get_meta($meta,true)!==$value) { $p->update_meta_data($meta,$value); $meta_changed=true; }
        }
    }
    if ($p->get_changes() || $meta_changed) $p->save();
    if (!empty($item['brand_name']) && taxonomy_exists('product_brand')) {
        $term=ccds_full_term($item['brand_name'],'product_brand');
        if (!$term) return new WP_Error('brand','No se pudo crear/asignar la marca.');
        $current=wp_get_post_terms($p->get_id(),'product_brand',array('fields'=>'ids'));
        if (is_wp_error($current)) return $current;
        if (array_map('intval',$current)!==array($term)) {
            $result=wp_set_object_terms($p->get_id(),array($term),'product_brand',false);
            if (is_wp_error($result)) return $result;
        }
    }
    return true;
}
/** Apply current regular price and ordinary stock BEFORE publishing. Preserve existing sale ownership. */
function ccds_full_commercial($p,$sku,$daily_id) {
    $id=$p->get_id(); $new=$p->get_status('edit')!=='publish';
    $daily=ccds_start_day_get_ready_item($sku,$daily_id);
    if (is_wp_error($daily)) return $daily;
    if ($p->get_meta('_ccds_offer_ownership_v1',true)!=='' || get_option('ccds_promo_pilot_pending_'.$id,false)!==false)
        return new WP_Error('offer_owned','Oferta activa o escritura incierta: el motor de ofertas debe conciliarla primero.');
    $manual_price=$p->get_meta('_ccds_keep_manual_price',true)==='yes';
    $manual_stock=$p->get_meta('_ccds_keep_manual_stock',true)==='yes';
    if ($new && ($manual_price || $manual_stock || $p->get_sale_price('edit')!=='')) return new WP_Error('manual','Ficha retenida por precio, inventario u oferta manual.');
    $price_on=get_option('ccds_live_price_updates')==='yes';
    if (!$price_on && $new) return new WP_Error('price_disabled','Autorizar precios en Catálogo y lotes.');
    if ($new && $p->get_tax_class('edit')==='' && $p->get_regular_price('edit')==='') ccds_draft_tax_set_new($p);
    if ($price_on && !$manual_price) {
        if ($p->get_tax_status('edit')!=='taxable' || !ccds_api_tax_matches_simulator_policy($p->get_tax_class('edit'))) return new WP_Error('tax','Configurar PEN, IGV y clase fiscal compatibles.');
        $preview=ccds_catalog_preview_daily_for_product($id,$sku);
        if (is_wp_error($preview)) return $preview;
        if ((int)$preview['run_id']!==$daily_id || empty($preview['price_calculation']['ok'])) return new WP_Error('price','Cálculo comercial no válido.');
        $price=(float)$preview['price_calculation']['net']; $old=(string)$p->get_regular_price('edit');
        if ($price<=0 || !is_finite($price)) return new WP_Error('price','Precio calculado inválido.');
        if ($old!=='' && (float)$old>0 && get_option('ccds_full_price_review','no')==='yes') {
            $review=ccds_review_price_change($old,(string)$price,max(1,min(100,(float)get_option('ccds_live_price_threshold',20))));
            if (($review['status']??'')!=='normal') return new WP_Error('price_review','Variación inusual: revisión configurada.');
        }
        if (abs((float)$old-$price)>0.005) {
            if ($p->get_sale_price('edit')!=='') return new WP_Error('manual_sale','Oferta existente conservada; revisar antes de cambiar el regular.');
            if (ccds_inspect_product_identity($id,$sku)==='matched' && $old!=='') {
                $snap=ccds_capture_price_snapshot($id,'before_sync',$sku); if (is_wp_error($snap)) return $snap;
            }
            $p->set_regular_price(wc_format_decimal($price,2));
            $p->set_price(wc_format_decimal($price,2));
        }
    }
    $stock=$manual_stock?null:ccds_catalog_stock_from_item($daily['item']);
    if ($stock===null && !$manual_stock) {
        if (!$new && $p->get_changes() && (int)$p->save()!==$id) return new WP_Error('woo_save','No se confirmó el precio.');
        return new WP_Error('stock','Inventario no verificable o política de almacenes sin activar.');
    }
    if ($stock!==null) {
        $claim=ccds_catalog_claim_daily_stock($id,$daily['source_date']);
        if (is_wp_error($claim)) return $claim;
        if ($claim) {
            $p->set_manage_stock(true); $p->set_stock_quantity((int)$stock); $p->set_stock_status($stock>0?'instock':'outofstock');
        } elseif ($new && (!$p->get_manage_stock('edit') || $p->get_stock_quantity('edit')===null)) return new WP_Error('stock_checkpoint','Corte reservado sin inventario confirmado; revisar antes de publicar.');
    }
    if ($p->get_changes() && (int)$p->save()!==$id) return new WP_Error('woo_save','No se confirmó la actualización comercial.');
    return true;
}
function ccds_full_publish($id,$sku) {
    global $wpdb;
    $p=ccds_full_product($id,$sku);
    if (!$p || !ccds_full_allowed() || !ccds_full_window_open() || !ccds_full_image_valid((int)$p->get_image_id())
        || $p->get_regular_price('edit')==='' || (float)$p->get_regular_price('edit')<=0
        || !$p->get_manage_stock('edit') || $p->get_stock_quantity('edit')===null) return new WP_Error('publish','Faltan datos indispensables o autorización.');
    if ($p->get_status('edit')==='publish' && ccds_inspect_product_identity($id,$sku)==='matched') return true;
    if ($p->get_meta('_ccds_created_by_plugin',true)!=='1') return new WP_Error('identity','Solo se publican fichas creadas por el plugin.');
    $ok=$wpdb->update(ccds_link_registry_table_name(),array('link_status'=>'active','updated_at'=>current_time('mysql',true)),array('wc_product_id'=>$id,'deltron_sku'=>$sku));
    if ($ok===false || ccds_inspect_product_identity($id,$sku)!=='matched') return new WP_Error('registry','No se confirmó la vinculación activa.');
    // The draft has a verified image and commercial values BEFORE the visible status changes.
    $p->set_catalog_visibility('visible'); $p->set_status('publish');
    if ((int)$p->save()!==$id || get_post_status($id)!=='publish') return new WP_Error('publish','No se confirmó la publicación.');
    return true;
}
function ccds_full_result($status,$reason='',$gallery=false) { return array('status'=>$status,'reason'=>$reason,'gallery'=>$gallery); }

/** Single SKU, under shared lock. The worker writes the ledger before calling this function. */
function ccds_full_process_row($row,$daily_id,$ledger_id,&$id,$deadline) {
    $item=ccds_catalog_item_from_row($row); $sku=(string)$row['deltron_sku']; $run=(int)$row['run_id'];
    if (!ccds_full_allowed() || !ccds_full_window_open() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) return ccds_full_result('review','Captura o ventana no vigente.');
    if (!ccds_catalog_item_has_core_fields($item) || ($item['sku']??null)!==$sku) return ccds_full_result('review','SKU/nombre inválido.');
    $check=ccds_preview_catalog_sku($sku);
    if (($check['status']??'')!=='candidate' && !ccds_full_product((int)($check['product_id']??0),$sku)) return ccds_full_result('review','SKU ocupado, vínculo no verificable o producto ajeno.');
    $category_name=trim((string)($item['category_name']??'')); if ($category_name==='') $category_name=trim((string)($item['category_id']??''));
    // If Deltron doesn't classify the product, use an explicit neutral category.
    $category=ccds_full_term($category_name!==''?$category_name:'Deltron sin categoría','product_cat');
    if (!$category) return ccds_full_result('review','No se pudo crear la categoría.');
    if (($check['status']??'')==='candidate') {
        $created=ccds_full_create($item,$run,$category);
        if (is_wp_error($created)) return ccds_full_result('review',$created->get_error_message());
        $id=$created;
        ccds_full_record($ledger_id,array('product_id'=>$id));
    } else {
        $id=(int)($check['product_id']??0);
        if (!ccds_full_product($id,$sku)) { $id=0; return ccds_full_result('review','SKU ocupado, vínculo no verificable o producto ajeno.'); }
    }
    $p=ccds_full_product($id,$sku);
    if (!$p) return ccds_full_result('review','Identidad no verificable.');
    $was_public=$p->get_status('edit')==='publish';
    $row['wc_product_id']=$id; $row['import_status']=$was_public?'linked':'draft_created';
    $content=ccds_full_update_content($p,$item,$category);
    if (is_wp_error($content)) return ccds_full_result('review',$content->get_error_message());
    $p=ccds_full_product($id,$sku);
    $image=ccds_catalog_main_image_info($item);
    $image_issue=''; $gallery=false;
    if (!empty($image['url'])) {
        if ($was_public && $p && ccds_full_image_valid((int)$p->get_image_id())) {
            // Do not postpone daily commercial updates to re-download a usable existing main photo.
            // Main photo and gallery are verified in the secondary media pass.
            $gallery=true;
        } else {
            // New publication must have a verified local main photo before going visible.
            $budget=1;
            $media=ccds_media_process_row($row,false,false,$budget,$deadline,$run);
            if (is_wp_error($media)) $image_issue=$media->get_error_message();
            else $gallery=true;
        }
    } else $image_issue='Deltron no informa imagen principal válida (incluye placeholder).';
    $p=ccds_full_product($id,$sku);
    if (!$p) return ccds_full_result('review','Identidad cambió durante el trabajo.');
    if (!ccds_full_allowed() || !ccds_full_window_open() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) return ccds_full_result('review','Pausa, fin de ventana o captura vencida durante la descarga; no se publica.');
    $has_image=ccds_full_image_valid((int)$p->get_image_id());
    if (!$has_image) {
        if ($was_public) {
            if ($p->get_meta('_ccds_created_by_plugin',true)!=='1') return ccds_full_result('review','Producto vinculado manualmente sin imagen; se conserva su publicación.');
            $p->set_catalog_visibility('hidden'); $p->set_status('draft');
            if ((int)$p->save()!==$id || get_post_status($id)!=='draft') return ccds_full_result('review','No se confirmó la retención de la ficha.');
            $registry=$GLOBALS['wpdb']->update(ccds_link_registry_table_name(),array('link_status'=>'pending','updated_at'=>current_time('mysql',true)),array('wc_product_id'=>$id,'deltron_sku'=>$sku));
            if ($registry===false) return ccds_full_result('review','Ficha retenida; verificar estado del registro.');
        }
        return ccds_full_result(!empty($image['url'])?'image_error':'image_held',$image_issue?:'No hay imagen local válida.',!empty($image['url']));
    }
    if (!ccds_full_allowed() || !ccds_full_window_open() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run)))
        return ccds_full_result('review','Pausa, ventana finalizada o captura vencida; pendiente del siguiente ciclo.');
    $commercial=ccds_full_commercial($p,$sku,$daily_id);
    if (is_wp_error($commercial)) return ccds_full_result('review',$commercial->get_error_message(),$gallery);
    if (!$was_public || ccds_inspect_product_identity($id,$sku)!=='matched') {
        $published=ccds_full_publish($id,$sku);
        if (is_wp_error($published)) return ccds_full_result('review',$published->get_error_message(),$gallery);
        return ccds_full_result('published',$image_issue,$gallery);
    }
    // A verified active product may have been published hidden in the old workflow.
    $p=ccds_full_product($id,$sku);
    if ($p && $p->get_catalog_visibility('edit')==='hidden' && $p->get_meta('_ccds_created_by_plugin',true)==='1') {
        $p->set_catalog_visibility('visible'); $p->save();
    }
    return ccds_full_result('updated',$image_issue,$gallery);
}

function ccds_full_queue($run,$daily,$delay=0) {
    if (!ccds_full_allowed()) return false;
    $args=array((int)$run,(int)$daily);
    if (function_exists('as_schedule_single_action') && function_exists('as_has_scheduled_action')) {
        $running=doing_action('ccds_full_catalog_tick');
        if (!$running && as_has_scheduled_action('ccds_full_catalog_tick',$args,'compuciber-deltron')) return true;
        // Current action may still be in progress; enqueue a distinct successor (non-unique).
        try { if (as_schedule_single_action(time()+$delay,'ccds_full_catalog_tick',$args,'compuciber-deltron',!$running)) return true; }
        catch (Throwable $e) { /* fall back to WP-Cron */ }
    }
    return (bool)wp_next_scheduled('ccds_full_catalog_tick',$args) || (bool)wp_schedule_single_event(time()+max(1,$delay),'ccds_full_catalog_tick',$args);
}
function ccds_full_schedule($run) {
    if (!ccds_full_allowed() || !ccds_full_storage_ready() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) return;
    $daily=ccds_start_day_latest_ready(); $state=get_option('ccds_full_state',array());
    if ((int)($state['run']??0)===(int)$run && (int)($state['daily']??0)===(int)$daily['id'] && ($state['status']??'')==='completed') return;
    ccds_full_queue($run,(int)$daily['id']);
}
function ccds_full_save_state($state) {
    update_option('ccds_full_state',$state,false);
    if (get_option('ccds_full_state')!==$state) throw new RuntimeException('No se confirmó el checkpoint.');
}
function ccds_full_worker($run,$daily) {
    $run=(int)$run; $daily=(int)$daily;
    if (!ccds_full_allowed() || !ccds_full_storage_ready()) return;
    $active=ccds_catalog_active_run(); $commercial=ccds_start_day_latest_ready();
    if ((int)($active['id']??0)!==$run || (int)($commercial['id']??0)!==$daily
       || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) return;
    if (!ccds_full_window_open()) { ccds_full_queue($run,$daily,300); return; }
    $lock=ccds_catalog_acquire_sync_lock(); if (is_wp_error($lock)) { ccds_full_queue($run,$daily,30); return; }
    global $wpdb; $t=ccds_full_table(); $ct=ccds_catalog_items_table();
    $state=get_option('ccds_full_state',array()); $done=false; $start_offers=false; $deadline=microtime(true)+18;
    try {
        if (!ccds_full_allowed() || !ccds_full_window_open() || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) return;
        $keys=ccds_check_registry_unique_keys();
        if (empty($keys['checked'])||empty($keys['sku_unique'])||empty($keys['product_unique'])) throw new RuntimeException('Registro central sin índices únicos.');
        if ((int)($state['run']??0)!==$run || (int)($state['daily']??0)!==$daily) {
            // Rotate starting position after an interrupted cycle, then wrap at the end.
            $pivot=0;
            if (($state['status']??'')!=='completed' && !empty($state['last_sku'])) {
                $pivot=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $ct WHERE run_id=%d AND BINARY deltron_sku=%s",$run,$state['last_sku']));
            }
            $state=array('run'=>$run,'daily'=>$daily,'phase'=>'tail','cursor'=>$pivot,'pivot'=>$pivot,'last_sku'=>'','status'=>'processing','at'=>current_time('mysql',true));
            ccds_full_save_state($state);
        }
        if ($state['status']==='completed') return;
        if ($state['phase']!=='gallery') {
            $range=$state['phase']==='head'?$wpdb->prepare(' AND id<=%d',(int)$state['pivot']):'';
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $ct WHERE run_id=%d AND id>%d".$range." ORDER BY id LIMIT 20",$run,(int)$state['cursor']),ARRAY_A);
            if ($wpdb->last_error!=='' || !is_array($rows)) throw new RuntimeException('No se pudo leer el catálogo.');
            foreach ($rows as $row) {
                if (!ccds_full_allowed() || !ccds_full_window_open() || microtime(true)>=$deadline-3 || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) break;
                $sku=(string)$row['deltron_sku']; $check=ccds_preview_catalog_sku($sku); $id=(int)($check['product_id']??0);
                $p=ccds_full_product($id,$sku); if (!$p) $id=0;
                $old=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE run_id=%d AND daily_id=%d AND item_id=%d",$run,$daily,(int)$row['id']),ARRAY_A);
                if ($wpdb->last_error!=='') throw new RuntimeException('No se pudo leer el historial.');
                if (!$old) {
                    $before=ccds_full_snapshot($p);
                    $ok=$wpdb->insert($t,array('run_id'=>$run,'daily_id'=>$daily,'item_id'=>(int)$row['id'],'sku'=>$sku,'product_id'=>$id,'status'=>'processing','before_json'=>wp_json_encode($before),'after_json'=>'{}','at'=>current_time('mysql',true)));
                    if ($ok!==1) throw new RuntimeException('No se pudo iniciar el historial.');
                    $ledger=(int)$wpdb->insert_id;
                    try { $res=ccds_full_process_row($row,$daily,$ledger,$id,$deadline); }
                    catch (Throwable $e) { $res=ccds_full_result('uncertain','Escritura interrumpida; verificar la ficha. No se reintenta a ciegas.'); }
                    $after=ccds_full_snapshot(ccds_full_product($id,$sku)); $changes=ccds_full_changes($before,$after);
                    if ($res['status']==='updated' && !$changes) $res['status']='unchanged';
                    $note=$res['reason']?:($changes?implode(', ',$changes):'Sin cambios');
                    $row_status=($after['publicacion']??'')==='publish'?(in_array($res['status'],array('updated','published','unchanged'),true)?($changes?'updated':'unchanged'):'review'):($id?'draft_created':'review');
                    if ($wpdb->update($ct,array('import_status'=>$row_status,'wc_product_id'=>$id,'last_note'=>wp_html_excerpt(sanitize_text_field($note),180,''),'last_daily_run_id'=>$daily,'updated_at'=>current_time('mysql',true)),array('id'=>(int)$row['id'],'run_id'=>$run))===false) throw new RuntimeException('No se confirmó la fila comercial.');
                    ccds_full_record($ledger,array('product_id'=>$id,'status'=>$res['status'],'reason'=>wp_html_excerpt(sanitize_text_field($note),180,''),'changes'=>implode(',',$changes),'after_json'=>wp_json_encode($after),'gallery_pending'=>$res['gallery']?1:0,'at'=>current_time('mysql',true)));
                } elseif ($old['status']==='processing') {
                    // A fatal interruption may have written some fields already. Never replay blindly.
                    $p=ccds_full_product((int)$old['product_id'],$sku);
                    ccds_full_record((int)$old['id'],array('status'=>'uncertain','reason'=>'Ejecución anterior interrumpida; verificar antes de repetir.','after_json'=>wp_json_encode(ccds_full_snapshot($p))));
                }
                $state['cursor']=(int)$row['id']; $state['last_sku']=$sku; $state['status']='processing'; $state['at']=current_time('mysql',true); ccds_full_save_state($state);
            }
            if (!$rows) {
                if ($state['phase']==='tail' && $state['pivot']>0) { $state['phase']='head'; $state['cursor']=0; }
                else { $state['phase']='gallery'; $state['cursor']=0; $start_offers=true; }
                ccds_full_save_state($state);
            }
        } else {
            // Retry partially downloaded galleries in bounded turns. Already verified images are reused.
            $rows=$wpdb->get_results($wpdb->prepare("SELECT r.*,c.record_json,c.deltron_sku,c.wc_product_id,c.import_status FROM $t r INNER JOIN $ct c ON c.id=r.item_id AND c.run_id=r.run_id WHERE r.run_id=%d AND r.daily_id=%d AND r.gallery_pending=1 ORDER BY r.id LIMIT 5",$run,$daily),ARRAY_A);
            if ($wpdb->last_error!=='' || !is_array($rows)) throw new RuntimeException('No se pudo leer la cola de galerías.');
            foreach ($rows as $row) {
                if (!ccds_full_allowed() || !ccds_full_window_open() || microtime(true)>=$deadline-3 || is_wp_error(ccds_catalog_commercial_snapshot_guard($run)) || is_wp_error(ccds_catalog_daily_sync_guard($run))) break;
                $id=(int)$row['wc_product_id']; $p=ccds_full_product($id,$row['deltron_sku']); $attempt=(int)$row['gallery_attempts']+1;
                $gallery_limit=max(5,2*count(ccds_catalog_gallery_urls(ccds_catalog_item_from_row($row)))+3);
                // Reserve attempt before download so a fatal does not cause unlimited retries.
                ccds_full_record((int)$row['id'],array('gallery_attempts'=>$attempt,'gallery_pending'=>$row['status']!=='image_error' && $attempt<$gallery_limit?1:0));
                if ($row['status']==='image_error') {
                    $original=$row; $original['id']=(int)$row['item_id']; // ledger ID is not the catalogue row ID
                    try { $retry=ccds_full_process_row($original,$daily,(int)$row['id'],$id,$deadline); }
                    catch (Throwable $e) { $retry=ccds_full_result('uncertain','Reintento interrumpido; verificar.'); }
                    $after=ccds_full_snapshot(ccds_full_product($id,$row['deltron_sku'])); $before=json_decode($row['before_json'],true)?:array();
                    $changes=ccds_full_changes($before,$after);
                    $note=$retry['reason']?:($changes?implode(', ',$changes):'Sin cambios');
                    $row_status=($after['publicacion']??'')==='publish'?(in_array($retry['status'],array('published','updated','unchanged'),true)?'updated':'review'):($id?'draft_created':'review');
                    if ($wpdb->update($ct,array('import_status'=>$row_status,'wc_product_id'=>$id,'last_note'=>wp_html_excerpt(sanitize_text_field($note),180,''),'last_daily_run_id'=>$daily,'updated_at'=>current_time('mysql',true)),array('id'=>(int)$row['item_id'],'run_id'=>$run))===false) throw new RuntimeException('No se confirmó el reintento.');
                    ccds_full_record((int)$row['id'],array('product_id'=>$id,'status'=>$retry['status'],'reason'=>wp_html_excerpt(sanitize_text_field($note),180,''),'changes'=>implode(',',$changes),'after_json'=>wp_json_encode($after),'gallery_pending'=>$retry['gallery'] && $retry['status']!=='image_error'?1:0,'at'=>current_time('mysql',true)));
                    continue;
                }
                $budget=2; $row['import_status']=$p && $p->get_status('edit')==='publish'?'linked':'draft_created';
                $res=$p?ccds_media_process_row($row,true,false,$budget,$deadline,$run):new WP_Error('identity','Identidad no verificable.');
                $pending=!is_wp_error($res)&&!empty($res['partial'])&&$attempt<$gallery_limit;
                $live=ccds_full_snapshot(ccds_full_product($id,$row['deltron_sku']));
                $after=json_decode($row['after_json'],true)?:array(); $before=json_decode($row['before_json'],true)?:array();
                foreach (array('imagen','galeria') as $field) if (array_key_exists($field,$live)) $after[$field]=$live[$field];
                $error=is_wp_error($res)?$res->get_error_message():($res['gallery_error']??'');
                if (!$pending && !is_wp_error($res) && !empty($res['partial'])) $error='Galería parcial: continuará en la siguiente captura.';
                if (!is_wp_error($res) && !empty($res['gallery_protected'])) $error='Galería manual conservada.';
                $changes=ccds_full_changes($before,$after);
                ccds_full_record((int)$row['id'],array('gallery_pending'=>$pending?1:0,'after_json'=>wp_json_encode($after),'changes'=>implode(',',$changes),
                    'status'=>$row['status']==='unchanged'&&$changes?'updated':$row['status'],
                    'reason'=>wp_html_excerpt(sanitize_text_field($error?$row['reason'].'; '.$error:$row['reason']),180,''),'at'=>current_time('mysql',true)));
            }
            if (!$rows) { $state['status']='completed'; $state['at']=current_time('mysql',true); ccds_full_save_state($state); $done=true; }
        }
    } catch (Throwable $e) {
        $state['status']='blocked'; $state['at']=current_time('mysql',true);
        update_option('ccds_full_state',$state,false);
        ccds_catalog_record_auto_execution('sync',$run,'blocked_environment',microtime(true),array('daily_run_id'=>$daily,'error'=>'full_worker'));
        return;
    } finally { ccds_catalog_release_sync_lock($lock); }
    if ($done && function_exists('ccds_full_counts')) {
        $counts=ccds_full_counts($run,$daily);
        ccds_catalog_record_auto_execution('sync',$run,'completed',microtime(true),array('daily_run_id'=>$daily,'processed'=>array_sum($counts),'created'=>$counts['published']??0,'updated'=>$counts['updated']??0,'unchanged'=>$counts['unchanged']??0,'review'=>($counts['review']??0)+($counts['uncertain']??0)+($counts['image_held']??0)+($counts['image_error']??0)));
    }
    if (($done || $start_offers) && function_exists('ccds_cheapest_schedule_daily')) ccds_cheapest_schedule_daily($daily);
    if (!$done) ccds_full_queue($run,$daily);
}
add_action('ccds_full_catalog_tick','ccds_full_worker',10,2);
register_deactivation_hook(dirname(__DIR__,2).'/compuciber-deltron-sync.php',function(){if(function_exists('wp_unschedule_hook')) wp_unschedule_hook('ccds_full_catalog_tick'); if(function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('ccds_full_catalog_tick',array(),'compuciber-deltron');});
