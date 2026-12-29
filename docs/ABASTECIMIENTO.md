# Órdenes de compra y entregas de proveedores

[Documentación](README.md) · [Guía de uso](GUIA_DE_USO.md) · [Arquitectura](ARQUITECTURA.md)

**Elige un solo camino para cada lote físico.** Una recepción de compra, una aprobación de unidades del portal y una entrada manual suman existencias de forma independiente. Compartir una referencia entre ellas no las concilia automáticamente. Antes de confirmar, revisa **Entradas y salidas**.

| Situación | Quién inicia | Cuándo aumenta el saldo |
|---|---|---|
| El negocio pide mercancía y necesita controlar lo que falta por recibir | El administrador crea una orden | Al confirmar cada recepción en **Órdenes de compra** |
| El proveedor informa una entrega para que el negocio la revise | El proveedor envía una entrega | Al aprobar unidades en **Revisar entregas** |
| Llegan unidades sin orden ni entrega en el portal | El administrador o un empleado autorizado registra una entrada | Al guardar el movimiento en **Inventario** |

En las dos primeras opciones, cada recepción o aprobación actualiza el costo de la ficha con el costo unitario de la línea. Si cambia, queda registrado en **Historial de cambios**. El valor al costo del inventario se calcula con ese costo vigente para todas las unidades del producto.

## Encontrar un pedido o una entrega

En **Abastecimiento**, el administrador dispone de tres opciones. **Proveedores** reúne las fichas y el acceso al portal. En **Órdenes de compra → Filtrar órdenes**, busca por proveedor, referencia, producto, estado o fechas. En **Revisar entregas → Filtrar entregas**, localiza los envíos de los proveedores. Al volver a abrir los resultados, el formulario indica cuántos filtros siguen activos.

El proveedor ve **Mis entregas**, con el nombre de su empresa, el total de envíos y el historial de revisión. Solo puede consultar los envíos asociados a su cuenta.

## Recibir una orden de compra

