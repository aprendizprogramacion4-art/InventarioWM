# Control operativo

## Instalación

Detén el servidor antes de actualizar. Desde la raíz del proyecto en Codespaces, instala la rama y conserva una copia verificada antes de migrar. No uses migrate:fresh con datos reales.

```bash
git fetch origin
git switch improve/control-operativo-20261230
php artisan config:clear
php artisan inventory:backup && php artisan migrate && php artisan inventory:doctor
npm ci && npm run build
CODESPACES=false TRUSTED_PROXIES= php artisan test --filter='OperationalControlsTest|PurchaseAnalysisTest|PurchaseOrderTest|InventoryToolsTest|WorkspaceNavigationTest'
CODESPACES=false TRUSTED_PROXIES= php artisan test
```

Si falla la copia, detén la actualización. La migración 2026_12_30_000002_add_operational_controls amplía compras y movimientos y añade el registro de uso de códigos. No la reviertas después de registrar operaciones nuevas porque perderías esos campos de trazabilidad.

## Recorrido en una base de prueba

Ejecuta `php artisan inventory:test --host=0.0.0.0` y abre el puerto privado 8010. Esta instalación temporal usa credenciales propias y no hereda el segundo factor de la cuenta habitual.

1. Crea una categoría y un proveedor. Registra un producto sin SKU con dos unidades y mínimo diez. Comprueba que el código incluya un prefijo de categoría, su identificador y un sufijo aleatorio. Los códigos ya asignados no se regeneran al cambiar de categoría.
2. Prepara una compra de ocho unidades y elige la fecha de entrega. El PDF debe incluirla. Una orden abierta aparece como vencida a partir del día siguiente. En Evaluar proveedores revisa la puntualidad real de órdenes completas con fecha, separada de los plazos de referencia.
3. Cancela esa orden indicando el motivo. Debe quedar visible como cancelada, impedir la recepción y devolver las ocho unidades al faltante. El estado físico de recepción se conserva en la base y la cancelación se registra aparte.
4. Crea otra orden por ocho y recibe tres unidades del lote L1 con vencimiento. Tener cinco unidades impide confundir existencias con las ocho solicitadas. La orden parcial ya no admite cancelación.
5. En el historial de esa recepción devuelve dos unidades por embalaje roto. El stock baja de cinco a tres y el lote queda con una. Intentar devolver dos más debe fallar. La devolución es una salida vinculada a la recepción, sin reabrir la orden ni modificar el costo histórico. No genera una nota de crédito. Las devoluciones antiguas sin vínculo deben conciliarse manualmente antes de devolver otra vez.
6. En Registrar movimiento elige Salida, Daño, lote L1 y escribe el motivo. Descuenta una unidad. En Lotes, bajas y auditoría revisa el responsable y el saldo. En lotes se muestran saldos distintos de cero y se destacan vencidos o próximos a vencer en 30 días.
7. El seguimiento por lote depende de registrar el mismo identificador en cada operación. Se comprueba el saldo cuando hay entradas etiquetadas. Las salidas de lotes históricos sin entradas etiquetadas pueden producir saldos negativos para conciliación. Los conteos y movimientos sin lote modifican el total del producto. No se realiza una baja automática por caducidad.
8. En Perfil cambia los indicadores, guarda y recarga. Comprueba la vista con otro usuario. Ocultar importes es una preferencia visual del panel, no una restricción de acceso.
9. La línea de tiempo incluye movimientos, cambios de producto y altas y cancelaciones de compra. Para consultar accesos utiliza Configuración. Revisa también formularios, botones y desplazamiento interno de tablas a 390, 768 y 1280 px.

## Comprobación de lotes y vencimientos

En una base de pruebas, empieza con un producto sin existencias. Registra dos entradas de seis unidades en lotes distintos. Asigna al primero la fecha de hoy y deja el segundo sin fecha. Registra una salida de dos unidades sin indicar lote.

- En **Lotes y vencimientos → Revisar saldos** aparecen los dos lotes. Las 12 unidades con lote superan en 2 las 10 disponibles. La diferencia corresponde al producto y se muestra en cada lote. No sumes esas alertas.
- **De hoy a 30 días** incluye ambos extremos. **Vencidos** muestra fechas anteriores a hoy. **Sin fecha** muestra el segundo lote y conserva la alerta calculada con todos los lotes del producto.
- Un saldo negativo se marca por separado y no compensa saldos positivos. Los lotes en cero se ocultan. Un total etiquetado inferior al inventario puede corresponder a unidades sin lote.
- Antes de ajustar existencias, verifica el conteo físico y el historial del producto. Estos filtros solo consultan datos.

## Segundo factor opcional del administrador

Usa una terminal privada fuera de grabaciones. Ejecuta `php artisan inventory:otp-key`. El comando genera una clave y no modifica el entorno. Nunca publiques su salida ni envíes capturas del código o del archivo .env.

1. Guarda la clave en un lugar privado de recuperación. En tu aplicación autenticadora crea una cuenta manual con la parte que sigue al signo igual, TOTP, seis dígitos, SHA-1 y período de 30 segundos.
2. Añade la línea INVENTORY_ADMIN_TOTP generada al .env local o a los secretos del entorno. Ejecuta `php artisan config:clear` y reinicia el servidor. Al activar o cambiar la clave, las sesiones de administrador anteriores requerirán volver a entrar.
3. Comprueba que el administrador necesita contraseña y código nuevo. No se admite reutilizar un intervalo ya consumido en la misma base. Empleados y proveedores siguen con su acceso actual.
4. En caso de pérdida, desde el entorno privado de administración reemplaza la clave y vuelve a configurar el autenticador. La aplicación no envía códigos ni crea códigos de recuperación. No compartas el .env ni lo subas al repositorio.

## Restauración independiente

En la carpeta privada de respaldos elige una copia creada por inventory:backup. Usa solo el nombre del archivo y no su ruta. El comando revisa integridad y claves foráneas en una copia temporal, identifica tablas y migraciones y rechaza archivos no reconocidos.

```bash
php artisan inventory:restore NOMBRE.sqlite
php artisan inventory:restore NOMBRE.sqlite --prepare
```

El segundo comando restaura en storage/app/private/restored con nombre aleatorio. No reemplaza la base en uso, el .env, perfiles privados ni secretos. Para verificarla sin cambiar la configuración permanente, usa su ruta absoluta en una terminal con la caché de configuración limpia.

```bash
DB_URL='' DB_DATABASE='/ruta/absoluta/restaurada.sqlite' php artisan inventory:doctor
```

Si la copia es anterior, aplica las migraciones solo en la copia con las mismas variables de entorno y vuelve a ejecutar el diagnóstico. Antes de cambiar de base, verifica conteos, saldos y permisos, detén los procesos que escriben, respalda el estado vigente y cambia el nombre de la cookie de sesión. Conserva la base anterior hasta validar la recuperación. El comando no activa la base restaurada automáticamente.
