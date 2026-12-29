# Historial de versiones
 
## 1.1.1 — Cambio 121 (2026-12-29)

- Se corrige la distribución de títulos y textos de las tarjetas de Precios y promociones, sin alterar sus destinos.
- Monitor de Automatización integral con actualización local cada 15 segundos, controles de lectura manual/pausa visual, porcentaje y último evento registrado. No envía solicitudes a Deltron ni modifica productos. Pestañas ocultas suspenden la lectura; ante fallos se conserva la última lectura y se reintenta con espera.
- Sin cambios del motor, programación, cuotas, reglas comerciales, opciones o estructura de tablas. Validación de integración y rendimiento masivo pendiente; no se elimina la protección de fecha comercial.

## 1.1.0 — Cambio 120

- Modo integral optativo: importación sin máximo diario de candidatos, publicación con imagen y valores válidos, categorías y marcas automáticas.
- Actualización de contenido, imágenes, precio regular e inventario desde capturas vigentes, con registro central y controles fiscales; mantiene propiedad y vigencia de ofertas, utilidad y reserva de stock.
- Horarios Lima, ventana de procesamiento, recuperación entre capturas y bloqueo compartido con procesos clásicos.
- Historial persistente por SKU/ciclo con valor anterior y posterior, estados, motivo, filtros, métricas de publicados y retenciones.
- Navegación contextual, centro de precios/promociones, etiquetas USD sin IGV y PEN neto/IGV de referencia; ampliación del manual integrado.
- Conserva todas las pantallas y tablas anteriores. Modo clásico por defecto tras actualizar. Pruebas de integración masiva y cron pendientes en instalación real.


El historial registra versiones conservadas y etapas reconstruidas a partir de registros de desarrollo; los intervalos no simulan commits ni fechas faltantes. Los estados «piloto» y «producción bloqueada» de versiones previas son históricos y no describen las versiones 1.0.x.

## 1.0.1 — Cambio 119 (2026-12-15)

- Centro de ayuda y documentación accesible desde Herramientas: 13 etapas de puesta en marcha, 82 fichas del manual y 174 preguntas frecuentes basadas en el código, especificación y reglas comerciales.
- Búsqueda local por conceptos, variantes y sin tildes; filtro por categoría, desplegables, diez artículos por página, estado sin resultados y enlaces internos a pantallas con rutas detalladas.
- Indicaciones sobre instalación en varias webs, cuotas, compatibilidad fiscal, discrepancias promocionales, stock, imágenes, procesamiento, errores, recuperación y cron.
- Módulo solo administrativo con capacidad de administrador, contenido local escapado y recursos propios. No añade endpoints, opciones, tablas, tareas, consultas a Deltron ni escrituras sobre WooCommerce. No cambia motores de 1.0.0 ni sus autorizaciones.
- Pruebas JS y comprobaciones estáticas específicas; prueba PHP de render incluida para ejecución en un entorno PHP. Ver informe de alcance y pendientes de validación de esta versión.

## 1.0.0 — Cambio 118 (2026-12-14)

- Autorización de ofertas por administrador en cualquier instalación compatible, vinculada al sitio y blog; desactivada por defecto y con confirmación nueva al actualizar. Revocación y veto de servidor conservados. No se depende de dominio de pruebas.
- Se elimina la migración automática condicionada a un dominio; se preservan valores comerciales guardados y las políticas acordadas son configurables en cualquier sitio.
- Conservación de reglas de conciliación por ID, elección de campañas válidas, propiedad, inventario, márgenes, respaldo, cola y reanudación. Sin modificación de esquemas ni escrituras remotas.
- Actualización de mensajes de promociones, regresión de autorización, permisos, nonce, revocación, errores de transporte y avisos; protección CLI de scripts de prueba.
- Documentación de instalación, manual, arquitectura, almacenamiento, API, reglas, cron, aceptación, pruebas, rollback y mantenimiento; limpieza de guías temporales, exclusión de secretos y repositorio preparado.
- Evidencia funcional 0.2.56 y resultados CLI de 1.0.0 diferenciados; ver documentación de aceptación para comprobaciones de despliegue aún pendientes.

## 0.2.56 — Cambio 117 (2026-12-13)

- Cola automática ampliada a todos los candidatos locales elegibles, con prioridades opcionales.
- Índice global de campañas validado y reutilizado durante una hora por captura; alternativa filtrada por SKU ante estructura global inválida.
- Espera por cuota y reanudación del SKU pendiente; monitor de captura anterior.
- Conserva entorno aislado, controles comerciales y cinco campañas por SKU; aceptación de producción pendiente.

## 0.2.55 — Cambio 116 (2026-12-13)

