# Inventario WM

Inventario WM es una aplicación web para controlar productos de venta, materiales y equipos de uso interno. Permite saber cuántas unidades quedan, quién registró cada cambio y qué mercancía falta por recibir. Funciona con Laravel 13, SQLite, Blade y Tailwind CSS 4.

![Catálogo con productos de ejemplo, existencias y acciones disponibles](docs/imagenes/inventario.png)

[Ver el acceso](docs/imagenes/acceso.png) · [Catálogo en el celular](docs/imagenes/movil.png) · [Informes](docs/imagenes/informes.png) · [Manual de uso](docs/GUIA_DE_USO.md)

## Por dónde empezar

| Quiero… | Guía |
|---|---|
| Consultar alertas, importar desde Excel y usar las fichas | [Guía de operaciones](docs/OPERACIONES.md) |
| Entender cuándo cambian las existencias | [Lógica de negocio y filtros del catálogo](docs/GUIA_DE_USO.md#cómo-funciona-el-inventario) |
| Probar la aplicación desde cero | [Iniciar una demo local](#iniciar-una-demo-local) y [registrar el primer producto](docs/GUIA_DE_USO.md#primer-recorrido) |
| Conservar los datos entre sesiones | [Preparar una instalación local](#preparar-una-instalación-local) |
| Corregir una diferencia de inventario | [Conteo físico y aprobación](docs/FLUJO_CONTEO_FISICO.md) |
| Recibir mercancía sin duplicar entradas | [Órdenes de compra y entregas de proveedores](docs/ABASTECIMIENTO.md) |
| Entender el proyecto o contribuir | [Documento maestro en Word](docs/InventarioWM_Documentacion.docx) · [Arquitectura](docs/ARQUITECTURA.md) · [Pruebas](docs/PRUEBAS_Y_CALIDAD.md) |

## Dónde encuentro cada tarea

Al entrar por `/login`, abre el menú de la izquierda. En el celular, toca el icono de las tres líneas. Las opciones disponibles dependen de tu cuenta.

| Sección | Tareas |
|---|---|
| **Operación** | Buscar productos, registrar entradas y salidas, verificar existencias y consultar informes. |
| **Abastecimiento** | Registrar proveedores, hacer pedidos y revisar entregas. |
| **Administración** | Crear categorías, revisar cambios en productos, gestionar usuarios y configurar la empresa. |
| **Portal de proveedores** | Enviar y consultar las entregas propias desde **Mis entregas**. |

En **Inventario**, pulsa `/` para buscar. Abre la ficha con el botón que lleva el nombre del producto. La flecha del extremo derecho muestra el historial, los precios y las acciones disponibles. En el celular, **Ver catálogo** lleva directamente a la búsqueda.

## Qué permite hacer

- **Administrador.** Gestiona el catálogo, las categorías, los proveedores y las cuentas de empleados. Revisa conteos, recibe compras, aprueba entregas y consulta cambios en las fichas de producto.
- **Empleado.** Consulta el catálogo y el historial. Según sus permisos, puede registrar movimientos, enviar conteos y consultar informes con Excel.
- **Proveedor con acceso activo.** Consulta sus propias entregas, propone productos y envía correcciones o complementos. El administrador puede [crear su cuenta del portal](docs/ABASTECIMIENTO.md#acceso-al-portal) desde **Proveedores → Editar**.

El historial de movimientos muestra los saldos antes y después de cada operación nueva. Los informes incluyen alertas de reposición, valoración en pesos colombianos y descarga del inventario actual en Excel. Las [exportaciones CSV](docs/GUIA_DE_USO.md#informes-y-descargas) dependen del módulo y del rol.

## Requisitos

- Git, Composer 2 y PHP 8.4.1 o posterior de la serie 8.x. La integración continua prueba PHP 8.4 y 8.5.
- PHP con PDO, `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `tokenizer`, `xml`, `dom`, `xmlwriter`, `ctype`, `fileinfo` y `json`. Se recomienda habilitar `curl` y `zip` como en un entorno de desarrollo completo.
- Node.js con npm, en una versión compatible con [package.json](package.json) (`^20.19.0 || >=22.12.0`). El flujo de integración usa Node.js 22.16.0.

SQLite funciona en un archivo local. Puedes trabajar sin Docker ni un servidor de base de datos independiente.

## Iniciar una demo local

Desde PowerShell o una terminal de Linux, macOS o Codespaces, prepara una copia nueva. Si ya tienes el repositorio, ejecuta los tres últimos comandos desde su raíz.

```sh
git clone https://github.com/aprendizprogramacion4-art/InventarioWM.git
cd InventarioWM
composer install
npm ci
npm run build
```

Inicia una sesión de prueba. Este comando genera su propia clave, crea la base y aplica las migraciones.

```sh
php artisan inventory:test
```

Abre [http://127.0.0.1:8010](http://127.0.0.1:8010) e ingresa con las credenciales temporales que muestra la terminal. Pulsa **Crear primera categoría**. El [primer recorrido](docs/GUIA_DE_USO.md#primer-recorrido) muestra cómo llegar de cero a nueve unidades y verificar el saldo.

- En Codespaces usa `php artisan inventory:test --host=0.0.0.0` y abre el puerto **8010** con visibilidad privada en **Ports**.
- Si el puerto está ocupado, usa `php artisan inventory:test --port=8011` y abre el puerto elegido.
- Detén el servidor con `Ctrl+C`. Cada inicio crea una sesión nueva. Las bases anteriores permanecen en `storage/app/private/test-runs/`. Usa solo datos ficticios y evita compartir las credenciales.
- Para obtener únicamente el archivo SQLite vacío, ejecuta `php artisan inventory:test --prepare-only`. El comando aplica las migraciones, verifica la integridad y las relaciones entre tablas y muestra la ruta del archivo. Mantiene intactas las bases anteriores y la configuración local. La cuenta administrativa se configura fuera de SQLite. Consulta [cómo conservar las pruebas entre sesiones](docs/PRUEBAS_Y_CALIDAD.md#conservar-una-base-de-pruebas).

## Preparar una instalación local

Para conservar productos y movimientos, instala las dependencias y compila los estilos como en el primer bloque anterior. Si actualizas una instalación existente, conserva su `.env`, su `APP_KEY` y su base de datos. [Crea un respaldo](docs/SEGURIDAD_Y_RESPALDOS.md) antes de migrar y pasa al paso 3.

### 1. Crear los archivos locales

En Windows con PowerShell usa estas instrucciones o sigue la [guía de Windows y sincronización con Codespaces](docs/INSTALACION_WINDOWS.md).

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
```

En Linux, macOS o Codespaces usa una terminal Bash.

```bash
test -e .env || cp .env.example .env
test -e database/database.sqlite || touch database/database.sqlite
```

### 2. Configurar el primer acceso

Si el navegador muestra `MissingAppKeyException` aunque `php artisan test` haya pasado, Laravel no encuentra la clave de la aplicación web. La plantilla `.env.example` deja `APP_KEY` vacía y PHPUnit usa su propia clave. Detén el servidor con `Ctrl+C` y revisa la línea `APP_KEY` de tu `.env` sin compartir su valor.

**Si esta instalación ya funcionaba**, conserva su clave o recupera la original desde un respaldo. Ejecuta `php artisan config:clear` y reinicia el servidor. Cambiar la clave puede impedir que se lean datos cifrados.

**Solo para una instalación nueva con `APP_KEY=` vacía**, genera la clave de Laravel y el hash de la contraseña del administrador.

```sh
php artisan config:clear
php artisan key:generate
php artisan inventory:password
```

Elige una contraseña de al menos ocho caracteres cuando la terminal la solicite. En `.env`, define `INVENTORY_ADMIN_USERNAME` y pega el hash completo en `INVENTORY_ADMIN_PASSWORD_HASH`. El comando muestra el hash en pantalla y debes guardarlo tú. Inicia sesión con la contraseña original.

### 3. Aplicar migraciones y arrancar

```sh
php artisan migrate
php artisan migrate:status
php artisan inventory:doctor
php artisan serve
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000). Para trabajar en Codespaces usa `php artisan serve --host=0.0.0.0` y abre el puerto privado **8000**.

### Revisión del inventario y accesos

- **Inventario → Revisar catálogo** permite consultar productos sin movimiento durante 30, 60 o 90 días naturales, incluido hoy. Excluye productos dados de alta durante el periodo. Los posibles duplicados comparten nombre tras normalizar mayúsculas y espacios, aunque tengan códigos distintos. La revisión no combina registros.
- **Actividad del inventario** reconstruye el saldo diario a partir del saldo actual y las entradas y salidas. Usa el selector o pulsa las gráficas para consultar una fecha. La estimación depende del historial disponible.
- **Órdenes de compra** avisa al cumplirse 7 días naturales desde el registro de una orden abierta. Los filtros de 7, 15 y 30 días incluyen las recepciones parciales y se aplican al CSV.
- **Informes → Elegir columnas para CSV** descarga las columnas seleccionadas de todo el catálogo. El Excel completo sigue disponible.
- **Buscar** o **Ctrl + K** abre módulos autorizados y busca por el comienzo del nombre o SKU. El portal de proveedores mantiene su navegación independiente. En **Editar mi perfil** se puede ampliar el texto de tablas y formularios.
- **Configuración** muestra los últimos 20 inicios, el dispositivo aproximado y el cierre si se observó. Cerrar el navegador no comunica necesariamente el final de la sesión. Los accesos anteriores a la migración conservan su fecha y usuario.

Para actualizar una instalación existente, verifica primero el respaldo con `php artisan inventory:backup`. Después ejecuta `php artisan migrate` y `php artisan inventory:doctor`. La migración agrega tres columnas opcionales al historial e indexa los movimientos por producto y fecha. Para repetir la prueba con 2.000 productos y 5.000 movimientos en SQLite de pruebas, usa `php artisan test --filter=SmartInventoryTest`.

### Diagnóstico de una instalación existente

Al iniciar `php artisan serve` se revisan la conexión SQLite, las migraciones, las tablas, las columnas esenciales y la activación de claves foráneas. Si aparece un aviso, el servidor puede arrancar para consultar **Configuración → Diagnóstico** como administrador. Si falla el acceso, usa la terminal del mismo proyecto y entorno.

```bash
php artisan inventory:doctor
```

El comando también ejecuta las comprobaciones de integridad de SQLite y de relaciones entre registros. Devuelve 0 si todo pasa y 1 si algo requiere revisión. Puede tardar con bases grandes. No modifica el inventario ni aplica migraciones. El panel solo ejecuta la revisión rápida.

Si hay migraciones pendientes, confirma con `php artisan migrate:status` que estás en la instalación correcta. Ejecuta `php artisan inventory:backup` y verifica el resultado antes de usar `php artisan migrate`. Repite el diagnóstico. Si falta una tabla o columna cuya migración ya figura aplicada, revisa el archivo configurado y los respaldos antes de intervenir. Una base creada con `inventory:test` es independiente.

Mantén `APP_DEBUG=false` en entornos compartidos. Si actualizas esa opción en un entorno local con configuración en caché, ejecuta `php artisan config:clear` y reinicia el servidor. Las páginas de error ocultan los detalles técnicos. Consulta los registros privados para investigar el incidente.

> **Protege tus datos.** Git sincroniza el código. Cada instalación conserva su configuración y su base SQLite. Mantén fuera del repositorio el archivo `.env`, las claves, las exportaciones y las copias de seguridad. `php artisan migrate:fresh` elimina las tablas y sus datos.

## Actualizar la interfaz de una instalación existente

Si aún ves la pantalla anterior, comprueba primero que estés usando la copia que sirve Laravel y que la versión que quieres probar ya esté en tu rama. En una instalación local con los cambios integrados en `main` y el árbol de trabajo limpio, ejecuta desde la raíz del proyecto lo siguiente.

```sh
git status
git switch main
git pull --ff-only origin main
composer install
npm ci
npm run build
php artisan view:clear
```

Reinicia el servidor local y recarga la página con `Ctrl+F5`. En escritorio deberías ver una ilustración azul de cajas en el acceso y la barra de herramientas sobre el catálogo al entrar. El rediseño conserva los datos y la configuración. Si vienes de una versión con migraciones pendientes, sigue la [guía de actualización](docs/OPERACIONES.md#actualizar-una-instalación-existente).

## Desarrollo y mantenimiento

| Tarea | Comando desde la raíz |
|---|---|
| Ejecutar la suite automatizada en un entorno de pruebas | `php artisan test` |
| Compilar los estilos con Vite 8 | `npm run build` |
| Crear y verificar una copia de SQLite | `php artisan inventory:backup` |
| Comprobar la programación de respaldos | `php artisan schedule:list` |

Si falta Chrome para `WorkspaceNavigationTest`, ejecuta `npm run browser:install`. En Codespaces con Ubuntu o Debian, usa también `npm run browser:deps` para comprobar e instalar las bibliotecas de Linux. Si Chrome ya se descargó y falta `libatk-1.0.so.0`, basta con este segundo comando. Repite `php artisan test --fail-on-skipped`. La [guía de navegación](docs/PRUEBAS_Y_CALIDAD.md#prueba-de-navegación-en-codespaces) explica los permisos y las opciones para contenedores.

Consulta las [precauciones antes de ejecutar pruebas](docs/PRUEBAS_Y_CALIDAD.md), la [guía de recuperación y seguridad](docs/SEGURIDAD_Y_RESPALDOS.md) y el [índice completo de documentación](docs/README.md).

Las capturas usan datos ficticios. La [ilustración de acceso](public/images/pallet.svg) y el [símbolo de la aplicación](public/images/wm-box.svg) se distribuyen en el proyecto. La [fotografía anterior](https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d) se conserva en el repositorio.
