# Guía de uso de Inventario WM

[Documentación](README.md) · [Inicio de la demo](../README.md#iniciar-una-demo-local) · [Compras y entregas](ABASTECIMIENTO.md)

## Iniciar sesión y orientarse

1. Abre `/login`, escribe tu usuario y tu contraseña y pulsa **Entrar**. El botón con el ojo muestra la contraseña mientras está activado. Vuelve a pulsarlo para ocultarla.
2. En el escritorio, el menú de la izquierda agrupa las tareas de operación, abastecimiento y administración. En el celular, toca las tres líneas de la cabecera. El proveedor entra directamente a **Mis entregas**.
3. Pulsa tu nombre o tu foto para abrir la cuenta. Allí puedes editar tu perfil, elegir el tema **Sistema**, **Claro** u **Oscuro** y cerrar sesión.
4. Si administras el catálogo y aún está vacío, sigue el [primer recorrido](#primer-recorrido). En cualquier momento puedes desplegar **¿Cómo usar Inventario WM?** encima del catálogo.

![Acceso con selector de tema y control para mostrar la contraseña](imagenes/acceso.png)

## Cómo funciona el inventario

Cada producto tiene un código único (SKU), una categoría y un saldo en unidades. El administrador define su mínimo y puede asociar un proveedor. Cada vez que el saldo cambia, el sistema guarda el movimiento y actualiza las existencias en la misma operación. Si falla una de las dos partes, ambas se cancelan.

| Qué ocurrió | Quién lo registra | Cuándo cambia el saldo |
|---|---|---|
| Se creó un producto con unidades iniciales | Administrador | Al guardar, se registra una entrada desde cero por la cantidad inicial. |
| Hubo una venta, un consumo o una entrada manual | Empleado autorizado o administrador | Al guardar el movimiento con su motivo. Si la salida supera el saldo, se rechaza y se conservan las unidades. |
| Se hizo un pedido de compra | Administrador | Al confirmar cada recepción, solo por las unidades recibidas. |
| Un proveedor envió una entrega | Proveedor y administrador | Al aprobar el administrador las unidades de cada línea. Puede aprobarlas por partes. La propuesta de un producto nuevo se revisa por separado. |
| El conteo físico difiere del sistema | Empleado autorizado o administrador, con aprobación del administrador | Al aprobar se aplica la diferencia al saldo vigente. Así se conservan los movimientos posteriores al conteo. |
| Se editó el nombre, el mínimo o el precio de un producto | Administrador | Las unidades se conservan. La edición queda en **Historial de cambios**. |

**Registra cada lote una sola vez.** Si confirmaste una recepción o aprobaste unidades del proveedor, una entrada manual volvería a sumarlas. El sistema trata las recepciones y las aprobaciones como operaciones independientes, aunque compartan referencia. Consulta [compras y entregas](ABASTECIMIENTO.md) para elegir el flujo adecuado.

### Buscar productos y revisar saldos

En **Inventario**, el resumen superior siempre corresponde al catálogo completo. **Ver lista** abre todos los productos por reponer. En el catálogo puedes buscar por nombre, código, categoría, ubicación o proveedor. Pulsa `/` fuera de un campo de escritura para ir al buscador. Los filtros se conservan al cambiar de página. Usa **Quitar filtros** para volver a ver todos los productos.

![Resumen general y catálogo de prueba](imagenes/inventario.png)

**Escanear producto** abre la ficha mediante el código exacto. **Actividad del inventario** muestra las entradas y salidas de 7, 30 o 90 días. **Riesgo de agotamiento a 7 días** abre el centro de notificaciones. Allí puedes revisar qué productos podrían agotarse aunque todavía superen el mínimo. Consulta [cómo se calcula la cobertura](ACTIVIDAD_Y_PERMISOS.md#operación).

La barra de existencias cuenta productos, no unidades. Agrupa cada producto una sola vez. **Disponible** indica que supera el mínimo, **Stock bajo** que tiene unidades y está en el mínimo o por debajo, y **Agotado** que llegó a cero. Si hay tres con stock bajo y uno agotado, verás cuatro por reponer.

Activa **Vista compacta** para ver más filas sin reducir el tamaño de los códigos y las cifras. El navegador recuerda la opción cuando permite guardar preferencias.

| Filtro | Productos incluidos |
|---|---|
| Todos | Todas las coincidencias de la búsqueda. |
| Por reponer | Saldo igual o inferior al mínimo, incluidos los agotados. |
| Agotados | Saldo de cero unidades, incluso si el mínimo es cero. |
| Stock bajo | Quedan unidades y el saldo es igual o inferior al mínimo. |
| Disponibles | Saldo superior al mínimo. |

En el celular, toca **Ver catálogo** para saltar el resumen. Pulsa el nombre del producto para abrir la ficha. Usa la flecha al final de la fila para ver las acciones. **Ver historial** muestra el responsable, el motivo y los saldos de ese producto. **Registrar movimiento** deja el artículo seleccionado. En pantallas pequeñas encontrarás también los precios y el proveedor al desplegar la fila.

<img src="imagenes/movil.png" alt="Catálogo móvil en tema oscuro con las acciones de un producto visibles" width="300">

El **saldo previsto** se calcula con la cantidad disponible al seleccionar el producto. Al guardar, el sistema comprueba de nuevo las existencias. Si otra persona registró una salida mientras tenías abierto el formulario, el saldo final puede cambiar.

## Primer recorrido

En una [demo local](../README.md#iniciar-una-demo-local) puedes registrar un producto, provocar una alerta y comprobar un ajuste sin tocar la base habitual. Para completar todo el recorrido basta con la cuenta de administrador de la demo.

Al elegir **Nuevo producto** o **Registrar movimiento** se abre el formulario correspondiente. **Volver al catálogo** te lleva a la lista sin guardar. Si cambias de página, revisa el aviso sobre datos pendientes antes de descartarlos.

### Crear un producto

1. Pulsa **Crear primera categoría**, escribe `Empaque` y pulsa **Guardar categoría**. La demo comienza sin categorías. Una instalación normal incluye **General** al migrar y permite añadir otras desde **Categorías**.
2. En **Inventario → Nuevo producto**, registra **Caja pequeña** con código `CAJA-01` y categoría **Empaque**. Deja el proveedor vacío.
3. Indica **0** como cantidad inicial y **8** como nivel mínimo. Para este ejemplo usa **1000** de costo unitario y **1500** de precio de venta, en pesos colombianos. Guarda y busca `CAJA-01` en el catálogo.

El producto figura como **Agotado**. Una cantidad inicial positiva también genera una entrada con el motivo *Existencia inicial del producto*. Si ya registraste las unidades al crear la ficha, evita volver a sumarlas como entrada.

### Registrar entradas y salidas

En **Inventario → Registrar movimiento**, escribe al menos los dos primeros caracteres del nombre o del SKU, selecciona la sugerencia, elige el tipo y completa la cantidad y el motivo. Pulsa **Guardar movimiento** en cada paso.

| Operación sobre CAJA-01 | Motivo de ejemplo | Saldo esperado | Qué comprobar |
|---|---|---:|---|
| Entrada de 12 | Recepción inicial | 12 | El catálogo indica **Disponible**. |
| Salida de 4 | Empaque de pedidos | 8 | Al llegar al mínimo aparece **Stock bajo** y el producto entra en **Por reponer**. |
| Intento de salida de 9 | Pedido de prueba | 8 | El sistema avisa que falta stock. Solo hay dos movimientos. |

En **Entradas y salidas**, filtra por producto. Comprueba el responsable, el motivo y los saldos de cada movimiento. Si omites el motivo, el sistema rechaza la operación.

### Revisar un conteo físico

1. Abre **Verificar existencias** y selecciona `CAJA-01`. En **Unidades que encontraste** escribe **6**. Pulsa **Enviar verificación para revisión**. El saldo sigue en **8** y la diferencia pendiente es **−2**.
2. Antes de revisar el conteo, registra una entrada de **3** desde **Inventario** con el motivo *Entrada posterior*. Ahora hay **11**.
3. Como administrador, vuelve a **Verificar existencias** y abre **Revisar conteo** en la fila pendiente y pulsa **Aprobar ajuste**. El sistema aplica la diferencia de **−2** sobre **11** y quedan **9**.

**Resultado esperado.** El historial contiene cuatro movimientos con saldos finales de 12, 8, 11 y 9. El último es una salida de 2 asociada al conteo. El valor al costo de estas nueve cajas es 9.000 COP.

Para repartir la tarea, el administrador puede crear una cuenta en **Administración → Usuarios → Crear empleado**. Inicia sesión como empleado en otro navegador para registrar los movimientos y el conteo. Vuelve a la sesión administrativa para decidir el ajuste. Consulta el [flujo de conteo físico](FLUJO_CONTEO_FISICO.md) para ver cómo rechazar o repetir una verificación.

## Foto y nombre visible

Abre tu cuenta desde la cabecera y elige **Editar mi perfil**. Puedes elegir una foto JPG, PNG o WebP de hasta 10 MB. Revisa el recorte centrado y pulsa **Guardar cambios**. Para volver a las iniciales, pulsa **Quitar foto** y guarda.

El nombre inicial es el de la cuenta de empleado o proveedor. Para el administrador se usa el usuario de acceso. Si dejas **Nombre visible** vacío y guardas, se recupera el nombre inicial. El cambio solo afecta a tu cabecera. Para entrar y para registrar la autoría de movimientos se conserva el usuario de acceso.

La aplicación guarda el nombre personalizado y una miniatura en `storage/app/private/profiles`. Si trasladas una instalación, incluye esa carpeta en la copia además del archivo SQLite. Cada ejecución de `inventory:test` usa su propio almacenamiento.

## Permisos por perfil

Todos inician sesión en `/login`. El menú cambia según la cuenta. Si usas una pantalla pequeña, abre **Menú** para ver las opciones. Una marca indica dónde estás. Abre tu cuenta en la esquina superior derecha para encontrar **Tema** y **Cerrar sesión**. Para volver sin cambiar de sección, usa la **X** o la tecla **Esc**.

| Acción | Administrador | Empleado | Proveedor |
|---|:---:|:---:|:---:|
| Consultar el catálogo y descargar el historial de movimientos en CSV | Sí | Sí | No |
| Registrar movimientos | Sí | Con permiso | No |
| Registrar y consultar conteos | Sí | Con permiso | No |
| Consultar informes y descargar el inventario en Excel | Sí | Con permiso | No |
| Aprobar, rechazar y exportar conteos | Sí | No | No |
| Gestionar productos, categorías, proveedores y empleados | Sí | No | No |
| Consultar y exportar el historial de cambios de las fichas | Sí | No | No |
| Crear y recibir órdenes de compra, revisar entregas y descargar sus CSV | Sí | No | No |
| Acceder a **Mis entregas**, enviar propuestas y corregir líneas propias | No | No | Sí |

La cuenta administrativa se configura en el [archivo de configuración local](../README.md#2-configurar-el-primer-acceso). **Usuarios** crea cuentas de empleado. El acceso de cada proveedor requiere una [cuenta vinculada al portal](ABASTECIMIENTO.md#acceso-al-portal).

## Reglas del catálogo

- **Código del producto (SKU).** Identifica una referencia. Admite hasta 64 caracteres entre letras, números, guiones y guiones bajos. El sistema lo convierte a mayúsculas, por lo que `caja-01` y `CAJA-01` corresponden al mismo código.
- **Existencias y mínimo.** Deben ser enteros entre 0 y 1.000.000. Cada movimiento requiere al menos una unidad. La edición de la ficha permite cambiar el mínimo. Para modificar el saldo, registra la operación que lo originó.
- **Artículos de uso interno.** El costo y el precio de venta son opcionales al crear la ficha. Si dejas uno vacío, su valor es cero. Revisa los importes antes de interpretar los totales.
- **Eliminación.** El sistema conserva los productos con movimientos, órdenes de compra, entregas asociadas o conteos pendientes. Llegar a cero unidades conserva el historial del producto.

## Informes y descargas

Los botones **Compras**, **Categorías**, **Reposición** y **Menor salida** te llevan a cada parte del informe. **Entregas** aparece para quienes pueden revisar las entregas de proveedores. Para ver la diferencia frente al mes anterior, pulsa **Comparar movimientos por mes**.

En **Informes**, el intervalo inicial incluye hoy y los 29 días anteriores. Al cambiar las fechas, se recalculan los movimientos, la rotación y las recepciones del período. Las existencias, alertas y compras pendientes reflejan la situación actual.

| Indicador | Cómo interpretarlo |
|---|---|
| Valor al costo | Existencias actuales multiplicadas por el costo unitario de la ficha. |
| Venta potencial | Existencias por precio de venta. Es una estimación de ingresos si se vendieran todas las unidades. |
| Reposición | Unidades necesarias para llegar al mínimo. Con 8 unidades y mínimo 8 aparece la alerta, pero la sugerencia es 0. |
| Cobertura estimada | Existencias actuales × días del período ÷ unidades de salida. Sin salidas no se calcula. También cuentan consumos y ajustes de salida. |

**Descargar inventario Excel** genera un archivo `.xlsx` con todo el catálogo actual, aunque hayas elegido otro período. Para investigar una operación concreta, aplica filtros en el módulo correspondiente y exporta en CSV.

| Dato que necesitas | Pantalla |
|---|---|
| Quién cambió el saldo y por qué | **Entradas y salidas** |
| Cantidad contada, diferencia y decisión | **Verificar existencias** |
| Cambios de código, mínimo, costo u otros datos de la ficha | **Historial de cambios** |
| Líneas pedidas, recibidas y pendientes | **Órdenes de compra** |
| Productos declarados por el proveedor y cantidades aprobadas o cerradas | **Revisar entregas** |

Si Excel muestra el CSV en una sola columna, impórtalo como texto UTF-8 con punto y coma como separador. Los archivos pueden contener costos, nombres y datos de proveedores. Compártelos solo con personas autorizadas.

## Si algo no coincide

| Situación | Qué hacer |
|---|---|
| La búsqueda del movimiento no muestra el producto | Escribe el inicio del nombre o SKU. La lista ofrece hasta 20 resultados. Escribe más caracteres y selecciona una opción. |
| Hay un conteo pendiente | Espera la decisión administrativa antes de enviar otro para el mismo producto. |
| La aplicación indica demasiadas solicitudes o devuelve HTTP 429 | Espera el tiempo indicado. Consulta el historial antes de repetir una operación. |
| El saldo cambió y estabas revisando una operación | Actualiza la página, revisa los últimos movimientos y confirma qué quedó registrado antes de continuar. |
| Cada vez que arranco pierdo mi catálogo | `inventory:test` abre una base nueva. Para trabajar con datos persistentes sigue la [instalación local](../README.md#preparar-una-instalación-local). |
