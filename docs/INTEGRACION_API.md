# Integración Deltron Partner API

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

Fuente: especificación técnica del 20/11/2026, §§2–4, 7–8, 12–13, y estructuras observadas durante la integración. Base oficial `https://api.deltron.com.pe/vadhsgytGn/partner-service`. REST JSON sobre HTTPS; autenticar con POST, todos los endpoints comerciales GET. No existe operación de compra, pedido ni modificación remota en el plugin. No se envía `codigo_cliente`; lo determina el token.

| Método y ruta | Propósito | Referencia local configurable |
|---|---|---|
| POST `/api/auth/token` | Credenciales, token opaco, expiración e IP detectada | 50/24 h y 10/h |
| GET `/api/catalogo` | Captura completa diaria | 8/24 h, 4/4 h; política habitual una diaria |
| GET `/api/catalogo/sku/{sku}` | Identidad/detalle SKU interno | 300/24 h, 60/h |
| GET `/api/inicio-dia` | Captura comercial de precio y stock de corte inicial | 3/24 h, normalmente una |
| GET `/api/stock` | Diagnóstico puntual por almacén | 120/h, 60/min |
| GET `/api/precio` | Precio puntual y conciliación de ofertas | 60/h |
| GET `/api/promociones` | Listado de campañas, índice o consulta filtrada | 4/h |
| GET `/api/promociones/{promo_id}` | Reglas, composición, vigencia, costo y stock por campaña | 30/h |

Las referencias de cuota son las observadas en Credenciales API y los valores iniciales del guard, no contrato universal. Verificar los valores de la cuenta real; cero bloquea. Ventanas móviles, intentos contabilizados antes de salir (incluye timeout), bloqueo de transporte y cooldown. El contador local no representa el consumo global de otras aplicaciones. El uso normal es una descarga completa y un inicio-día al corte; las recuperaciones controladas de una captura fallida pueden consumir intentos adicionales dentro de cuotas. Nunca repetir una descarga exitosa por rutina.

## Autenticación y errores

`connection.php` cifra credenciales y token con OpenSSL AES-256-GCM, usa salts del WordPress, valida `result.token`, `result.expires_at`, `result.client_ip`; reutiliza token opaco, no lo decodifica. Bearer server-side para GET. TLS verificado, host permitido y transporte seguro. No registrar claves ni cuerpo sensible. Si IP no autorizada, coordinar con propietario; no cambiar redes de otras webs.

| Resultado | Tratamiento |
|---|---|
| 401 | Renovar una vez cuando corresponde; segundo 401 no entra en bucle. |
| 403 | Retener, verificar permiso/cuenta/IP; no renovar repetidamente. |
| 404 | Recurso no encontrado; no asumir que la tienda debe borrar producto. |
| 422 | Parámetros inválidos; corregir con documentación de cuenta. |
| 429 | Aplicar `Retry-After` si existe (segundos o fecha), no reducir cooldown existente. Cola promocional reprograma mismo SKU. |
| 500/transitorio/timeout | Reintentos limitados de la tarea diaria, backoff, cuota y fecha; no reintento ciego de escritura. |
| JSON incompleto o incoherente | No activar captura ni publicar datos inválidos; conservar última válida y registrar revisión. |

No equiparar `error_id` a estado HTTP. Los probes de precio/stock requieren parámetros oficiales de la cuenta; no inferirlos. En ofertas, una falta de campos fiscales puntuales puede interpretarse conforme a USD sin IGV documentado; contradicción explícita bloquea.

## Estructuras y mapeo

Catálogo: `sku`, `name`, `description_large`, `description_small`, `category_name`, `brand_name`, `images.image_listado`, `images.images_carrusel`, `price`, `price_promo`, `stock.almacenes`, campañas `promociones`. Detalle por ID de promoción: `promocion_id`, `principal.sku` y `cantidad`, composición y `precio_promocion`, `fecha_fin`, stock por almacén. La API real puede omitir campos; validadores rechazan esquemas no verificables. No inventar significados para estado externo ni usar `part_number` en lugar del SKU Deltron. Ver esquema de almacenamiento y mapeo de destino en [BASE_DE_DATOS](BASE_DE_DATOS.md). Los ejemplos del informe son datos de referencia anonimizados de producto, no cuerpos de respuesta ni credenciales. Las capturas se mantienen localmente en la base; no incluir JSON privado en GitHub.
