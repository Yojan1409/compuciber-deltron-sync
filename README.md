# CompuCiber Deltron Sync

**Versión 1.0.1 · Cambio 119** — integración independiente de Deltron Partner API v1.0.0 con WordPress y WooCommerce.

Importa y conserva productos Deltron en borrador, sincroniza precio e inventario diario de productos aprobados y administra ofertas autorizadas. Solo lee la API del proveedor: no compra, no crea pedidos en Deltron, no altera DNS, hosting ni otras webs. Los productos propios y las ediciones manuales protegidas quedan fuera de las escrituras.

## Instalación rápida

Requisitos: WordPress con WooCommerce activo, PHP compatible con el entorno (pruebas CLI en PHP 8.4), OpenSSL, base MySQL/MariaDB con `GET_LOCK`, HTTPS de salida y credenciales autorizadas en Deltron. Action Scheduler de WooCommerce procesa lotes; WP-Cron ejecuta tareas recurrentes. No se declara una versión mínima de WordPress/PHP no ensayada. Ver [instalación](docs/INSTALACION.md).

1. Respaldar la tienda; instalar el ZIP desde Plugins > Añadir plugin > Subir plugin. En actualizaciones reemplazar la misma carpeta, no desinstalar ni eliminar tablas.
2. Entrar en Deltron Sync, comprobar Diagnóstico, configurar credenciales desde Conexión API y cotejar la IP autorizada y cuotas.
3. Definir tipo de cambio, IGV, utilidad y redondeo; aprobar equivalencias, almacenes y reserva. Mantener pausa hasta validar el entorno.
4. Validar una captura diaria y preparar borradores. Revisar y publicar manualmente los productos elegidos. Autorizar precio, inventario, programación y, si corresponde, ofertas.
5. En Términos y ofertas, autorizar esta instalación y guardar la automatización. Las ofertas quedan desactivadas por defecto y no se habilitan al copiar una base de datos a otro dominio.

## Documentación

En WordPress: **Deltron Sync → Herramientas → Centro de ayuda y documentación**. Incluye 13 etapas de puesta en marcha, 82 fichas por funcionalidad y 174 preguntas frecuentes con búsqueda local, filtros, desplegables, paginación y rutas directas. Leer la ayuda no consume API ni ejecuta operaciones comerciales.

- [Instalación y configuración](docs/INSTALACION.md)
- [Manual de administración](docs/MANUAL_USUARIO.md)
- [Centro de ayuda integrado](docs/CENTRO_AYUDA.md), [verificaciones de 1.0.1](docs/PRUEBAS_1.0.1.md)
- [Guía técnica](docs/GUIA_TECNICA.md)
- [Almacenamiento y mapeo](docs/BASE_DE_DATOS.md)
- [Integración API](docs/INTEGRACION_API.md)
- [Reglas comerciales](docs/REGLAS_COMERCIALES.md)
- [Automatización y cron](docs/AUTOMATIZACION_CRON.md)
- [Informe de pruebas](docs/INFORME_PRUEBAS.md) y [registro de ejecución](docs/RESULTADOS_CLI.txt)
- [Matriz de aceptación](docs/ACEPTACION.md)
- [Rollback](docs/ROLLBACK.md) y [mantenimiento](docs/MANTENIMIENTO.md)
- [Seguridad](SECURITY.md), [historial de versiones](CHANGELOG.md)

## Código y pruebas

`compuciber-deltron-sync.php` carga los módulos de `includes/`, los estilos y scripts de `assets/` y las pantallas administrativas. Las pruebas de `tests/` son independientes de la tienda y de las cuotas del proveedor. En Windows: `powershell -NoProfile -File .\tests\run.ps1`; en Linux/macOS: `sh tests/run.sh`. No usar `php -n`; OpenSSL debe estar habilitado.

## Estado de entrega

El paquete contiene el código fuente y documentación de operación. La autorización de ofertas es portable y no requiere cambiar el dominio ni `wp-config.php`. Las comprobaciones de integración de 0.2.56 y la regresión CLI de 1.0.0 se preservan en sus informes. Las verificaciones de esta extensión administrativa 1.0.1 tienen un [informe separado](docs/PRUEBAS_1.0.1.md); no constituyen una prueba nueva de WordPress, PHP ni del servidor. El despliegue final, la IPv4 de salida, cron sin tráfico y recepción efectiva de avisos deben confirmarse en el entorno de destino; la disponibilidad de Deltron y las cuotas de cuenta no son garantías del plugin. No se incluyen secretos ni conversaciones privadas. Los datos comerciales históricos del informe son evidencias de pruebas, no valores actuales.

El stock del proveedor es referencial, y las condiciones y precio de adquisición se confirman al realizar el pedido. No hay instalación ni publicación automática en GitHub; el ZIP permite crear un repositorio con su contenido extraído. La titularidad y licencia de distribución deben decidirse por el propietario antes de publicar el código.
