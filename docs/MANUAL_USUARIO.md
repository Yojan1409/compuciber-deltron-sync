# Manual de administración

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Desde **Deltron Sync → Herramientas → Centro de ayuda y documentación** está disponible el manual interactivo ampliado (v1.0.1). Incluye rutas, descripción de controles, efectos, guía de arranque y preguntas frecuentes; no realiza operaciones ni consume cuota. Ver [centro de ayuda](CENTRO_AYUDA.md).

## Panel principal

Deltron Sync muestra estado de conexión local, captura, vinculaciones, solicitudes al catálogo en 24 horas y salud (WooCommerce, tablas, SKU únicos, sincronización, captura comercial, próxima descarga). Consultar las tarjetas no llama a Deltron. El estado «Configurada» no prueba una autenticación nueva. Comprobar identidad de producto por ID/SKU permite verificar origen sin escribir. La pausa general suspende las tareas autorizadas; al reanudar se recupera el trabajo válido.

## Configuración

Parámetros comerciales: tipo de cambio, referencia/fuente y margen general fijo o porcentual, IGV. Política de precio y utilidad: comisiones sobre costo, comisión fija, mínimo neto, redondeo; el precio de WooCommerce excluye IGV. Disponibilidad: conservar datos y avisar, o bloquear compra cuando falten datos vigentes. Control de sincronización: pausa. Almacenes se administran en Catálogo y lotes. Cuotas reales de API: verificar referencia y límites locales por ventana; cero impide el endpoint; no aumentar para saltar cooldown. Guardar únicamente el apartado editado.

## Catálogo y lotes

La cabecera muestra catálogo activo, captura comercial, registros validados, modo y catálogo pendiente. Descargar captura completa solo cuando corresponda; no escribir productos desde la descarga. La paginación de API experimental requiere revisión manual. Una captura incompleta se retiene; comprobar o reanudar desde el panel, no borrar avance. Equivalencias de categorías y marcas: asignar taxonomías existentes y aprobar; las faltantes quedan en revisión. No mapear categorías ambiguas a la fuerza.

Configuración y aprobaciones: modo completo, antigüedad máxima (24 h en aceptación), autorizar precio y umbral de revisión, autorizar inventario con almacén/reserva, programación diaria 02:30, escritura automática de aprobados, preparación de borradores, imágenes y avisos. La preparación automática se limita a candidatos por día (1–500, en tandas de hasta diez); no equivale a publicaciones. Precio y stock solo se escriben en publicados vinculados y aprobados.

Preparación de productos: reevaluar candidatos retenidos después de solucionar la causa, crear borradores revisables (lote manual hasta 50) con confirmación, sincronizar lote aprobado sobre captura comercial vigente, asignar clase fiscal a borradores elegibles, importar imágenes por lotes con confirmación y cursor. No reiniciar recorrido solo por una ejecución con cero cambios. El estado `draft_created` conserva ID y borrador; `updated` indica procesamiento comercial; `review` exige revisión; `pending` aún no preparado. Ver productos recibidos: SKU, descripción, costo, vínculo, estado y detalle de imágenes. Revisar producto muestra coincidencias; ver datos comerciales no escribe; botones Importar foto/galería son acciones de medios, no publicación. «Imagen disponible» indica URL de proveedor, no certifica que ya esté importada. `blanco.jpg` se omite.

Salud del catálogo: antigüedad de datos y vinculaciones ausentes, último procesamiento programado. Monitor: estados, motivos de revisión, últimas operaciones y ejecuciones automáticas (ventana limitada), duración y resultados. Filtros de tablas cargadas no consumen API. No se deben extrapolar las últimas filas a todo el historial.

## Aprobar y publicar

Desde un borrador identificado, revisar descripción, título, categoría, marca, foto y galería, SKU y clase fiscal. Resolver conflictos de identidad; nunca usar coincidencia por nombre/part_number como autorización. En WooCommerce publicar manualmente y revisar visibilidad del catálogo (oculto por defecto; elegir visibilidad comercial solo si aprobado), activar vínculo/autorizar según controles del panel. Los borradores no tienen precio comercial ni inventario disponible; gestión de stock desactivada y estado sin existencias. Una cantidad mostrada mientras gestión está desactivada no representa disponibilidad. En Datos del producto > General, controles Proteger precio/inventario/imagen manual impiden las escrituras correspondientes. No editar metadatos a mano. Si se protege el precio o inventario, puede quedar retenida la oferta automática. En la ficha pública se indica disponibilidad referencial.

