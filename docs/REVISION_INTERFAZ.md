# Revisión de la interfaz

[Volver al índice](README.md) · [Guía de uso](GUIA_DE_USO.md) · [Archivos del frontend](../CAMBIOS_FRONTEND.md)

## Pantallas de referencia

Las capturas corresponden a una sesión de demostración con productos ficticios. En el tema claro se usan blanco y gris claro. El oscuro conserva la escala azul y pizarra. Los estados combinan etiquetas con verde, ámbar y rojo. Los botones de navegación mantienen su destino y se pueden abrir con el teclado.

| Pantalla | Qué revisar |
|---|---|
| [Acceso](imagenes/acceso.png) | La contraseña comienza oculta. El ojo cambia su visibilidad sin enviar el formulario. El selector de tema está disponible antes de entrar. |
| [Inventario](imagenes/inventario.png) | El resumen abarca todo el catálogo. Los números de los filtros sí dependen de la búsqueda. **Por reponer** agrupa **Stock bajo** y **Agotados**. |
| [Celular](imagenes/movil.png) | **Ver catálogo** lleva al buscador. La flecha de la fila permite consultar proveedor, importes y acciones del producto. |
| [Informes](imagenes/informes.png) | Las descargas están agrupadas. Los botones permiten consultar compras, categorías, reposición y productos con menor salida. La revisión de entregas depende del rol. |

## Prueba con datos ficticios

1. Sigue la [preparación de la demo](../README.md#iniciar-una-demo-local). Comprueba el acceso en **Claro**, **Oscuro** y **Sistema**. Reduce la ventana y abre y cierra el menú con el teclado.
2. Crea una categoría y un producto. Abre **Nuevo producto**, vuelve al catálogo y elige **Registrar movimiento** desde una fila. Comprueba el producto seleccionado y el saldo antes de confirmar.
3. Busca el producto, aplica un filtro, entra en la ficha y vuelve al catálogo. La búsqueda y el filtro deben conservarse. Prueba también **Vista compacta** y **Quitar filtros**.
4. Pulsa **Riesgo de agotamiento a 7 días** con el teclado. Verifica que el destino sea el centro de notificaciones. Vuelve al inventario y abre la actividad para consultar otro periodo.
5. Filtra el historial por tipo de movimiento. El panel debe permanecer abierto e indicar un filtro activo. Pulsa **Limpiar** y comprueba que se vea el listado completo.
6. Prueba un dato inválido. Verifica que el mensaje indique qué corregir y que el campo sea alcanzable con el teclado. Repite en **Usuarios** con un usuario ya registrado.
7. Revisa los permisos de una cuenta de empleado y el acceso de un proveedor con otra sesión. Comprueba que cada uno vea solo las tareas autorizadas.

## Comprobaciones automatizadas

Instala Chrome siguiendo la [guía de pruebas](PRUEBAS_Y_CALIDAD.md#prueba-de-navegación-en-codespaces). Desde la raíz y con una base aislada, ejecuta lo siguiente.

```sh
npm run build
php artisan test --filter='WorkspaceNavigationTest|WorkspaceInsightsAccessTest|InventoryManagementTest|UserManagementTest' --fail-on-skipped
```

La prueba de anchos utiliza 390, 768 y 1280 píxeles y comprueba que las tablas con muchas columnas se desplacen dentro de su contenedor. El recorrido manual permite evaluar textos, contraste, orden de lectura y logotipos. Para repetir la prueba en otro equipo, guarda la revisión, el navegador, el ancho y el tema usado.