- Política compartida de stock combinado de Lima con reserva total, límites inferiores conservadores y cobertura de promoción por almacén.
- Migración única de la instalación de pruebas; no modifica autorizaciones ni otras webs.
- Precios normal y rebajado basados en costos vigentes, no ofertas históricas; redondeo neto hacia arriba.
- Compra individual con regalo gratuito verificable; se excluyen cantidades y combos no acreditados.
- Explorador combinado, unificación de política de inventario, resumen de campañas y ajustes de presentación.
- Pruebas de regresión y guía de aceptación; producción de ofertas sigue pendiente.

## 0.2.54 — Cambio 115 (2026-12-13)

- Autorización administrativa del piloto limitada a la instalación de pruebas autorizada, desactivada por defecto, con permisos y nonce, sin cambios del hosting.
- Conservación del bloqueo explícito de servidor, permisos y controles comerciales.
- Prueba local adicional de autorización, revocación y aislamiento por sitio.

## 0.2.53 — Cambio 114 (2026-12-13)

- Política configurable por ID: mayor costo provisional o retención estricta; límite inicial 5%.
- Motor compara costos por campaña y exige explicación numérica del promocional general.
- Explorador muestra referencia, filtra por ella y reconoce indicios 3+1.
- Descubrimiento opcional de candidatos publicados y vinculados en piloto de hasta diez SKU, sin habilitar producción.
- Pruebas de política, permisos, descubrimiento y regresión.

## 0.2.52 — Cambio 113 (2026-12-13)

- Explorador local del catálogo completo, filtros combinados, paginación y stock por almacén sin sumar.
- Detalle de hasta cinco campañas por operación secuencial, caché informativa y cuotas existentes.
- Diagnóstico numérico independiente de elegibilidad, textos de estado corregidos y filtros de tablas de solo lectura.
- Se conservan reglas de piloto, almacén y automatizaciones; producción de ofertas sigue bloqueada.
- Pruebas CLI y matriz de auditoría dirigidas.

## 0.2.51 — Cambio 112 (2026-12-13)

- Borradores automáticos reanudables en tandas de 10, límite diario configurable hasta 500.
- Imágenes de vinculados publicados, revisión de bytes por SHA-256, reconciliación segura de galería y continuidad.
- Recuperación de trabajos al reanudar, monitor central y correo de error optativo.
- Cola piloto de hasta 10 SKU autorizados, cuotas y separación de 20 minutos. Producción cerrada.
- Pruebas CLI específicas y guía de aceptación integral.

## 0.2.50 — Cambio 111 (2026-12-13)

- Piloto aislado de selección entre hasta cinco campañas, comparación con regular y actualización de ambos precios de WooCommerce.
- Referencia histórica ante una rebaja adicional, preservación de base comercial, retirada y restauración por vencimiento.
- Piloto diario optativo de un SKU, con cuotas y protecciones existentes.
- Términos y garantías por categoría y excepción por producto, sin reescribir descripción original.
- Prueba CLI adicional y documentación de límites. No habilita ofertas masivas en producción.


## 0.2.49 — Cambio 110: referencia diaria y piloto aislado

- Selección preliminar a partir de inicio-día vigente y catálogo; ninguna selección por mínimo ni ajuste artificial de diferencias.
- Ruta manual de un SKU, con lista, detalle y precio puntual, controles comerciales, copia, marca de ejecución incierta, escritura y lectura posterior. Solo habilitable en staging/local/desarrollo con constante explícita.
- Retirada manual de oferta propia intacta y limpieza de marca tras vencimiento nativo; sincronización regular retenida mientras exista marca de propiedad o escritura incierta.
- Formulario de piloto con procesamiento sin recarga y respaldo GET sin repetir POST; producción y cron de ofertas siguen cerrados.
- Pruebas CLI de referencia, discrepancias, fiscalidad y cobertura. Pendiente ejecución real en staging y confirmación del proveedor.

## 0.2.48 — Cambio 109: lectura real del adaptador de ofertas

- Diagnóstico local del adaptador WooCommerce por SKU, sin API ni escrituras, con comprobación de identidad, precio, stock, protecciones e historial.
- Evidencias incluyen cobertura de inventario local por cuota promocional; una conservación sin cobertura verificable queda retenida. La copia previa debe devolver un ID positivo.
- Escritura real sigue bloqueada por código. Pendientes contrato Deltron, concurrencia de ventas y cron, recuperación y aceptación integral.

## 0.2.47 — Cambio 108: ejecutor de ofertas protegido (preproducción)

- Motor de intención y secuencia de escritura: comprobación de propiedad, copia previa, relectura, guardado único y verificación posterior.
- Adaptador WooCommerce preparado y bloqueado por código; no tiene ruta de ejecución real ni cron en esta versión. Ensayo local de 15 casos con memoria, sin consultas ni escrituras reales.
- Evita aplicar una oferta global cuando el inventario local excede la cantidad promocional utilizable; no modifica inventario ni precio regular. No repite guardados inciertos.
- Pendientes: contrato Deltron, revalidación en servidor, gestión de cuotas promocionales y concurrencia con pedidos/ediciones/cron, retirada y recuperación de ofertas reales, prueba integral.

