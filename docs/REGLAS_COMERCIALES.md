# Reglas comerciales

> **Actualización 1.1.0:** el modo integral autorizado también crea categorías, importa y publica fichas válidas con imagen, sin máximo diario de candidatos. Las instrucciones de borradores y aprobación manual de este documento corresponden al modo clásico, que se conserva. Consulte [Modo integral](MODO_INTEGRAL.md) y [pruebas de la versión](PRUEBAS_1.1.0.md).

## Precio y utilidad

El costo Deltron se interpreta en USD sin IGV según la especificación. El tipo de cambio y su fuente son configurables, no se actualizan automáticamente desde servicios externos. El costo PEN se redondea a céntimos; margen fijo o porcentaje sobre costo; comisiones fija y porcentual sobre costo; mínimo neto; redondeo final neto (`cent`, `up_010`, `up_100`). WooCommerce recibe neto, solo si moneda, clase y tasa fiscal coinciden. El total mostrado añade IGV una sola vez. Prioridad producto > categoría > marca > general; reglas múltiples ambiguas se retienen. No se altera el precio de productos ajenos. Precio protegido o variación inusual queda pendiente; el administrador revisa la vista comercial y puede aprobar el precio regular con copia previa.

Ejemplo PDF: USD100 × 3,75 = S/375; margen 20% = S/75; neto S/450; IGV 18% S/81; total S/531. Caso Epson: USD26,30 × 3,75 = S/98,63; margen fijo S/20; neto antes de redondeo S/118,63; redondeo superior S/119; IGV S/21,42; total S/140,42. Los valores de prueba no son parámetros obligatorios de todas las tiendas.

## Almacenes e inventario

Política aprobada: Lima Principal 000, Surquillo 005 y Compuplaza 007 combinados; no incluir provincias. Si `hay_mas` es verdadero, usar hasta 20 como referencia conservadora por almacén, respetando un límite informado inferior. Descontar reserva configurable (10 en la prueba) una vez sobre total; nunca negativo. Datos de almacén ausentes, duplicados o no verificables se retienen, no se convierten a cero. En campaña se usa la intersección ordinaria/promocional por almacén antes de descontar reserva. No se combina stock para simular disponibilidad inexistente de una promoción. Ejemplo 30 de referencia menos 10 = 20. Se conserva el inventario vendido en el mismo corte por checkpoint de fecha comercial. No garantiza reserva, compras o stock en tiempo real en Deltron. Al hacer pedido, confirmar disponibilidad y costo con proveedor.

## Ofertas

La decisión comercial acordada ante discrepancias de una misma campaña es tomar el **mayor costo informado entre catálogo y detalle del mismo ID** cuando la diferencia relativa al menor costo no supera la tolerancia. Ejemplo USD1149 y USD1146: usar 1149 (0,262% aprox.). Tolerancia configurable (5% referencia; rango 0–20), modo estricto disponible. Si excede límite, si no se explica la referencia promocional general, si hay contradicción fiscal o falta evidencia, retener para revisión. El proveedor no confirmó cuál precio se factura en toda circunstancia; esta política protege la utilidad, no garantiza la factura.

Después de conciliar cada ID, elegir el menor costo entre campañas individuales verificadas, estrictamente inferior al costo regular y con cobertura de todo el inventario local. Campañas por cantidad, combos pagados y vencidas no se aplican a venta individual. Un regalo distinto, explícitamente gratuito y acreditado en detalle junto con una sola unidad principal puede admitirse; no se crea producto extra ni se descuenta su valor del costo del principal. La comercialización posterior del regalo queda fuera del plugin.

Normal = precio regular comercial vigente con utilidad y redondeo; rebajado = menor costo promocional válido con la misma política comercial. Si el descuento desaparece al redondear o no existe una oferta válida, no inventar descuento; un único precio se conserva como regular. No usar la rebaja de ayer como precio normal. En el ejemplo Lenovo regular USD1246 y oferta USD1149, TC 3,75, margen fijo S/20: S/4693 y S/4329 netos, S/5537,74 y S/5108,22 con IGV. Si se detecta incertidumbre, mantener/retener según propiedad y vigencia; no asumir inexistencia de oferta. Oferta manual o alterada externamente se conserva.

La fecha de vigencia debe verificarse en detalle. La zona Lima es interpretación conservadora pendiente de confirmación oficial; la oferta no se extiende más allá del siguiente corte de medianoche Lima o fecha de campaña, la que ocurra antes. Se programa restauración de la base regular validada; el siguiente ciclo reevaluará el regular vigente. Si la restauración queda pendiente o se revoca la autorización con una oferta propia, se impide la compra de la oferta afectada hasta revisar. Las escrituras de oferta no cambian la cantidad de inventario. La autorización se concede por instalación, y se puede revocar; revisar/retirar ofertas propias antes de revocar. No se omiten controles para ofertas retenidas.

## Garantías, disponibilidad y revisión

Términos por categoría WooCommerce; meses y texto opcionales, sin presumir garantía. Excepción por producto puede sustituir o dejar vacíos ambos campos. Si categorías múltiples tienen reglas diferentes, no mostrar información contradictoria; definir excepción. El texto se añade dinámicamente a descripción pública estándar de productos Deltron publicados y vinculados; no modifica texto original ni ajenos.

Ausencias o datos viejos: conservar/advertir o bloquear compra según política, no borrar ni despublicar automáticamente. Ante problemas de datos o API, mantener la última captura válida. Candidatos ambiguos se retienen: no aprobar automáticamente por nombre o número de parte.
