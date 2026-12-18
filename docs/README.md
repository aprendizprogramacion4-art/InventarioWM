# Documentación de Inventario WM

[Volver al proyecto](../README.md) · [Descargar el documento maestro en Word](InventarioWM_Documentacion.docx)

## Para operar el inventario

| Necesidad | Guía |
|---|---|
| Aprender a usar las pantallas y saber quién puede hacer cada operación | [Guía de uso](GUIA_DE_USO.md) |
| Entender los saldos y corregir diferencias después de contar | [Flujo de conteo físico](FLUJO_CONTEO_FISICO.md) |
| Recibir una orden, revisar una propuesta o resolver un faltante | [Compras y entregas](ABASTECIMIENTO.md) |
| Interpretar alertas, costos, cobertura y archivos descargados | [Informes y descargas](GUIA_DE_USO.md#informes-y-descargas) |

## Para instalar y mantener el sistema

| Necesidad | Guía |
|---|---|
| Probar en una base vacía o crear una instalación persistente | [Inicio local y Codespaces](../README.md#iniciar-una-demo-local) |
| Configurar PHP en Windows, actualizar desde GitHub o sincronizar equipos | [Instalación en Windows](INSTALACION_WINDOWS.md) |
| Consultar los temas de la interfaz y su evolución | [Cambios del frontend](../CAMBIOS_FRONTEND.md) |
| Localizar rutas, permisos, modelos y transacciones | [Arquitectura y módulos](ARQUITECTURA.md) |
| Ejecutar pruebas, revisar dependencias o reproducir un problema | [Pruebas y calidad](PRUEBAS_Y_CALIDAD.md) |
| Configurar credenciales, programar copias o recuperar SQLite | [Seguridad y respaldos](SEGURIDAD_Y_RESPALDOS.md) |

## Para presentar y revisar el proyecto

El **documento maestro** reúne los objetivos, requisitos, reglas de negocio, modelo de datos, ciclo PHVA, casos de prueba y formatos para validar el sistema con un negocio. Identifica la revisión del código a la que corresponde. Para el uso diario, consulta las guías Markdown de la rama que estés ejecutando.

Al modificar una función, revisa su ruta en [web.php](../routes/web.php), el nombre que aparece en las [vistas](../resources/views) y la [prueba funcional](../tests/Feature) que demuestra su efecto. Actualiza la guía correspondiente y, al preparar otra edición del documento maestro, registra la revisión y las pruebas ejecutadas.
