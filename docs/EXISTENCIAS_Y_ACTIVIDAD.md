# Existencias y actividad de empleados

## Actualización desde una versión sin historial de empleados

Antes de actualizar, respalda la base de datos. Con el código nuevo y las dependencias instaladas, ejecuta `php artisan migrate` y `php artisan optimize:clear` antes de habilitar la gestión de usuarios. La migración crea `employee_events`. Revertirla elimina el historial de cambios. Conserva una copia si necesitas regresar a la versión anterior.

## Inventario

En **Operación → Inventario**, pulsa un estado del resumen para abrir el catálogo filtrado. El resumen siempre representa todo el inventario. Cada producto pertenece a un solo grupo.

| Estado | Cantidad |
| --- | --- |
| Agotado | Cero, incluso si el mínimo es cero |
| Stock bajo | Mayor que cero y hasta el mínimo, inclusive |
| Disponible | Superior al mínimo |

**Por reponer** reúne agotados y productos con stock bajo. Un producto en el mínimo aparece en esa lista aunque no falten unidades para alcanzarlo. La vista previa del formulario muestra el estado antes de guardar. La búsqueda incluye ubicación y trata los caracteres %, _ y ! literalmente. Sin texto de búsqueda, la paginación reutiliza los totales del resumen.

En **Valor al costo (COP)**, el administrador puede desplegar **Margen bruto potencial**. Es la diferencia entre la venta estimada y el costo de todas las unidades. Los productos con precios en cero también se incluyen. Si buscas la evolución de entradas y salidas, abre [Actividad del inventario](ACTIVIDAD_Y_PERMISOS.md#operación).

## Usuarios

Solo el administrador puede consultar **Usuarios → Historial de actividad** y cerrar sesiones de empleados. Busca por usuario exacto. Un cambio de usuario se encuentra por el nombre anterior y el nuevo. El ID permite distinguir cuentas si se reutiliza un nombre.

- Los cambios se registran a partir de la instalación. Incluyen creación, edición, cambio de contraseña, activación, desactivación, cierre de sesiones y eliminación. Se conserva el evento al eliminar la cuenta. El registro excluye contraseñas y tokens.
- La opción **Inicios de sesión** consulta los accesos correctos ya guardados. Un acceso histórico no garantiza que la sesión siga activa.
- **Cerrar sesiones** invalida las sesiones anteriores del empleado en la siguiente solicitud protegida. La cuenta permanece habilitada y el empleado puede volver a ingresar. Para impedir nuevos ingresos, desactiva la cuenta.
- Si otro administrador cambió el registro, actualiza la página antes de repetir la operación. Si falla la escritura del historial, se revierte el cambio de cuenta. Revisa la migración y la disponibilidad de la base de datos antes de reintentar.

## Verificación en Codespaces

```bash
CODESPACES=false TRUSTED_PROXIES= php artisan test --filter='EmployeeActivityTest|InventoryManagementTest|WorkspaceNavigationTest|UserManagementTest'
```
