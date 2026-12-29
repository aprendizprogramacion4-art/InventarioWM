# Documentación de Inventario WM

[Volver al proyecto](../README.md) · [Descargar el documento maestro en Word](InventarioWM_Documentacion.docx)

## Recorrido visual

Empieza en [Iniciar sesión y orientarse](GUIA_DE_USO.md#iniciar-sesión-y-orientarse). Las capturas muestran el [acceso](imagenes/acceso.png), el [inventario](imagenes/inventario.png), una [fila abierta en el celular](imagenes/movil.png) y los [informes](imagenes/informes.png) con datos de ejemplo.

## Para operar el inventario

| Necesidad | Guía |
|---|---|
| Aprender a usar las pantallas y saber quién puede hacer cada operación | [Guía de uso](GUIA_DE_USO.md) |
| Buscar, escanear o cargar un lote desde Excel | [Operaciones paso a paso](OPERACIONES.md) |
| Evaluar el riesgo de agotamiento o comparar dos meses | [Actividad, reposición y permisos](ACTIVIDAD_Y_PERMISOS.md) |
| Consultar los estados del catálogo y la actividad de las cuentas | [Existencias y actividad de empleados](EXISTENCIAS_Y_ACTIVIDAD.md) |
| Crear cuentas y corregir errores de formulario | [Usuarios y formularios](USUARIOS_Y_FORMULARIOS.md) |
| Entender los saldos y corregir diferencias después de contar | [Flujo de conteo físico](FLUJO_CONTEO_FISICO.md) |
| Recibir una orden, revisar una propuesta o resolver un faltante | [Compras y entregas](ABASTECIMIENTO.md) |
| Interpretar alertas, costos, cobertura y archivos descargados | [Informes y descargas](GUIA_DE_USO.md#informes-y-descargas) |

## Para instalar y mantener el sistema

| Necesidad | Guía |
|---|---|
| Probar en una base vacía o crear una instalación persistente | [Inicio local y Codespaces](../README.md#iniciar-una-demo-local) |
| Configurar PHP en Windows, actualizar desde GitHub o sincronizar equipos | [Instalación en Windows](INSTALACION_WINDOWS.md) |
| La instalación sigue mostrando las pantallas anteriores | [Actualizar la interfaz](../README.md#actualizar-la-interfaz-de-una-instalación-existente) |
| Revisar el diseño en escritorio y celular | [Revisión de la interfaz](REVISION_INTERFAZ.md) |
| Consultar los temas de la interfaz y su evolución | [Cambios del frontend](../CAMBIOS_FRONTEND.md) |
| Localizar rutas, permisos, modelos y transacciones | [Arquitectura y módulos](ARQUITECTURA.md) |
| Ejecutar pruebas, revisar dependencias o reproducir un problema | [Pruebas y calidad](PRUEBAS_Y_CALIDAD.md) |
| Configurar credenciales, programar copias o recuperar SQLite | [Seguridad y respaldos](SEGURIDAD_Y_RESPALDOS.md) |

## Para presentar y revisar el proyecto

El **documento maestro** reúne los objetivos, requisitos, reglas de negocio, modelo de datos, ciclo PHVA, casos de prueba y formatos para validar el sistema con un negocio. Identifica la revisión del código a la que corresponde. Para el uso diario, consulta las guías Markdown de la rama que estés ejecutando.

Al modificar una función, revisa su ruta en [web.php](../routes/web.php), el nombre que aparece en las [vistas](../resources/views) y la [prueba funcional](../tests/Feature) que demuestra su efecto. Actualiza la guía correspondiente y, al preparar otra edición del documento maestro, registra la revisión y las pruebas ejecutadas.
