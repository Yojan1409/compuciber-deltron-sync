<?php
/**
 * Equivalencias de categorías Deltron y WooCommerce.
 * Trabaja con el catálogo local, sin consultar la API.
 */

if (!defined('ABSPATH')) {
    exit;
}

function ccds_catalog_local_category_summary($run_id) {
    if (!ccds_catalog_storage_ready()) {
        return array();
    }

    global $wpdb;

    $table = ccds_catalog_items_table();

    $sql = "SELECT
        TRIM(COALESCE(
            NULLIF(JSON_UNQUOTE(
                JSON_EXTRACT(record_json, '$.category_name')
            ), ''),
            NULLIF(JSON_UNQUOTE(
                JSON_EXTRACT(record_json, '$.category_id')
            ), ''),
            ''
        )) AS deltron_category,
        MIN(JSON_UNQUOTE(
            JSON_EXTRACT(record_json, '$.category_id')
        )) AS deltron_code,
        COUNT(*) AS product_count,
        SUM(
            CASE WHEN import_status = 'review'
            THEN 1 ELSE 0 END
        ) AS review_count
    FROM {$table}
    WHERE run_id = %d
      AND JSON_VALID(record_json)
    GROUP BY deltron_category
    ORDER BY review_count DESC,
             product_count DESC,
             deltron_category ASC";

    $result = $wpdb->get_results(
        $wpdb->prepare($sql, absint($run_id)),
        ARRAY_A
    );

    return is_array($result) ? $result : array();
}

function ccds_catalog_category_admin_url($page = 1, $notice = '') {
    $args = array(
        'page' => 'ccds-catalog-manager',
        'ccds_category_manager' => '1',
        'ccds_category_page' => max(1, absint($page)),
    );

    if ($notice !== '') {
        $args['ccds_map_result'] = sanitize_key($notice);
    }

    return add_query_arg(
        $args,
        admin_url('admin.php')
    ) . '#ccds-category-manager';
}

add_action(
    'admin_post_ccds_catalog_category_save',
    'ccds_catalog_category_save'
);

function ccds_catalog_category_save() {
    if (!current_user_can('manage_options')) {
        wp_die('Acceso denegado.', '', array('response' => 403));
    }

    check_admin_referer(
        'ccds_catalog_category_save',
        'ccds_category_nonce'
    );

    $active = ccds_catalog_active_run();
    $run_id = absint($_POST['ccds_run_id'] ?? 0);
    $page = max(1, absint($_POST['ccds_category_page'] ?? 1));

    $category = isset($_POST['ccds_deltron_category'])
        && is_string($_POST['ccds_deltron_category'])
        ? trim(sanitize_text_field(
            wp_unslash($_POST['ccds_deltron_category'])
        ))
        : '';

    $term_id = absint($_POST['ccds_wc_category_id'] ?? 0);
    $status = 'invalid';

    if (
        $active
        && $run_id === (int) $active['id']
        && $active['status'] === 'ready'
        && $category !== ''
        && strlen($category) <= 191
        && taxonomy_exists('product_cat')
    ) {
        $available = ccds_catalog_local_category_summary($run_id);
        $exists = false;

        foreach ($available as $row) {
            if ((string) $row['deltron_category'] === $category) {
                $exists = true;
                break;
            }
        }

        $term = $term_id
            ? get_term($term_id, 'product_cat')
            : null;

        $valid_term = $term_id === 0 || (
            $term
            && !is_wp_error($term)
            && $term->taxonomy === 'product_cat'
        );

        if ($exists && $valid_term) {
            $maps = get_option(
                'ccds_deltron_category_map',
                array()
            );

            $maps = is_array($maps) ? $maps : array();

            if ($term_id === 0) {
                unset($maps[$category]);
                $status = 'removed';
            } else {
                $maps[$category] = $term_id;
                $status = 'saved';
            }

            update_option(
                'ccds_deltron_category_map',
                $maps,
                false
            );
        }
    }

    wp_safe_redirect(
        ccds_catalog_category_admin_url($page, $status)
    );
    exit;
}

