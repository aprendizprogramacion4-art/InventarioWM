# Inventario WM · Controles de inventario

## Actualización

Ejecuta `php artisan inventory:backup` antes de aplicar la migración. Conserva una copia privada fuera del entorno. Tras actualizar el código, ejecuta `php artisan migrate`, `php artisan optimize:clear` y `npm run build`. El lector de libros requiere PHP con DOM y zlib. ZipArchive es opcional. La opción de pegar celdas sigue disponible.

La migración crea el historial de costos y el registro de conciliaciones. Las acciones nuevas empiezan habilitadas dentro de los permisos existentes. Un módulo previamente desactivado continúa bloqueado. Revertir la migración elimina los vínculos y costos nuevos. Para recuperar esos datos usa un respaldo compatible.

## Recorrido con datos de prueba

1. Crea un producto sin existencias. Registra dos entradas en lotes vigentes con fechas distintas, tres unidades en cada lote. Marca **Salida FEFO** y retira cuatro. Verifica en el historial dos movimientos consecutivos, tres del primer lote y uno del segundo. Al pedir tres adicionales no debe retirarse ninguna unidad. FEFO omite vencidos y lotes sin fecha, incluye el día actual y desempata por código. No usa existencias sin lote ni resuelve diferencias negativas. Identifica manualmente el lote en caso de bajas.
2. En la ficha del producto revisa los últimos 20 costos. El historial empieza al instalar la migración o al crear el producto. El sistema guarda el costo de catálogo vigente al registrar cada baja. No representa el precio específico de compra de cada lote. Registra dos bajas a $12,35 y cambia el costo a $30. La pérdida debe seguir siendo $24,70. Los movimientos antiguos sin captura usan el precio actual como estimación.
3. En **Control operativo → Bajas justificadas** filtra por período y descarga el resumen por causa en Excel o PDF. Las unidades sin precio positivo se indican aparte. El panel presenta los últimos seis meses cuando hay pérdidas con valor positivo. Cada mes abre sus bajas. El mes en curso es parcial.
4. En **Control operativo → Compras** revisa los documentos originales. Solo se propone vincular una entrada sin vínculo si orden, producto, unidades, autor y fecha con hora coinciden de forma única en ambos sentidos. Verifica devoluciones anteriores antes de confirmar. El enlace conserva el usuario y la fecha. No modifica existencias, movimientos ni cantidades recibidas. Sin coincidencia única, revisa el soporte manualmente. No repitas la entrada.
5. En **Usuarios** abre una cuenta de empleado. Prueba desactivar salidas manteniendo entradas. La baja requiere permisos de movimiento, salida y baja. Enviar conteos requiere consultar conteos. Exportar informes requiere consultar informes. La descarga del historial de movimientos tiene un permiso independiente. Prueba desde otra sesión. La edición de permisos invalida la sesión anterior.
6. En **Mi cuenta** el administrador puede cambiar el aviso a entre 1 y 365 días. Reabre la campana y actualiza el panel. Cada usuario interno puede ocultar columnas en la tabla de catálogo. Ocultar una columna es una preferencia visual, no limita el acceso a los datos.
7. Desde **Importar productos** selecciona un libro .xlsx de hasta 2 MB con una sola hoja y hasta 500 productos. Descarga la plantilla desde el formulario. Completa las columnas A a E desde la fila 2 y conserva sus encabezados exactos. También se aceptan libros sin encabezado. Evita fórmulas y celdas combinadas. SKU en formato texto, nombre, categoría existente, cantidad inicial y mínimo. Ejemplo de una fila con categoría ya creada:

| A | B | C | D | E |
|---|---|---|---:|---:|
| WM-0001 | Cable USB | Cables | 20 | 5 |

Revisa la vista previa. Al confirmar se crean los productos y los movimientos iniciales en una transacción. Los precios empiezan en cero. Completa sus costos antes de registrar bajas. El formulario tradicional admite 50 filas pegadas.

## Pruebas

```bash
CODESPACES=false TRUSTED_PROXIES= php artisan test --filter='InventoryControlsTest|LargeCatalogTest|InventoryReadinessTest|ConcurrentStockTest'
CODESPACES=false TRUSTED_PROXIES= php artisan test
```

La prueba de volumen genera 10.000 y 50.000 productos en SQLite en memoria. Mide el resumen, el filtro de stock bajo y la búsqueda por SKU con paginación. Controla el número de consultas y excluye la preparación de datos del tiempo registrado. No mide concurrencia ni latencia de red.

La prueba de concurrencia ejecuta dos procesos PHP sobre un archivo SQLite temporal. Ambos leen cinco unidades e intentan retirar cuatro. Solo se debe confirmar una salida y el saldo final debe ser uno. La prueba elimina los archivos de ensayo al terminar.

## Comprobación antes de publicar

Ejecuta `php artisan inventory:preflight` después de compilar. Comprueba el almacenamiento, las funciones de Excel y el diagnóstico completo de la base, incluidos los disparadores de costos. En el servidor de destino agrega `--production` para comprobar el entorno, la depuración, las cookies, la URL y la configuración del administrador. En Codespaces es normal que varios ajustes de producción estén desactivados. El comando no cambia valores ni publica el sitio. Verifica por separado los respaldos externos, el programador de tareas y el acceso real por HTTPS.
