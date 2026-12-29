# Matriz de aceptación — versión 1.0.0 (cambio 118)

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Base: «Especificación técnica del plugin CompuCiber – Deltron Sync», 20/11/2026, y «Resumen para el cliente», 21/11/2026. Política comercial complementaria acordada por CompuCiber el 13/12. Los resultados de operación se obtuvieron en la versión 0.2.56 el 14/12/2026; la versión de entrega incorpora la generalización de autorización y sus pruebas de regresión. No se atribuyen a la versión nueva ejecuciones de servidor que ocurrieron antes de instalarla.

## Trazabilidad de los 13 apartados técnicos

| Apartado | Implementación y evidencia | Estado |
|---|---|---|
| 1. Objetivo y alcance | Importación de fichas en borrador, publicación manual, actualización de aprobados, identidad, ofertas bajo autorización. Solo lectura Deltron. | Implementado; evidencia en tienda de pruebas. |
| 2. API y autenticación | Token reutilizable, renovación controlada, cifrado, IP detectada. | Autenticación real en prueba; regresión CLI aprobada. |
| 3. Endpoints | Ocho rutas de la especificación, cuotas y uso en integración. | Implementado; parámetros puntuales dependen de la cuenta. |
| 4. Mapeo | SKU interno, descripción, imágenes, categoría, marca, precio/stock y ofertas conciliadas. | Implementado; reglas conservadoras; significado de costo facturado y zona de vigencia pendientes de confirmación del proveedor. |
| 5. Sincronización | Capturas, lotes, idempotencia, pausa, ausencia/antigüedad, imágenes, cron. | Comprobación funcional y automatizada; cron sin tráfico pendiente del servidor. |
| 6. Moneda y fiscalidad | USD/PEN, utilidad configurable, redondeo, IGV y mínimo; sin doble IGV. | Comprobado en Epson y pedido de ensayo. |
| 7. Seguridad, hosting y coexistencia | Capacidades, nonces, cifrado, TLS, prefijo local, bloqueo, respaldo. | Regresión automatizada; IPv4/recursos de destino pendientes del administrador. |
| 8. Errores y cuotas | HTTP 401/403/404/422/429/500, timeout, JSON incorrecto, reintentos y cooldown. | Pruebas automatizadas aprobadas; no se provocaron fallos del proveedor. |
| 9. Panel | Estado, configuración, operaciones, monitor, pausa, diagnóstico y restauración. | Panel revisado en prueba. |
| 10. Pruebas | Ocho criterios detallados abajo. | Informe y evidencias de alcance delimitado. |
| 11. Entregables | ZIP y fuente, manual, esquema/mapeo, cron, pruebas, rollback, versión y mantenimiento. | Incluidos en el paquete. |
| 12. Pendientes previos | Datos reales, reglas y límites observados; no incluir secretos. | Reglas comerciales aprobadas; verificar plan, IP, cuotas vigentes y cron del destino. |
| 13. Fuente y límites | API v1.0.0 y documento técnico; no extrapolar garantía del proveedor. | Documentado. |

## Ocho criterios de prueba (§10)

| Criterio | Evidencia y resultado |
|---|---|
| 1. Autenticación desde IP autorizada y 403 | Autenticación real registrada anteriormente, token vigente 14/12; prueba automatizada de 403 controla permisos y no renueva ni repite. No se cambió IP para provocar 403 real. |
| 2. Importar 10 SKU y repetir sin duplicados | Diez borradores recuperados en captura #9 con «Borrador anterior verificado» y los mismos IDs; análisis 10/10, cero candidatos/bloqueados, usuario confirmó un producto por SKU. No se forzó segunda importación explícita del lote original: se acredita idempotencia por recuperación natural del conjunto de control. |
| 3. Actualizar stock/precio sin tocar ajenos | Epson: regular 118,63 → 119; stock 20 guardado, copia #13, pedido 20→19→19→20. Producto propio 41473 confirmado intacto después de operaciones de revisión/repetición sin pendientes; última edición anterior al corte. No hay comparación de todos sus campos inmediatamente antes de una escritura activa del ciclo #16. |
| 4. Imágenes una vez y actualizar cuando cambien | Importación y deduplicación de galería documentadas; recorrido automático 154/154 confirmado; prueba automatizada SHA-256 misma URL / bytes diferentes aprobada. No se indujo cambio de bytes en Deltron real. |
| 5. 401, 429, timeout, 500, respuesta incompleta, corte a mitad de lote | Regresión CLI de transporte/validación, reintento, cuotas y recuperación de cola; interrupción controlada entre lotes, pausa/reanudación. Aprobadas en entorno de pruebas automatizadas. |
| 6. USD/PEN e impuestos | Epson 26,30 USD, TC 3,75, margen S/20, redondeo neto 119, IGV 21,42, total 140,42; pedido #50233 mismo total. Diagnóstico matemático 531. |
| 7. DNS, Hostinger y otras webs intactas | Las operaciones de este ciclo no requirieron cambios de DNS ni configuración de hosting. No se efectuó auditoría de otras webs/servidor. |
| 8. Cron sin tráfico y no concurrencia | Acción #35408003 y #35408008 completadas vía WP-Cron; bloqueos y recuperación en pruebas automatizadas. Sin tráfico y concurrencia del servidor real pendientes de comprobación en reunión. |

## Trazabilidad del resumen cliente

| Apartado | Evidencia |
|---|---|
| 1. Función | Importación, cálculo, sincronización diaria, promociones autorizables, protección de ajenos; casos Epson, Lenovo y diez borradores. |
| 2. Día a día | Descarga 02:33, procesamiento completado 03:36; nuevos borradores ocultos, no se borran ausentes, datos referenciales y alertas configurables. |
| 3. Control | Panel, reglas, umbral y respaldo #13; restauración manual acreditada históricamente. |
| 4. Exclusiones | No compras Deltron, no borrado autónomo, no cambio de hosting/DNS, no promesa de tiempo real; secretos ingresados por propietario. |
| 5. Preparación | Reglas y cuotas configuradas; respaldo y acceso de destino a verificar en despliegue. |
| 6. Entrega | ZIP/código, prueba de productos, manual, informe, rollback incluidos; instalación final corresponde al administrador de la tienda. |

## Cierre de despliegue

La entrega habilita la funcionalidad de ofertas en cualquier instalación autorizada. Antes de uso en producción confirmar backup, credenciales/IPv4, cuotas y fiscalidad, cron sin tráfico, recepción efectiva de avisos y funcionamiento de la nueva autorización en WordPress. Se recomienda verificar primer corte natural con un SKU promocional y producto ajeno de control; la coexistencia con pedidos reales y otros escritores no está certificada por las pruebas CLI. La política aprobada no equivale a confirmación de facturación por Deltron. No se requiere provocar fallos reales ni agotar cuotas. La matriz no declara aceptación integral del servidor sin esa evidencia.


### Alcance aprobado para modo integral

Pruebas nuevas: carga de catálogo completo sin mapeo manual, no duplicación por SKU, foto indispensable y recuperación, importación de marca/categoría, actualización diaria contenido/precio/stock, descenso regular sin oferta ficticia, histórico, pausa/ventana, no modificación ajena y cron sin tráfico. Validar en staging y registrar resultados; no se consideran aprobadas por el solo ZIP.