/** Save explicitly edited mappings from the current page; validate all before any write. */
add_action('admin_post_ccds_catalog_category_bulk_save','ccds_catalog_category_bulk_save');
function ccds_catalog_category_bulk_save() {
    if (!current_user_can('manage_options')) { wp_die('Acceso denegado.','',array('response'=>403)); }
    check_admin_referer('ccds_catalog_category_bulk_save','ccds_category_bulk_nonce');
    $run_id=absint($_POST['ccds_run_id']??0);
    $page=max(1,absint($_POST['ccds_category_page']??1));
    $raw=$_POST['ccds_category_changes']??'';
    $changes=is_string($raw) && strlen($raw)<=16000 ? json_decode(wp_unslash($raw),true) : null;
    $status='invalid';
    $lock=ccds_catalog_acquire_sync_lock();
    if (!is_wp_error($lock)) {
        try {
            $guard=ccds_catalog_draft_snapshot_guard(ccds_catalog_active_run(),$run_id);
            if (!is_wp_error($guard) && taxonomy_exists('product_cat') && is_array($changes) && count($changes)>=1 && count($changes)<=15) {
                $available=ccds_catalog_local_category_summary($run_id);
                $visible=array_slice($available,($page-1)*15,15);
                $maps=get_option('ccds_deltron_category_map',array());
                $maps=is_array($maps)?$maps:array();
                $next=ccds_catalog_bulk_mapping_plan($changes,$visible,$maps);
                if (!is_wp_error($next)) {
                    update_option('ccds_deltron_category_map',$next,false);
                    if (get_option('ccds_deltron_category_map',array())===$next) { $status='bulk_saved'; }
                }
            }
        } finally { ccds_catalog_release_sync_lock($lock); }
    }
    wp_safe_redirect(ccds_catalog_category_admin_url($page,$status)); exit;
}
function ccds_catalog_bulk_mapping_plan($changes,$visible,$maps) {
    $available=array(); foreach ($visible as $row) { $available[(string)$row['deltron_category']]=true; }
    $seen=array();
    foreach ($changes as $change) {
        $category=$change['category']??null; $old=$change['old']??null; $dest=$change['dest']??null;
        if (!is_string($category) || $category==='' || strlen($category)>191 || !isset($available[$category]) || isset($seen[$category]) || !is_int($old) || $old<0 || !is_int($dest) || $dest<0 || $dest===$old) { return new WP_Error('category','Cambio de categoria no valido.'); }
        $seen[$category]=true;
        if ((int)ccds_deltron_category_mapping_id($category)!==$old) { return new WP_Error('category','La equivalencia cambio; recarga antes de guardar.'); }
        if ($dest) {
            $term=get_term($dest,'product_cat');
            if (!$term || is_wp_error($term) || $term->taxonomy!=='product_cat') { return new WP_Error('category','Destino no valido.'); }
            $maps[$category]=$dest;
        } else { unset($maps[$category]); }
    }
    return $maps;
}

