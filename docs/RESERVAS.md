# Reservas internas

## Actualización en Codespaces

Con el árbol de trabajo limpio, crea el respaldo desde la versión actual. Detente si falla. Si ya integraste el PR #202 en main, usa main en los dos comandos de cambio y actualización de rama.

```bash
git status
php artisan inventory:backup
git fetch origin
git switch feature/internal-reservations-20261231
git pull --ff-only origin feature/internal-reservations-20261231
php artisan migrate
php artisan optimize:clear
npm run build
CODESPACES=false TRUSTED_PROXIES= php artisan test
php artisan inventory:doctor
php artisan inventory:preflight
```

La migración agrega solicitudes e historial. Conserva los saldos actuales. Evita usar migrate:fresh porque elimina los datos. Después de registrar reservas, volver a una versión anterior sin gestionar esos compromisos puede dejar saldos bloqueados.

## Ejercicio en una base de pruebas

1. Abre **Operación → Reservas internas → Nueva solicitud**. Usa un producto de prueba con 10 unidades sin lote y sin otras reservas. Selecciónalo por nombre o SKU. Solicita 7 para Mantenimiento con fecha de hoy.
2. Como administrador, aprueba la solicitud. Intenta una salida ordinaria de 4 unidades. El sistema debe impedirla porque quedan 3 libres.
3. Desde la reserva, entrega 4 sin lote. Verifica la salida por consumo en movimientos y el historial de la solicitud.
4. Libera el saldo con un motivo. Busca la solicitud en las cerradas para consultar lo ocurrido.

| Paso | Físicas | Reservadas | Libres |
| --- | ---: | ---: | ---: |
| Solicitar | 10 | 0 | 10 |
| Aprobar | 10 | 7 | 3 |
| Entregar 4 | 6 | 3 | 3 |
| Liberar 3 | 6 | 0 | 6 |

Los empleados con permisos de movimientos y salidas pueden solicitar y ver sus propias solicitudes. El administrador revisa todas, aprueba, rechaza, entrega y libera saldos. La fecha necesaria sirve para señalar atrasos. El saldo sigue reservado hasta que se entregue o se libere expresamente.

La aprobación separa unidades del producto. Los lotes se eligen al entregar. Con FEFO se consumen primero los lotes vigentes de vencimiento más cercano. Si faltan unidades aptas, revisa los lotes antes de reintentar. Si alguien ya modificó la solicitud, recarga y comprueba el historial antes de repetir una acción.

## Compras

La reposición usa las unidades libres. El objetivo es el mayor entre el mínimo y siete días de consumo estimados con las salidas de los últimos 30 días. Para sugerir la compra, descuenta las unidades pendientes de recibir de órdenes sin cancelar. Por ejemplo, con objetivo de 8, 3 libres y 2 por recibir, sugiere pedir 3. Las recepciones pendientes todavía no se pueden entregar.
