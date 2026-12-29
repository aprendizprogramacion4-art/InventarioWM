# Usuarios y formularios de Inventario WM

## Crear un empleado

1. En **Administración → Usuarios**, despliega **Crear empleado**. Si todavía no hay cuentas de empleados, el formulario ya estará abierto.
2. Escribe el nombre, el usuario y la contraseña. Confirma la contraseña y elige los [permisos](ACTIVIDAD_Y_PERMISOS.md#administración) para movimientos, conteos e informes.
3. Pulsa **Crear usuario**. Si hay un error, el formulario se mantiene abierto para corregirlo. Para modificar permisos después, pulsa **Editar** junto al empleado.

Para dar acceso a un proveedor, usa [Abastecimiento → Proveedores → Editar](ABASTECIMIENTO.md#acceso-al-portal).

## Guía de uso

En **Administración → Usuarios**, escribe parte del nombre o del usuario y elige Todos, Activos o Inactivos. Pulsa **Buscar**. La búsqueda reconoce el guion bajo de un usuario como `ana_01`. Usa **Anterior** y **Siguiente** para recorrer los resultados sin perder los filtros. **Limpiar filtros** vuelve al listado inicial.

En una pantalla estrecha, cada empleado aparece en una ficha. Verifica el usuario además del nombre antes de confirmar un cambio de estado. Desactivar conserva la cuenta y revoca las sesiones al realizar la siguiente petición. Eliminar borra la cuenta. Para suspender el acceso temporalmente, elige **Desactivar**.

Si otra persona modificó la cuenta, vuelve a abrirla y revisa los datos actuales antes de repetir la operación. Si tenías la página abierta durante la actualización, recárgala antes de editar.

Al iniciar sesión, una cuenta inactiva con contraseña válida recibe un único aviso de usuario deshabilitado. Si la contraseña es incorrecta se mantiene el aviso de credenciales incorrectas. El límite de intentos sigue vigente.

Durante el envío aparece un aviso de progreso. El resumen de errores recibe el foco y enlaza los mensajes que corresponden a un único campo visible. Con Tab se puede enfocar una tabla que desborda su contenedor y recorrerla con las flechas.

## Referencia técnica

- GET /users admite q (hasta 120 caracteres), state (active o inactive) y page (entero positivo hasta 1000000). Solo consulta empleados. Ordena por nombre e identificador y pagina de 15 en 15. La búsqueda parcial usa parámetros y escapa los comodines SQL. Puede recorrer la tabla para contar coincidencias.
- PUT /users/{id}, PATCH /users/{id}/status y DELETE /users/{id} requieren record_version, el valor de auth_version al abrir el formulario. Los clientes anteriores deben incorporar ese campo. Una operación obsoleta vuelve al listado con un error. La escritura comprueba la versión y el rol en la misma sentencia. En edición y cambio de estado se incrementa la versión en la base de datos.
- El control de envíos de form-feedback.js se instala después de las confirmaciones. Protege envíos POST normales de la misma página y se reinicia en pageshow. Los formularios de diálogos y los de otra pestaña conservan su tratamiento propio. Las garantías entre pestañas dependen del servidor.
- No hay cambios de esquema. Publicar las vistas y los recursos estáticos juntos.

## Verificación en Codespaces

Con las dependencias del proyecto y Chrome instalado, ejecutar desde la raíz del repositorio.

```bash
composer install
npm ci
npm run build
vendor/bin/pint --test
php artisan test --fail-on-skipped
composer audit --locked
npm audit --audit-level=high
git diff --check
```

Para repetir solo las pruebas del cambio, ejecutar `php artisan test --filter='UserManagementTest|WorkspaceNavigationTest|Authentication'`. Consultar [Pruebas y calidad](PRUEBAS_Y_CALIDAD.md) para configurar Chrome.

En el entorno de pruebas, abrir la misma cuenta de prueba en dos pestañas. Desactivarla en la primera y repetir la operación en la segunda. Debe seguir inactiva y aparecer un aviso de datos desactualizados. Comprobar el inicio de sesión, reactivar desde la lista actualizada y verificar el acceso. Repetir en ambos temas y con teclado.
