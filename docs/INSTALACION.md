# Instalación, actualización y puesta en servicio

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

## Requisitos y preparación

WordPress y WooCommerce activos; PHP compatible, OpenSSL, memoria y tiempos de ejecución suficientes para capturas grandes; base MySQL/MariaDB con permisos para las tablas propias y bloqueos `GET_LOCK`; salida HTTPS 443 y soporte de IPv4 estable. Verificar en Deltron Credenciales API la IP detectada en la autenticación y autorizarla (máximo tres IPv4 conforme a la especificación). La IP pública del dominio no es necesariamente la IP de salida. No modificar DNS/CDN/firewall ni otras instalaciones. Las cuotas deben corresponder a la cuenta real.

Antes de instalar, conservar un respaldo de base y archivos, incluida biblioteca de medios; identificar sitio y prefijo de tablas, WooCommerce fiscal, fuente de cambio, política de inventario y producto propio de control. Ensayar en una copia autorizada. Desactivar otras integraciones que escriban en los mismos productos durante la comprobación. La instalación de prueba puede contener un clon del catálogo; no trasladar sus pedidos ni ofertas de ensayo a producción.

## Instalación nueva

1. Plugins > Añadir plugin > Subir plugin. Seleccionar ZIP y activar; comprobar que la carpeta sea `compuciber-deltron-sync`. Acceder como administrador para inicializar tablas y programación. Abrir Deltron Sync > Diagnóstico.
2. Conexión API > Credenciales protegidas: ingresar api_key/api_secret en el servidor; guardar y probar autenticación una vez. Confirmar IP detectada y token vigente sin copiar el token. Si cambia el salt WordPress, reingresar las credenciales.
3. Configuración > Parámetros comerciales: moneda de WooCommerce PEN, tipo de cambio manual con fuente/periodicidad acordadas, IGV, margen. Configurar comisiones, mínimo y redondeo. Para política acordada: redondeo hacia arriba a S/1 antes de IGV, clase IGV Deltron compatible con precios sin impuestos, reserva 10 y Lima combinada. No se modifican tasas globales. Ajustes pueden diferir por instalación y no se imponen al activar.
4. Catálogo y lotes > Configuración y aprobaciones: modo Completa (Xpand), vigencia 24 h según política, autorización independiente para precio y stock, umbral de revisión (20% en prueba). Elegir almacenes y reserva. Mantener pausa hasta aprobar la carga inicial. Guardar preferencias. Revisar límites de API; el guard local no conoce otros consumidores.
5. Descargar catálogo una vez y activar únicamente una captura comercial validada y del día de Lima. Configurar equivalencias de categorías y marcas. Vista previa de importación: comprobar 5–10 SKU, identificar conflictos; no forzar colisiones. Crear borradores revisables en lote reducido, comprobar nombre, descripción, imagen, categoría, SKU e identidad. Publicar manualmente solo los aprobados. Aplicar clase fiscal compatible si procede.
6. Habilitar programación diaria 02:30 (zona WordPress; se recomienda America/Lima), actualización automática de aprobados y, opcionalmente, borradores e imágenes automáticos y avisos. Desactivar pausa al terminar. Verificar próximo evento.
7. Términos y ofertas: configurar condiciones por categoría, política de costo y tolerancia. Marcar Habilitar gestión de ofertas en esta instalación y confirmación expresa; Guardar autorización de ofertas. En Gestión automática de ofertas marcar descubrimiento y confirmación; Guardar automatización de ofertas. Los SKU prioritarios son opcionales, no limitan el descubrimiento. Se procesan productos publicados y vinculados; no se necesita un dominio específico.
8. Validar el próximo ciclo: captura de catálogo y comercial, monitor, precio/stock de producto aprobado, producto ajeno, cola de ofertas, historial y checkout. Verificar cron sin tráfico y recepción de avisos de correo con el administrador del servidor.

## Actualización desde 0.2.56

Pausar tareas, realizar respaldo, esperar a que termine cualquier escritura y revisar ofertas propias activas. Para evitar bloqueo temporal de compra por autorización nueva, retirar de forma controlada las ofertas propias antes del cambio, o reautorizar inmediatamente en una ventana de mantenimiento. Instalar reemplazando archivos; no borrar tablas ni opciones. Se mantienen capturas, vínculos, cursores, historial, reglas y preferencias. La autorización temporal anterior no habilita la nueva versión: confirmar localmente en Términos y ofertas; revisar la selección automática y guardar. El antiguo ajuste comercial exclusivo de una tienda ya no se ejecuta: se conservan valores previamente guardados y se configuran manualmente los de una instalación nueva. No forzar nueva descarga si existe captura vigente. Comprobar el siguiente ciclo natural. Ver [rollback](ROLLBACK.md).


## Actualización 1.0.0 → 1.0.1

La versión 1.0.1 añade documentación administrativa sin cambios de esquemas ni reglas. Respaldar, pausar tareas y esperar operaciones en curso antes de reemplazar los archivos en la misma carpeta; conservar credenciales, vínculos, capturas, reglas, cursores y autorizaciones de la instalación. No desinstalar. Abrir Deltron Sync → Herramientas → Centro de ayuda y documentación; comprobar sus tres apartados, una búsqueda y un enlace de navegación. Reanudar una vez verificado el entorno. No se necesita forzar otra captura.
