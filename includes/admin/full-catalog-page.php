<?php
/** Full catalogue configuration and persistent, read-only reporting. */
if (!defined('ABSPATH')) exit;
add_action('admin_menu',function(){
    add_submenu_page('compuciber-deltron-sync','Automatización integral','Automatización integral','manage_options','ccds-full-automation','ccds_full_admin');
    add_submenu_page('compuciber-deltron-sync','Resultados e historial','Resultados e historial','manage_options','ccds-full-history','ccds_full_history_admin');
    add_submenu_page('compuciber-deltron-sync','Precios y promociones','Precios y promociones','manage_options','ccds-full-prices','ccds_full_prices_admin');
},56);
function ccds_full_admin_url($slug,$args=array()) { return add_query_arg(array_merge(array('page'=>$slug),$args),admin_url('admin.php')); }
function ccds_full_link($slug,$label,$args=array()) { echo '<a class="button" href="'.esc_url(ccds_full_admin_url($slug,$args)).'">'.esc_html($label).'</a>'; }
function ccds_full_post_text($key,$default='') {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])):$default;
}
function ccds_full_get_text($key,$default='') {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])):$default;
}
add_action('admin_post_ccds_full_save',function(){
    if (!current_user_can('manage_options')) wp_die('Acceso denegado.',403);
    check_admin_referer('ccds_full_save');
    $enabled=ccds_full_post_text('full_mode')==='yes';
    $time=ccds_full_post_text('download_time','02:30'); $start=ccds_full_post_text('window_start','00:00'); $end=ccds_full_post_text('window_end','00:00');
    if (!ccds_full_time_valid($time)||!ccds_full_time_valid($start)||!ccds_full_time_valid($end)) wp_die('Horario inválido.');
    if ($enabled && !ccds_full_mode() && ccds_full_post_text('authorize')!=='yes') wp_die('Confirma la publicación automática de fichas Deltron en esta instalación.');
    if ($enabled && get_option('ccds_catalog_mode','complete')!=='complete') wp_die('Selecciona Catálogo completo en Catálogo y lotes antes de habilitar el modo integral.');
    $lock=ccds_catalog_acquire_sync_lock();
    if (is_wp_error($lock)) wp_die('Hay un lote en curso. Intenta guardar cuando termine.');
    try {
        $changed=ccds_full_mode()!==$enabled || get_option('ccds_full_download_time','02:30')!==$time;
        update_option('ccds_full_catalog_mode',$enabled?'yes':'no',false);
        update_option('ccds_full_download_time',$time,false);
        update_option('ccds_full_window_start',$start,false); update_option('ccds_full_window_end',$end,false);
        update_option('ccds_full_price_review',ccds_full_post_text('price_review')==='yes'?'yes':'no',false);
        if ($changed) wp_clear_scheduled_hook('ccds_daily_catalog_download',array());
        ccds_catalog_setup_schedule(); ccds_media_setup_schedule();
    } finally { ccds_catalog_release_sync_lock($lock); }
    // Start local work only if a valid current capture is available; never fetch API from this settings form.
    $run=ccds_catalog_active_run();
    if ($run && $enabled) ccds_full_schedule((int)$run['id']);
    wp_safe_redirect(ccds_full_admin_url('ccds-full-automation',array('saved'=>1))); exit;
});
/** A consistent hierarchy across old and new pages while leaving their URLs intact. */
add_action('admin_notices',function(){
    if (!current_user_can('manage_options')) return;
    $page=ccds_full_get_text('page');
    if (!ccds_is_admin_page($page)) return;
    $nav=array('compuciber-deltron-sync'=>'Resumen','ccds-full-automation'=>'Automatización','ccds-commercial-explorer'=>'Productos','ccds-full-history'=>'Historial y retenciones','ccds-full-prices'=>'Precios y ofertas','compuciber-deltron-settings'=>'Configuración','ccds-api-connection'=>'Conexión API','ccds-tools'=>'Herramientas','ccds-help'=>'Ayuda');
    echo '<nav class="ccds-quick-nav" aria-label="Navegación Deltron Sync">';
    foreach ($nav as $slug=>$label) echo '<a '.($page===$slug?'aria-current="page" ':'').'href="'.esc_url(ccds_full_admin_url($slug)).'">'.esc_html($label).'</a>';
    echo '</nav>';
});
function ccds_full_counts($run,$daily) {
    if (!ccds_full_storage_ready() || !$run || !$daily) return array();
    global $wpdb; $t=ccds_full_table();
    $res=$wpdb->get_results($wpdb->prepare("SELECT status,COUNT(*) n FROM $t WHERE run_id=%d AND daily_id=%d GROUP BY status",(int)$run,(int)$daily),ARRAY_A);
    if (!is_array($res)||$wpdb->last_error!=='') return array();
    $out=array(); foreach ($res as $r) $out[$r['status']]=(int)$r['n'];
    return $out;
}
function ccds_full_published_count($run=0) {
    if (!ccds_link_registry_table_exists()) return null;
    global $wpdb; $r=ccds_link_registry_table_name(); $c=ccds_catalog_items_table();
    // Registry count of currently published links (not historical publication events).
    $join=$run?$wpdb->prepare(" INNER JOIN $c c ON c.run_id=%d AND BINARY c.deltron_sku=BINARY l.deltron_sku",$run):'';
    $count=$wpdb->get_var("SELECT COUNT(DISTINCT l.wc_product_id) FROM $r l INNER JOIN {$wpdb->posts} p ON p.ID=l.wc_product_id AND p.post_type='product' AND p.post_status='publish'".$join." WHERE l.link_status='active'");
    return $wpdb->last_error==='' && is_numeric($count)?(int)$count:null;
}
function ccds_full_status_label($key) {
    $labels=array('processing'=>'En procesamiento','published'=>'Publicado en este ciclo','updated'=>'Con cambios','unchanged'=>'Sin cambios',
        'image_held'=>'Retenido sin imagen','image_error'=>'Imagen no descargada','review'=>'Revisión técnica/comercial','uncertain'=>'Escritura por verificar','completed'=>'Completado','blocked'=>'Interrumpido','waiting'=>'Esperando captura vigente');
    return $labels[$key]??$key;
}
/** Read-only fragment, shared by the initial render and authenticated live monitor. */
function ccds_full_render_live_panel(){
    $run=ccds_catalog_active_run(); $daily=ccds_start_day_latest_ready();
    $rid=(int)($run['id']??0); $did=(int)($daily['id']??0); $total=(int)($run['received_count']??0);
    $fresh=$rid && !is_wp_error(ccds_catalog_commercial_snapshot_guard($rid)) && !is_wp_error(ccds_start_day_ready_guard($daily));
    $counts=ccds_full_counts($rid,$did); $review=($counts['review']??0)+($counts['uncertain']??0)+($counts['image_error']??0);
    $processed=array_sum($counts)-($counts['processing']??0);
    $state=get_option('ccds_full_state',array());
    $same=(int)($state['run']??0)===$rid && (int)($state['daily']??0)===$did;
    $pub=ccds_full_published_count(); $pub_run=$rid?ccds_full_published_count($rid):null;
    $settings=get_option('ccds_commercial_settings',array()); $stock=get_option('ccds_live_stock_policy',array());
    $events=get_option('ccds_catalog_auto_events',array()); $last_event=is_array($events)?reset($events):null;
    ?>
    <?php if (!$fresh): ?><div class="notice notice-warning inline"><p><strong>Capturas no vigentes.</strong> No se publicarán productos ni se actualizarán valores hasta disponer de datos vigentes. <?php ccds_full_link('ccds-catalog-manager','Ver capturas'); ?></p></div><?php endif; ?>
    <div class="ccds-metrics">
    <?php foreach(array('Catálogo activo'=>$rid?$total:null,'Evaluados en este ciclo'=>$processed,'Publicados en Woo (registro total)'=>$pub,'Retenidos por imagen'=>$counts['image_held']??0,'Revisión técnica/comercial'=>$review,'Pendientes de evaluar'=>max(0,$total-$processed)) as $label=>$n): ?>
    <div class="ccds-metric"><span><?php echo esc_html($label); ?></span><strong><?php echo $n===null?'—':esc_html(number_format_i18n($n)); ?></strong></div><?php endforeach; ?>
    </div>
    <div class="ccds-panel-grid"><section class="ccds-panel"><h2>Estado del ciclo</h2>
    <p>Catálogo #<?php echo $rid; ?> · Comercial #<?php echo $did; ?> · <?php echo esc_html($daily['source_date']??'Sin fecha'); ?></p>
    <p><?php echo esc_html(!$fresh?'A la espera de una captura vigente':($same?ccds_full_status_label($state['status']??'waiting'):'A la espera de la captura')); ?><?php if($same && $fresh): ?> · <?php echo ($state['phase']??'')==='gallery'?'Galerías':'Evaluación y publicaciones'; ?><?php endif; ?></p>
    <progress aria-label="Avance de evaluación del catálogo" value="<?php echo min($total,$processed); ?>" max="<?php echo max(1,$total); ?>" style="width:100%"></progress>
    <p class="ccds-live-progress-label"><strong><?php echo esc_html(number_format_i18n($processed)); ?> / <?php echo esc_html(number_format_i18n($total)); ?> evaluados</strong> · <?php echo esc_html($total?number_format_i18n(min(100,100*$processed/$total),1):'0'); ?> %</p>
    <?php if(is_array($last_event) && !empty($last_event['at'])): ?><p class="ccds-live-event"><strong>Último evento registrado:</strong> <?php echo esc_html(($last_event['at']??'').' UTC · '.($last_event['type']??'').' · '.($last_event['status']??'')); ?><?php if(!empty($last_event['error'])): ?> · <code><?php echo esc_html($last_event['error']); ?></code><?php endif; ?></p><?php endif; ?>
    <p>Publicados de este catálogo según el registro: <strong><?php echo $pub_run===null?'—':esc_html(number_format_i18n($pub_run)); ?></strong>. Incluye publicados anteriormente; no equivale a publicaciones nuevas ni garantiza visibilidad.</p>
    <p>Nuevas publicaciones: <?php echo (int)($counts['published']??0); ?> · Con cambios: <?php echo (int)($counts['updated']??0); ?> · Sin cambios: <?php echo (int)($counts['unchanged']??0); ?></p>
    <div class="ccds-action-row"><?php ccds_full_link('ccds-full-history','Ver resultados'); ccds_full_link('ccds-full-history','Ver retenciones',array('result'=>'image_held')); ccds_full_link('ccds-full-history','Ver errores de imagen',array('result'=>'image_error')); ccds_full_link('ccds-commercial-explorer','Explorar productos'); ?></div></section>
    <section class="ccds-panel"><h2>Requisitos de operación</h2><div class="ccds-status-list">
    <div><span>Descarga diaria</span><b><?php echo get_option('ccds_auto_catalog_enabled')==='yes'?'Habilitada':'Desactivada'; ?></b></div>
    <div><span>Sincronización automática</span><b><?php echo get_option('ccds_auto_sync_enabled')==='yes'?'Autorizada':'Desactivada'; ?></b></div>
    <div><span>Pausa global</span><b><?php echo (int)get_option('ccds_sync_paused',1)?'Activa':'Desactivada'; ?></b></div>
    <div><span>Escritura de precio</span><b><?php echo get_option('ccds_live_price_updates')==='yes'?'Autorizada':'Desactivada'; ?></b></div>
    <div><span>Almacén y reserva</span><b><?php echo !empty($stock['enabled'])?esc_html(($stock['warehouse']??'').' · reserva '.($stock['reserve']??0)):'Sin política autorizada'; ?></b></div>
    <div><span>IGV de cálculo configurado</span><b><?php echo esc_html($settings['igv']??'No definido'); ?> %</b></div>
    <div><span>Ventana de trabajo Lima</span><b><?php echo ccds_full_window_open()?'Abierta':'Fuera de horario'; ?></b></div>
    <div><span>Historial persistente</span><b><?php echo ccds_full_storage_ready()?'Listo':'No disponible'; ?></b></div>
    <div><span>Próxima descarga</span><b><?php $next=wp_next_scheduled('ccds_daily_catalog_download'); echo $next?esc_html(wp_date('d/m/Y H:i',$next,new DateTimeZone('America/Lima'))).' Lima':'No programada'; ?></b></div></div>
    <p><?php ccds_full_link('ccds-catalog-manager','Configurar descarga, stock y precio'); ccds_full_link('compuciber-deltron-settings','Configurar IGV, utilidad y pausa'); ?></p></section></div>
    <?php
}
add_action('wp_ajax_ccds_full_live_status',function(){
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Acceso denegado.'),403);
    if (!check_ajax_referer('ccds_full_live_status','nonce',false)) wp_send_json_error(array('message'=>'Sesión vencida. Recarga la página.'),403);
    ob_start(); ccds_full_render_live_panel(); $html=ob_get_clean();
    wp_send_json_success(array('html'=>$html,'time'=>wp_date('d/m/Y H:i:s',time(),new DateTimeZone('America/Lima')).' Lima'));
});
function ccds_full_admin(){
    if (!current_user_can('manage_options')) return;
    $mode=ccds_full_mode();
    ?>
    <div class="wrap ccds-wrap"><header class="ccds-page-header"><div><h1>Automatización integral</h1><p>Importación y sincronización del catálogo completo sin límite diario de candidatos.</p></div><span class="ccds-pill <?php echo $mode?'ccds-pill-ok':'ccds-pill-warn'; ?>"><?php echo $mode?'Modo integral activo':'Modo anterior'; ?></span></header>
    <?php if (ccds_full_get_text('saved')==='1'): ?><div class="notice notice-success inline"><p>Preferencias guardadas. Solo se programa trabajo local si existe una captura vigente.</p></div><?php endif; ?>
    <div class="ccds-live-controls" id="ccds-full-live-controls" data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('ccds_full_live_status')); ?>">
        <div><strong>Monitor de avance</strong><p id="ccds-full-live-message" role="status" aria-live="polite">Última lectura: <?php echo esc_html(wp_date('d/m/Y H:i:s',time(),new DateTimeZone('America/Lima')).' Lima'); ?></p></div>
        <div class="ccds-action-row"><button type="button" class="button" id="ccds-full-live-refresh" hidden>Actualizar ahora</button><button type="button" class="button button-secondary" id="ccds-full-live-toggle" hidden>Detener actualización visual</button></div>
        <small>Consulta local cada 15 s mientras esta pestaña está visible. No consulta Deltron, no modifica productos ni detiene la sincronización.</small>
    </div>
    <div id="ccds-full-live-panel"><?php ccds_full_render_live_panel(); ?></div>
    <section class="ccds-panel"><h2>Modo de funcionamiento y horarios</h2><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ccds_full_save"><?php wp_nonce_field('ccds_full_save'); ?>
    <p><label><input type="checkbox" name="full_mode" value="yes" <?php checked($mode); ?>> Activar modo integral para una tienda de Deltron</label></p>
    <p class="description">Crea categorías y fichas automáticamente, actualiza las fichas Deltron y publica solo con imagen local válida, precio e inventario válidos. No toca productos ajenos ni elimina fichas. Los candidatos y lotes del modo anterior quedan disponibles manualmente, pero su programación automática se suspende mientras este modo esté activo.</p>
    <?php if(!$mode): ?><p><label><input type="checkbox" name="authorize" value="yes"> Autorizo expresamente la publicación automática en esta instalación.</label></p><?php endif; ?>
    <div class="ccds-link-grid"><label>Hora de descarga diaria (Lima)<br><input type="time" name="download_time" required value="<?php echo esc_attr(get_option('ccds_full_download_time','02:30')); ?>"></label>
    <label>Inicio de ventana de lotes (Lima)<br><input type="time" name="window_start" required value="<?php echo esc_attr(get_option('ccds_full_window_start','00:00')); ?>"></label>
    <label>Fin de ventana de lotes (Lima)<br><input type="time" name="window_end" required value="<?php echo esc_attr(get_option('ccds_full_window_end','00:00')); ?>"></label></div>
    <p class="description">Si inicio y fin son iguales, el procesamiento está autorizado las 24 horas. Un rango como 22:00–06:00 cruza medianoche. Al cerrar la ventana se detienen nuevos lotes; la descarga, las verificaciones promocionales y la expiración de ofertas tienen su propia programación. Nunca se usa un dato comercial vencido para completar un lote.</p>
    <p><label><input type="checkbox" name="price_review" value="yes" <?php checked(get_option('ccds_full_price_review','no'),'yes'); ?>> Retener variaciones de precio inusuales (umbral de Catálogo y lotes)</label></p>
    <p class="description">Desmarcado: los cambios regulares válidos se aplican automáticamente. Las ofertas siguen requiriendo las validaciones y autorización anteriores.</p>
    <?php submit_button('Guardar automatización integral'); ?></form></section>
    <section class="ccds-panel"><h2>Controles relacionados</h2><p>No se consume cuota API al consultar este panel. Realiza una copia de seguridad y verifica cron de Hostinger antes de probar el catálogo completo.</p><div class="ccds-action-row"><?php ccds_full_link('ccds-full-prices','Precios y promociones'); ccds_full_link('ccds-catalog-manager','Catálogo y configuración clásica'); ccds_full_link('ccds-diagnostics','Diagnóstico'); ccds_full_link('ccds-help','Manual y preguntas frecuentes'); ?></div></section>
    </div><?php
}
function ccds_full_history_admin(){
    if (!current_user_can('manage_options')) return;
    global $wpdb; $t=ccds_full_table();
    $run=ccds_catalog_active_run(); $daily=ccds_start_day_latest_ready();
    $all=ccds_full_get_text('scope')==='all' || absint(ccds_full_get_text('capture','0'))>0; $q=ccds_full_get_text('q'); $status=ccds_full_get_text('result'); $field=ccds_full_get_text('field');
    $fields=array('precio_regular_sin_igv'=>'Precio regular sin IGV','oferta_sin_igv'=>'Oferta sin IGV','stock'=>'Stock','estado_stock'=>'Estado de stock','imagen'=>'Imagen principal','galeria'=>'Galería','nombre'=>'Nombre','descripcion'=>'Descripción','descripcion_corta'=>'Descripción corta','categoria'=>'Categoría','marca'=>'Marca','publicacion'=>'Publicación','visibilidad'=>'Visibilidad');
    $statuses=array('published','updated','unchanged','image_held','image_error','review','uncertain','processing');
    $pg=max(1,min(100000,absint(ccds_full_get_text('pg','1')))); $per=25;
    $where=array('1=1'); $params=array();
    if (!$all) { $where[]='run_id=%d AND daily_id=%d'; $params[]=(int)($run['id']??0); $params[]=(int)($daily['id']??0); }
    $cid=absint(ccds_full_get_text('capture','0')); if ($cid) { $where[]='daily_id=%d'; $params[]=$cid; }
    if ($q!=='') { $like='%'.$wpdb->esc_like($q).'%'; $where[]='(sku LIKE %s OR after_json LIKE %s OR before_json LIKE %s)'; array_push($params,$like,$like,$like); }
    if (in_array($status,$statuses,true)) { $where[]='status=%s'; $params[]=$status; }
    if (isset($fields[$field])) { $where[]='FIND_IN_SET(%s,changes)>0'; $params[]=$field; }
    $day=ccds_full_get_text('day');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)) {
        try { $d=new DateTimeImmutable($day.' 00:00:00',new DateTimeZone('America/Lima')); if ($d->format('Y-m-d')===$day) {
            $where[]='at >= %s AND at < %s'; $params[]=gmdate('Y-m-d H:i:s',$d->getTimestamp()); $params[]=gmdate('Y-m-d H:i:s',$d->modify('+1 day')->getTimestamp());
        } } catch(Throwable $e){}
    }
    $total=0;$rows=array();$read_ok=ccds_full_storage_ready();
    if ($read_ok) {
        $clause=implode(' AND ',$where); $sql="SELECT COUNT(*) FROM $t WHERE $clause";
        $total=(int)$wpdb->get_var($params?$wpdb->prepare($sql,$params):$sql);
        $query=$wpdb->prepare("SELECT * FROM $t WHERE $clause ORDER BY at DESC,id DESC LIMIT %d OFFSET %d",array_merge($params,array($per,($pg-1)*$per)));
        $rows=$wpdb->get_results($query,ARRAY_A); $read_ok=is_array($rows)&&$wpdb->last_error==='';
    }
    ?>
    <div class="wrap ccds-wrap"><header class="ccds-page-header"><div><h1>Resultados e historial de cambios</h1><p>Una fila por SKU y ciclo comercial en modo integral. Datos guardados localmente, no consultas API.</p></div></header>
    <section class="ccds-panel"><form method="get"><input type="hidden" name="page" value="ccds-full-history"><div class="ccds-link-grid">
    <label>Buscar SKU, nombre o contenido<br><input type="search" name="q" value="<?php echo esc_attr($q); ?>"></label>
    <label>Alcance<br><select name="scope"><option value="current" <?php selected(!$all); ?>>Captura actual</option><option value="all" <?php selected($all); ?>>Todas las capturas</option></select></label>
    <label>Estado<br><select name="result"><option value="">Todos</option><?php foreach($statuses as $key): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($status,$key); ?>><?php echo esc_html(ccds_full_status_label($key)); ?></option><?php endforeach; ?></select></label>
    <label>Campo modificado<br><select name="field"><option value="">Todos</option><?php foreach($fields as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($key,$field); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
    <label>Fecha local Lima<br><input type="date" name="day" value="<?php echo esc_attr($day); ?>"></label>
    <label>ID de captura comercial<br><input type="number" min="0" name="capture" value="<?php echo esc_attr($cid?:''); ?>"></label></div>
    <p><button type="submit" class="button button-primary">Buscar</button> <?php ccds_full_link('ccds-full-history','Limpiar filtros'); ccds_full_link('ccds-full-automation','Ver avance'); ccds_full_link('ccds-price-history','Historial de precios y restauración'); ccds_full_link('ccds-terms-offers','Historial y control de ofertas'); ?></p></form>
    <?php if(!$read_ok): ?><p>Historial no disponible. Verificar tablas y diagnóstico.</p><?php else: ?><p><strong><?php echo esc_html(number_format_i18n($total)); ?></strong> resultados. No representan productos únicos entre varias capturas.</p>
    <div class="ccds-table-scroll"><table class="widefat striped"><thead><tr><th>Fecha Lima / captura</th><th>Producto / SKU</th><th>Resultado</th><th>Precio regular S/ sin IGV</th><th>Stock</th><th>Detalle de cambios</th></tr></thead><tbody>
    <?php foreach($rows as $r):
        $before=json_decode($r['before_json'],true)?:array();$after=json_decode($r['after_json'],true)?:array();
        $changes=array_filter(explode(',',$r['changes']));
        $date=strtotime($r['at'].' UTC'); ?>
        <tr><td><?php echo esc_html($date?wp_date('d/m/Y H:i:s',$date,new DateTimeZone('America/Lima')):$r['at']); ?><br><small>Cat. #<?php echo (int)$r['run_id']; ?> · Com. #<?php echo (int)$r['daily_id']; ?></small></td>
        <td><strong><?php echo esc_html($after['nombre']??$before['nombre']??$r['sku']); ?></strong><br><?php echo esc_html($r['sku']); ?>
        <?php if($r['product_id'] && current_user_can('edit_post',(int)$r['product_id'])): ?><br><a href="<?php echo esc_url(get_edit_post_link((int)$r['product_id'])); ?>">Editar Woo #<?php echo (int)$r['product_id']; ?></a><?php endif; ?></td>
        <td><strong><?php echo esc_html(ccds_full_status_label($r['status'])); ?></strong><br><?php echo esc_html($r['reason']); ?><?php if($r['gallery_pending']): ?><br><small>Galería en cola</small><?php endif; ?></td>
        <td><?php echo esc_html(($before['precio_regular_sin_igv']??'—').' → '.($after['precio_regular_sin_igv']??'—')); ?></td>
        <td><?php echo esc_html(($before['stock']??'—').' → '.($after['stock']??'—')); ?></td>
        <td><?php if($changes): ?><details><summary><?php echo count($changes); ?> campos</summary>
        <?php foreach($changes as $k): ?><div class="ccds-history-change"><strong><?php echo esc_html($fields[$k]??str_replace('_',' ',$k)); ?></strong><div class="ccds-history-values"><div><small>Antes</small><p><?php echo esc_html(ccds_full_history_value($before[$k]??null)); ?></p></div><div><small>Después</small><p><?php echo esc_html(ccds_full_history_value($after[$k]??null)); ?></p></div></div></div><?php endforeach; ?></details><?php else: ?>Sin cambio registrado<?php endif; ?></td></tr>
    <?php endforeach; if(!$rows): ?><tr><td colspan="6">No hay registros para estos filtros. El historial integral comienza al ejecutar esta versión.</td></tr><?php endif; ?></tbody></table></div>
    <p>Página <?php echo $pg; ?> de <?php echo max(1,(int)ceil($total/$per)); ?> · <?php $args=array('scope'=>$all?'all':'current','q'=>$q,'result'=>$status,'field'=>$field,'day'=>$day,'capture'=>$cid); if($pg>1) ccds_full_link('ccds-full-history','Anterior',array_merge($args,array('pg'=>$pg-1))); if($pg*$per<$total) ccds_full_link('ccds-full-history','Siguiente',array_merge($args,array('pg'=>$pg+1))); ?></p><?php endif; ?>
    </section><p class="description">Datos de precios guardados en PEN sin IGV. Para ver las reglas fiscales y el cálculo de IGV, abre Precios y promociones. El historial anterior de ofertas y copias previas permanece separado. No se reconstruyen cambios no registrados por versiones anteriores.</p></div><?php
}
function ccds_full_history_value($v) {
    if ($v===null || $v==='') return '—';
    if (is_bool($v)) return $v?'Sí':'No';
    if (is_array($v)) return $v?implode(', ',array_map('strval',$v)):'—';
    return (string)$v;
}
function ccds_full_prices_admin(){
    if (!current_user_can('manage_options')) return;
    $settings=get_option('ccds_commercial_settings',array()); $igv=$settings['igv']??null;
    ?>
    <div class="wrap ccds-wrap"><header class="ccds-page-header"><div><h1>Precios y promociones</h1><p>Los costos de Deltron se reciben en USD sin IGV. WooCommerce guarda el precio de venta neto en soles cuando la configuración fiscal es compatible.</p></div></header>
    <div class="ccds-metrics"><div class="ccds-metric"><span>IGV configurado para el cálculo</span><strong><?php echo is_numeric($igv)?esc_html($igv).' %':'Sin definir'; ?></strong><small>No equivale a una confirmación de la configuración fiscal de WooCommerce.</small></div><div class="ccds-metric"><span>Moneda WooCommerce</span><strong><?php echo function_exists('get_woocommerce_currency')?esc_html(get_woocommerce_currency()):'—'; ?></strong><small>La escritura requiere PEN y fiscalidad compatible.</small></div><div class="ccds-metric"><span>Precios introducidos en WooCommerce</span><strong><?php echo get_option('woocommerce_prices_include_tax','no')==='yes'?'Con IGV':'Sin IGV'; ?></strong></div></div>
    <section class="ccds-panel"><h2>Configurar y comprobar</h2><div class="ccds-link-grid">
    <?php foreach(array(
        array('compuciber-deltron-settings','Configuración comercial','Tipo de cambio, utilidad general, IGV, comisiones, mínimo y redondeo'),
        array('ccds-margin-rules','Reglas de margen','Utilidad por producto, categoría o marca'),
        array('ccds-price-preview','Simulador de precios','Costo sin IGV, utilidad, precio neto, impuesto y precio final'),
        array('ccds-fiscal-scenarios','Escenarios fiscales','Comprobar configuración fiscal y discrepancias'),
        array('ccds-catalog-manager','Precio regular, stock y almacenes','Autorizar escritura y configurar umbral y reserva'),
        array('ccds-terms-offers','Términos y ofertas','Autorización de ofertas, tolerancia, descubrimiento y garantías'),
        array('ccds-api-connection','Revisión de promociones / vista comercial diaria','Detalle de campañas y consulta por SKU (las acciones remotas pueden consumir API)'),
        array('ccds-commercial-explorer','Explorador comercial','Costos USD sin IGV, campañas y disponibilidad local'),
        array('ccds-price-review','Revisión de precios','Variación inusual y criterios de aprobación'),
        array('ccds-price-history','Historial de precios','Copias anteriores a sincronización y restauración'),
        array('ccds-full-history','Historial integral','Precio neto y otros cambios por captura')
    ) as $entry): ?><a class="ccds-nav-tile ccds-nav-tile-text" href="<?php echo esc_url(ccds_full_admin_url($entry[0])); ?>"><strong><?php echo esc_html($entry[1]); ?></strong><small><?php echo esc_html($entry[2]); ?></small></a><?php endforeach; ?>
    </div></section><section class="ccds-panel"><h2>Cómo se interpretan los importes</h2><p><strong>Precio regular:</strong> costo comercial de hoy convertido a PEN y calculado con utilidad, comisiones, mínimo y redondeo. Si baja normalmente, cambia el precio regular sin generar una oferta ficticia.</p><p><strong>Oferta:</strong> campaña Deltron elegible y verificada con importe inferior al regular vigente. La lógica de tolerancia, selección y expiración no cambia.</p><p><strong>Precio final con IGV:</strong> precio neto más impuestos según la configuración fiscal. Solo se presenta como cálculo orientativo en el simulador; el valor final en WooCommerce depende de sus reglas de impuestos.</p></section></div>
    <?php
}

