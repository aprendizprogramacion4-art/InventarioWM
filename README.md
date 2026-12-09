# Inventario WM

Aplicación web para administrar el inventario de una tienda pequeña. Está construida con **Laravel 13, PHP 8.4.1 o superior y SQLite**. Funciona directamente en Windows, Linux o macOS con PHP y SQLite. La integración continua valida el proyecto en PHP 8.4 y 8.5.

## Funcionalidades

- Inicio de sesión para el administrador configurado en `.env` y para empleados registrados en la base de datos; las contraseñas se almacenan mediante hash.
- Dos roles: administrador y empleado, con permisos diferenciados.
- Módulo para que el administrador cree, edite, active, desactive y elimine cuentas de empleados, además de restablecer sus contraseñas. Los cambios de datos, contraseña o estado invalidan las sesiones anteriores.
- Protección contra intentos repetidos de inicio de sesión.
- Registro, edición y eliminación protegida de productos con SKU único.
- Catálogos administrables de categorías y proveedores: creación, edición y eliminación protegida cuando no existen productos asociados; cada producto se vincula a una categoría y puede asociarse opcionalmente a un proveedor.
- Búsqueda por nombre, SKU, categoría o proveedor, con paginación. Los formularios de movimientos usan sugerencias bajo demanda con un máximo de 20 coincidencias, evitando cargar todo el catálogo en cada pantalla.
- Registro de entradas y salidas con actualización transaccional del stock.
- Conteo físico con revisión administrativa: empleados y administradores registran la cantidad encontrada, pero el stock no cambia hasta que un administrador aprueba el conteo. El sistema registra diferencias, permite rechazar conteos con motivo obligatorio, conserva responsable y revisor, y genera el movimiento de ajuste únicamente al aprobar. Los conteos coincidentes también requieren aprobación, pero no crean movimientos ficticios; las verificaciones históricas anteriores al flujo se mantienen identificadas como aplicadas.
- Bitácora de auditoría, disponible solo para administradores, que conserva quién creó, modificó o eliminó cada ficha de producto y registra los valores anteriores y nuevos de los campos modificados. Las existencias se siguen auditando por separado mediante el historial de movimientos.
- Validación para impedir salidas superiores a las existencias disponibles.
- Alertas de stock bajo y plan de reposición sugerido: lista productos en el mínimo o por debajo, calcula las unidades necesarias para volver al mínimo configurado y estima su costo con el precio de compra actual. Es una referencia informativa, no una orden de compra automática.
- Historial completo con filtros por producto, tipo y fecha; cada movimiento nuevo conserva el usuario responsable, el saldo anterior y el saldo posterior. La consulta permite descargar el resultado filtrado en CSV compatible con Excel, con codificación UTF-8, separador regional y protección frente a fórmulas en campos de texto.
- La existencia inicial también queda trazada como un movimiento de saldo cero al stock inicial. Los movimientos históricos anteriores a esta mejora muestran sus saldos como no disponibles, sin inventar valores retrospectivos.
- Reportes con valoración actual del inventario al costo y a precio potencial de venta, alertas de stock bajo, distribución por categoría y análisis de rotación por producto. El análisis de entradas y salidas usa por defecto los últimos 30 días y permite seleccionar otro periodo; incluye productos sin salidas para facilitar su revisión. La exportación Excel contiene la ficha completa del inventario actual en formato corporativo.
- Órdenes de compra para administradores: registra proveedor, referencia, productos, cantidades y costo unitario acordado. Crear una orden no modifica las existencias. El listado permite filtrar por proveedor, estado, referencia y fecha, además de exportar las líneas de compra en CSV compatible con Excel, incluyendo cantidades recibidas y pendientes.
- Recepción parcial o total: cada recepción actualiza el stock de forma transaccional, crea el movimiento de entrada con usuario responsable y conserva el costo unitario. Los cambios del costo de compra quedan registrados en la bitácora de auditoría del producto.
- Historial inalterable de recepciones: cada entrega parcial o total conserva fecha, responsable, cantidades y costo unitario en un registro independiente, para que los reportes no confundan la fecha de creación de la orden con la llegada real de la mercancía.
- Analítica de abastecimiento: los reportes resumen costo y unidades recibidas por periodo, órdenes creadas, compromisos pendientes actuales y proveedores con mayor valor recibido. Los pendientes son una fotografía actual y no dependen del filtro de fechas.
- Protección de órdenes de compra en SQLite: valida cantidades solicitadas y recibidas, impide saldos recibidos superiores al pedido, deriva el estado de la orden desde sus líneas y conserva el historial después de una recepción. No se pueden eliminar productos o proveedores vinculados a órdenes históricas.
- Portal independiente para proveedores: el administrador puede crear, restablecer o desactivar el acceso de cada proveedor; las cuentas solo consultan sus propias entregas y no pueden entrar al inventario interno.
- Registro de entregas conjuntas con varias líneas, búsqueda de productos existentes y propuestas de artículos nuevos que quedan pendientes de revisión administrativa.
- Aprobación independiente por línea y por cantidad: el stock aumenta únicamente por las unidades aprobadas, mediante movimientos transaccionales con responsable y saldos anterior/posterior.
- Aprobación de productos propuestos sin asignarles stock inicial; el producto entra al catálogo con existencia cero y sus unidades entregadas requieren una aprobación adicional.
- Entregas complementarias vinculadas a faltantes anteriores, con protección para impedir que una misma cantidad se apruebe dos veces.
- Devolución de líneas para corrección y reenvío por el proveedor; el envío original se mantiene bloqueado y cada versión queda en la bitácora.
- Cierre administrativo de faltantes no entregados con motivo obligatorio e historial inalterable de aprobaciones, devoluciones y cierres.
- Copias de seguridad manuales de SQLite con verificación de integridad y rotación configurable de archivos antiguos.
- Cabeceras HTTP de seguridad en las respuestas: protección contra MIME sniffing, integración en marcos externos, control de referencias y restricción de permisos del navegador. HSTS se activa únicamente cuando la solicitud llega por HTTPS.
- Reglas de integridad en SQLite para impedir existencias y precios fuera de rango, movimientos con cantidades o saldos incoherentes y conteos físicos con diferencias incorrectas. Los movimientos históricos sin saldos reconstruibles continúan siendo compatibles.
- Interfaz adaptable a computadores, tabletas y celulares.

