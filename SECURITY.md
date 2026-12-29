# Seguridad y operación responsable

Este plugin usa capacidades de WordPress, nonces en operaciones administrativas, sanitización/escape, HTTPS con verificación TLS, límites por endpoint, registro resumido y cifrado AES-256-GCM con clave derivada de los salts WordPress. Los salts y el respaldo de la base deben protegerse; el cifrado no protege ante un servidor completamente comprometido. No se muestran tokens ni claves en la interfaz pública. El usuario autorizado introduce credenciales directamente; no se incluyen en tickets, repositorio ni capturas.

La autorización de ofertas (`ccds_promo_admin_grant_v2`) requiere `manage_options`, nonce y confirmación expresa. Se vincula a home_url, site_url e ID de blog. Un dominio/instalación nuevos o una autorización de pruebas antigua no habilitan automáticamente ofertas. El veto de servidor legado `CCDS_PROMO_ISOLATED_PILOT=false` sigue siendo respetado; el valor true no sustituye la autorización local. Los identificadores internos de tareas y formularios históricos se mantienen por compatibilidad.

Las escrituras comerciales exigen identidad Deltron, estado aprobado, fiscalidad, vigencia, comprobaciones de inventario y respaldo. Los bloqueos de base de datos serializan las operaciones del plugin; no equivalen a un bloqueo universal de pedidos WooCommerce, integraciones de terceros o ediciones manuales. Evitar otros sincronizadores sobre los mismos productos. Si un guardado es incierto, el diario obliga a revisar; no eliminarlo ni repetir una escritura a ciegas.

Reportar incidencias de seguridad por el canal privado del propietario del repositorio o administrador de CompuCiber; incluir versión, pasos reproducibles y resultados anonimizados. No publicar credenciales, datos de clientes, tokens, IP autorizada, volcados de BD o respuestas privadas del proveedor. Revisar acceso y rotar secretos si se sospecha exposición.


## Modo integral 1.1.0

Publicación automática requiere autorización expresa; no habilitar en tienda existente sin copia y prueba. No se adopta un SKU ajeno. Los estados de precio/stock, imagen, registro único y vigencia se comprueban antes de publicar. El historial de cambios comerciales es privado bajo manage_options. Las capturas y registros no contienen credenciales. Los lotes respetan pausa, bloqueo compartido y límites API; la ausencia de cron sin tráfico probado limita la garantía de ejecución.