/** Local stored prices; gross figures are explicitly a calculation using verified base tax settings. */
function ccds_full_render_woo_prices($id) {
    if (!$id || !function_exists('wc_get_product')) { echo '—'; return; }
    $p=wc_get_product($id);
    if (!$p || $p->get_meta('_ccds_source',true)!=='deltron') { echo '—'; return; }
    $compatible=$p->get_tax_status('edit')==='taxable' && ccds_api_tax_matches_simulator_policy($p->get_tax_class('edit'));
    $settings=get_option('ccds_commercial_settings',array());
    $igv=(float)($settings['igv']??0);
    foreach (array('Regular'=>$p->get_regular_price('edit'),'Oferta'=>$p->get_sale_price('edit')) as $label=>$price) {
        if ($price==='' || !is_numeric($price)) continue;
        echo '<div><strong>'.esc_html($label).'</strong>: '.esc_html($compatible?'S/ '.number_format_i18n((float)$price,2).' sin IGV':number_format_i18n((float)$price,2).' (guardado, fiscalidad por verificar)');
        if ($compatible) {
            $tax=round((float)$price*$igv/100,2);
            echo '<br><small>IGV '.esc_html(number_format_i18n($igv,2)).'%: S/ '.esc_html(number_format_i18n($tax,2)).'; con IGV (referencia): S/ '.esc_html(number_format_i18n((float)$price+$tax,2)).'</small>';
        }
        echo '</div>';
    }
    if ($p->get_regular_price('edit')==='' && $p->get_sale_price('edit')==='') echo 'Sin precio guardado';
}
