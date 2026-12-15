<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Nombre de la tabla del registro de Deltron.
 */
function ccds_link_registry_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'ccds_deltron_links';
}

/**
 * Comprobar que la tabla existe.
 */
function ccds_link_registry_table_exists() {
    global $wpdb;

    $table = ccds_link_registry_table_name();

    $found = $wpdb->get_var(
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table)
        )
    );

    return $found === $table;
}

/**
 * Instalar o actualizar la estructura del registro.
 *
 * Se ejecuta solo desde administracion.
 */
function ccds_maybe_install_link_registry() {

    if (!current_user_can('manage_options')) {
        return;
    }

    $version = get_option(
        'ccds_link_registry_schema_version'
    );

    if (
        $version === '1.0.0' &&
        ccds_link_registry_table_exists()
    ) {
        return;
    }

    global $wpdb;

    $table = ccds_link_registry_table_name();
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        wc_product_id bigint(20) unsigned NOT NULL,
        deltron_sku varchar(191) NOT NULL,
        link_status varchar(20) NOT NULL DEFAULT 'pending',
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY wc_product_id (wc_product_id),
        UNIQUE KEY deltron_sku (deltron_sku)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta($sql);

    // Registrar la version solo si existe la tabla.
    if (ccds_link_registry_table_exists()) {
        update_option(
            'ccds_link_registry_schema_version',
            '1.0.0',
            false
        );
    }
}

add_action(
    'admin_init',
    'ccds_maybe_install_link_registry'
);

/**
 * Obtener el estado del registro.
 *
 * Solo lectura: no modifica productos.
 */
function ccds_get_link_registry_status() {

    global $wpdb;

    if (!ccds_link_registry_table_exists()) {
        return array(
            'ready' => false,
            'total' => 0
        );
    }

    $table = ccds_link_registry_table_name();

    $total = $wpdb->get_var(
        "SELECT COUNT(*) FROM $table"
    );

    if ($total === null) {
        return array(
            'ready' => false,
            'total' => 0
        );
    }

    return array(
        'ready' => true,
        'total' => (int) $total
    );
}

/**
 * Auditar las restricciones de unicidad
 * del registro de vinculaciones.
 *
 * Solo lectura: no crea ni modifica indices.
 */
function ccds_check_registry_unique_keys() {

    global $wpdb;

    $result = array(
        'checked' => false,
        'product_unique' => false,
        'sku_unique' => false
    );

    if (!ccds_link_registry_table_exists()) {
        return $result;
    }

    $table = str_replace(
        '`',
        '``',
        ccds_link_registry_table_name()
    );

    $indexes = $wpdb->get_results(
        "SHOW INDEX FROM `{$table}`",
        ARRAY_A
    );

    if (
        !is_array($indexes) ||
        $wpdb->last_error !== ''
    ) {
        return $result;
    }

    $result['checked'] = true;
    $unique_indexes = array();

    foreach ($indexes as $index) {

        if (
            !isset(
                $index['Key_name'],
                $index['Non_unique'],
                $index['Seq_in_index'],
                $index['Column_name']
            )
        ) {
            continue;
        }

        if ((int) $index['Non_unique'] !== 0) {
            continue;
        }

        $key = (string) $index['Key_name'];
        $position = (int) $index['Seq_in_index'];

        $unique_indexes[$key][$position] =
            (string) $index['Column_name'];
    }

    foreach ($unique_indexes as $columns) {

        if (count($columns) !== 1) {
            continue;
        }

        $column = reset($columns);

        if ($column === 'wc_product_id') {
            $result['product_unique'] = true;
        }

        if ($column === 'deltron_sku') {
            $result['sku_unique'] = true;
        }
    }

    return $result;
}