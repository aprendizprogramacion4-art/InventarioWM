# Flujo de conteo físico con aprobación

## Objetivo

El conteo físico permite comparar las existencias registradas en Inventario WM con las unidades que se encuentran realmente en la tienda. A partir de esta mejora, registrar el resultado no modifica inmediatamente el inventario: primero queda pendiente de revisión administrativa.

La finalidad es evitar que una diferencia se convierta en un ajuste de stock sin una segunda revisión.

## Roles

- **Empleado:** puede registrar el conteo de un producto y consultar su estado. No puede aprobar ni rechazar el ajuste.
- **Administrador:** puede registrar conteos y, además, aprobarlos o rechazarlos. El rechazo exige un motivo.

Las acciones de aprobación y rechazo están protegidas por el middleware de rol de administrador.

## Ciclo de vida de un conteo

1. El usuario busca y selecciona un producto.
2. El sistema obtiene el saldo vigente del producto y lo conserva como saldo de referencia del conteo.
3. El usuario introduce la cantidad que encontró físicamente y, opcionalmente, una observación.
4. El sistema calcula la diferencia:

   `diferencia = cantidad física contada - stock al momento del conteo`

5. El registro queda en estado **Pendiente**. En este momento no se actualiza el producto y no se crea un movimiento.
6. El administrador revisa el registro y decide:
   - **Aprobar:** se aplica la diferencia al stock vigente y se registra el movimiento correspondiente.
   - **Rechazar:** debe indicar un motivo de al menos cinco caracteres. El stock permanece sin cambios.

Después de un rechazo es posible realizar un nuevo conteo para el mismo producto. Mientras exista un conteo pendiente, el sistema no permite enviar otro para ese producto.

## Cómo se aplica una aprobación

La aprobación no reemplaza ciegamente el stock actual por la cantidad física capturada. Aplica la diferencia que se calculó al contar sobre el saldo que existe en el momento de la aprobación:

`stock ajustado = stock vigente al aprobar + diferencia capturada`

Esta regla conserva los movimientos legítimos que se hayan registrado después del conteo.

### Ejemplo con una diferencia negativa

- Stock registrado cuando se hizo el conteo: 50 unidades.
- Cantidad encontrada: 46 unidades.
- Diferencia guardada: -4 unidades.
- Antes de la revisión se registra una entrada posterior de 5 unidades; el stock vigente pasa a 55.
- Al aprobar, el sistema aplica -4 sobre las 55 unidades.
- Nuevo stock: 51 unidades.

El movimiento de ajuste conserva como saldo anterior 55 y saldo posterior 51. La entrada posterior al conteo no se pierde ni se sobrescribe.

### Otros escenarios

| Stock al contar | Cantidad encontrada | Diferencia | Resultado al aprobar |
|---:|---:|---:|---|
| 50 | 50 | 0 | Se aprueba sin crear movimiento. |
| 50 | 53 | +3 | Se registra una entrada de 3 unidades. |
| 50 | 46 | -4 | Se registra una salida de 4 unidades. |

Si aplicar la diferencia al saldo vigente produciría un stock negativo o superior al límite permitido, el sistema no aprueba el ajuste. El administrador debe revisar los movimientos posteriores o solicitar un nuevo conteo.

## Estados del registro

| Estado | Significado |
|---|---|
| **Pendiente** | Conteo enviado. No modifica el stock y espera decisión administrativa. |
| **Aprobado** | Revisión aceptada. La diferencia ya fue aplicada, o se confirmó que no había diferencia. |
| **Rechazado** | Revisión no aceptada. Conserva el motivo y no modifica el stock. |
| **Histórico aplicado** | Conteo registrado antes de implementar este flujo. Los ajustes correspondientes ya se habían aplicado con el comportamiento anterior. |

Los registros históricos se conservan y no se reinterpretan como pendientes.

## Información de trazabilidad

Cada registro conserva:

- Producto, SKU y nombre guardados como referencia histórica.
- Stock registrado al momento del conteo.
- Cantidad física encontrada y diferencia calculada.
- Usuario que realizó el conteo y observación inicial.
- Estado de revisión.
- Usuario que aprobó o rechazó y fecha de revisión.
- Motivo u observación de la decisión administrativa.
- Saldo antes y después del ajuste, cuando fue aprobado.

Los movimientos de ajuste también se guardan en el historial general de movimientos, con el usuario que aprobó y los saldos anterior y posterior.

## Protecciones adicionales

- Solo se permite un conteo pendiente por producto.
- Un conteo ya aprobado o rechazado no se puede volver a revisar.
- Un producto con un conteo pendiente no se puede eliminar.
- La aprobación y el movimiento de ajuste se ejecutan dentro de una transacción. Si no se puede guardar el movimiento, el stock y el estado del conteo no quedan parcialmente actualizados.
- Los formularios de aprobación y rechazo tienen límite de frecuencia.
- Los conteos anteriores a esta mejora mantienen su historial y se identifican con el estado **Histórico aplicado**.

## Archivos principales

- Controlador: `app/Http/Controllers/InventoryCountController.php`
- Modelo: `app/Models/InventoryCount.php`
- Vista: `resources/views/stock-count/index.blade.php`
- Rutas: `routes/web.php`
- Migración del flujo: `database/migrations/2026_12_07_000003_add_review_workflow_to_inventory_counts_table.php`
- Pruebas: `tests/Feature/PhysicalInventoryCountTest.php`

## Pruebas relacionadas

La prueba `PhysicalInventoryCountTest` valida, entre otros escenarios:

- Registro pendiente sin modificar existencias.
- Aprobación de diferencias positivas, negativas y cero.
- Rechazo con motivo obligatorio.
- Restricción de aprobación para empleados.
- Bloqueo de conteos pendientes duplicados.
- Conservación de movimientos registrados después del conteo.
- Protección contra eliminación de productos con conteos pendientes.
- Reversión transaccional cuando falla la creación del movimiento.

Para ejecutar las pruebas:

```bash
php artisan test --filter=PhysicalInventoryCountTest
```

Para ejecutar toda la suite:

```bash
php artisan test
```
