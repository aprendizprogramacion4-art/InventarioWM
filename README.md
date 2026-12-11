# Inventario WM

Sistema web de inventario para negocios de venta, distribución, fabricación y servicios. Puedes controlar productos de venta y artículos de uso interno, como materiales o equipos, con categorías propias. Registra entradas y salidas, realiza conteos y, cuando tu operación lo requiera, gestiona compras y entregas de proveedores. La aplicación está construida con Laravel y SQLite y puede ejecutarse en Windows, Linux, macOS y GitHub Codespaces.

## Funcionalidades principales

- **Acceso y usuarios:** inicio de sesión, perfiles de administrador y empleado, control de permisos y administración de cuentas.
- **Catálogo:** productos con código (SKU) único, categorías propias, proveedores y búsqueda. El costo y el precio de venta son opcionales. Los importes en blanco se registran como cero para los informes.
- **Inventario:** entradas, salidas, saldos, historial de movimientos y alertas de stock bajo.
- **Conteo físico:** registro de cantidades encontradas y revisión administrativa antes de aplicar diferencias al inventario.
- **Auditoría:** historial de cambios de las fichas de productos, con responsable y valores modificados.
- **Compras:** órdenes de compra, recepción parcial o total e historial de recepciones.
- **Portal de proveedores:** registro de entregas, propuestas de productos, entregas complementarias, devoluciones y aprobación administrativa por línea y cantidad.
- **Reportes y exportaciones:** indicadores del inventario, análisis de abastecimiento y exportaciones CSV/Excel.
- **Copias de seguridad:** respaldos de SQLite con verificación de integridad y retención configurable.

## Tecnologías

| Componente | Tecnología |
|---|---|
| Backend | Laravel 13 |
| Lenguaje | PHP 8.4.1 o superior |
| Base de datos | SQLite |
| Interfaz | Blade y Tailwind CSS 4 |
| Herramientas frontend | Vite 8 y Node.js |
| Pruebas | PHPUnit 13 y pruebas Feature de Laravel |
| Integración continua | GitHub Actions, PHP 8.4 y 8.5 |

No se requiere Docker ni un servidor de base de datos independiente. SQLite se utiliza mediante las extensiones de PHP.

## Requisitos para desarrollo local

- Git.
- PHP 8.4.1 o superior con `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `tokenizer`, `xml`, `dom`, `xmlwriter`, `ctype`, `fileinfo` y `json`.
- Composer 2.
- Node.js 20.19 o superior, o 22.12 o superior, y npm.
- Visual Studio Code u otro editor compatible (opcional).

## Instalación rápida en Windows

Abre PowerShell en la carpeta donde guardarás el proyecto.

```powershell
git clone https://github.com/aprendizprogramacion4-art/InventarioWM.git
cd InventarioWM

composer install

if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}

php artisan key:generate

if (-not (Test-Path database/database.sqlite)) {
    New-Item database/database.sqlite -ItemType File
}

npm ci
npm run build
```

Después configura `INVENTORY_ADMIN_USERNAME` en `.env`, genera el hash de la contraseña del administrador y cópialo en `INVENTORY_ADMIN_PASSWORD_HASH`:

```powershell
php artisan inventory:password
php artisan migrate
php artisan serve
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000).

**Importante:** si ya existe un archivo `.env` o una base de datos `database/database.sqlite`, consérvalos. No regeneres la clave de una instalación activa sin una razón concreta y no ejecutes `php artisan migrate:fresh` sobre una base de datos que quieras conservar.

Los pasos completos, incluida la configuración de PHP en Windows y la sincronización con Codespaces, están en [Instalación y sincronización local](docs/INSTALACION_WINDOWS.md).

## Documentación

Consulta el [índice de documentación](docs/README.md) para encontrar las guías de arquitectura, instalación, pruebas, seguridad y respaldos.

La guía [Flujo de conteo físico](docs/FLUJO_CONTEO_FISICO.md) describe el registro, aprobación y rechazo de conteos.

## Pruebas y validación

Con las dependencias instaladas, ejecuta desde la raíz del repositorio:

```bash
php artisan test
npm run build
composer validate --strict
composer audit --locked
npm audit --audit-level=high
```

La configuración de pruebas usa SQLite en memoria. La suite no debe modificar la base de datos local `database/database.sqlite`.

Para probar la aplicación manualmente desde cero, ejecuta `php artisan inventory:test` y abre [http://127.0.0.1:8010](http://127.0.0.1:8010). La terminal muestra el usuario y la contraseña temporal. Cada ejecución crea una base vacía y conserva las pruebas anteriores en carpetas independientes. Para repetir la prueba, detén el servidor con `Ctrl+C` y vuelve a ejecutar el comando. En Codespaces puedes usar `php artisan inventory:test --host=0.0.0.0` y abrir el puerto privado `8010` desde **Ports**.

La integración continua también revisa el estilo PHP en los archivos seleccionados del proyecto, ejecuta las pruebas Feature con PHP 8.4 y 8.5, compila el frontend y audita las dependencias. Consulta [Pruebas y calidad](docs/PRUEBAS_Y_CALIDAD.md) para los comandos y las pruebas por módulo.

## Estructura del repositorio

```text
InventarioWM/
├── app/
│   ├── Console/Commands/       # Comandos Artisan propios
│   ├── Http/Controllers/       # Controladores
│   ├── Http/Middleware/        # Autenticación, roles y cabeceras
│   ├── Models/                 # Modelos Eloquent
│   └── Services/               # Servicios de dominio
├── bootstrap/                  # Arranque de Laravel
├── config/                     # Configuración de la aplicación
├── database/
│   └── migrations/             # Evolución del esquema SQLite
├── docs/                       # Documentación mantenida del proyecto
├── public/                     # Archivos públicos
├── resources/
│   ├── css/                    # Tailwind CSS y tema WM
│   └── views/                  # Vistas Blade y componentes
├── routes/                     # Rutas web y de consola
├── storage/                    # Archivos temporales, registros y respaldos
├── tests/                      # Pruebas automatizadas
├── .env.example                # Plantilla de configuración
├── composer.json               # Dependencias PHP
├── package.json                # Dependencias y scripts frontend
└── vite.config.js              # Configuración de Vite
```

## Datos locales y archivos excluidos de Git

Los siguientes elementos no se sincronizan mediante Git porque son propios de cada instalación o pueden contener información privada:

- `.env`: configuración y credenciales locales.
- `database/*.sqlite`: base de datos local.
- `vendor/` y `node_modules/`: dependencias instaladas.
- `public/build/`: recursos frontend compilados.

Cada equipo debe instalar sus dependencias y configurar su propio `.env`. Si necesitas trasladar productos y movimientos de una instalación a otra, utiliza una copia de seguridad de SQLite; no publiques la base de datos en GitHub. Consulta [Seguridad y respaldos](docs/SEGURIDAD_Y_RESPALDOS.md).

## Seguridad

El archivo `.env.example` contiene valores de referencia, no credenciales de producción. No publiques contraseñas, hashes, claves de aplicación, bases de datos ni respaldos. Antes de desplegar en Internet configura el entorno de producción, desactiva `APP_DEBUG`, habilita HTTPS y revisa las cuentas y permisos.

Fotografía de la pantalla de acceso publicada en Unsplash. [Imagen original](https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d)
