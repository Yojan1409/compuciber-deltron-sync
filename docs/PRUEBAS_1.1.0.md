# Verificación de la versión 1.1.0 (cambio 120)

## Estado real

Candidato instalable para validación de staging. No se ha ejecutado sobre WordPress, WooCommerce, MySQL de la tienda, Hostinger ni Deltron en esta revisión. No se declaran resultados reales de publicación masiva, tiempos de servidor, cron sin tráfico, correo o cuotas. Las evidencias de versiones anteriores se conservan como históricas, no como aprobación del motor nuevo.

Realizado en el entorno de desarrollo: revisión estática del flujo y preservación de archivos y hooks existentes; validación léxica y delimitadores PHP (no equivale a lint o ejecución PHP); validación JSON, rutas del manual y pruebas de sintaxis/interacción JS (sin navegador). Las pruebas Node del centro de ayuda pasaron. El entorno no dispone de PHP CLI: no se logró ejecutar `php -l`, la regresión anterior ni `tests/full-catalog-smoke.php`. La instalación en WordPress, migraciones, colas, publicación y fiscalidad deben probarse con la versión nueva.

## Regresión CLI previa al despliegue

Desde la raíz del plugin en Windows: `powershell -NoProfile -File .\tests\run.ps1` (PHP CLI y OpenSSL habilitado; Node opcional). En POSIX: `sh tests/run.sh`. El runner hace lint de todos los PHP y ejecuta las pruebas antiguas y el nuevo smoke de horarios, autorización, no publicación sin imagen/stock/precio, precio regular que baja sin oferta, identidad, checkpoint de stock y diferencias de historial. No consume API ni modifica la tienda. Resolver un fallo antes de instalar en producción. Las pruebas CLI usan dobles, no prueban las APIs reales de WooCommerce.

## Plan de aceptación nuevo (pendiente)

| Caso | Resultado exigido |
|---|---|
| Actualizar 1.0.1 a 1.1.0 | Sin fatal; tablas y opciones antiguas intactas; modo integral desactivado; menú, simuladores, manual y promociones disponibles. |
| Activar modo integral en staging | Confirmación expresa, datos comerciales vigentes y permisos existentes; ningún producto ajeno cambiado. No forzar descarga si hay captura válida. |
| Captura completa | Registrar total recibido, historial por SKU, estados publicados/retenidos/revisión/pendientes; no confundir filas por campaña con productos Woo. |
| Primera muestra 10 SKU | SKU únicos; nombre/descripción/categoría/marca, foto válida, precio regular, stock, estado publicado visible; otro sin foto retenido; un ajeno intacto. |
| Siguiente ciclo con los mismos SKU | Mismos Woo IDs y sin medios duplicados; solo contenidos cambiados. Una foto nueva en retenido permite publicar si se verifican todos los datos. |
| Promoción y cambio ordinario | Baja regular modifica el regular sin generar oferta ficticia; campañas autorizadas, tolerancia, expiración y copias previas siguen funcionando. |
| Stock y pedido | Reserva y almacén conservados; cero confirmado sin existencias; pedido no vuelve a reponerse al repetir corte. |
| IGV | Costo USD sin IGV, precio neto PEN, impuesto de referencia y total; una fiscalidad incompatible no se afirma como válida ni se publica una ficha sin precio. |
| Horario y pausa | Ventana normal y nocturna, pausa levantada, reinicio entre lotes, no repetir un registro incierto, corte vencido bloquea nueva escritura. |
| Más de 500 candidatos | Cola continúa sin máximo diario artificial; medir duración y memoria reales, comprobar cron y Action Scheduler sin tráfico; no exigir que todo termine en una noche sin medir recursos. |
| Imágenes | Falta de imagen vs error de descarga; archivos válidos y deduplicación; galería continua en fase secundaria. |
| Historial | Filtro por SKU, captura, estado, campo y fecha; comparar valores anteriores/posteriores y estado actual, incluido enlace a copias previas de precios y ofertas. |
| Rollback | Pausar, confirmar que no hay trabajos, desactivar modo; probar recuperación del respaldo de base/medios si se requiere. |

Registrar IDs y capturas, métricas y anomalías sin incluir credenciales. No habilitar producción hasta que se confirme la aceptación. El cron de Hostinger sigue siendo una comprobación independiente: usar únicamente la tarea de esta instalación, con binario y ruta verificados.

## Cambios de alcance frente al requerimiento original

La autorización manual de cada alta y las equivalencias obligatorias se omiten exclusivamente en modo integral porque el propietario solicitó una tienda dedicada al proveedor. Continúan las validaciones técnicas y comerciales, los límites API, pausa, integridad y las promociones existentes. El modo original sigue disponible; no existe despublicación masiva automática de productos propios.
