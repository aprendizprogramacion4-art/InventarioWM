# Instalación en Windows y sincronización con Codespaces

Esta guía prepara una copia local de Inventario WM en Windows usando PowerShell y Visual Studio Code. El proyecto utiliza PHP, Composer, SQLite, Node.js y npm. **No requiere Docker.**

## 1. Requisitos

Instala y verifica:

- Git.
- PHP 8.4.1 o superior.
- Composer 2.
- Node.js 20.19 o superior, o 22.12 o superior, con npm.
- Visual Studio Code (opcional, como editor).

PHP debe tener activas las extensiones `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `tokenizer`, `xml`, `dom`, `xmlwriter`, `ctype`, `fileinfo` y `json`.

En PowerShell comprueba las versiones y extensiones:

```powershell
git --version
php -v
composer --version
node --version
npm --version
php -m
```

Si utilizas XAMPP, verifica que el PHP de XAMPP sea 8.4.1 o superior y que tenga activadas las extensiones SQLite. Si PowerShell no reconoce `php`, agrega la carpeta PHP de XAMPP al PATH o ejecuta los comandos usando la ruta completa, por ejemplo `C:\\xampp\\php\\php.exe`.

## 2. Traer el proyecto desde GitHub

### Opción A: todavía no tienes el proyecto en tu computador

Abre PowerShell en la carpeta donde guardarás el repositorio:

```powershell
git clone https://github.com/aprendizprogramacion4-art/InventarioWM.git
cd InventarioWM
code .
```

El comando `code .` abre la carpeta actual en Visual Studio Code. Si no está disponible, abre Visual Studio Code y selecciona **Archivo > Abrir carpeta**.

### Opción B: ya tienes una copia local del proyecto

Abre PowerShell en la carpeta existente de InventarioWM. Primero comprueba si tienes cambios locales:

```powershell
git status
```

Si hay archivos modificados o sin seguimiento, no los sobrescribas ni cambies de rama todavía. Guarda una copia y decide si debes confirmarlos en un commit o conservarlos aparte.

Cuando el árbol de trabajo esté limpio, trae la versión principal:

```powershell
git fetch origin
git switch main
git pull --ff-only origin main
```

Comprueba el resultado:

```powershell
git status
git log -1 --oneline
```

Si Git informa que la rama local y la remota han divergido, detente y revisa las ramas antes de intentar una integración. No uses `reset --hard` para forzar la sincronización.

### ¿Qué pasa con los cambios de Codespaces?

Codespaces y tu carpeta local trabajan con el mismo repositorio remoto. Los commits que se suben a GitHub quedan disponibles para las demás copias. No es necesario copiar manualmente los archivos del código cuando ya están confirmados y publicados en GitHub.

La rama `main` del repositorio ya contiene los cambios integrados hasta el PR #120, comprobado el 10 de diciembre de 2026. Para traerlos a una copia local existente, utiliza la opción B.

Los cambios que aún no se hayan confirmado y enviado desde Codespaces no aparecen en GitHub y, por lo tanto, no pueden descargarse con `git pull`. En ese caso, vuelve a Codespaces, revisa `git status`, confirma los archivos que correspondan y súbelos mediante el flujo de ramas y pull requests del proyecto.

## 3. Instalar dependencias

Desde la raíz del proyecto:

```powershell
composer install
npm ci
npm run build
```

- `composer install` instala las dependencias PHP bloqueadas en `composer.lock`.
- `npm ci` instala las dependencias frontend según `package-lock.json`.
- `npm run build` compila los recursos CSS y JavaScript para que Laravel los sirva.

No copies las carpetas `vendor/` ni `node_modules/` desde Codespaces. Se generan de nuevo en cada entorno.

## 4. Configurar el entorno local

Crea `.env` a partir de la plantilla únicamente si todavía no existe:

```powershell
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}
```

En una instalación nueva, genera la clave de aplicación:

```powershell
php artisan key:generate
```

No regeneres la clave de una instalación existente sin revisar las consecuencias sobre sesiones y datos cifrados.

Asegúrate de que exista la base de datos local. Créala solo si no existe:

```powershell
if (-not (Test-Path database/database.sqlite)) {
    New-Item database/database.sqlite -ItemType File
}
```

En `.env`, configura `INVENTORY_ADMIN_USERNAME`. Genera el hash de la contraseña del administrador:

```powershell
php artisan inventory:password
```

Copia el hash que entrega el comando en `INVENTORY_ADMIN_PASSWORD_HASH`. La contraseña se solicita de forma oculta. No pongas la contraseña en el repositorio.

Aplica las migraciones pendientes:

```powershell
php artisan migrate
```

**No uses `php artisan migrate:fresh`** en una base de datos con información que desees conservar: ese comando elimina las tablas antes de reconstruirlas.

## 5. Iniciar la aplicación

En una terminal:

```powershell
php artisan serve
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000).

Para trabajar con compilación automática de estilos, abre otra terminal y ejecuta:

```powershell
npm run dev
```

Cuando no necesites recarga automática, puedes detener Vite y mantener los recursos compilados con `npm run build`.

## 6. Qué se sincroniza y qué no

| Elemento | ¿Viaja mediante Git? | Qué hacer en el equipo local |
|---|---|---|
| Código PHP, Blade, CSS, rutas, pruebas y documentación | Sí | `git pull` |
| `.env` | No | Crear y configurar de forma local |
| `database/database.sqlite` | No | Crear una base local o restaurar un respaldo autorizado |
| `vendor/` | No | Ejecutar `composer install` |
| `node_modules/` | No | Ejecutar `npm ci` |
| `public/build/` | No | Ejecutar `npm run build` |

Si necesitas trasladar los datos de SQLite desde Codespaces, genera un respaldo con `php artisan inventory:backup`, descarga el archivo por un medio privado y restáuralo siguiendo la guía [Seguridad y respaldos](SEGURIDAD_Y_RESPALDOS.md). No lo subas al repositorio.

## 7. Comprobación inicial

Cuando termine la instalación, ejecuta:

```powershell
php artisan about
php artisan migrate:status
php artisan test
npm run build
git status
```

La suite de pruebas está configurada para usar SQLite en memoria. No debe reemplazar tu base de datos local.

Si algún comando falla, conserva el mensaje completo de error y el resultado de `git status` antes de modificar archivos.
