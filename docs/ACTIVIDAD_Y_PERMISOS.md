# Actividad, reposición y permisos

Antes de actualizar, respalda la base de datos. Ejecuta `php artisan migrate` y `php artisan optimize:clear` con la nueva versión. La migración añade tres permisos a los usuarios y mantiene las funciones disponibles para los empleados existentes. Revertirla elimina las preferencias. No reviertas solo la base mientras uses este código.

## Operación

- En Inventario abre Actividad del inventario, selecciona 7, 30 o 90 días y toca las barras o mueve el selector con las flechas. El neto se acumula desde el primer día del período.
- Abre el centro desde la campana o el enlace del panel. La campana conserva su propio contador de avisos de mínimos y entregas. El centro calcula el riesgo al abrirlo, incluyendo artículos aún por encima del mínimo. Marca las notificaciones leídas en la campana. Esa preferencia se guarda en el navegador.
- El centro prioriza agotados, luego existencias positivas hasta el mínimo y finalmente productos por encima del mínimo con cobertura de hasta siete días. La cobertura equivale a existencias por 30 divididas entre las salidas de los 30 días naturales hasta hoy. Sin salidas no se proyecta consumo. Las salidas incluyen cualquier motivo. La sugerencia es la diferencia positiva entre el mayor de mínimo y demanda semanal redondeada hacia arriba, y las existencias. Puede ser cero al alcanzar el objetivo. No descuenta pedidos ni genera compras.
- En Informes abre Comparar movimientos por mes. Cada mes se compara con el anterior completo. El mes actual incluye hasta hoy. La diferencia se expresa en unidades y el porcentaje solo se calcula para entradas o salidas con base positiva.

## Administración

Usuarios permite ajustar registro de movimientos, conteos e informes con Excel al crear o editar un empleado. La consulta de productos, historial de movimientos y su exportación, actividad y reposición siguen disponibles. Los permisos no otorgan funciones administrativas. Guardar una edición invalida las sesiones anteriores.

El límite predeterminado es de 30 minutos desde la última solicitud protegida de trabajo. Cambia `INVENTORY_IDLE_MINUTES` en .env y limpia la caché de configuración para ajustarlo. La sesión de Laravel puede vencer antes si tiene un límite menor. Escribir sin enviar un formulario no prolonga el plazo. La campana y la consulta del tiempo restante tampoco lo renuevan. El servidor rechaza operaciones vencidas aunque el navegador esté suspendido. La redirección automática requiere JavaScript y conexión.

## Pruebas

Ejecuta `CODESPACES=false TRUSTED_PROXIES= php artisan test --filter=WorkspaceInsightsAccessTest` para revisar permisos, inactividad, consumo y cambio de año.