El siguiente ejemplo continúa el [primer recorrido](GUIA_DE_USO.md#primer-recorrido) con 9 unidades de `CAJA-01`.

1. Como administrador, registra **Empaques Norte** en **Proveedores → Registrar proveedor**. Puedes crear una orden aunque el proveedor carezca de acceso al portal.
2. Abre **Órdenes de compra → Nueva compra**, elige el proveedor y escribe la referencia `OC-01`. Selecciona `CAJA-01`, solicita **10** unidades a **1100** COP por unidad y pulsa **Crear orden de compra**. La orden admite de uno a cinco productos distintos.
3. Cuando llegue la primera parte, abre la orden, escribe **6** y pulsa **Confirmar recepción**. Al recibir el resto, escribe solo las **4** unidades de la segunda recepción.

| Momento | Estado de la orden | Recibidas en total | Pendientes | Saldo del producto |
|---|---|---:|---:|---:|
| Crear la orden | Pendiente | 0 | 10 | 9 |
| Confirmar 6 | Parcialmente recibida | 6 | 4 | 15 |
| Confirmar 4 | Recibida | 10 | 0 | 19 |

Verifica las dos operaciones en **Historial de mercancía recibida** dentro de la orden. Una recepción requiere al menos una cantidad positiva y ninguna línea puede superar su saldo pendiente. En una orden con varios productos deben completarse todas las líneas para que figure como **Recibida**.

## Acceso al portal

Una ficha en **Proveedores** puede aparecer como **Sin acceso**. Crear la ficha comercial no crea una cuenta de inicio de sesión.

1. Como administrador, abre **Proveedores → Editar** en la fila correspondiente. En **Acceso al portal**, revisa el nombre de la persona e indica un usuario único. Admite letras sin tilde, números, puntos, guiones y guiones bajos.
2. Escribe una contraseña de al menos ocho caracteres, confírmala y pulsa **Crear acceso al portal**. La cuenta queda activa y vinculada a ese proveedor. El formulario de la ficha comercial se guarda por separado.
3. Abre otro perfil del navegador e inicia sesión con esa cuenta. Verás **Mis entregas**. Puedes mantener la sesión administrativa en el primer perfil para revisar lo que envíes.

Cada proveedor admite una cuenta. **Actualizar credenciales** exige una nueva contraseña y revoca las sesiones anteriores. Si la cuenta estaba inactiva, seguirá inactiva. Usa **Activar acceso del proveedor** o **Desactivar acceso del proveedor** para cambiar su estado. Ambos cambios requieren volver a iniciar sesión.

## Enviar y revisar una entrega

1. **Proveedor.** Abre **Mis entregas → Registrar una entrega**. El formulario ofrece hasta cinco líneas. Por línea, elige un producto del catálogo, propone uno nuevo o selecciona un faltante anterior. Completa cantidad y costo unitario. Pulsa **Enviar entrega para revisión**. El saldo permanece igual.
2. **Administrador.** Abre **Revisar entregas** y comprueba la referencia, el proveedor y lo recibido físicamente. Si existe una propuesta, confirma primero el SKU, la categoría, el mínimo y el precio de venta. **Aprobar producto y agregar al catálogo** crea la ficha con cero unidades.
3. **Administrador.** En **Aprobar unidades**, escribe la cantidad recibida en esta ocasión y pulsa **Aprobar y sumar al stock**. Repite por cada línea. Consulta el **Historial inalterable** de la entrega para identificar quién tomó cada decisión.

El proveedor puede buscar productos vinculados a su empresa o sin proveedor asignado. Para proponer uno nuevo, deja vacía la búsqueda e indica nombre y categoría propuesta. El SKU propuesto es opcional.

### Corregir una línea o resolver faltantes

| Caso | Acción | Efecto |
|---|---|---|
| Datos erróneos en una línea de catálogo pendiente, sin aprobaciones ni complementos | El administrador indica el motivo y pulsa **Devolver esta línea**. El proveedor abre la entrega, corrige y pulsa **Reenviar línea corregida**. | Vuelve a revisión sin modificar existencias. La devolución es una solicitud de corrección. |
| El proveedor envía después parte de lo que faltaba | Al registrar otra entrega selecciona **Completar faltantes de una entrega anterior** e indica cuántas unidades aporta. | El complemento reserva esas unidades en la línea original. Se suman al aprobar el complemento. Si se devuelve para corrección, se libera la reserva. |
| Ya no llegará el resto | El administrador escribe el motivo y pulsa **Cerrar unidades faltantes**. | Se cierra todo el faltante disponible de esa línea. El saldo permanece igual y se conservan las unidades ya aprobadas. |

Los motivos de devolución y cierre deben tener entre 3 y 500 caracteres. Para calcular cuánto puede aprobarse o cerrarse en la línea original, resta de la cantidad declarada las unidades aprobadas directamente, las cerradas y las declaradas en complementos que no estén devueltos.

### Ejemplo con entrega parcial y complemento

Tras completar `OC-01`, el proveedor registra **otro lote** de 10 cajas a 1200 COP. El saldo inicial es 19.

| Decisión | Disponible para resolver en la línea original | Saldo del producto |
|---|---:|---:|
| El proveedor declara 10 | 10 | 19 |
| El administrador aprueba las 6 recibidas | 4 | 25 |
| El proveedor envía un complemento de 2 | 2 | 25 |
| El administrador aprueba 2 en el complemento | 2 | 27 |
| El administrador cierra las 2 que no llegarán | 0 | 27 |

De las 10 declaradas, 8 entraron al inventario y 2 quedaron cerradas como faltantes. El historial de movimientos muestra dos entradas, una por 6 y otra por 2. Si una operación falla por cambios en el saldo o en la línea, actualiza el detalle y verifica el historial antes de reintentar.

**Pruebas relacionadas** · [Órdenes](../tests/Feature/PurchaseOrderTest.php) · [Recepciones e informes](../tests/Feature/PurchaseOrderReportingTest.php) · [Portal y aprobaciones](../tests/Feature/SupplierDeliveryWorkflowTest.php)
