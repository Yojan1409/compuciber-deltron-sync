# Centro de ayuda y documentación (1.1.0)

Acceso: Deltron Sync → Herramientas → Centro de ayuda y documentación. La página se organiza en guía de instalación (14 etapas), manual de funcionalidades (87 fichas) y preguntas frecuentes (185). Se accede con permisos de administrador (manage_options). El submenú se oculta junto a las demás herramientas y la tarjeta permanece visible. La ayuda no activa opciones, escribe productos, programa tareas ni consulta Deltron. Los enlaces son de navegación; las pantallas de destino conservan sus propios controles y confirmaciones.

## Contenido y navegación

Las rutas reproducen los nombres del código de 1.1.0 y rutas clásicas conservadas (incluidas algunas etiquetas sin tilde de la interfaz original). Las de WooCommerce y WordPress pueden variar con el idioma, versión o extensiones. Se enlaza directamente a la pantalla y, cuando existe un identificador estable, a la sección; los detalles desplegables se abren manualmente. Las rutas de hosting y Deltron son orientativas para la cuenta concreta: no hay URL, binario PHP o ruta de instalación universal. La documentación distingue una captura guardada de la información actual de Deltron, los ensayos de las operaciones reales y las decisiones configurables de las garantías del proveedor.

El buscador normaliza tildes, ignora palabras frecuentes y pondera título, palabras relacionadas y texto. No responde con IA, no realiza consultas externas y no inventa respuestas. Manual y FAQ mantienen sus filtros independientes; se muestran diez artículos por página. Si JavaScript falla, permanecen disponibles los documentos y desplegables sin paginación ni filtro interactivo. Si no se encuentra una respuesta, contactar al responsable de mantenimiento sin compartir secretos.

## Mantenimiento de contenido

Contenido estático: `includes/admin/help/content.json`. `routes` contiene el texto de ruta y destino de administración local; `guide` contiene rutas, título, instrucciones y verificación; `manual` contiene categoría, ruta, título, cuerpo, palabras clave y efecto; `faq` contiene categoría, ruta, pregunta, respuesta y palabras clave. Escapar salidas y no agregar credenciales ni datos privados; conservar rutas sin acciones o nonces. Cada cambio de interfaz debe actualizar las fichas correspondientes, ejecutar pruebas de búsqueda y validar navegación en WordPress. No se garantiza que la colección cubra todas las situaciones futuras; ampliarla ante incidencias verificadas.

## Actualizaciones y repositorio

El ZIP instalable mantiene una sola carpeta `compuciber-deltron-sync/`, sin `.git` ni secretos. Para desarrollar desde un repositorio existente, extraer y combinar únicamente los archivos actualizados en el directorio correspondiente. Conservar `.git`, verificar `git status` y `git diff` antes de commit/push. No sustituir la carpeta completa eliminando metadatos de Git. No publicar el repositorio o información empresarial sin autorización del propietario.
