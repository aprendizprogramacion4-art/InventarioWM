# Pruebas y calidad

## 1. Antes de ejecutar las pruebas

Trabaja en una copia de desarrollo. Desde la raíz del repositorio, instala las dependencias y limpia la configuración en caché.

```bash
composer install
npm ci
php artisan config:clear
```

Comprueba con `php -m` que PHP tenga habilitadas las extensiones SQLite. Puedes ejecutar `php artisan test` sin crear un `.env` local. Laravel usa el archivo [`.env.testing`](../.env.testing) incluido en el repositorio para la suite. Es público y debe permanecer libre de claves y credenciales.

Si cada prueba muestra `file_get_contents(.../.env)` y `No such file or directory`, comprueba que tu copia incluya `.env.testing` en la raíz. En versiones anteriores, en Codespaces puedes ejecutar `test -e .env || cp .env.example .env` y repetir `php artisan test`. Así conservas cualquier `.env` existente.

**Si las pruebas pasan y el navegador muestra `MissingAppKeyException`**, recuerda que [PHPUnit](../phpunit.xml) usa su propia clave. Copiar la plantilla deja `APP_KEY` vacía. Sigue los [pasos de primer acceso](../README.md#2-configurar-el-primer-acceso) para la aplicación web. Nunca copies la clave pública de las pruebas a tu instalación.

**Protege la base local.** [phpunit.xml](../phpunit.xml) fuerza SQLite en memoria, anula `DB_URL` y mantiene las sesiones y la caché en memoria. [TestCase](../tests/TestCase.php) comprueba la configuración efectiva antes de que `RefreshDatabase` reconstruya el esquema. Si la suite se detiene para proteger los datos, ejecuta `php artisan config:clear` y revisa que se use el archivo `phpunit.xml` del proyecto. Las pruebas de respaldo y de la demo crean sus propios archivos temporales.

### Conservar una base de pruebas

Usa una copia de desarrollo independiente si necesitas conservar los datos ficticios entre reinicios. Para una sesión nueva en cada arranque basta con [iniciar una demo](../README.md#iniciar-una-demo-local).

1. En la copia independiente, prepara el `.env`, la clave y el acceso administrativo siguiendo la [instalación local](../README.md#preparar-una-instalación-local).
2. Ejecuta `php artisan inventory:test --prepare-only`. Obtendrás una ruta nueva dentro de `storage/app/private/test-runs/`. El archivo incluye el esquema y el registro de migraciones. Las tablas de negocio están vacías.
3. En el `.env` de esa copia, pega la ruta entre comillas en `DB_DATABASE`, deja `DB_URL=` vacío y define `APP_ENV=inventory-test`. Comprueba que la terminal no sobrescriba esas variables. Usa una clave y una cookie de sesión propias de la copia de pruebas.
4. Ejecuta `php artisan config:clear` y `php artisan serve`. Comprueba el aviso **Entorno de pruebas** y los indicadores en cero. Para repetir la prueba desde cero, detén el servidor y repite los pasos 2 a 4. El aviso indica el entorno configurado. Verifica siempre la ruta de SQLite antes de operar.

## 2. Suite automatizada de Laravel

Ejecuta la suite desde la raíz del repositorio.

```bash
php artisan test
```

La suite ejecuta las clases de [tests/Feature](../tests/Feature). El comando `php artisan inventory:test` sirve para una [demostración interactiva](../README.md#iniciar-una-demo-local) y conserva archivos por sesión. No ejecuta PHPUnit.

Para ejecutar una prueba concreta, sustituye el nombre del ejemplo por la clase o método que quieres comprobar.

```bash
php artisan test --filter=NombreDeLaPrueba
```

Elige el filtro según el módulo que modificaste.

| Módulo | Comando |
|---|---|
| Navegación en escritorio y móvil | `php artisan test --filter=WorkspaceNavigationTest --fail-on-skipped` |
| Aislamiento de la demo | `php artisan test --filter=StartInventoryTestCommandTest` |
| Límites de búsquedas, exportaciones y acceso | `php artisan test --filter=InventoryRateLimitsTest` |
| Acceso y permisos | `php artisan test --filter=AuthenticationAuthorizationTest` |
| Catálogo y saldos | `php artisan test --filter=InventoryManagementTest` |
| Historial de movimientos | `php artisan test --filter=MovementHistoryTest` |
| Auditoría de fichas | `php artisan test --filter=ProductAuditTest` |
| Conteo físico | `php artisan test --filter=PhysicalInventoryCountTest` |
| Entregas de proveedores | `php artisan test --filter=SupplierDeliveryWorkflowTest` |
| Analítica de entregas | `php artisan test --filter=SupplierDeliveryAnalyticsTest` |
| Exportación de entregas | `php artisan test --filter=SupplierDeliveryExportTest` |
| Órdenes de compra | `php artisan test --filter=PurchaseOrderTest` |
| Reportes | `php artisan test --filter=ReportDashboardTest` |
| Usuarios | `php artisan test --filter=UserManagementTest` |
| Descarga de Excel | `php artisan test --filter=ReportExportTest` |
| Respaldo y retención | `php artisan test --filter=InventoryDatabaseBackupTest` |
| Integridad de la base de datos | `php artisan test --filter=InventoryDatabaseIntegrityTest` |

El filtro busca por nombre de clase o método. Comprueba el número de pruebas ejecutadas en el resumen.

### Prueba de navegación en Codespaces

Si ves `WARN` en `WorkspaceNavigationTest` y `1 skipped`, consulta el motivo con `php artisan test --filter=WorkspaceNavigationTest --display-skipped`. Cuando falta el navegador, quedan sin comprobar los menús, las confirmaciones y los formularios en las vistas de escritorio y móvil.

**Si Chrome ya se descargó y aparece `Exit Code: 127` junto con `error while loading shared libraries`**, empieza en el segundo comando. El mensaje sobre `libatk-1.0.so.0` identifica una biblioteca de Linux que necesita Chrome para arrancar. El comando `browser:deps` comprueba también las demás dependencias.

En Codespaces con Ubuntu o Debian, ejecuta desde la raíz del proyecto.

```bash
npm run browser:install
npm run browser:deps
php artisan test --filter=WorkspaceNavigationTest --fail-on-skipped
php artisan test --fail-on-skipped
```

- `browser:install` descarga Chrome Headless Shell en `.browsers/`, fuera de Git. Requiere Node.js, npm y conexión a internet.
- `browser:deps` comprueba que el navegador local puede mostrar su versión. Si faltan bibliotecas, utiliza la lista `deb.deps` incluida con esa versión de Chrome. Actualiza el índice de APT e instala los paquetes necesarios en el contenedor sin permitir eliminaciones. Puede solicitar permisos de `sudo` para APT. Ejecuta npm como tu usuario habitual.
- Una vez preparado el contenedor, puedes repetir solo las pruebas. Si reconstruyes el Codespace, vuelve a comprobar las dependencias. No necesitas arrancar un servidor ni Vite.

Si ya tienes Chrome o Chromium en el `PATH`, puedes omitir la instalación. La prueba da prioridad a la ruta indicada en `CHROME_BIN`, luego a la instalación de `.browsers/` y por último a los ejecutables del sistema. Para elegir una ruta específica en Bash, usa `CHROME_BIN=/ruta/al/ejecutable php artisan test --filter=WorkspaceNavigationTest`. Una ruta configurada incorrectamente produce un fallo.

Si el navegador del sistema se queda esperando, prueba con la instalación local y comprueba que `CHROME_BIN` no esté forzando otra ruta. Si Chrome indica `No usable sandbox`, conserva el aislamiento de Chrome siempre que sea posible. Solo en un contenedor desechable y aislado, con código de confianza, puedes ejecutar `WM_CHROME_NO_SANDBOX=1 php artisan test --fail-on-skipped`. Esa opción desactiva la protección de Chrome para esa ejecución. Evita guardarla como ajuste permanente.

### Qué comprueba la navegación

[WorkspaceNavigationTest](../tests/Feature/WorkspaceNavigationTest.php) revisa la contraseña inicialmente oculta, los filtros persistentes y los destinos de los botones. Con Chrome comprueba el menú, la posición del contenido al iniciar, el foco al abrir un formulario, la selección de producto desde una fila y la presentación de los informes. La [revisión visual](REVISION_INTERFAZ.md) añade pasos para probar los temas y la presentación en el celular.

## 3. Compilación frontend

```bash
npm ci
npm run build
```

La compilación comprueba que Vite pueda procesar los recursos del frontend. Para observar cambios durante el desarrollo, ejecuta `npm run dev`.

## 4. Validación de dependencias y configuración

```bash
composer validate --strict
composer audit --locked
npm audit --audit-level=high
```

Estos comandos revisan la configuración de Composer y reportan avisos de seguridad en las dependencias bloqueadas de PHP y npm.

## 5. Estilo de código PHP

Laravel Pint revisa el formato del código. La integración continua ejecuta `vendor/bin/pint --test` sobre una lista de archivos PHP seleccionados del proyecto.

Usa la opción `--test` para revisar archivos sin modificarlos.

```bash
vendor/bin/pint --test app/Http/Controllers/SupplierDeliveryController.php tests/Feature/SupplierDeliveryWorkflowTest.php
```

Para aplicar formato, omite `--test` y revisa los cambios con Git antes de confirmarlos.

```bash
vendor/bin/pint app/Http/Controllers/SupplierDeliveryController.php tests/Feature/SupplierDeliveryWorkflowTest.php
git diff
```

## 6. Integración continua

El [flujo de GitHub Actions](../.github/workflows/tests.yml) se ejecuta para las solicitudes de incorporación a `main` y al publicar cambios en las ramas configuradas.

- Con Node.js 22.16.0 instala dependencias, compila los estilos y audita npm.
- Con PHP 8.4 y 8.5 valida Composer, instala dependencias, ejecuta Pint sobre la lista fija y sobre los archivos PHP añadidos o modificados, corre las pruebas y audita las dependencias bloqueadas. El comando `php artisan test --fail-on-skipped` hace que cualquier prueba omitida falle en integración continua.

La validación local no reemplaza el resultado de GitHub Actions. Antes de integrar una mejora, revisa que el workflow del pull request termine correctamente.

## 7. Prueba manual de extremo a extremo

Inicia `php artisan inventory:test` después de compilar los estilos. Utiliza datos ficticios y sigue la secuencia en una misma sesión. Para probar con otro rol, usa otro perfil del navegador o cierra la sesión y vuelve a entrar con la cuenta correspondiente.

| Paso | Resultado que se debe comprobar |
|---|---|
| [Producto y movimientos](GUIA_DE_USO.md#registrar-entradas-y-salidas) | De 0 a 12 y luego a 8. Una salida de 9 se rechaza sin crear movimiento. |
| [Conteo y entrada posterior](GUIA_DE_USO.md#revisar-un-conteo-físico) | Contar 6 deja una diferencia de −2. Tras ingresar 3 y aprobar, el saldo es 9. |
| [Recepciones parciales](ABASTECIMIENTO.md#recibir-una-orden-de-compra) | Recibir 6 y luego 4 lleva el saldo a 19. La orden queda recibida. |
| [Alta del proveedor](ABASTECIMIENTO.md#acceso-al-portal) | La cuenta puede entrar en otro perfil del navegador. Cambiar su contraseña revoca la sesión anterior. |
| [Entrega independiente](ABASTECIMIENTO.md#ejemplo-con-entrega-parcial-y-complemento) | Aprobar 6 y un complemento de 2 deja 27. Cerrar 2 faltantes conserva ese saldo. |

Si detectas una diferencia, registra el commit (`git log -1 --oneline`), el perfil usado, los pasos mínimos, los saldos esperado y observado y la prueba relacionada. Omite contraseñas, hashes, datos reales y capturas con información privada. Revisa `git status` antes de compartir los cambios.
