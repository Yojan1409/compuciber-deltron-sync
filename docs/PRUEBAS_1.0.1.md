# Verificaciones de 1.0.1 — cambio 119 (2026-12-15)

**Alcance:** extensión documental administrativa a partir del ZIP 1.0.0. No hay cambios de reglas, esquemas, API, scheduler, WooCommerce ni autorización de ofertas. La auditoría de diferencia de archivos comprueba que los módulos existentes permanecen idénticos excepto el enlace de Herramientas y el registro/encabezado de versión en el archivo principal. Se conserva la regresión 1.0.0 y evidencia 0.2.56 sin declararlas como ejecutadas de nuevo.

| Comprobación | Resultado en esta preparación |
|---|---|
| JSON de ayuda y referencias a 74 rutas; 13 etapas de guía, 82 entradas de manual y 174 FAQ | Validado estáticamente, destinos registrados y anclas presentes cuando se usan. |
| Títulos únicos, categorías, integridad de referencias, texto estático | Validado. |
| Sintaxis de JavaScript (4 archivos de assets) | `node --check` correcto. |
| Búsqueda local, consultas con acentos y variantes, 2% de utilidad, 429, cron, discrepancias y sin resultados | `node tests/help-search.test.js` correcto. |
| Navegación, filtro, paginación, estados vacíos y reset | `node tests/help-interaction.test.js` correcto, con un contrato DOM de prueba; no es render visual de un navegador. |
| Aislamiento de ayuda: solo hooks de administración, verificación de capacidad, escape y enlaces fijos | Revisión estática; se añade prueba PHP con stubs para comprobar permisos, render y escape. |
| PHP lint y prueba de render `tests/help-center-smoke.php` | Pendiente de ejecutar: PHP CLI no está disponible en este entorno. |
| Verificación visual en navegador y WordPress real | Pendiente: el navegador local no tiene binario funcional y no hay WordPress instalado; no se afirma que se haya probado el render real. |
| Ciclo comercial de producción, servidor cron sin tráfico y recepción de correo | Los pendientes de 1.0.0 siguen siendo criterios de aceptación; no se solicitó ni forzó nueva descarga. |

Ejecutar en entorno con PHP y OpenSSL: `sh tests/run.sh` (Linux/macOS) o `powershell -NoProfile -File .\tests\run.ps1` (Windows), que incluye los smoke tests PHP y, si Node está disponible, pruebas JS. Después instalar 1.0.1 en staging, abrir Herramientas, comprobar tarjeta, tres apartados, filtro de manual, dos búsquedas de FAQ, desplegable y enlace; después revisar que siguen guardadas la autorización de ofertas, preferencias y programación. No es necesario repetir la importación o alterar cuotas solo por este módulo documental.