## Tecnologías y requisitos

- PHP **8.4.1 o superior** (las versiones bloqueadas de Laravel, Symfony y PHPUnit requieren PHP 8.4.1 o superior; la integración continua comprueba PHP 8.4 y 8.5).
- Extensiones PHP: `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `tokenizer`, `xml`, `dom`, `xmlwriter`, `ctype`, `fileinfo` y `json`.
- SQLite (incluido como extensión de PHP; no necesitas instalar un servidor de base de datos).
- Composer 2 es necesario para instalar las dependencias después de clonar el repositorio. La carpeta `vendor/` no se versiona.
- Node.js **20.19 o superior, o 22.12 o superior**, y npm para compilar los estilos de Tailwind CSS con Vite. Las dependencias del frontend se mantienen en `package.json`; `node_modules/` y los archivos compilados no se versionan.

## Frontend: Tailwind CSS 4 y Vite

La interfaz utiliza Tailwind CSS 4 como sistema de utilidades y Vite para generar los recursos estáticos. El tema industrial oscuro, las tarjetas, formularios, tablas, filtros y estados de la interfaz se organizan con tokens y componentes reutilizables. La hoja de estilos previa se mantiene temporalmente como capa de compatibilidad durante su retirada gradual.

Desde la carpeta raíz del proyecto, instala y compila los recursos:

```bash
npm install
npm run build
```

Para trabajar con recarga automática de estilos, puedes iniciar Vite en otra terminal:

```bash
npm run dev
```

En GitHub Codespaces, el puerto 5173 debe estar disponible para el servidor de desarrollo. Si no necesitas recarga en caliente, utiliza `npm run build` y deja que Laravel sirva los recursos compilados. Para producción basta con ejecutar la compilación durante el despliegue; Node.js no necesita permanecer ejecutándose mientras se usa la aplicación.

El layout usa los recursos de Vite cuando existe el manifiesto de compilación o el archivo de desarrollo. Si todavía no has instalado las dependencias, conserva como respaldo la hoja de estilos estática existente en `public/css/app.css`.

## Instalación en Windows con XAMPP

1. Instala o abre XAMPP y verifica que su versión de PHP sea 8.4.1 o superior. Se recomienda utilizar PHP 8.4 actualizado u 8.5, las versiones comprobadas en integración continua. Abre PowerShell dentro de la carpeta del proyecto.
2. Comprueba PHP y las extensiones necesarias:

   ```powershell
   php -v
   php -m | findstr /I "pdo_sqlite sqlite3 mbstring openssl dom xml xmlwriter"
   ```

   Si `php` no se reconoce, usa la ruta del PHP de XAMPP en los comandos, por ejemplo `C:\xampp\php\php.exe`. Si no aparecen `pdo_sqlite` y `sqlite3`, abre `C:\xampp\php\php.ini`, habilita las líneas `extension=pdo_sqlite` y `extension=sqlite3` (quitando `;` al inicio si lo tienen) y verifica que `mbstring`, `dom`, `xml` y `xmlwriter` también estén activas. Guarda el archivo y abre una nueva terminal.

3. Instala las dependencias del proyecto. El repositorio no incluye la carpeta `vendor/` porque está excluida de Git:

   ```powershell
   composer install
   ```

4. Crea tu configuración local a partir de la plantilla:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

   El archivo `.env` contiene claves y credenciales privadas. No lo compartas ni lo subas a Git.

5. Comprueba que exista `database/database.sqlite`. Si no existe, créalo:

   ```powershell
   New-Item database/database.sqlite -ItemType File
   ```

   **No reemplaces ese archivo si ya contiene tus productos o movimientos.**

6. Configura el usuario y la contraseña de administrador. Define el usuario en `INVENTORY_ADMIN_USERNAME` dentro de `.env`. Luego genera el hash con el siguiente comando; la contraseña se solicita de forma oculta:

   ```powershell
   php artisan inventory:password
   ```

   Copia el hash que aparece en `INVENTORY_ADMIN_PASSWORD_HASH` dentro de `.env`. Usa una contraseña de al menos 8 caracteres. El hash no es la contraseña que escribirás en el formulario.

7. Ejecuta las migraciones para crear las tablas que falten:

   ```powershell
   php artisan migrate
   ```

   Laravel no elimina los datos existentes al ejecutar `migrate`. No uses `migrate:fresh` en una base de datos que quieras conservar.

8. Inicia el servidor local:

   ```powershell
   php artisan serve
   ```

9. Abre [http://127.0.0.1:8000](http://127.0.0.1:8000) en tu navegador e inicia sesión con las credenciales configuradas.
10. Para crear empleados, ingresa como administrador, abre la opción **Usuarios**, registra el nombre, el usuario y una contraseña de al menos 8 caracteres. La cuenta tendrá permisos de empleado automáticamente.
11. Para habilitar el portal de un proveedor, abre **Proveedores**, edita su ficha y crea el acceso en la sección **Portal del proveedor**. Comparte las credenciales de forma segura. Desde esa pantalla también puedes restablecer su contraseña o desactivar el acceso.

### Si usas XAMPP y el comando `php` no funciona

Puedes ejecutar Artisan indicando el ejecutable de PHP de XAMPP. Por ejemplo:

```powershell
C:\xampp\php\php.exe artisan serve
```

Mantén abierta esa terminal mientras utilizas el sistema. Para detener el servidor, presiona `Ctrl + C`.

## Instalación en Linux o macOS

```bash
cp .env.example .env
php artisan key:generate
```

Ejecuta `composer install` únicamente si no tienes la carpeta `vendor/`.

Crea `database/database.sqlite` solo si no existe, configura las credenciales en `.env`, y después ejecuta:

```bash
php artisan inventory:password
php artisan migrate
php artisan serve
```

Abre `http://127.0.0.1:8000`.