## 0.2.46 — Cambio 107: evidencias de ofertas y orden administrativo

- Formularios privados de precio/stock y evaluación de ofertas incorporados al controlador asíncrono; nueva ruta v4, indicador local y respaldo sin duplicar consultas o escrituras.
- Equivalencias de categorías fuera de preparación de productos, herramientas de fiscalidad/medios y promociones plegables; distribución adaptable.
- 21 escenarios de decisiones; fallo de API, datos vencidos y stock desconocido no equivalen a desaparición confirmada.
- Adaptador de solo lectura de evidencias y contrato de propiedad de ofertas; no persiste propiedad ni escribe precios rebajados. Nueva evaluación explícita con detalle y precio puntual privados, sujeta a cuota.
- Sin cambios en cálculo de precio regular, stock, cron, importación, tablas, credenciales ni protección comercial existente. Pendientes confirmación del proveedor, ejecución real y aceptación integral.

## 0.2.45 — Cambio 106: planificador de ciclo de ofertas (ensayo)

- Motor puro de decisiones hipoteticas de aplicacion, conservacion, retirada y retencion.
- Ensayo local de 16 escenarios ficticios, sin API, escritura, activacion ni cron.
- Conserva ofertas manuales y exige propiedad verificable para proponer retirada.
- Pendiente adaptador de evidencias reales, persistencia de propiedad, ejecucion WooCommerce y confirmacion Deltron.

## 0.2.44 — Cambio 105: conciliación local de promociones por ID

- Compara precio general y campañas guardadas por SKU sin consumir API.
- En detalle individual compara el mismo ID con catálogo, muestra diferencias y retiene discrepancias.
- Rechaza listas incompletas, duplicadas o precios inválidos; no selecciona ni aplica ofertas.
- Sin cambios en sincronización, inventario, cron, impuestos o escrituras WooCommerce.

## 0.2.43 — Cambio 104: diagnóstico de precio puntual

- Acepta las dos estructuras observadas/documentadas, verifica SKU y valores, y muestra operación, precios y comparación local.
- Respuesta privada en la misma petición, sin persistir importes puntuales; conserva cuota, permiso, nonce y renovación de token.
- Sin cambios en WooCommerce, motor de precios, stock, cron ni aplicación de ofertas.
- Pendiente prueba real en WordPress y confirmación de reglas promocionales de Deltron.

## 0.2.42 — diagnóstico del corte comercial

- Distingue el cambio de fecha UTC antes de medianoche de Lima, sin aceptar fechas futuras ni modificar la política de stock diario.
- Muestra hora Lima y UTC en activación manual y retiene el formulario si la captura no es elegible por fecha o antigüedad.
- Conserva la captura de ensayo; permite revisar nuevamente sin otra consulta a Deltron. No cambia cron, cuotas, credenciales, tablas, ni precios.
- Prueba offline del cambio de día, fechas inválidas y vencimiento. Zona horaria del proveedor aún no confirmada.

## 0.2.41 — fiscalidad de borradores y aceptación

- Base íntegra 0.2.40; se conservan lotes, imágenes, galería y configuración existente.
- Asignación de la clase existente IGV Deltron a nuevos borradores si la política fiscal es compatible.
- Recorrido fiscal manual reanudable de 10, 25 o 50 borradores de la captura activa, con confirmación y bloqueo compartido.
- Protege publicados, productos ajenos, clases alternativas, precios guardados y protecciones manuales. No modifica tasas globales.
- Pruebas locales de elegibilidad fiscal y actualización de la matriz de aceptación.

## 0.2.34–0.2.40 — evolución intermedia (historial reconstruido por etapas)

Las fuentes conservadas acreditan la evolución de la importación por lotes, galería, controles fiscales, diagnóstico de inventario y protecciones comerciales entre los cortes 0.2.33 y 0.2.41. No se dispone de un changelog exacto por cada versión; no se asignan números a cambios individuales sin evidencia.

## 0.2.33 — candidato de aceptación comercial

- Consolida 0.2.32: identificadores reales de promociones y pruebas de autenticación.
- Utilidad general, por producto, categoría y marca; comisiones sobre costo, mínimo y redondeo opcionales, sin cambiar valores históricos.
- Cuotas por endpoint configurables y efectivas en el guard.
- Disponibilidad por antigüedad/ausencia, advertencia y bloqueo opcional; aprobación de precio inusual con historial.
- Preparación diaria optativa de borradores, control de concurrencia y protección de imagen manual.
- Diagnóstico puntual de precio/stock con parámetros oficiales introducidos por administrador. Promociones siguen bloqueadas hasta validar detalle y reglas.
- Diagnósticos de promociones más compactos, documentación, runner PowerShell con OpenSSL y pruebas offline adicionales.
- Pendiente validación integrada de los nuevos flujos y cron de servidor; consultar la matriz histórica de aceptación.

