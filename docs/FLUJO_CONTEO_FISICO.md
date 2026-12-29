# Flujo de conteo físico con aprobación

## Objetivo

En **Operación → Verificar existencias**, compara el saldo registrado con las unidades que encontraste. Al enviar el conteo, queda pendiente y el saldo se conserva hasta la aprobación. Puedes [probar el flujo con un producto de ejemplo](GUIA_DE_USO.md#revisar-un-conteo-físico).

Pulsa **Ver conteos** para saltar al historial. Para contrastar un ajuste con las entradas o salidas del producto, usa **Ver movimientos**.

## Roles

- El **empleado** con permiso de conteos puede registrar el conteo de un producto y consultar su estado. No puede aprobar ni rechazar el ajuste.
- El **administrador** puede registrar conteos y, además, aprobarlos o rechazarlos. El rechazo exige un motivo.

Las acciones de aprobación y rechazo están protegidas por el middleware de rol de administrador.

## Ciclo de vida de un conteo

1. En **Verificar existencias**, busca y selecciona un producto.
2. Indica la cantidad física total, entre 0 y 1.000.000 de unidades enteras. Puedes añadir una observación.
3. Pulsa **Enviar verificación para revisión**. Al guardar el conteo, el sistema consulta el saldo vigente del producto y lo conserva como referencia.
4. El sistema calcula la diferencia mediante esta fórmula.

   `diferencia = cantidad física contada - stock al momento del conteo`

5. El registro queda en estado **Pendiente**. En este momento no se actualiza el producto y no se crea un movimiento.
6. El administrador despliega **Revisar conteo** en la fila pendiente y elige una acción.
   - **Aprobar ajuste** aplica la diferencia al saldo vigente. Solo crea un movimiento cuando la diferencia es distinta de cero.
   - **Rechazar conteo** exige un motivo de 5 a 450 caracteres. El stock permanece sin cambios.

Después de un rechazo es posible realizar un nuevo conteo para el mismo producto. Mientras exista un conteo pendiente, el sistema no permite enviar otro para ese producto.

## Cómo se aplica una aprobación

El sistema aplica la diferencia calculada al contar sobre el saldo vigente al aprobar.

`stock ajustado = stock vigente al aprobar + diferencia capturada`

Esta regla conserva los movimientos legítimos que se hayan registrado después del conteo.

### Ejemplo con una diferencia negativa

El sistema muestra 50 unidades y encuentras 46. La diferencia guardada es de −4. Antes de la revisión llega una entrada de 5 unidades que eleva el saldo a 55. Al aprobar el conteo, el sistema resta 4 a las 55 vigentes. Quedan **51 unidades**.

El movimiento de ajuste conserva como saldo anterior 55 y saldo posterior 51. La entrada posterior al conteo no se pierde ni se sobrescribe.

### Otros escenarios

| Stock al contar | Cantidad encontrada | Diferencia | Resultado al aprobar |
|---:|---:|---:|---|
| 50 | 50 | 0 | Se aprueba sin crear movimiento. |
| 50 | 53 | +3 | Se registra una entrada de 3 unidades. |
| 50 | 46 | -4 | Se registra una salida de 4 unidades. |

Si aplicar la diferencia al saldo vigente produciría un stock negativo o superior al límite permitido, el sistema no aprueba el ajuste. El conteo sigue pendiente. Revisa las entradas y salidas posteriores. Si necesitas repetir el conteo, rechaza el pendiente con un motivo antes de registrar el nuevo.

## Estados del registro

| Estado | Significado |
|---|---|
| **Pendiente** | Conteo enviado. No modifica el stock y espera decisión administrativa. |
| **Aprobado** | Revisión aceptada. La diferencia ya fue aplicada, o se confirmó que no había diferencia. |
| **Rechazado** | Revisión no aceptada. Conserva el motivo y no modifica el stock. |
| **Histórico aplicado** | Conteo registrado antes de implementar este flujo. Los ajustes correspondientes ya se habían aplicado con el comportamiento anterior. |

Los registros históricos se conservan y no se reinterpretan como pendientes.

## Información de trazabilidad

El administrador puede filtrar por fechas, estado o texto y pulsar **Exportar historial CSV**. El archivo incluye los datos del conteo y de la revisión.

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

- [Controlador](../app/Http/Controllers/InventoryCountController.php)
- [Modelo](../app/Models/InventoryCount.php)
- [Vista](../resources/views/stock-count/index.blade.php)
- [Rutas](../routes/web.php)
- [Migración del flujo](../database/migrations/2026_12_07_000003_add_review_workflow_to_inventory_counts_table.php)
- [Pruebas](../tests/Feature/PhysicalInventoryCountTest.php)

## Pruebas relacionadas

La clase `PhysicalInventoryCountTest` verifica las principales reglas del flujo.

- Registro pendiente sin modificar existencias.
- Aprobación de diferencias positivas, negativas y cero.
- Rechazo con motivo obligatorio.
- Restricción de aprobación para empleados.
- Bloqueo de conteos pendientes duplicados.
- Conservación de movimientos registrados después del conteo.
- Protección contra eliminación de productos con conteos pendientes.
- Reversión transaccional cuando falla la creación del movimiento.

Para ejecutar solo las pruebas de conteo, usa este filtro.

```bash
php artisan test --filter=PhysicalInventoryCountTest
```

Para comprobar los demás módulos, ejecuta la [suite completa](PRUEBAS_Y_CALIDAD.md).

```bash
php artisan test
```
