# Seguridad, datos locales y copias de respaldo

## 1. Archivos que no deben publicarse

El archivo [`.gitignore`](../.gitignore) excluye datos locales, respaldos y archivos que se generan durante la instalación.

- `.env` contiene las claves y la configuración local.
- `database/*.sqlite` contiene las bases locales de inventario.
- `storage/app/private/backups/` almacena las copias SQLite privadas.
- `storage/app/private/test-runs/` contiene las bases y sesiones generadas por `inventory:test`. El cierre del servidor conserva esos archivos.
- `vendor/` y `node_modules/` contienen las dependencias instaladas.
- `public/build/` contiene los recursos compilados.

Usa Git para compartir el código y canales privados para transferir los datos del negocio. Antes de publicar cambios, comprueba también los archivos nuevos. Las exportaciones CSV y Excel pueden quedar fuera de las exclusiones.

## 2. Configuración de credenciales

Usa `.env.example` como plantilla para crear el archivo local `.env`. Configura el nombre del administrador en `INVENTORY_ADMIN_USERNAME` y genera el hash de su contraseña.

```bash
php artisan inventory:password
```

Copia el hash generado a `INVENTORY_ADMIN_PASSWORD_HASH`. No guardes contraseñas en archivos versionados ni en mensajes o capturas públicas.

La cuenta administrativa se configura fuera de SQLite. Los empleados y los accesos de proveedores se guardan en la base de datos. Una restauración puede recuperar cuentas, hashes de contraseñas y estados de acceso anteriores. Revisa esas cuentas antes de reabrir la aplicación.

El archivo `.env` debe permanecer privado. Antes de compartir cambios, revisa qué archivos vas a incluir.

```bash
git status
git diff
```

## 3. Copias manuales de SQLite

Como administrador, abre **Administración → Configuración → Administrar copias de seguridad**. Pulsa **Crear y verificar copia** y confirma. Comprueba el archivo y la fecha de la nueva copia en el listado. Esta pantalla se omite en el entorno temporal `inventory:test`.

La copia de SQLite incluye las fotos de los productos. Conserva por separado los archivos de perfil y la configuración privada de la instalación.

Para crear la copia desde la terminal, ejecuta el comando desde la raíz de la instalación que vas a respaldar.

```bash
php artisan inventory:backup
```

El comando verifica la integridad y las claves foráneas de SQLite antes de guardar el respaldo definitivo en `storage/app/private/backups/`. Solo una ejecución puede usar la carpeta de respaldos a la vez. Las copias anteriores se conservan si falla la verificación. La retención predeterminada es de 14 copias.

Este ejemplo establece el límite de esa ejecución en 30 copias.

```bash
php artisan inventory:backup --keep=30
```

Puedes fijar la retención en `.env` mediante `INVENTORY_BACKUP_RETENTION`. Admite entre 1 y 365 **copias**. El parámetro `--keep` prevalece en esa ejecución. El comando puede eliminar copias antiguas al aplicar ese límite.

Comprueba la ruta que devuelve el comando. Respalda el archivo de la conexión SQLite configurada en esa terminal. Si tienes una demo abierta, la terminal normal sigue apuntando a la base habitual salvo que configures expresamente otra ruta.

Guarda periódicamente una copia fuera del Codespace y fuera del equipo donde se ejecuta la aplicación. Un respaldo que permanece únicamente en el mismo entorno no protege frente a la pérdida de ese entorno.

## 4. Copia automática

La tarea se define en `routes/console.php` y está programada diariamente a las 02:00 en la zona horaria `America/Bogota`.

En desarrollo local o Codespaces, mantén activo el programador en otra terminal.

```bash
php artisan schedule:work
```

En un servidor Linux persistente, adapta la ruta del proyecto en esta entrada de cron para llamar al programador cada minuto.

```cron
* * * * * cd /ruta/a/InventarioWM && php artisan schedule:run >> /dev/null 2>&1
```

Usa `php artisan schedule:list` para comprobar la programación. Después de la hora prevista, revisa que exista un archivo nuevo en `storage/app/private/backups/`. Si el equipo o Codespace está apagado, la tarea no se ejecuta durante ese período.

## 5. Recuperar un respaldo

Prueba la recuperación primero en una copia aislada. Conserva el archivo de respaldo original sin modificar.

1. Identifica la fecha de la copia y la ruta de destino según `DB_DATABASE`. Prepara un directorio privado con permisos de escritura para SQLite. Evita reutilizar un nombre de archivo que tenga archivos auxiliares `-wal`, `-shm` o `-journal`.
2. En la instalación de prueba, copia el respaldo con un nombre nuevo, por ejemplo `database/recuperada.sqlite`. Configura `DB_DATABASE=database/recuperada.sqlite` en su `.env`. Comprueba que ni `DB_URL` ni otras variables de la terminal cambien el destino.
3. Ejecuta `php artisan config:clear` y `php artisan migrate:status`. Si la copia procede de una versión anterior, revisa las migraciones pendientes y aplica `php artisan migrate` en esa copia.
4. Arranca la instalación de prueba. Verifica el acceso, una referencia conocida, su saldo y último movimiento, así como órdenes, entregas y cuentas activas. Anota el archivo usado, la fecha y el resultado de la comprobación.
5. Para recuperar la instalación habitual, detén las escrituras, incluido el programador. Guarda una copia de la base actual y de la configuración. Usa la copia verificada con un nombre nuevo, ajusta la ruta, limpia la configuración en caché y reinicia los procesos. Comprueba los datos antes de permitir nuevas operaciones.

Si la verificación falla, conserva los archivos por separado. Antes de reanudar las escrituras, vuelve a la ruta anterior y limpia la configuración en caché. `php artisan migrate:fresh` elimina las tablas y no recupera información.

## 6. Trasladar datos desde Codespaces a Windows

El código confirmado se sincroniza mediante Git. La base SQLite y el archivo `.env` no se incluyen en el repositorio.

Para trasladar los datos al equipo local, utiliza una copia verificada.

1. Ejecuta `php artisan inventory:backup` en Codespaces.
2. Descarga el archivo de respaldo desde Codespaces por un canal privado.
3. Transfiérelo al equipo local sin publicarlo en GitHub.
4. Detén la aplicación local y conserva una copia de su base actual.
5. Restaura el respaldo siguiendo el procedimiento de esta guía.

No copies ni compartas el archivo `.env` de Codespaces. Configura las credenciales y las claves del entorno local por separado.

## 7. Cabeceras y proxy

La aplicación añade cabeceras HTTP de seguridad, incluyendo protección contra MIME sniffing, inclusión en marcos externos y políticas de referencia y permisos. HSTS solo se establece en conexiones HTTPS.

Para acceso local directo deja `TRUSTED_PROXIES` vacío. Si hay un proxy inverso, configura únicamente sus IP o rangos de confianza. En GitHub Codespaces, `CODESPACES=true` activa la confianza en los proxies de ese entorno mediante `*` en [bootstrap/app.php](../bootstrap/app.php). No actives esa variable en otros despliegues.

## 8. Antes de publicar en Internet

La configuración inicial es para desarrollo local. Revisa estos controles antes del despliegue.

- Configura `APP_ENV=production`.
- Configura `APP_DEBUG=false`.
- Configura el servidor web para servir únicamente el directorio `public/`. Habilita HTTPS y revisa el proxy de confianza.
- Usa credenciales robustas y reserva el acceso administrativo a las personas responsables.
- Verifica las copias de seguridad y el procedimiento de recuperación.
- No publiques `.env`, archivos SQLite ni respaldos.