## Pruebas y calidad

Con las dependencias y extensiones instaladas, ejecuta:

```bash
composer validate --strict
composer audit --locked
php artisan test
vendor/bin/pint --test app/Http/Middleware/SecurityHeaders.php tests/Feature/InventoryDatabaseIntegrityTest.php app/Http/Controllers/PurchaseOrderController.php app/Models/PurchaseOrder.php database/migrations/2026_12_04_000001_create_purchase_orders_tables.php database/migrations/2026_12_04_000003_enforce_purchase_order_integrity.php database/migrations/2026_12_04_000004_create_purchase_order_receipts.php app/Models/PurchaseOrderReceipt.php app/Models/PurchaseOrderReceiptItem.php tests/Feature/PurchaseOrderTest.php tests/Feature/PurchaseOrderReportingTest.php app/Http/Controllers/InventoryMovementController.php tests/Feature/MovementHistoryTest.php
```

- `composer validate --strict` comprueba la configuración de dependencias.
- `php artisan test` ejecuta las pruebas Feature sobre SQLite en memoria; no modifica la base de datos local del proyecto.
- `vendor/bin/pint --test` revisa el estilo del código PHP sin modificar archivos. Para aplicar correcciones de formato, ejecuta `vendor/bin/pint` y revisa después los cambios con Git.

