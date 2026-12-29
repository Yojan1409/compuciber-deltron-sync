# Informe de pruebas y resultados

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

**Entrega:** 1.0.0 / cambio 118. **Evidencia funcional:** 14/12/2026, versión 0.2.56, tienda de pruebas. **Regresión de entrega:** pruebas CLI reproducibles sobre código 1.0.0, sin consumo API ni escritura en una tienda. Las confirmaciones del operador se identifican; no se presentan como auditoría independiente. No se incluyen capturas privadas ni datos de clientes en el repositorio.

## 1. Capturas y automatización diaria

Catálogo #9, 3.269 productos, 14/12 a las 02:33:05 Lima (07:33:05 UTC). Comercial #16, fecha 14/12, 3.263 registros validados. Catálogo anterior #8 y comercial #15. Contador local catálogo 24 h: 1. Pausa desactivada; siguiente descarga 15/12 02:30. Estado completado a las 03:36:40. Ninguna vinculación activa ausente. 154 vínculos; estados del catálogo: 152 borradores, 3.093 pendientes, 22 revisión (20 categorías sin equivalencia, 2 posibles duplicados), 2 actualizados. No se generaliza el resultado a todos los productos sin aprobación.

Action Scheduler: #35408003, catálogo #9/comercial #16, previsto 02:33:46, iniciado 03:07:08, completado 03:07:09; #35408008 previsto 03:07:34, iniciado/completado 03:36:40. Ambas vía WP-Cron. Desfase aproximado 33 min 22 s y 29 min 6 s. Cron sin tráfico no acreditado.

## 2. Recuperación de diez SKU sin duplicados

Los siguientes productos se identificaron en catálogo #9 como `draft_created`, con «Borrador anterior verificado». La vista de lote posterior devolvió los mismos IDs, 10 SKU, 0 candidatos, 0 bloqueados. Estado `review` con mensaje genérico de vínculo pendiente/inconsistente, compatible con borrador sin aprobación; no representa permiso de publicar. El operador confirmó que en WooCommerce cada SKU tiene un único producto y conserva ID. No se creó un lote adicional de otros candidatos ni se hizo otra descarga. Es evidencia de recuperación natural e idempotencia de diez borradores; no equivale a repetir explícitamente la primera importación de los diez SKU históricos originales, cuya lista completa no se conserva.

| SKU Deltron | Woo ID | Resultado |
|---|---:|---|
| MST38104491 | 49752 | Conservado |
| PCTRC7TE9001G | 49753 | Conservado |
| CETLN201002GN | 49754 | Conservado |
| STEPT08K420 | 49756 | Conservado |
| SWV11030192 | 49800 | Conservado |
| SWV11030221 | 49801 | Conservado |
| SW11030133B | 49802 | Conservado |
| MEHPEP64706-B21 | 49803 | Conservado |
| NWHPS2P30A | 49805 | Conservado |
| NWDLDGS121010P | 49807 | Conservado |

Nuevos borradores del corte: #50225 y #50226. #50226 `NWDLDEM431XT`, fecha registrada 02:33, descripción inicial, estado borrador, catálogo oculto, sin precio normal ni oferta, IGV Deltron, gestión de inventario desactivada y sin existencias, no admite reservas. Cantidad visible 1 con gestión desactivada no indica existencia comercial; origen no determinado. Foto y galería visibles posteriormente. No hubo publicación automática.

## 3. Precios, inventario y pedido

Epson `SEPSONT376020`, #49755: USD26,30, TC3,75, costo S/98,63, utilidad S/20, redondeo neto S/119, IGV S/21,42, total S/140,42. Inventario Lima combinada 30 de referencia conservadora − reserva 10 = 20. Vista comercial y valores guardados coincidieron; nueve controles informativos correctos. Copia #13 previa a sincronización 03:07:08 Lima, S/118,63, apta revisión manual; última edición 03:07. No se restauró innecesariamente.