## Explorador comercial

Buscar todo el catálogo guardado, no solo página inicial. Filtrar por texto/SKU, marca, categoría, vínculo/estado, campaña, stock y almacén, referencia de costo y otros filtros disponibles. Una fila por campaña o producto sin campaña; comparar regular, promoción, referencia conservadora y cantidad utilizable. Estado candidato local no equivale a oferta apta. Los datos guardados no certifican vigencia. Detalle de hasta cinco campañas bajo consulta explícita consume cuota; revisar diagnóstico antes de autorizar operaciones reales.

## Conexión API

Credenciales protegidas, prueba de autenticación, consulta por SKU interno (no part_number), diagnóstico de inicio-día y activación comercial diaria, consulta local, vista previa comercial del producto, revisión de promociones y consultas puntuales. Los botones que indican diagnóstico remoto sí consumen cuota. «Guardar inicio del día como prueba» conserva ensayo separado; no usarlo como referencia real. En Vista previa comercial diaria introducir Woo ID y SKU, sin marcar datos de ensayo para validar captura comercial vigente. Ver costo, TC, margen, IGV, normal calculado/guardado, stock calculado/guardado y controles; el diagnóstico no autoriza escritura. Aprobar variación de precio regular solo desde el flujo correspondiente y con copia previa. Los ensayos y vistas previas nunca autorizan automáticamente una oferta.

## Términos y ofertas

Elegir categoría > Editar categoría > meses de garantía opcionales y condiciones > Guardar condiciones. Ambos vacíos elimina regla; excepción por producto en Datos del producto > General. Las reglas se añaden a la descripción pública estándar sin reemplazar el contenido. No se inventan garantías.

Política de costo: mayor costo informado del mismo ID dentro de tolerancia (5% referencia) o retener discrepancias. Guardar política; esto no habilita escrituras. Autorización de ofertas: marcar Habilitar gestión de ofertas en esta instalación y confirmación expresa; Guardar autorización de ofertas. La autorización es local y se exige al actualizar desde versión de pruebas. Gestión automática: SKU prioritarios opcionales (hasta diez), marcar búsqueda automática y confirmación, Guardar automatización de ofertas. Cambios surten efecto en el siguiente corte elegible. La casilla de confirmación se vuelve a mostrar vacía al recargar, no equivale a desactivación. Revisar cola anterior y actual, resultados y última restauración. En Conexión API > Revisión de promociones > Gestión de ofertas, una operación manual de SKU verifica campañas y permite aplicar/actualizar o retirar oferta propia con confirmación; consume cuota. No repetir una escritura incierta. Antes de revocar, retirar las ofertas propias y detener automatización; las pendientes pueden bloquear la compra.

## Historial y Herramientas

Historial: consultar Woo ID, ver últimas 20 copias, comparación, protección de recuperación. Copias de prueba no restaurables. Restaurar solo copia elegible con confirmación y respaldo actual. Herramientas: simulador de precios (sin escrituras), reglas de margen (producto/categoría/marca/general), revisión de precios (umbral), escenarios fiscales (orientativos), vista previa de importación (máximo 10 SKU por análisis; no crea), planificador de lotes, simulador de cuotas hipotéticas, diagnóstico e historial. Las rutas de herramientas ocultas del menú lateral siguen disponibles desde Herramientas. Diagnóstico comprueba componentes y prueba matemática, no ejecuta fallos reales de API.

## Operación diaria y alertas

Consultar panel, datos vigentes, cola y precios/stock de muestra; revisar retenidos, avisos y excepciones. En WooCommerce > Estado > Acciones programadas, filtrar `ccds`/grupo `compuciber-deltron`, sin ejecutar acciones duplicadas. Los compradores no reciben garantía de stock remoto en tiempo real. Si falla Deltron, conservar último dato y seguir política de antigüedad; avisar al responsable. Ver [reglas](REGLAS_COMERCIALES.md), [cron](AUTOMATIZACION_CRON.md), [rollback](ROLLBACK.md).
