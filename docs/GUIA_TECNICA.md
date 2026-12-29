# Guía técnica del plugin

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

## Diseño y límites

Aplicación WordPress modular en PHP con APIs de WordPress y WooCommerce. No servicio externo ni dependencia de una plataforma SaaS. Los módulos comerciales están separados de las pantallas; las lecturas/validadores no autorizan escrituras. Las credenciales y respuestas se procesan en servidor. Interfaz administrativa con CSS/JS específicos del plugin y formularios tradicionales como respaldo; no se reenvían automáticamente operaciones remotas o destructivas ante errores AJAX. La instalación utiliza las tablas del blog actual. No modifica configuración de red, servidor o de otras webs. No crea pedidos en Deltron ni escribe en su API. No depende de un dominio de pruebas.

## Arquitectura

| Capa | Responsabilidad |
|---|---|
| Archivo principal | Registro de menú, carga de componentes, estilos y scripts, integración WordPress. |
| `includes/api` | Transporte HTTPS, token cifrado, cuotas, validación y persistencia comercial, consultas puntuales y promociones. |
| `includes/catalog` | Capturas de catálogo, importación de borradores, identidad, vínculos, imágenes, disponibilidad, fiscalidad de borradores, inventario combinado. |
| `includes/pricing` | Cálculo, reglas y resolución de margen, revisión y aprobación de precio, reconciliación/propiedad/ciclo de ofertas, escritor protegido. |
| `includes/history` | Copias de precios, comparaciones y restauración manual. |
| `includes/scheduler` | Descargas diarias, reintentos y checkpoints, procesamiento, borradores, recuperación, alertas. |
| `includes/admin` | Panel, configuración, herramientas, operaciones y diagnóstico. |
| `assets` | Presentación de administración, controlador de formularios, identidad y explorador. |
| `tests` | Regresión CLI reproducible sin credenciales ni llamadas reales. |

El [índice de código](INDICE_CODIGO.md) identifica los módulos y funciones de la entrega. El [esquema SQL](ESQUEMA_SQL.md) documenta los DDL del código. Véanse [API](INTEGRACION_API.md), [almacenamiento](BASE_DE_DATOS.md), [reglas](REGLAS_COMERCIALES.md) y [cron](AUTOMATIZACION_CRON.md) para los contratos.

## Flujo y controles de escritura

1. Auth guarda secreto cifrado y reutiliza token, guard reserva cuota y mutex antes de llamada. Descarga valida HTTP y JSON, conteo/identidad/paginación, guarda una captura; el catálogo previo continúa si falla. `ccds_start_day_validate_payload` verifica fecha, SKU, tipos y estructura comercial. No confundir un ensayo con captura activa.
2. Catálogo y comercial se unen por SKU exacto. `ccds_inspect_product_identity`, registro y lookup verifican origen, identidad y colisiones. `ccds_catalog_create_drafts_locked` solo prepara candidatos; título y descripciones al crear, taxonomías aprobadas, visibilidad oculta, sin precio y sin existencias. No publica por su cuenta. Reutiliza borradores vinculados de capturas anteriores. La clase fiscal se asigna solo bajo condiciones compatibles; las fotos se procesan aparte.
3. `ccds_catalog_daily_sync_guard` comprueba vigencia/fecha y coherencia de capturas. `ccds_catalog_sync_linked_row` usa identidad aprobada, protecciones manuales, reglas comerciales, umbral y snapshot previo. `ccds_catalog_claim_daily_stock` impide reposición repetida del mismo corte. Si se vende durante el día, WooCommerce reduce inventario; no se vuelve a aplicar la cantidad de ese corte. Precio e inventario son independientes. La actualización de precio no cambia nombre, descripción ni medios; imágenes tienen su propio flujo autorizado.
4. `ccds_calculate_price_preview` es cálculo puro; `ccds_resolve_product_margin` obtiene la regla específica. `ccds_review_price_change` protege cambios inusuales. `ccds_capture_price_snapshot` guarda copia antes de escribir; restauración exige capacidad, nonce, vínculo y comprobación fiscal. Las copias de prueba no autorizan rollback.
5. Medios: `media-import.php` valida host, HTTPS, MIME y dimensiones (hasta 25 millones de píxeles), descarta placeholder y deduplica por URL/contenido SHA-256. Si cambia contenido válido se crea/reutiliza adjunto adecuado, sin eliminar automáticamente los anteriores o fotos manuales. `media-batch.php` mantiene cursor, límites y estado de reanudación. No asumir que cada candidato descargó una imagen.
6. Ofertas: `ccds_promo_installation_id` deriva fingerprint de home, site y blog. `ccds_promo_admin_enabled` valida grant v2 con usuario y fecha. `ccds_promo_live_execution_available` aplica veto de servidor y autorización. El handler `ccds_offer_test_access_save` conserva identificador legado pero ahora autoriza cualquier instalación; exige manage_options, nonce y confirmación. La cola respeta autorización de descubrimiento/SKU prioritarios y estado del worker, no basta con poseer el SKU.
7. `ccds_cheapest_run` concilia captura y campañas, listado, precio puntual y detalle por ID, comprueba reglas/stock, calcula regular y oferta. `ccds_cheapest_campaign` elige costo mínimo elegible tras conciliación conservadora. `ccds_cheapest_price_fields` protege propiedad, variación y vigencia. `ccds_cheapest_commit` usa lock, relectura, fiscalidad, fingerprint, copia previa, diario, guardado Woo y verificación posterior. No modifica inventario en una escritura de oferta. `ccds_cheapest_expire` retira ofertas propias verificadas; los casos no verificables quedan retenidos. El plugin protege oferta manual, no inventa descuentos. La vigencia no supera el corte diario; no confirma precio facturado por el proveedor.
8. El mutex de transporte y `GET_LOCK` por base/prefijo evitan concurrencia entre operaciones del plugin. Checkpoints permiten reanudar; un diario de escritura incierta evita reintentos ciegos. No son transacciones distribuidas con pedidos, terceros o Deltron. Las reservas/consumo de stock remoto no se gestionan. La recuperación y alertas funcionan con hooks WordPress y requieren cron/SMTP efectivos. Ver informe para alcance de validación.

## Compatibilidad y cambios de la entrega

Se conserva el nombre de carpeta y rutas, tablas, metadatos, hooks, opciones comerciales y cursores. Se elimina la migración condicionada al dominio de ensayo; no altera la política comercial ya guardada. La autorización nueva es independiente y desactivada hasta confirmación local. El veto legado se conserva; no hay bypass por nombre de dominio o WP_ENVIRONMENT_TYPE. Los IDs legados con `pilot` o `test_access` se mantienen para evitar romper eventos/formularios. Los mensajes visibles se ajustaron al alcance actual. No se reestructuró el motor comercial, ni se subieron credenciales, datos privados o historial Git ficticio. Para desplegar, seguir instalación y pruebas de aceptación.