Pedido interno #50233, 16:46, una unidad, invitado, estado En espera, sin pago ni datos personales reales. WooCommerce registró reducción 20→19 y total S/140,42. Al repetir lote de aprobados para captura #16, operador confirmó que no había pendientes y stock permaneció 19; tras cancelar confirmó recuperación 19→20. Idempotencia comercial y conservación de stock después de pedido: comprobadas en este caso. Correo de nuevo pedido registrado por WooCommerce, no prueba correo de fallos Deltron.

Producto propio de control `018116`, ID histórico #41473, HP A98S1LT-ABM: precio 0, oferta vacía, stock 0, clase estándar, descripción 150 palabras, foto principal y tres de galería, última edición 08/12 03:11. El operador confirmó valores intactos tras operaciones de hoy. Comparación posterior al corte y a la repetición sin pendientes, no prueba diferencial exhaustiva de una nueva escritura simultánea. Protección de ajenos también cubierta por pruebas de identidad del código.

## 4. Promociones y garantías

Lenovo `PCLEN12SD009ELS`, ID histórico #49859: normal S/4.693, oferta S/4.329 (sin IGV), total con IGV 5.537,74 y 5.108,22, stock 24, vigencia visible 15/12, fiscalidad IGV Deltron. Política mayor costo por ID, tolerancia 5%, menor campaña elegible. Colas #15 y #16 completadas 1/1; «Escritura y lectura posterior coinciden», última restauración por vencimiento registrada.

| Copia previa | Lima | Normal | Oferta previa |
|---|---|---:|---:|
| #11 | 13/12 16:30:13 | 4692,50 | — |
| #12 | 14/12 00:03:23 | 4692,50 | 4328,75 |
| #14 | 14/12 03:07:09 | 4692,50 | — |
| #15 | 14/12 04:26:49 | 4693,00 | — |

Secuencia coherente con vencimiento, actualización regular y renovación. La política aprobada conserva mayor costo del mismo ID si tolerable y elige menor entre campañas válidas; no es garantía de factura. La evidencia real de cola corresponde a un SKU. Gestión en producción y concurrencia real de pedidos aún no observadas en 1.0.0. Garantías y términos por categoría/excepción documentados y comprobados inicialmente en pruebas históricas; ninguna garantía se presume sin configuración.

## 5. Imágenes y diagnóstico

Progreso observado 135/154, confirmado 148/154 y finalmente 154/154 por operador. Recorrido cuenta omitidos, cambios y sin cambios, no necesariamente descargas. Pruebas históricas de galería principal + cinco, reimportación sin adjuntos duplicados y protección manual. En CLI, pruebas de identidad por URL, hash mismo contenido y bytes distintos aprobadas. Diagnóstico WordPress: 13/13 correctos, incluida prueba matemática S/531. Cuotas locales de 12 ventanas coincidieron con referencias de cuenta observadas; no prueba consumo global.

## 6. Regresión automatizada de esta entrega

Ejecutar `sh tests/run.sh` o PowerShell `tests/run.ps1` con PHP CLI y OpenSSL. El registro adjunto [RESULTADOS_CLI.txt](RESULTADOS_CLI.txt) contiene salida de sintaxis y pruebas ejecutadas. Se prueban respuestas HTTP controladas, validadores, cuotas/mutex, pausa/reanudación, límite de borradores, identidad, impuestos, medios, selección de campañas, propietario/guardado incierto, autorización por instalación y revocación, permisos y nonce, avisos de errores y limitación diaria. El código de pruebas usa dobles de WordPress/transporte/almacenamiento donde corresponde; no se realizan llamadas a Deltron. El resultado automatizado es una prueba realizada y aprobada, no una recepción efectiva de correo ni un ensayo de servidor productivo. Ver [ACEPTACION.md](ACEPTACION.md) para ocho criterios y pendientes de despliegue.


## Addendum 1.0.1 (cambio 119)

Se conservan las pruebas y evidencias anteriores para 1.0.0/0.2.56 sin atribuirlas a una nueva ejecución. La verificación de la extensión administrativa se documenta en [PRUEBAS_1.0.1.md](PRUEBAS_1.0.1.md). Los controles de aceptación de producción siguen vigentes.
