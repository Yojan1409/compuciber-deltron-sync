# Esquema de almacenamiento y mapeo de campos

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Todas las tablas usan `$wpdb->prefix` del blog actual. `dbDelta` se ejecuta en administración autorizada. La versión 1.0.0 no cambia esquemas ni elimina registros. No borrar tablas al actualizar. La fuente canónica del DDL son los módulos indicados; abajo se describen las relaciones y se adjunta el DDL literal extraído del código en [ESQUEMA_SQL.md](ESQUEMA_SQL.md).

| Tabla | Función y relaciones |
|---|---|
| `ccds_catalog_runs` | Captura de catálogo, modo/estado, conteos, offset, error, fecha. `id` identifica la versión. |
| `ccds_catalog_items` | `run_id` → catálogo; SKU único por captura; JSON, estado, Woo ID, nota, último corte comercial procesado. |
| `ccds_start_day_runs` | Captura comercial, fecha de proveedor y estado; `id` de versión. |
| `ccds_start_day_items` | `run_id` → comercial, `deltron_sku`, JSON. Índice único compuesto. |
| `ccds_deltron_links` | Registro central, cada SKU Deltron y Woo ID únicos; pendiente/activo, fecha de creación/actualización. |
| `ccds_api_usage` | Endpoint, fecha UTC y HTTP de intento, índice de ventana; no incluye token o cuerpo. |
| `ccds_full_results` | Registro integral por SKU/captura, antes y después, estado, motivo, cambios y cola de galería. |
| `ccds_price_history` | Woo ID, SKU, tipo de copia, JSON previo, fecha; índice por producto. |

Relaciones lógicas (sin imponer claves foráneas): catálogo y comercial se cruzan por SKU verificado, registro de vínculo resuelve ID WooCommerce, historial se relaciona con dicho ID y SKU. Estados del catálogo `pending`, `draft_created`, `review`, `updated` y notas operativas; estado del proveedor no es aprobación. No borrar productos por ausencia.

| Origen API | Destino y control |
|---|---|
| `sku` | SKU Woo cuando no colisiona, meta `_ccds_deltron_sku`, registro central; `_ccds_source=deltron`; comprobar triple identidad. |
| `name` | Título Woo, solo creación; normalización. |
| `description_large` / `description_small` | Descripciones iniciales sanitizadas, conservar ediciones posteriores. |
| `category_name` / `brand_name` | Equivalencias aprobadas a `product_cat` y `product_brand` si existe. |
| `images.image_listado` / `images.images_carrusel` | Foto principal y hasta cinco adicionales en medios WordPress; URL permitida, SHA-256 y metadatos de atribución. |
| `price` / `price_promo` | Costo USD neto; cálculo configurado; precio regular y oferta solo con controles. |
| `stock.almacenes` | Stock referencial por `almacen_id`, `cantidad`, `hay_mas`; combinar/retener según política. |
| `promociones` y detalle | Conciliación por ID, propiedad de oferta, vencimiento y respaldo; no crea compras. |

## Opciones y metadatos relevantes

`ccds_deltron_credentials` cifra las claves; token y diagnósticos se conservan server-side. `ccds_commercial_settings` (cambio, margen, IGV, comisiones, mínimo, redondeo), `ccds_live_stock_policy`, `ccds_live_price_threshold`, `ccds_sync_paused`, `ccds_auto_catalog_enabled`, `ccds_auto_sync_enabled`, `ccds_live_price_updates`, `ccds_availability_policy`, `ccds_auto_alerts_enabled`, `ccds_category_terms_v1`, `ccds_promo_cost_policy_v1`, `ccds_promo_admin_grant_v2`, `ccds_cheapest_auto_skus`, `ccds_cheapest_auto_discover`, `ccds_cheapest_queue`. Las opciones de esquema, cursor, último resultado, reintento y cooldown son internas: no editar a mano. Los nombres legados de hooks y diarios se conservan.

Meta de producto: `_ccds_source`, `_ccds_deltron_sku`, `_ccds_keep_manual_price`, `_ccds_keep_manual_stock`, protección de medios, `_ccds_stock_source_date`, `_ccds_offer_ownership_v1`, `_ccds_previous_promo_v1`, `_ccds_terms_override_v1`. Meta de adjunto: `_ccds_source_image_url`, `_ccds_source_image_sha256`, `_ccds_image_verified_run`. Diario `ccds_promo_pilot_pending_<ID>` registra escritura incierta; no borrar hasta revisar respaldo y valores. No compartir volcados de base ni snapshots comerciales privados fuera del equipo autorizado.
