# Definición de tablas (referencia del código)

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Extracto de sentencias `CREATE TABLE` de la versión entregada. Variables de tabla y colación se resuelven en WordPress; no ejecutar literalmente. Los índices y versiones de esquema son administrados por dbDelta.

## `includes/api/request-guard.php`

```sql
CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        endpoint varchar(40) NOT NULL,
        requested_at datetime NOT NULL,
        http_code smallint(5) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY endpoint_time (endpoint,requested_at)
    ) $charset;
```

## `includes/api/start-day-store.php`

```sql
CREATE TABLE $runs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        status varchar(20) NOT NULL DEFAULT 'staging',
        source_date varchar(100) NOT NULL DEFAULT '',
        item_count int(10) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        completed_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY status_created (status,created_at)
    ) $collate;
```

## `includes/api/start-day-store.php`

```sql
CREATE TABLE $items (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        run_id bigint(20) unsigned NOT NULL,
        deltron_sku varchar(191) NOT NULL,
        record_json longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY run_sku (run_id,deltron_sku),
        KEY run_id (run_id,id)
    ) $collate;
```

## `includes/catalog/catalog-store.php`

```sql
CREATE TABLE $runs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        mode varchar(15) NOT NULL DEFAULT 'complete',
        status varchar(20) NOT NULL DEFAULT 'collecting',
        declared_count int(10) unsigned NOT NULL DEFAULT 0,
        received_count int(10) unsigned NOT NULL DEFAULT 0,
        next_offset int(10) unsigned NOT NULL DEFAULT 0,
        error_code varchar(80) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        completed_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY status_created (status,created_at)
    ) $collate;
```

## `includes/catalog/catalog-store.php`

```sql
CREATE TABLE $items (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        run_id bigint(20) unsigned NOT NULL,
        deltron_sku varchar(191) NOT NULL,
        record_json longtext NOT NULL,
        import_status varchar(24) NOT NULL DEFAULT 'pending',
        wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
        last_note varchar(191) NOT NULL DEFAULT '',


        last_daily_run_id bigint(20) unsigned NOT NULL DEFAULT 0,

        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY run_sku (run_id,deltron_sku),
        KEY run_id (run_id,id),
        KEY run_status (run_id,import_status)
    ) $collate;
```

## `includes/catalog/link-registry.php`

```sql
CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        wc_product_id bigint(20) unsigned NOT NULL,
        deltron_sku varchar(191) NOT NULL,
        link_status varchar(20) NOT NULL DEFAULT 'pending',
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY wc_product_id (wc_product_id),
        UNIQUE KEY deltron_sku (deltron_sku)
    ) $charset_collate;
```

## `includes/history/snapshots.php`

```sql
CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        wc_product_id bigint(20) unsigned NOT NULL,
        snapshot_type varchar(20) NOT NULL,
        deltron_sku varchar(191) NOT NULL DEFAULT '',
        snapshot_json longtext NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY product_history (wc_product_id,id)
    ) $collate;
```


## Tabla aditiva 1.1.0

```sql
CREATE TABLE {prefix}ccds_full_results (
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
    ) {collate};
```
