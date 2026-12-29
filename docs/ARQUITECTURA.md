# Arquitectura de Inventario WM

[Documentación](README.md) · [Permisos por perfil](GUIA_DE_USO.md#permisos-por-perfil) · [Pruebas y calidad](PRUEBAS_Y_CALIDAD.md)

La aplicación sirve HTML desde Laravel 13. Los formularios Blade envían solicitudes web con sesión y protección CSRF. Los buscadores de producto consultan rutas que devuelven JSON. Eloquent y el constructor de consultas de Laravel leen y escriben en SQLite.

El [prototipo Flask](../legacy/flask/README.md) se conserva como referencia histórica. El punto de entrada web de Laravel es [`public/index.php`](../public/index.php).

## Recorrido de una solicitud

```mermaid
flowchart LR
    A[Navegador] --> B[Rutas web]
    B --> C[Sesión y permisos]
    C --> D[Controlador]
    D --> E[Servicios de dominio]
    D --> F[Eloquent y consultas]
    E --> F
    F --> G[(SQLite)]
    D --> H[Blade, JSON o descarga]
    H --> A
```

1. [`bootstrap/app.php`](../bootstrap/app.php) registra los alias de middleware, las rutas y la configuración del proxy. [`routes/web.php`](../routes/web.php) agrupa los límites de frecuencia por IP y tipo de operación mediante el tercer parámetro de `throttle`. Por ejemplo, las búsquedas admiten 60 solicitudes por minuto, las exportaciones comparten un límite de 5 y el acceso tiene su propio límite de 10. Al alcanzar un límite, la respuesta 429 indica el tiempo de espera en `Retry-After`.
2. [`AuthController`](../app/Http/Controllers/AuthController.php) comprueba la cuenta administrativa mediante [`config/inventory.php`](../config/inventory.php). Para empleados y proveedores consulta `users`. La sesión conserva el rol, el nombre de usuario y, cuando corresponde, la versión de acceso y el proveedor.
3. El alias [`admin`](../app/Http/Middleware/EnsureAdminAuthenticated.php) comprueba la sesión de los tres perfiles y restringe al proveedor a `supplier.*`. Las acciones reservadas al administrador añaden [`inventory.role:admin`](../app/Http/Middleware/EnsureInventoryRole.php). El portal requiere `inventory.role:supplier`. El menú en [`layouts/app.blade.php`](../resources/views/layouts/app.blade.php) refleja estos permisos.
4. Los [controladores](../app/Http/Controllers) validan los datos, coordinan las transacciones o delegan operaciones en [servicios](../app/Services). Las [vistas](../resources/views) y los componentes Blade muestran el resultado. [Vite](../vite.config.js) compila [`resources/css/app.css`](../resources/css/app.css) con Tailwind CSS 4.

## Interfaz y navegación

[La plantilla principal](../resources/views/layouts/app.blade.php) agrupa las rutas visibles para la sesión y marca la opción actual. Las comprobaciones de acceso de Laravel siguen aplicándose cuando se abre una dirección directamente.

- [Acceso](../resources/views/auth/login.blade.php) y [perfil](../resources/views/layouts/profile.blade.php) comparten el selector de tema. El cambio de visibilidad de la contraseña solo afecta al campo local.
- [Inventario](../resources/views/dashboard.blade.php) incluye el [catálogo](../resources/views/products/catalog.blade.php). [inventory.js](../public/js/inventory.js) usa los destinos `#productos`, `#nuevo-producto` y `#registrar-movimiento` para abrir el formulario y mover el foco. Si el navegador no ejecuta JavaScript, los formularios disponibles permanecen en la página.
- [El componente desplegable](../resources/views/components/wm/disclosure.blade.php) recibe los nombres de los campos del filtro. Cuenta los que tienen valor y mantiene el panel abierto cuando se debe corregir una validación. Los formularios de creación pueden abrirse al mostrar un directorio vacío.
- [La hoja de interfaz](../public/css/interface.css) se carga junto con navegación y operaciones con una versión calculada a partir de su contenido. Vite compila la [entrada de estilos](../resources/css/app.css) y los recursos del informe. Consulta la [guía del frontend](../CAMBIOS_FRONTEND.md) para ubicar cada archivo.

## Mapa del código

Usa `php artisan route:list -v` para consultar las rutas y sus protecciones. La tabla recoge las entradas más útiles para seguir un caso desde la interfaz hasta su prueba.

| Caso | Ruta o comando | Implementación | Prueba de referencia |
|---|---|---|---|
| Inicio de sesión | `POST /login` | [AuthController](../app/Http/Controllers/AuthController.php) | [AuthenticationTest](../tests/Feature/AuthenticationTest.php) |
| Cuentas de empleados | `/users` | [UserController](../app/Http/Controllers/UserController.php) | [UserManagementTest](../tests/Feature/UserManagementTest.php) |
| Catálogo y búsqueda | `/`, `/products/lookup` | [ProductController](../app/Http/Controllers/ProductController.php) | [InventoryManagementTest](../tests/Feature/InventoryManagementTest.php) |
| Registrar movimientos | `POST /movements` | [InventoryMovementController](../app/Http/Controllers/InventoryMovementController.php) | [InventoryMovementWorkflowTest](../tests/Feature/InventoryMovementWorkflowTest.php) |
| Revisar conteos | `/stock-count` | [InventoryCountController](../app/Http/Controllers/InventoryCountController.php) | [PhysicalInventoryCountTest](../tests/Feature/PhysicalInventoryCountTest.php) |
| Auditar fichas | `/product-audits` | [ProductAuditController](../app/Http/Controllers/ProductAuditController.php) | [ProductAuditTest](../tests/Feature/ProductAuditTest.php) |
| Recibir compras | `POST /purchases/{purchase}/receive` | [PurchaseOrderController](../app/Http/Controllers/PurchaseOrderController.php) | [PurchaseOrderTest](../tests/Feature/PurchaseOrderTest.php) |
| Enviar y revisar entregas | `/supplier`, `/supplier-deliveries` | [SupplierDeliveryController](../app/Http/Controllers/SupplierDeliveryController.php) | [SupplierDeliveryWorkflowTest](../tests/Feature/SupplierDeliveryWorkflowTest.php) |
| Informes y Excel | `/reports`, `/reports/products.xlsx` | [ReportController](../app/Http/Controllers/ReportController.php) y [exportador XLSX](../app/Services/InventoryReportXlsxExporter.php) | [ReportDashboardTest](../tests/Feature/ReportDashboardTest.php) y [ReportExportTest](../tests/Feature/ReportExportTest.php) |
| Copia de SQLite | `php artisan inventory:backup` | [BackupInventoryDatabase](../app/Console/Commands/BackupInventoryDatabase.php) | [InventoryDatabaseBackupTest](../tests/Feature/InventoryDatabaseBackupTest.php) |

## Modelo de datos

El diagrama resume las relaciones principales. La columna `category_id` admite valores nulos en el esquema, aunque los formularios actuales exigen una categoría. Las [migraciones](../database/migrations) definen las claves, los índices y los disparadores. Los [modelos](../app/Models) declaran las relaciones que usa la aplicación.

```mermaid
erDiagram
    categories |o--o{ products : clasifica
    suppliers |o--o{ products : suministra
    products ||--o{ inventory_movements : registra
    products |o--o{ inventory_counts : verifica
    products |o--o{ product_audits : identifica
    suppliers ||--o{ purchase_orders : recibe
    purchase_orders ||--|{ purchase_order_items : contiene
    products ||--o{ purchase_order_items : figura
    purchase_orders ||--o{ purchase_order_receipts : acumula
    purchase_order_receipts ||--|{ purchase_order_receipt_items : detalla
    purchase_order_items ||--o{ purchase_order_receipt_items : cubre
    suppliers |o--o| users : vincula
    users ||--o{ supplier_deliveries : envia
    suppliers ||--o{ supplier_deliveries : declara
    supplier_deliveries ||--|{ supplier_delivery_items : contiene
    products |o--o{ supplier_delivery_items : identifica
    supplier_delivery_items |o--o{ supplier_delivery_items : complementa
    supplier_deliveries ||--o{ supplier_delivery_events : conserva
```

- **Catálogo.** `products.stock` guarda el saldo vigente. `inventory_movements` registra entradas y salidas. `product_audits` conserva cambios de ficha, incluso si se elimina la ficha de un producto sin operaciones que impidan su borrado. Los conteos conservan el nombre y el SKU capturados.
- **Compras.** Cada recepción tiene su propia fecha, responsable y detalle. Una misma línea de pedido puede estar en varias recepciones. Un disparador de SQLite recalcula el estado de la orden al cambiar la cantidad recibida.
- **Entregas.** Una propuesta puede tener `product_id` vacío hasta su aprobación. `complements_item_id` vincula una línea complementaria con la original. Los eventos registran el actor, la acción y los valores anteriores y posteriores. Los [dos flujos de abastecimiento](ABASTECIMIENTO.md) funcionan de forma independiente.

## Integridad de los saldos

SQLite no ofrece bloqueos por fila mediante `lockForUpdate()`. Las operaciones de saldo combinan transacciones con actualizaciones condicionales. Por ejemplo, al [aprobar un conteo](FLUJO_CONTEO_FISICO.md), la actualización exige que el saldo siga siendo el leído y el conteo siga pendiente. Si falla la creación del movimiento, la transacción revierte el ajuste.

En una [aprobación de unidades](../app/Services/SupplierDeliveryQuantityApprover.php), la transacción comprueba la cantidad disponible, actualiza el saldo y el costo, guarda el movimiento, audita un posible cambio de costo y registra el evento. El [sincronizador de estados](../app/Services/SupplierDeliveryStatusSynchronizer.php) actualiza también la entrega original cuando hay complementos. [Devolver una línea](../app/Services/SupplierDeliveryItemReturner.php) y [cerrar faltantes](../app/Services/SupplierDeliveryMissingQuantityCloser.php) generan eventos sin sumar existencias.

Antes de modificar estas operaciones, revisa las [pruebas de integridad](../tests/Feature/InventoryDatabaseIntegrityTest.php), las pruebas del módulo y los disparadores de SQLite. El cambio de motor de base de datos exigiría adaptar las migraciones y los [respaldos](SEGURIDAD_Y_RESPALDOS.md).