function ccds_catalog_category_manager_render($active_run) {
    if (!current_user_can('manage_options') || !$active_run) {
        return;
    }

    $page = max(
        1,
        absint($_GET['ccds_category_page'] ?? 1)
    );

    $per_page = 15;

    $all_categories = ccds_catalog_local_category_summary(
        (int) $active_run['id']
    );

    $total = count($all_categories);
    $total_pages = max(1, (int) ceil($total / $per_page));
    $page = min($page, $total_pages);

    $categories = array_slice(
        $all_categories,
        ($page - 1) * $per_page,
        $per_page
    );

    $terms = get_terms(array(
        'taxonomy' => 'product_cat',
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC',
    ));

    $terms = is_wp_error($terms) ? array() : $terms;

    $notice = isset($_GET['ccds_map_result'])
        && is_string($_GET['ccds_map_result'])
        ? sanitize_key(wp_unslash($_GET['ccds_map_result']))
        : '';
    ?>

    <section class="ccds-panel" id="ccds-category-manager">
        <div class="ccds-panel-title">
            <div>
                <h2>Equivalencias de categorías</h2>
                <p>
                    Categorías de la captura local
                    #<?php echo (int) $active_run['id']; ?>.
                    Solo se utilizan categorías existentes.
                </p>
            </div>
        </div>

        <?php if ($notice === 'bulk_saved'): ?>
            <div class="notice notice-success inline ccds-operation-feedback" role="status"><p>Equivalencias modificadas guardadas correctamente.</p></div>
        <?php elseif ($notice === 'saved'): ?>
            <div class="notice notice-success inline ccds-operation-feedback" role="status">
                <p>Equivalencia guardada correctamente.</p>
            </div>
        <?php elseif ($notice === 'removed'): ?>
            <div class="notice notice-success inline ccds-operation-feedback" role="status">
                <p>Equivalencia retirada correctamente.</p>
            </div>
        <?php elseif ($notice === 'invalid'): ?>
            <div class="notice notice-error inline ccds-operation-feedback" role="alert">
                <p>No se pudo guardar la equivalencia.</p>
            </div>
        <?php endif; ?>

        <p class="description">
            Se muestran primero las categorías con productos en revisión.
            Guardar una equivalencia no crea ni modifica productos.
        </p>

        <?php if (!$terms): ?>
            <p>No se encontraron categorías WooCommerce.</p>

        <?php elseif (!$categories): ?>
            <p>No hay categorías en esta captura.</p>

        <?php else: ?>
            <div class="ccds-table-scroll">
                <table class="widefat striped ccds-category-table">
                    <thead>
                        <tr>
                            <th>Categoría Deltron</th>
                            <th>Productos</th>
                            <th>En revisión</th>
                            <th>Destino WooCommerce</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $row): ?>
                            <?php
                            $category = (string) $row['deltron_category'];

                            $current = ccds_deltron_category_mapping_id(
                                $category
                            );

                            $form_id = 'ccds-cat-' . md5($category);
                            ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?php echo esc_html(
                                            $category ?: '(sin categoría)'
                                        ); ?>
                                    </strong>

                                    <?php if (!empty($row['deltron_code'])): ?>
                                        <div class="description">
                                            Código:
                                            <?php echo esc_html(
                                                $row['deltron_code']
                                            ); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php echo (int) $row['product_count']; ?>
                                </td>

                                <td>
                                    <?php echo (int) $row['review_count']; ?>
                                </td>

                                <td>
                                    <?php if ($category === ''): ?>
                                        <span class="description">
                                            Requiere revisión de origen
                                        </span>
                                    <?php else: ?>

                                        <form
                                            id="<?php echo esc_attr($form_id); ?>"
                                            class="ccds-ajax-form ccds-category-form"
                                            data-ccds-ajax-mode="settings"
                                            method="post"
                                            action="<?php echo esc_url(
                                                admin_url('admin-post.php')
                                            ); ?>"
                                        >
                                            <input
                                                type="hidden"
                                                name="action"
                                                value="ccds_catalog_category_save"
                                            >

                                            <input
                                                type="hidden"
                                                name="ccds_run_id"
                                                value="<?php echo (int) $active_run['id']; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="ccds_category_page"
                                                value="<?php echo (int) $page; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="ccds_deltron_category"
                                                value="<?php echo esc_attr($category); ?>"
                                            >

                                            <?php wp_nonce_field(
                                                'ccds_catalog_category_save',
                                                'ccds_category_nonce'
                                            ); ?>

                                            <label
                                                class="screen-reader-text"
                                                for="<?php echo esc_attr(
                                                    $form_id . '-term'
                                                ); ?>"
                                            >
                                                Categoría WooCommerce para
                                                <?php echo esc_html($category); ?>
                                            </label>

                                            <select
                                                id="<?php echo esc_attr(
                                                    $form_id . '-term'
                                                ); ?>"
                                                name="ccds_wc_category_id"
                                            >
                                                <option value="0">
                                                    Sin equivalencia
                                                </option>

                                                <?php foreach ($terms as $term): ?>
                                                    <option
                                                        value="<?php echo (int) $term->term_id; ?>"
                                                        <?php selected(
                                                            $current,
                                                            (int) $term->term_id
                                                        ); ?>
                                                    >
                                                        <?php echo esc_html(
                                                            $term->name
                                                            . ' (ID '
                                                            . $term->term_id
                                                            . ')'
                                                        ); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button
                                                class="button button-secondary"
                                                type="submit"
                                            >
                                                Guardar
                                            </button>
                                        </form>

                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <form id="ccds-category-bulk-form" class="ccds-ajax-form" data-ccds-ajax-mode="settings" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ccds_catalog_category_bulk_save">
                <input type="hidden" name="ccds_run_id" value="<?php echo (int)$active_run['id']; ?>">
                <input type="hidden" name="ccds_category_page" value="<?php echo (int)$page; ?>">
                <?php wp_nonce_field('ccds_catalog_category_bulk_save','ccds_category_bulk_nonce'); ?>
                <p class="description">Guarda solamente los selectores que hayas cambiado en esta página. Sin JavaScript, utiliza Guardar en cada fila.</p>
                <button class="button button-primary" type="submit">Guardar cambios de esta página</button>
                <noscript><style>#ccds-category-bulk-form button[type=submit]{display:none}</style></noscript>
            </form>
            <?php if ($total_pages > 1): ?>
                <div class="ccds-pagination">
                    <?php if ($page > 1): ?>
                        <a
                            class="button"
                            href="<?php echo esc_url(
                                ccds_catalog_category_admin_url($page - 1)
                            ); ?>"
                        >
                            Anterior
                        </a>
                    <?php endif; ?>

                    <span>
                        Página <?php echo (int) $page; ?>
                        de <?php echo (int) $total_pages; ?>
                        · <?php echo (int) $total; ?> categorías
                    </span>

                    <?php if ($page < $total_pages): ?>
                        <a
                            class="button"
                            href="<?php echo esc_url(
                                ccds_catalog_category_admin_url($page + 1)
                            ); ?>"
                        >
                            Siguiente
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <p>
            <a
                class="button"
                href="<?php echo esc_url(
                    add_query_arg(
                        'page',
                        'ccds-catalog-manager',
                        admin_url('admin.php')
                    )
                ); ?>"
            >
                Volver a Catálogo y lotes
            </a>
        </p>
    </section>
    <?php
}