## 0.2.24–0.2.32 — evolución comercial (historial reconstruido por etapas)

Se consolidaron la consulta de promociones, identidad, configuración de utilidad y cuotas, recuperación de precios y controles de captura; la versión 0.2.33 documenta su alcance consolidado. No se conservan los cambios exactos de cada versión intermedia.

## 0.2.23 — hito histórico recuperado

- Activación de captura comercial #3 (3.285 aceptados y seis excluidos según registro histórico).
- Validación de vínculo aprobado del producto Epson #49755 y cálculo neto S/118,63, inventario ocho unidades. Los valores corresponden al ensayo histórico, no a configuración actual.

## 0.2.3–0.2.22 — evolución de integración (historial reconstruido por etapas)

Se desarrollaron y verificaron progresivamente capturas de catálogo e inicio-día, mapeo de categorías y marcas, detección de identidad y duplicados, preparación de borradores ocultos, sincronización de aprobados, cálculo comercial, medios y protecciones. Las fuentes accesibles no permiten atribuir cada funcionalidad a una versión individual exacta.

## 0.2.2 — coherencia de importación y presentación

- El valor `status` recibido de Deltron es informativo; ya no es una condición obligatoria para crear borradores o revisar candidatos.
- Se eliminó la validación comercial de estados de la vista previa por SKU, no documentada como requisito del proyecto.
- Se corrigió el contenedor duplicado del diagnóstico de la captura y se revisaron mensajes antiguos que exigían estados autorizados.
- Se conservan las protecciones de SKU, duplicados, categoría, vínculo Deltron y aprobación manual antes de publicar.
- Se ordenó el formato de los módulos ajustados sin cambiar los cálculos ni la lógica de API.

## 0.2.1 — compatibilidad de formularios y navegación (revisión local)

- Controlador AJAX unificado para vistas previas HTML y guardado de ajustes WordPress.
- Evita leer `form.action` cuando existe un campo `name="action"`; usa la URL HTML real.
- Envía correctamente el botón pulsado en formularios con varios botones, incluso borrar reglas.
- Respeta los avisos PHP recibidos mediante redirecciones; no presenta éxitos ficticios.
- Respaldo tradicional automático solo en simulaciones locales y guardados idempotentes.
- Sin reintentos automáticos para conexiones a Deltron, creación de borradores, sincronizaciones o restauraciones.
- Nueva ruta de script `admin-actions-v3.js` para evitar versiones antiguas en caché de LiteSpeed.
- Accesos «Volver a Herramientas» en los nueve apartados de análisis y mantenimiento.
- No se modifican motores de cálculo, API, precios, stock, órdenes, tablas o ajustes existentes.


## 0.2.0 — revisión integral del proyecto

- Conservadas las rutas públicas y tablas del plugin inicial, incluidos los simuladores y la conexión Deltron protegida.
- Consolidados los estilos bajo las pantallas propias del plugin, sin afectar otras páginas de administración.
- Nuevo panel de inicio, navegación agrupada de herramientas y gestor de catálogo.
- Descargar catálogo completo en una sola respuesta validada, o por páginas experimentales manuales, con archivo temporal, control de tamaño y formato.
- Registro central de capturas y SKUs, comprobaciones de moneda, conteo, desplazamiento y duplicados.
- Auditoría conservadora de cuotas y pausa controlada ante HTTP 429, compatible con autenticación y consulta real por SKU.
- Creación manual de borradores ocultos, previa comprobación de origen, SKU, número de parte, nombre, categoría, estado y registros únicos.
- Preparación de sincronización únicamente para productos Deltron publicados y vinculados, con cambio de precio sujeto a política fiscal, margen, umbral y copia previa; stock de un almacén aprobado con reserva.
- Programación opcional diaria y cola de procesamiento, desactivadas por defecto; procesamiento de productos con Action Scheduler cuando está presente.
- Descarga manual de fotografía principal con protección para fotografías del usuario y eliminación de placeholder.
- Restauración manual de precio solo desde copias históricas before_sync verificadas; una nueva copia se guarda antes de restaurar.
- Mejoras AJAX progresivas en formularios administrativos compatibles y conservación del formulario normal cuando falta JavaScript.
- Suite de comprobaciones locales PHP sin consultas a Deltron.

## 0.1.0 — versión recibida

- Conexión por token, consulta por SKU, simulaciones de precio, inventario y cuotas, auditorías, diagnóstico e historial de prueba.
