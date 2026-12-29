# Operaciones de Inventario WM

## Actualizar una instalación existente

Antes de cambiar de versión, detén las escrituras y ejecuta `php artisan inventory:backup` sobre la instalación actual de SQLite. Comprueba que se creó la copia. Conserva también los perfiles privados de almacenamiento local. Actualiza el código después de integrar los cambios.

```powershell
git switch main
git pull --ff-only origin main
composer install
php artisan migrate:status
php artisan migrate
npm.cmd ci
npm.cmd run build
php artisan optimize:clear
```

El rediseño de las pantallas no requiere cambios de esquema. El comando `migrate` aplica únicamente las migraciones pendientes de tu instalación. No uses `migrate:fresh` en una instalación con datos. Las fotos quedan dentro de la base de datos y aumentan el tamaño del respaldo. La aplicación sigue operando con una sola bodega y cantidades enteras.

En el escritorio, confirma que `/login` muestra la ilustración de las cajas. Si sigue la pantalla anterior, verifica la rama, la carpeta del servidor y la [compilación local](../README.md#actualizar-la-interfaz-de-una-instalación-existente).

## Consultar antes de comprar

1. Abre la campana. El contador representa grupos de alertas sin leer. Reposición incluye agotados. Solo administración ve las entregas pendientes.
2. Al marcar como leída una alerta, el registro continúa disponible. Las preferencias y los últimos ocho cambios de cantidades observados se conservan en ese navegador para esa cuenta. Al recargar la página o abrir la campana se vuelven a consultar los datos. Si cambia un producto y el total sigue igual, el grupo puede seguir marcado como leído.
3. En **Actividad del inventario**, selecciona 7, 30 o 90 días. El intervalo incluye hoy y se compara con el bloque anterior de igual duración. La línea acumula entradas menos salidas desde cero. Una cifra negativa indica que se retiraron más unidades de las que entraron.
4. Pulsa `/` fuera de un formulario para buscar. Abre la ficha pulsando el nombre. La sugerencia suma el mínimo y siete días de salidas estimadas según el promedio de los últimos 30 días, redondea hacia arriba y descuenta las existencias actuales. Incluye todas las salidas, incluso bajas. Revisa el historial y las compras pendientes antes de hacer un pedido.

## Registrar productos

En **Inventario → Nuevo producto**, abre **Ubicación, presentación y foto** e indica la ubicación y la presentación si las conoces. Una caja se cuenta como una unidad. Cambiar la presentación no recalcula movimientos. La foto admite JPG, PNG y WebP de hasta 512 KB y 1600 × 1600 píxeles. El borrador manual se guarda solo en esa pestaña para la sesión actual, sin la foto. Puedes eliminarlo después de guardar.

Para usar un lector USB o escribir el código directamente, abre **Escanear producto** y pulsa **Abrir ficha**. En un navegador compatible con BarcodeDetector, el botón del buscador lee una foto con un código de barras o QR que contenga el SKU. La lectura se realiza en el dispositivo. Comprueba el resultado y pulsa Buscar.

### Pegar desde Excel

Como administrador, crea las categorías antes de importar y abre **Nuevo producto → Pegar varios productos desde Excel**. Copia hasta 50 filas sin encabezados, con estas cinco columnas contiguas.

| SKU | Nombre | Categoría existente | Cantidad inicial | Mínimo |
|---|---|---|---:|---:|
| PAP-001 | Papel carta | Papelería | 10 | 3 |
| PAP-002 | Carpeta azul | Papelería | 0 | 2 |

Pega las celdas, revisa las filas y confirma el lote. Los precios se inicializan en cero. Si una fila no cumple las reglas, corrígela y repite la revisión. No se actualizan productos existentes. Las entradas iniciales y la auditoría se guardan junto con los productos en una transacción.

## Movimientos y trazabilidad

Selecciona un producto y revisa la cantidad y el saldo previsto antes de confirmar. La devolución recibida suma unidades. Devolución al proveedor, daño, pérdida, vencimiento y consumo interno restan unidades. Una devolución manual no cambia las órdenes de compra. Si la recepción ya se registró mediante compras o entregas, no hagas otra entrada manual.

Si cambias de causa a **Movimiento general**, se conserva el tipo de movimiento que elegiste. Revisa si corresponde sumar o restar. Si indicas un vencimiento, escribe también el lote y comprueba ambos datos en la confirmación. Puedes buscar por lote y causa en **Entradas y salidas → Filtrar movimientos**. El recuento de filtros activos se mantiene visible al cerrar el panel. El saldo disponible corresponde al producto completo. No se descuenta automáticamente ningún lote.

## Administración e informes

**Administración → Configuración** muestra los últimos 20 accesos correctos registrados desde la actualización y permite editar la identificación de la empresa. El nombre aparece en el encabezado del Excel. Para incluir los datos de contacto y el logotipo, abre **Informes**, aplica las fechas y selecciona **Imprimir / Guardar PDF**. Revisa la vista previa del navegador.

En [Informes](imagenes/informes.png), usa **Descargar inventario Excel** para el catálogo completo. Con los recursos de Vite compilados, **Descargar PDF corporativo** genera un resumen. Para recorrer la página sin imprimirla, pulsa la sección que quieres revisar.

El manifiesto permite que navegadores compatibles ofrezcan instalar la aplicación desde HTTPS. Se necesita conexión al servidor. No se guardan operaciones sin conexión.
