# Arquitectura y módulos de Inventario WM

## 1. Visión general

Inventario WM es una aplicación Laravel organizada por módulos. Laravel atiende las rutas web, los controladores validan y coordinan las operaciones, los modelos Eloquent representan los datos y SQLite conserva la información. Las vistas Blade presentan la interfaz y Tailwind CSS 4 define el sistema visual.

La aplicación no necesita un servidor MySQL ni Docker. Cada instalación utiliza su propia base SQLite.

## 2. Capas principales

| Ubicación | Responsabilidad |
|---|---|
| `app/Http/Controllers/` | Recibir solicitudes, validar entradas y coordinar los casos de uso. |
| `app/Http/Middleware/` | Proteger sesiones, roles y cabeceras de seguridad. |
| `app/Models/` | Modelos Eloquent, relaciones y reglas del modelo. |
| `app/Services/` | Servicios reutilizables de lógica de dominio y agregación. |
| `routes/web.php` | Definir las rutas web y sus middleware. |
| `routes/console.php` | Definir comandos y tareas programadas. |
| `resources/views/` | Plantillas Blade y componentes visuales. |
| `resources/css/` | Entrada de Tailwind CSS y estilos de la interfaz. |
| `database/migrations/` | Crear y evolucionar el esquema SQLite. |
| `tests/Feature/` | Verificar el comportamiento de los módulos mediante solicitudes y operaciones de aplicación. |

## 3. Módulos funcionales

### Autenticación y usuarios

El sistema admite administradores, empleados y cuentas de proveedores. El administrador gestiona las cuentas de empleados y el acceso al portal de proveedores. Los cambios relevantes de credenciales o estado invalidan sesiones anteriores.

### Catálogo

Administra productos con SKU único, categorías y proveedores. Los productos pueden buscarse y relacionarse con su categoría y, opcionalmente, con un proveedor. Las operaciones de creación, edición y eliminación están sujetas a permisos y restricciones de integridad.

### Movimientos e inventario

Registra entradas y salidas, mantiene las existencias y conserva el responsable de cada operación. Los movimientos nuevos guardan los saldos anterior y posterior. Las salidas no pueden superar las unidades disponibles.

### Conteo físico

El usuario registra el saldo encontrado y el sistema calcula la diferencia respecto al saldo de referencia. El conteo queda pendiente y no modifica existencias hasta la revisión administrativa. El flujo completo se explica en [Flujo de conteo físico](FLUJO_CONTEO_FISICO.md).

### Auditoría de productos

Conserva el responsable y los cambios realizados sobre las fichas de producto. Las existencias se siguen trazando mediante el historial de movimientos.

### Compras y recepciones

Las órdenes de compra registran proveedor, referencia, productos, cantidades y costos acordados. Crear una orden no modifica el stock. Las recepciones parciales o totales actualizan las existencias mediante operaciones transaccionales y conservan un historial independiente.

### Portal y entregas de proveedores

Cada proveedor consulta y administra únicamente sus propias entregas desde el portal independiente. Puede proponer productos, registrar líneas y enviar correcciones o entregas complementarias cuando corresponda. La aprobación administrativa de productos y cantidades controla cuándo las unidades ingresan al inventario.

### Reportes y exportaciones

Los reportes presentan valoración del inventario, alertas, rotación y análisis de abastecimiento. Los módulos incluyen exportaciones CSV o Excel según la información disponible y sus permisos. Las exportaciones CSV incorporan medidas de compatibilidad con Excel y protección frente a fórmulas en datos de texto.

### Copias de seguridad

El comando `inventory:backup` genera copias de SQLite y verifica su integridad. Una tarea programada solicita una copia diaria a las 02:00, hora de Colombia. El proceso automático requiere que el programador de Laravel esté activo.

## 4. Roles y responsabilidades

| Rol | Capacidades principales | Restricciones principales |
|---|---|---|
| Administrador | Gestiona catálogo, usuarios, categorías, proveedores, compras, conteos, aprobaciones, reportes y auditoría. | Debe proteger las credenciales y revisar las operaciones administrativas. |
| Empleado | Consulta inventario, registra movimientos y conteos y consulta la información habilitada. | No gestiona usuarios ni catálogo y no aprueba ni rechaza conteos. |
| Proveedor | Registra y consulta sus propias entregas, y responde a líneas devueltas para corrección. | No ve el inventario general ni las entregas de otros proveedores; no aprueba sus propias cantidades. |

Las autorizaciones se aplican en las rutas y middleware del backend; ocultar una opción de la interfaz no sustituye la autorización del servidor.

## 5. Integridad y transacciones

Las operaciones que afectan simultáneamente existencias, movimientos e historiales deben mantenerse consistentes. El proyecto utiliza transacciones de base de datos y restricciones de SQLite para impedir saldos, cantidades y relaciones incoherentes.

No se deben modificar manualmente los saldos ni los historiales directamente en SQLite. Usa las pantallas y operaciones de la aplicación.

## 6. Archivos útiles al investigar un módulo

- Rutas: `routes/web.php`.
- Controladores: `app/Http/Controllers/`.
- Modelos: `app/Models/`.
- Migraciones: `database/migrations/`.
- Vistas: `resources/views/`.
- Pruebas: `tests/Feature/`.

Para entender un comportamiento, sigue el recorrido desde la ruta hasta el controlador, revisa el modelo y la migración correspondiente y finalmente consulta la prueba Feature del módulo.
