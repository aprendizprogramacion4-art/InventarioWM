# Compras y control de inventario

## Prueba guiada en Codespaces

Usa una base de prueba con `php artisan inventory:test --host=0.0.0.0` y el puerto privado 8010. Antes, compila los recursos con `npm ci` y `npm run build`. Esta entrega reutiliza el esquema del PR #194.

1. Ingresa como administrador y abre **Guía rápida**. Usa Anterior, Siguiente, Escape y los enlaces de cada paso. El empleado ve dos pasos y el administrador cuatro.
2. Registra un proveedor y asígnalo a dos productos nuevos sin salidas. Para el primero define mínimo 10, existencias 2 y costo de $1.000. Para el segundo usa mínimo 8, existencias 3 y costo de $2.000.
3. Abre **Compras → Agrupar por proveedor**. Selecciona ambos productos. Sin órdenes previas deben sugerirse 8 y 5 unidades, por $18.000 COP en total. Se pueden marcar hasta cinco productos de la misma página. Cambiar de página reinicia la selección.
4. Abre la revisión en dos pestañas. Confirma en una y vuelve a confirmar en la otra. Solo debe existir una orden. Si cambió un faltante, revisa la propuesta actualizada. Si ya quedó cubierto, vuelve a seleccionar los artículos restantes.
5. Abre el detalle y descarga la orden PDF. Revisa el número, el proveedor, la referencia, los SKU, las cantidades, el precio y el total. El archivo se genera en el navegador. Usa nombres actuales del catálogo y costos de la orden. No incluye observaciones internas. La fuente admite caracteres latinos y sustituye símbolos no compatibles por signos de interrogación.
6. Recibe parte del pedido. El inventario debe aumentar en lo recibido y lo pendiente debe disminuir en igual cantidad. Comprueba **Compras → Evaluar proveedores**. La orden permanece abierta hasta la última recepción. Compara los plazos de 7, 15 y 30 días. Una orden cerrada sin fecha de recepción queda fuera del promedio y del porcentaje. El plazo elegido es una referencia interna.
7. Registra y recibe una segunda compra manual del mismo producto con otro proveedor. En **Ficha del producto → Historial y comparación de costos** revisa las últimas doce recepciones y el último costo de cada proveedor. Esta vista cubre las recepciones de órdenes, excluye cambios manuales y no sustituye una cotización.
8. En **Inventario → Clasificación ABC** comprueba los valores al costo. El orden usa valor descendente y desempata por identificador. Cada artículo se clasifica con el acumulado anterior. A empieza por debajo de 80 %, B desde 80 % hasta antes de 95 % y C desde 95 % o sin valor. Los filtros conservan el acumulado global.
9. En **Revisar capital** solo cuentan productos con existencias positivas, creados antes de los últimos 90 días calendario y sin movimientos en ese intervalo. La valoración usa el costo actual. Un catálogo nuevo dará cero.
10. Inicia sesión en otro navegador de prueba. Desde **Configuración → Historial de sesiones y dispositivos**, identifica el segundo acceso por fecha y dispositivo. Revócalo y actualiza la segunda ventana. Debe volver al inicio de sesión. La primera permanece abierta. Los accesos antiguos sin identificador requieren volver a ingresar para participar en el control por dispositivo. El historial sin cierre no acredita actividad en tiempo real.

## Medición local opcional

Con APP_ENV=local y la configuración sin caché, inicia una sesión de desarrollo en el puerto privado 8000.

```bash
php artisan config:clear
INVENTORY_PROFILE=true INVENTORY_SLOW_QUERY_MS=100 php artisan serve --host=0.0.0.0 --port=8000
```

Navega por las pantallas. En otra terminal, para el canal estándar de archivos, ejecuta `grep inventory.profile storage/logs/laravel.log | tail -10`. Cada registro muestra la ruta por nombre, duración en ms, pico de memoria en MiB, número y tiempo de consultas y hasta diez consultas lentas con ubicación en la aplicación cuando se encuentra disponible. No se registran el texto SQL, los datos enviados ni las URL en estas métricas. Para desactivar la medición reinicia el servidor sin las dos variables. Solo se aplica al entorno local con el servidor de desarrollo habitual.

## Pruebas de regresión

```bash
CODESPACES=false TRUSTED_PROXIES= php artisan test --filter='PurchaseAnalysisTest|PurchaseOrderTest|WorkspaceInsightsAccessTest|SmartInventoryTest'
CODESPACES=false TRUSTED_PROXIES= php artisan test
```
