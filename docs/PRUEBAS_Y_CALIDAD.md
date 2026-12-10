# Pruebas y calidad

## 1. Antes de ejecutar las pruebas

Desde la raíz del repositorio, instala las dependencias:

```bash
composer install
npm ci
```

Comprueba que PHP tenga habilitadas las extensiones SQLite requeridas por el proyecto.

## 2. Suite automatizada de Laravel

Ejecuta toda la suite:

```bash
php artisan test
```

La configuración de `phpunit.xml` fuerza el entorno de pruebas y utiliza SQLite en memoria (`:memory:`). Por eso, las pruebas no deben escribir sobre `database/database.sqlite`.

Para ejecutar una prueba concreta:

```bash
php artisan test --filter=NombreDeLaPrueba
```

Ejemplos de pruebas existentes:

| Módulo | Comando |
|---|---|
| Conteo físico | `php artisan test --filter=PhysicalInventoryCountTest` |
| Entregas de proveedores | `php artisan test --filter=SupplierDeliveryWorkflowTest` |
| Analítica de entregas | `php artisan test --filter=SupplierDeliveryAnalyticsTest` |
| Exportación de entregas | `php artisan test --filter=SupplierDeliveryExportTest` |
| Órdenes de compra | `php artisan test --filter=PurchaseOrderTest` |
| Reportes | `php artisan test --filter=ReportDashboardTest` |
| Usuarios | `php artisan test --filter=UserManagementTest` |
| Integridad de la base de datos | `php artisan test --filter=InventoryDatabaseIntegrityTest` |

El filtro busca pruebas por nombre de clase o método; si el nombre no coincide, revisa los archivos de `tests/Feature/`.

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

Para revisar archivos concretos sin modificarlos:

```bash
vendor/bin/pint --test app/Http/Controllers/SupplierDeliveryController.php tests/Feature/SupplierDeliveryWorkflowTest.php
```

Para aplicar formato a esos archivos, omite `--test` y revisa los cambios con Git antes de confirmarlos:

```bash
vendor/bin/pint app/Http/Controllers/SupplierDeliveryController.php tests/Feature/SupplierDeliveryWorkflowTest.php
git diff
```

## 6. Integración continua

El workflow está definido en `.github/workflows/tests.yml` y contempla:

- Frontend: instala dependencias con npm, ejecuta `npm run build` y `npm audit --audit-level=high`.
- Backend: ejecuta Composer validate, instala dependencias, revisa el estilo PHP, ejecuta `php artisan test` y `composer audit --locked`.
- Matriz PHP: 8.4 y 8.5.
- Pull requests dirigidos a `main` y pushes a las ramas configuradas en el workflow.

La validación local no reemplaza el resultado de GitHub Actions. Antes de integrar una mejora, revisa que el workflow del pull request termine correctamente.

## 7. Orden recomendado antes de una ronda de pruebas manuales

1. Actualiza el código desde la rama que vas a validar y confirma `git status`.
2. Ejecuta `composer install` y `npm ci` si hubo cambios en dependencias.
3. Ejecuta `php artisan migrate:status` y revisa las migraciones pendientes.
4. Ejecuta la prueba Feature del módulo que cambió.
5. Ejecuta `php artisan test`.
6. Ejecuta `npm run build` y las auditorías de dependencias.
7. Inicia la aplicación, verifica inicio de sesión y recorre los flujos manuales con datos de prueba controlados.
8. Revisa `git status` y `git diff` para confirmar que las pruebas no dejaron cambios inesperados.

No uses datos reales de negocio para pruebas destructivas. Mantén una copia de seguridad antes de probar operaciones sobre una base SQLite que contenga información que debas conservar.