La integración continua compila el frontend con Node.js, Tailwind CSS y Vite, ejecuta la auditoría de dependencias npm y valida la configuración de Composer, comprueba el estilo del código PHP, ejecuta las pruebas Feature y audita las dependencias PHP. Estas comprobaciones se ejecutan en PHP 8.4 y 8.5.

## Estructura principal

```text
InventarioWM/
├── app/
│   ├── Console/Commands/       # Comandos Artisan propios
│   ├── Http/Controllers/       # Controladores
│   ├── Http/Middleware/        # Protección de rutas
│   └── Models/                 # Modelos Eloquent
├── bootstrap/                  # Arranque de Laravel
├── config/                     # Configuración
├── database/
│   ├── migrations/             # Estructura de la base de datos
│   └── database.sqlite         # Base de datos local
├── docs/                       # Documentación del proyecto
├── legacy/flask/               # Prototipo anterior, conservado como referencia
├── public/css/                 # Estilos de compatibilidad de la interfaz
├── resources/css/               # Entrada Tailwind CSS 4 y tema WM
├── resources/views/            # Vistas Blade con utilidades Tailwind
├── routes/                     # Rutas web y de consola
├── storage/                    # Archivos temporales y registros de Laravel
├── tests/                      # Pruebas automatizadas
├── .env.example                # Plantilla de configuración
├── package.json                 # Dependencias y comandos del frontend
├── vite.config.js               # Configuración de Vite y Tailwind
├── artisan
└── composer.json
```


## Copias de seguridad y recuperación

Puedes generar una copia de seguridad de la base de datos SQLite en cualquier momento:

```bash
php artisan inventory:backup
```

El comando crea una copia consistente en `storage/app/private/backups/`, ejecuta las comprobaciones completas `PRAGMA integrity_check` y `PRAGMA foreign_key_check` para validar estructura, índices y relaciones, y conserva las 14 copias más recientes por defecto. Para conservar otra cantidad, utiliza:

```bash
php artisan inventory:backup --keep=30
```

También puedes cambiar la retención predeterminada mediante `INVENTORY_BACKUP_RETENTION` en `.env`. El comando rechaza bases de datos en memoria y no modifica la base original. Los archivos de respaldo están excluidos de Git para evitar publicar información del negocio.

### Programación automática

