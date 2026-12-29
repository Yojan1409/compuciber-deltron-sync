# Verificación de la actualización visual 1.1.1 (cambio 121)

## Alcance

Se corrige el diseño de las 11 tarjetas de **Precios y promociones**: el formato anterior reservaba 30 px para un icono inexistente, estrechando los títulos. Las tarjetas textuales ahora disponen de una columna completa, sin afectar las tarjetas clásicas con iconos. Se ajustan los mensajes visibles de Catálogo y lotes al modo activo.

El monitor de **Automatización integral** usa el mismo fragmento de datos locales en la carga inicial y en AJAX. La lectura se efectúa cada 15 segundos en una pestaña visible, sin consultas Deltron desde el endpoint del monitor ni modificaciones de productos. Se requiere `manage_options` y nonce; no existe endpoint público. Los formularios de configuración quedan fuera de la región renovada. Hay lectura manual, pausa visual, indicador de última lectura Lima, porcentaje y último evento del programador (UTC y código de error registrado). Si falla una lectura, se conserva la presentación anterior y se aplica espera de 45 segundos; si expira el acceso, se solicita recargar. No se cambian cuotas, vigencia, lotes, reglas de productos ni esquema de tablas.

## Evidencia local

- Node.js: comprobación sintáctica de todos los JS y pruebas `help-search.test.js`, `help-interaction.test.js` y `full-live-monitor.test.js` correctas. La última simula el contrato DOM, lectura, pausa visual, lectura manual, pestaña oculta, exclusión de lecturas concurrentes, fallo HTTP y sesión vencida. No es una prueba contra un WordPress real.
- Comparación byte a byte con 1.1.0: archivos de `includes/scheduler`, `includes/api`, `includes/catalog` y `includes/pricing` idénticos; no se eliminaron archivos.
- PHP CLI y navegador ejecutable no disponibles en el entorno de preparación: pendiente lint PHP y validación del diseño en navegador/WordPress. No se certifica el render en producción. La corrección CSS está acotada a las tarjetas de texto.

## Comprobaciones en la instalación de destino

1. Verificar que las nuevas tarjetas no se superpongan en escritorio y en pantalla estrecha.
2. Abrir Automatización integral, esperar al menos 15 s y comprobar que cambie la hora de lectura de Lima (independiente de la fecha del proveedor), sin perder cambios no guardados del formulario.
3. Detener y reanudar la actualización visual, probar Actualizar ahora y confirmar que no cambia la pausa global. Comprobar conservación de última lectura ante error y acceso autorizado.
4. La captura de Deltron con fecha anterior al día Lima sigue bloqueada. La recuperación de la descarga, la prueba integral masiva, el rendimiento y el cron de Hostinger sin tráfico continúan pendientes de validación. No introducir una tolerancia de antigüedad sin confirmar la política comercial.
