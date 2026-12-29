# Instalación en Windows y sincronización con Codespaces

Esta guía prepara una copia local de Inventario WM en Windows usando PowerShell y Visual Studio Code. El proyecto utiliza PHP, Composer, SQLite, Node.js y npm. **No requiere Docker.**

## 1. Requisitos

Comprueba los [requisitos del proyecto](../README.md#requisitos) antes de instalar las dependencias.

- Git.
- PHP 8.4.1 o posterior de la serie 8.x.
- Composer 2.
- Node.js con npm, compatible con `^20.19.0 || >=22.12.0`.
- Visual Studio Code (opcional, como editor).

PHP debe tener activas las extensiones `pdo_sqlite`, `sqlite3`, `openssl`, `mbstring`, `tokenizer`, `xml`, `dom`, `xmlwriter`, `ctype`, `fileinfo` y `json`.

Usa PowerShell para comprobar versiones, extensiones y la ubicación del archivo de configuración de PHP.

```powershell
git --version
Get-Command php
php -v
php --ini
composer --version
node --version
npm --version
php -m
```

Si utilizas XAMPP, verifica que el PHP de XAMPP sea 8.4.1 o superior y que tenga activadas las extensiones SQLite. Si PowerShell no reconoce `php`, agrega la carpeta PHP de XAMPP al PATH o ejecuta los comandos usando la ruta completa, por ejemplo `C:\xampp\php\php.exe`.

## 2. Traer el proyecto desde GitHub

### Opción A para una instalación nueva

Abre PowerShell en la carpeta donde guardarás el proyecto y clona el repositorio.

```powershell
git clone https://github.com/aprendizprogramacion4-art/InventarioWM.git
cd InventarioWM
code .
```

El comando `code .` abre la carpeta actual en Visual Studio Code. Si no está disponible, abre Visual Studio Code y selecciona **Archivo > Abrir carpeta**.

### Opción B para actualizar una instalación existente

Abre PowerShell en la carpeta existente de InventarioWM y comprueba si tienes cambios locales.

```powershell
git status
```

Si hay archivos modificados o sin seguimiento, no los sobrescribas ni cambies de rama todavía. Guarda una copia y decide si debes confirmarlos en un commit o conservarlos aparte.

Si vas a conservar los datos, [crea y guarda una copia verificada](SEGURIDAD_Y_RESPALDOS.md#3-copias-manuales-de-sqlite) antes de actualizar. Cuando el árbol de trabajo esté limpio, trae la versión principal.

```powershell
git fetch origin
git switch main
git pull --ff-only origin main
```

Confirma la rama y el último cambio recibido.

```powershell
git status
git log -1 --oneline
```

Si Git informa que la rama local y la remota han divergido, detente y revisa las ramas antes de intentar una integración. No uses `reset --hard` para forzar la sincronización.

### ¿Qué pasa con los cambios de Codespaces?

Codespaces y tu carpeta local trabajan con el mismo repositorio remoto. Los commits que se suben a GitHub quedan disponibles para las demás copias. No es necesario copiar manualmente los archivos del código cuando ya están confirmados y publicados en GitHub.

Para comprobar si tienes la misma revisión en los dos equipos, ejecuta `git log -1 --oneline` en cada uno y compara el identificador del commit. Revisa también `git status` para detectar cambios locales.

Los cambios que aún no se hayan confirmado y enviado desde Codespaces no aparecen en GitHub y, por lo tanto, no pueden descargarse con `git pull`. En ese caso, vuelve a Codespaces, revisa `git status`, confirma los archivos que correspondan y súbelos mediante el flujo de ramas y pull requests del proyecto.

## 3. Instalar dependencias

Instala las dependencias y compila los estilos desde la raíz del proyecto.

```powershell
composer install
npm ci
npm run build
```

- `composer install` instala las dependencias PHP bloqueadas en `composer.lock`.
- `npm ci` instala las dependencias frontend según `package-lock.json`.
- `npm run build` compila la hoja de estilos con Vite y genera `public/build/manifest.json`.

No copies las carpetas `vendor/` ni `node_modules/` desde Codespaces. Se generan de nuevo en cada entorno.

Si solo necesitas una [demo](../README.md#iniciar-una-demo-local), ejecuta `php artisan inventory:test` y abre el puerto 8010. Para conservar datos entre sesiones, sigue con el paso 4.

## 4. Configurar el entorno local

Si estás actualizando una copia ya configurada, conserva la clave y las credenciales. Comprueba la ruta de `DB_DATABASE` y continúa con las migraciones al final de este paso.

El siguiente bloque conserva cualquier archivo `.env` existente.

```powershell
if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}
```

Genera la clave de aplicación solo en una instalación nueva.

```powershell
php artisan key:generate
```

No regeneres la clave de una instalación existente sin revisar las consecuencias sobre sesiones y datos cifrados.

Si usas la ruta predeterminada, crea el archivo SQLite solo cuando falte.

```powershell
if (-not (Test-Path database/database.sqlite)) {
    New-Item database/database.sqlite -ItemType File
}
```

Define `INVENTORY_ADMIN_USERNAME` en `.env` y genera el hash de la contraseña del administrador.

```powershell
php artisan inventory:password
```

Introduce una contraseña de al menos ocho caracteres. El comando oculta la entrada y muestra el hash. Copia el hash completo en `INVENTORY_ADMIN_PASSWORD_HASH` y guarda `.env`. Para entrar usa la contraseña original.

En una instalación existente puedes consultar los cambios pendientes con `php artisan migrate:status`. Para inicializar o actualizar el esquema, ejecuta el siguiente comando.

```powershell
php artisan migrate
```

**Evita `php artisan migrate:fresh` en una base con datos que quieras conservar.** El comando elimina las tablas antes de reconstruirlas.

## 5. Iniciar la aplicación

Inicia el servidor de desarrollo en PowerShell.

```powershell
php artisan serve
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000).

Si vas a modificar estilos, puedes activar la compilación automática en otra terminal.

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

Antes de ejecutar pruebas, revisa las [variables del entorno de pruebas](PRUEBAS_Y_CALIDAD.md#1-antes-de-ejecutar-las-pruebas). Desde otra terminal en la raíz del proyecto, comprueba la instalación.

```powershell
php artisan about
php artisan migrate:status
php artisan test
npm run build
git status
```

## 8. Solución de problemas

| Síntoma | Comprobación |
|---|---|
| Composer detecta una versión de PHP incompatible | Revisa `Get-Command php` y `php -v`. Tras cambiar el PATH abre una terminal nueva. |
| Aparece `could not find driver` | Localiza con `php --ini` el archivo que usa la terminal. Habilita `pdo_sqlite` y `sqlite3`, verifica con `php -m` y reinicia el servidor. |
| Falta la base SQLite | Comprueba `DB_DATABASE` en `.env`. Si esperabas datos, localiza la base o el [respaldo](SEGURIDAD_Y_RESPALDOS.md#5-recuperar-un-respaldo) antes de crear otro archivo. |
| Sigues viendo el acceso anterior o un enlace subrayado en el inventario | Comprueba `git log -1 --oneline` y que Laravel se haya iniciado desde la carpeta actualizada. Ejecuta `npm.cmd ci`, `npm.cmd run build` y `php artisan view:clear`. Reinicia el servidor y pulsa `Ctrl+F5`. [Comprueba el resultado](REVISION_INTERFAZ.md). |
| Faltan estilos o el manifiesto de Vite | Ejecuta `npm ci` y `npm run build` desde la raíz. Si trabajas en modo desarrollo, comprueba que Vite siga en ejecución. |
| Cambiaste las credenciales y no puedes entrar | Comprueba el nombre exacto y el hash en `.env`. Ejecuta `php artisan config:clear` en desarrollo y vuelve a iniciar Laravel. |

Si necesitas informar un error, incluye la versión de PHP, el identificador del commit y el mensaje de error sin credenciales ni datos privados.