El proyecto programa una copia diaria a las **02:00, hora de Colombia (`America/Bogota`)**. La tarea evita iniciar otra ejecución mientras una copia anterior siga en curso.

En Codespaces o durante el desarrollo local, abre una terminal adicional y ejecuta:

```bash
php artisan schedule:work
```

Mantén ese proceso activo para que Laravel compruebe y ejecute las tareas programadas. Si el Codespace se detiene o el proceso termina, no se ejecutarán copias automáticas durante ese tiempo.

En un servidor Linux que permanezca encendido, configura el programador del sistema para ejecutar Laravel cada minuto:

```cron
* * * * * cd /ruta/a/InventarioWM && php artisan schedule:run >> /dev/null 2>&1
```

El respaldo manual `php artisan inventory:backup` continúa disponible en cualquier momento.

**Importante al trabajar en Codespaces:** una copia guardada dentro del mismo Codespace no sustituye una copia externa. Descarga periódicamente los respaldos y guárdalos en un equipo o ubicación segura independiente.

Para recuperar información, detén el servidor, conserva primero una copia del archivo actual `database/database.sqlite`, reemplázalo por el respaldo seleccionado manteniendo el nombre `database.sqlite` y verifica los productos y movimientos antes de continuar. Nunca uses `migrate:fresh` para recuperar una base que contiene información que deseas conservar.

## Notas de seguridad y mantenimiento

- `.env` y las bases SQLite locales están excluidos de Git. Conserva una copia de seguridad periódica de `database/database.sqlite`.
- Las respuestas incluyen `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` y `Permissions-Policy`. `Strict-Transport-Security` se envía solo en conexiones HTTPS; no se fuerza HSTS durante el desarrollo HTTP local.
- Laravel solo confía en cabeceras reenviadas por proxies configurados en `TRUSTED_PROXIES`. GitHub Codespaces se detecta mediante `CODESPACES=true`; en otros despliegues detrás de un proxy, configura sus direcciones IP/CIDR separadas por comas. No confíes en cualquier origen de forma indiscriminada.
- La integración continua también ejecuta `composer audit --locked` y `vendor/bin/pint --test` para detectar avisos de seguridad en dependencias y problemas de formato PHP antes de integrar cambios.
- La aplicación se entrega configurada para desarrollo local (`APP_ENV=local`, `APP_DEBUG=true`). Antes de publicarla en Internet debes configurar producción, desactivar el modo debug, habilitar HTTPS y revisar usuarios, permisos y copias de seguridad.
- El prototipo Flask de `legacy/flask/` es histórico y no interviene en el funcionamiento de la aplicación Laravel.

## Roles y permisos

- **Administrador:** conserva el acceso configurado mediante `INVENTORY_ADMIN_USERNAME` e `INVENTORY_ADMIN_PASSWORD_HASH` en `.env`. Puede gestionar productos, movimientos, reportes y cuentas de empleados.
- **Empleado:** se crea desde el módulo **Usuarios**. Puede consultar el inventario, registrar entradas y salidas, enviar conteos físicos para revisión, consultar historiales y ver reportes. No puede aprobar ni rechazar ajustes de conteo, crear, editar ni eliminar productos, ni administrar cuentas.
- **Proveedor:** el administrador crea su cuenta desde la ficha del proveedor. Puede ingresar al portal externo para registrar entregas, consultar sus estados, corregir únicamente las líneas que el administrador haya devuelto y registrar entregas complementarias. No puede consultar el inventario general, otros proveedores ni aprobar sus propias entregas. Las cantidades solo afectan el stock después de la aprobación administrativa.
- Las cuentas de empleados se guardan en la tabla `users`. Si ya tienes una instalación, ejecuta `php artisan migrate` para crearla; las migraciones nuevas conservan productos y movimientos y agregan catálogos relacionados.

## Mejoras que quedan para una siguiente etapa

Quedan pendientes los códigos de barras opcionales y futuras mejoras operativas que se definan para el negocio.
