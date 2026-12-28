# Revisión de la interfaz

El tema oscuro usa fondo carbón, paneles de grafito y naranja para el foco y la acción principal. El tema claro conserva su paleta. El panel destaca el estado más urgente del inventario. Los números del resumen son globales y los de los filtros corresponden a la búsqueda actual. Por reponer incluye Stock bajo y Agotados.

En tablas extensas se mantienen visibles los encabezados al desplazarse dentro de la tabla. En Usuarios, las filas estrechas mantienen su presentación en tarjetas. Los avisos de desactivación permanecen hasta que se cierren o se cambie de página. Los errores conservan su resumen y los enlaces a campos reconocidos. La validación local usa las restricciones declaradas en HTML. La validación del servidor sigue siendo obligatoria.

## Comprobaciones reproducibles

Ejecuta `CODESPACES=false TRUSTED_PROXIES= php artisan test --filter='WorkspaceNavigationTest|InventoryManagementTest|UserManagementTest'` con Chrome disponible.

- La prueba de ancho carga el contenido principal de 16 vistas en Chrome a 390, 768 y 1280 píxeles. Incluye inventario, reposición, movimientos, conteos, ambos informes, categorías, proveedores, compras y creación de pedidos, entregas, auditoría de productos, usuarios y actividad, configuración y portal de proveedores. Comprueba los límites del área principal. No compara capturas de pantalla ni simula todos los diálogos y estados de datos.
- Las pruebas de interacción comprueban el aviso al escribir una cantidad negativa, la recuperación de la ayuda original, la posición fija del encabezado y el foco al revisar errores.
- Las pruebas de consultas comprueban que la búsqueda obtiene los totales por estado sin un conteo adicional de paginación y que el panel evita solicitar detalles de entregas cuando no hay líneas pendientes o devueltas. No se presupone una mejora porcentual de latencia.
