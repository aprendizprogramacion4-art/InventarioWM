# Seguridad, datos locales y copias de respaldo

## 1. Archivos que no deben publicarse

El repositorio excluye mediante `.gitignore` archivos locales o sensibles, entre ellos:

- `.env`: claves, usuarios y configuración local.
- `database/*.sqlite`: datos locales de inventario.
- `storage/app/private/backups/*.sqlite*`: copias privadas de la base de datos.
- `vendor/` y `node_modules/`: dependencias instaladas.
- `public/build/`: recursos frontend compilados.

No elimines estas exclusiones para facilitar la sincronización entre equipos. El código se comparte por Git; los secretos y los datos de negocio se trasladan por medios privados y controlados.

## 2. Configuración de credenciales

Usa `.env.example` como plantilla para crear el archivo local `.env`. Configura el nombre del administrador en `INVENTORY_ADMIN_USERNAME` y utiliza:

```bash
php artisan inventory:password
```

Copia el hash generado a `INVENTORY_ADMIN_PASSWORD_HASH`. No guardes contraseñas en archivos versionados ni en mensajes o capturas públicas.

El archivo `.env` no debe subirse a GitHub. Antes de compartir cambios, revisa:

```bash
git status
git diff
```

## 3. Copias manuales de SQLite

Para generar un respaldo consistente:

```bash
php artisan inventory:backup
```

El comando verifica la integridad y las claves foráneas de SQLite antes de guardar el respaldo definitivo en `storage/app/private/backups/`. Solo una ejecución puede usar la carpeta de respaldos a la vez. Las copias anteriores se conservan si falla la verificación. La retención predeterminada es de 14 copias.

Para conservar 30 copias en una ejecución:

```bash
php artisan inventory:backup --keep=30
```

La retención predeterminada también puede configurarse mediante `INVENTORY_BACKUP_RETENTION` en `.env`.

Guarda periódicamente una copia fuera del Codespace y fuera del equipo donde se ejecuta la aplicación. Un respaldo que permanece únicamente en el mismo entorno no protege frente a la pérdida de ese entorno.

## 4. Copia automática

La tarea se define en `routes/console.php` y está programada diariamente a las 02:00 en la zona horaria `America/Bogota`.

En desarrollo local o Codespaces, deja ejecutándose:

```bash
php artisan schedule:work
```

En un servidor Linux persistente, configura el cron del sistema para llamar al programador de Laravel cada minuto:

```cron
* * * * * cd /ruta/a/InventarioWM && php artisan schedule:run >> /dev/null 2>&1
```

Si el equipo o Codespace está apagado, la tarea no se ejecuta durante ese periodo.

## 5. Recuperar un respaldo

1. Detén el servidor Laravel.
2. Identifica el respaldo correcto y conserva una copia del archivo SQLite actual antes de reemplazarlo.
3. Copia el respaldo seleccionado a `database/database.sqlite`.
4. Verifica que la aplicación pueda abrir la base y consulta productos, movimientos, órdenes y entregas.
5. Inicia la aplicación y comprueba su funcionamiento.

No ejecutes `php artisan migrate:fresh` para recuperar datos: ese comando elimina las tablas y vuelve a crearlas. Para aplicar cambios de estructura utiliza `php artisan migrate`, que ejecuta las migraciones pendientes.

## 6. Trasladar datos desde Codespaces a Windows

El código confirmado se sincroniza mediante Git. La base SQLite y el archivo `.env` no se incluyen en el repositorio.

Si necesitas los mismos datos en el equipo local:

1. Ejecuta `php artisan inventory:backup` en Codespaces.
2. Descarga el archivo de respaldo desde Codespaces por un canal privado.
3. Transfiérelo al equipo local sin publicarlo en GitHub.
4. Detén la aplicación local y conserva una copia de su base actual.
5. Restaura el respaldo siguiendo el procedimiento de esta guía.

No copies ni compartas el archivo `.env` de Codespaces. Configura las credenciales y las claves del entorno local por separado.

## 7. Cabeceras y proxy

La aplicación añade cabeceras HTTP de seguridad, incluyendo protección contra MIME sniffing, inclusión en marcos externos y políticas de referencia y permisos. HSTS solo se establece en conexiones HTTPS.

Laravel confía únicamente en los proxies configurados en `TRUSTED_PROXIES`. GitHub Codespaces se detecta mediante `CODESPACES=true`; en otros despliegues detrás de un proxy se deben configurar las direcciones IP o rangos confiables. No habilites confianza indiscriminada en cabeceras reenviadas.

## 8. Antes de publicar en Internet

La configuración entregada es para desarrollo local. Antes de desplegar:

- Configura `APP_ENV=production`.
- Configura `APP_DEBUG=false`.
- Habilita HTTPS y revisa el proxy confiable.
- Usa credenciales robustas y limita el acceso a administradores.
- Verifica las copias de seguridad y el procedimiento de recuperación.
- No publiques `.env`, archivos SQLite ni respaldos.
