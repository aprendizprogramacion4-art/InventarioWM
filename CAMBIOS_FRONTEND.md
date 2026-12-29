# Cambios del front-end — Inventario WM

## Interfaz actual

El [acceso](docs/imagenes/acceso.png) muestra una ilustración de cajas en escritorio y prioriza el formulario en el celular. El botón con el ojo permite comprobar la contraseña. El menú separa las tareas de **Operación**, **Abastecimiento** y **Administración**. El portal se limita a **Mis entregas**.

En [Inventario](docs/imagenes/inventario.png) los totales se leen en una sola franja. El buscador y las acciones acompañan al catálogo. **Nuevo producto** y **Registrar movimiento** muestran el formulario elegido. **Volver al catálogo** vuelve a la lista conservando los valores escritos mientras se permanezca en esa página.

Los filtros de movimientos, compras, entregas y bitácora se despliegan al seleccionar criterios o corregir errores. El alta de categorías, proveedores y empleados se abre con el directorio vacío. [Informes](docs/imagenes/informes.png) agrupa las descargas y permite saltar directamente al apartado deseado.

Se conserva la navegación azul acero, con superficies claras o de color pizarra según el tema.

El verde indica disponibilidad o una operación completada. El ámbar señala existencias bajas y tareas pendientes. El rojo marca agotados, faltantes, errores y acciones destructivas. El azul identifica información y salidas ordinarias. Las etiquetas incluyen texto y las filas conservan fondos neutros. Para el texto de las etiquetas se usan tonos más oscuros en modo claro y más claros en modo oscuro que para los puntos de color.

El selector **Tema** permite elegir **Sistema**, **Claro** u **Oscuro**. La opción **Sistema** sigue los cambios del dispositivo. **Vista compacta** reduce el espacio vertical de las filas sin reducir la letra. El navegador guarda ambas preferencias en `localStorage` si está disponible.

| Para modificar | Archivo de referencia |
|---|---|
| Acceso y contraseña | [Vista](resources/views/auth/login.blade.php), [ilustración](public/images/pallet.svg) y [comportamiento](public/js/form-feedback.js) |
| Presentación común y adaptación a pantallas pequeñas | [Interfaz](public/css/interface.css) y [navegación](public/css/navigation.css) |
| Filtros y formularios desplegables | [Componente de Blade](resources/views/components/wm/disclosure.blade.php) |
| Navegación, menú por perfil y cabecera | [Plantilla principal](resources/views/layouts/app.blade.php) |
| Colores, superficies y estilos adaptables | [Estilos del área de trabajo](public/css/workspace.css) |
| Catálogo, filtros y acciones por producto | [Vista del catálogo](resources/views/products/catalog.blade.php), [estilos](public/css/inventory.css) y [comportamiento](public/js/inventory.js) |
| Entrada de Tailwind y archivos CSS importados | [Hoja principal](resources/css/app.css) |
| Selector de tema y persistencia | [Componente Blade](resources/views/components/wm/theme-picker.blade.php) y [script del navegador](public/js/workspace-theme.js) |

El conjunto de iconos incluye recursos de [Lucide 1.96.0](public/images/Lucide-LICENSE.txt). El [componente de icono](resources/views/components/wm/icon.blade.php) busca el nombre en [icons.svg](public/images/icons.svg). La interfaz utiliza la fuente del sistema para evitar cambios de tamaño durante la carga. El acceso y la navegación usan recursos locales.

Después de cambiar los estilos ejecuta `npm run build`. Para comprobar la navegación y los formularios, consulta las [pruebas del proyecto](docs/PRUEBAS_Y_CALIDAD.md) y la [guía de uso](docs/GUIA_DE_USO.md).

## Comprobación

El [recorrido de revisión](docs/REVISION_INTERFAZ.md) cubre acceso, búsqueda, formularios, roles y pantallas estrechas. Si la instalación sigue mostrando la versión anterior, revisa la [actualización del proyecto](README.md#actualizar-la-interfaz-de-una-instalación-existente).

## Historial de rediseños

Las secciones siguientes describen etapas anteriores de la interfaz. Las paletas, pantallas y componentes citados corresponden a cada etapa.

Se actualizó la presentación visual de la aplicación sin cambiar la lógica del inventario, los controladores, los modelos, las rutas ni la estructura de la base de datos.

### Dirección visual inicial

- Paleta propia: verde tinta, marfil y mandarina.
- Tipografía y jerarquía editorial con títulos más expresivos y textos auxiliares discretos.
- Marca WM construida con CSS, sin imágenes ni dependencias externas.
- Panel principal con una ilustración geométrica de cajas, indicadores de inventario y accesos de operación.
- Formularios y tablas con mejor separación visual, estados más fáciles de identificar y focos accesibles.
- Acceso con una composición independiente de dos columnas.
- Adaptación para tabletas y celulares.

## Archivos actualizados

- `public/css/app.css`
- `resources/views/layouts/app.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/products/edit.blade.php`
- `resources/views/movements/index.blade.php`
- `resources/views/reports/index.blade.php`

## Compatibilidad

Se conservaron los nombres de rutas y los campos enviados por cada formulario. No se agregaron librerías JavaScript, fuentes remotas ni imágenes externas: la identidad visual se dibuja con HTML y CSS y puede funcionar sin conexión a Internet.

## Nota sobre la configuración local

El archivo `.env` no se distribuye en este paquete porque contiene claves y datos privados. Conserva tu `.env` actual al copiar estos cambios sobre tu proyecto.


## Incorporación de Tailwind CSS 4 y Vite

La hoja de entrada del frontend ahora está en `resources/css/app.css`. Tailwind aporta utilidades, tokens de color y tipografía de la identidad WM y recetas reutilizables para superficies, controles y acciones.

La hoja previa de `public/css/app.css` se importa temporalmente en la capa de componentes de Tailwind. Esto permite que las utilidades nuevas tengan prioridad cuando una vista se vaya modernizando, sin reemplazar de golpe los estilos que ya usa la aplicación.

El layout carga el CSS compilado con `@vite` cuando está disponible y conserva una ruta alternativa al CSS estático. La lógica Blade, formularios, rutas, controladores, permisos y base SQLite no cambian con esta integración.


## Migración visual con Tailwind CSS 4 — primera etapa

La primera etapa de adopción de Tailwind convierte el tema compartido en reglas reutilizables compiladas por Vite y empieza a llevar utilidades directamente a las vistas de acceso e inventario.

- La cabecera y navegación ahora usan utilidades para espaciado, alineación, estados activos, foco y adaptación.
- El panel principal utiliza una composición responsive para sus indicadores, formularios y tablas.
- El acceso utiliza la misma paleta oscura y los mismos controles visuales del área autenticada.
- Se unificaron mediante Tailwind los fondos de paneles, campos, botones, tablas, etiquetas de estado, alertas y estados vacíos para que la coherencia se extienda a todos los módulos.
- La hoja anterior permanece como compatibilidad temporal, no como tema final. Se retirará por módulos a medida que cada vista se convierta.

No se cambiaron nombres de rutas, nombres de campos, métodos HTTP, validaciones, permisos, consultas, controladores, modelos ni tablas de SQLite.
 feature/tailwind-screen-migration-20261204



## Migración visual con Tailwind CSS 4 — segunda etapa

Se extendió el uso de utilidades Tailwind a los módulos administrativos y operativos:

- Bitácora de productos: filtros, registro de cambios y tablas adaptables.
- Categorías y proveedores: formularios de creación/edición, contadores y directorios.
- Movimientos: filtros por producto, tipo y fechas, historial y descarga CSV.
- Productos: formulario de edición y panel de existencias.
- Compras: creación de órdenes, filtros, detalle y recepción de productos.
- Reportes: filtros, indicadores, tarjetas y tablas de análisis.
- Conteo físico: registro, resumen y consulta de conteos.
- Usuarios: altas, edición de cuentas, estados y acciones administrativas.

Los formularios utilizan controles compartidos, las cuadrículas se adaptan de una a varias columnas según el ancho disponible y las tablas conservan su lectura mediante desplazamiento horizontal en pantallas pequeñas. Se mantuvieron las clases semánticas existentes mientras las utilidades Tailwind toman responsabilidad del espaciado, disposición y acabado visual.

No se cambiaron rutas, nombres de campos, métodos HTTP, validaciones, controladores, modelos, consultas, permisos ni estructura de SQLite.
main

## Componentes Blade reutilizables — primera etapa

Se incorpora el componente anónimo `<x-wm.button>` para unificar las acciones de la interfaz sin repetir clases ni perder atributos HTML.

- Variantes disponibles: `dark`, `orange`, `outline` y `quiet`.
- Tamaños disponibles: `sm`, `md` y `lg`.
- Con `href` renderiza un enlace; sin `href` renderiza un botón.
- El botón utiliza `type="button"` por defecto para evitar envíos accidentales. Los formularios indican explícitamente `type="submit"`.
- Conserva atributos adicionales como `aria-label`, `title`, `disabled` y `data-*`, y permite combinar clases específicas.

La primera migración se aplica a las acciones de categorías, proveedores y usuarios. Las pruebas `WmButtonComponentTest` verifican la semántica del elemento, variantes, atributos, clases adicionales y valores seguros por defecto.

No se modificaron rutas, controladores, permisos, validaciones, campos enviados ni tablas de base de datos.

## Componentes Blade reutilizables — segunda etapa

Se incorpora `<x-wm.panel>` para normalizar los contenedores de contenido de la interfaz.

- Mantiene la semántica de sección y permite conservar atributos como `id`, `aria-labelledby` y `data-*`.
- Combina clases adicionales mediante el sistema de atributos Blade.
- Ofrece cuatro opciones de espaciado: `none`, `sm`, `md` y `lg`.
- Usa `md` por defecto, equivalente al espaciado habitual de los paneles WM.
- La primera migración se limita a las pantallas de categorías, proveedores y usuarios.

Se añaden pruebas para los tamaños, el valor por defecto, los atributos y la combinación de clases. La prueba también se incluye en la comprobación de formato PHP de CI.

No se cambian la lógica de los formularios, sus rutas, permisos, validaciones ni la base de datos.
 feature/reusable-wm-panel-component-20261204


## Corrección de alineación de navegación

Los grupos **Operación** y **Administración** comparten ahora la misma estructura de dos filas: etiqueta superior y enlaces debajo. Se unificaron también las utilidades de distribución y separación entre enlaces para evitar desniveles en el encabezado.

La prueba `NavigationLayoutTest` verifica que ambos grupos rendericen la misma estructura. No se modificaron rutas, permisos ni destinos de navegación.
 main

## Componentes Blade reutilizables — tercera etapa

Se incorpora `<x-wm.field>` para unificar la presentación de los campos de formulario y mostrar sus ayudas y errores de validación.

- Mantiene una etiqueta asociada al control mediante `for`.
- Permite marcar campos obligatorios sin sustituir el atributo HTML `required` del control.
- Admite texto de ayuda y mensajes de validación con identificadores estables y anuncio accesible.
- Combina clases y atributos adicionales, por lo que conserva la estructura especial del formulario de alta de productos.
- Se migra el alta de productos del panel principal y el registro de proveedores como primera aplicación del componente.
- Añade pruebas para etiquetas, obligatoriedad, ayuda, errores, atributos adicionales y escape de texto.
- Integra la nueva prueba en la verificación de formato PHP de CI.

Los nombres de campos, rutas, métodos HTTP, validaciones del servidor, permisos, controladores, modelos y base de datos permanecen sin cambios.

## Componentes Blade reutilizables — cuarta etapa

Se amplía el uso de `<x-wm.field>` a los formularios de edición y administración:

- Edición de productos, categorías y proveedores.
- Creación y edición de cuentas de empleados.
- Alta y edición de categorías.
- Los campos muestran los errores del servidor junto al control correspondiente y enlazan el mensaje mediante `aria-describedby`.
- Los datos introducidos siguen recuperándose con `old()`, y los valores actuales se mantienen como respaldo en los formularios de edición.
- La contraseña de una cuenta continúa siendo opcional al editarla; si queda vacía, se conserva la contraseña existente.

La migración es visual y de presentación de errores. Se conservan las reglas y nombres de campos, rutas, métodos HTTP, permisos y lógica de backend.

## Componentes Blade reutilizables — quinta etapa

Se extiende `<x-wm.field>` a los formularios de operación diaria:

- Registro de entradas y salidas desde el panel principal.
- Creación de órdenes de compra, incluidas sus cinco líneas de productos, cantidades y costos.
- Registro de recepciones parciales o totales por producto.
- Conteo físico de existencias y observaciones.

Los errores de validación quedan vinculados al campo correspondiente. Las ayudas de búsqueda siguen conectadas al autocompletado de productos y se mantienen los valores previos tras una validación fallida.

No se alteran las reglas de stock, las transacciones, el historial, los nombres de los campos enviados, las rutas ni la estructura de SQLite.


## Mejora de accesibilidad y facilidad de uso — etapa inicial

Se incorporaron ajustes graduales a la navegación y a los formularios, manteniendo la identidad visual WM y los contratos existentes del backend:

- Se añadió un enlace para saltar directamente al contenido principal mediante teclado.
- El contenido principal tiene un identificador estable y puede recibir el foco.
- Se aclararon las opciones del menú: entradas y salidas, verificación de existencias, informes, órdenes de compra, revisión de entregas e historial de cambios.
- En pantallas pequeñas, la navegación conserva sus grupos y permite desplazamiento horizontal sin comprimir los enlaces.
- Se mejoró la alineación vertical de las etiquetas y el espacio reservado para ayudas de formulario.
- Se incorporó soporte para la preferencia del sistema de reducir animaciones.
- El formulario de ingreso ahora asocia correctamente las etiquetas, ayudas y mensajes de validación con sus campos.
- El alta de productos y los movimientos utilizan instrucciones más descriptivas para reducir dudas durante el registro.

No se modificaron rutas, permisos, nombres de campos enviados, métodos HTTP, controladores, modelos ni estructura de la base de datos.


### Continuación de formularios operativos

- Los filtros del historial de movimientos ahora tienen etiquetas asociadas, identificadores y ayudas de fecha/tipo para que sean más fáciles de completar.
- La pantalla de conteo físico presenta el proceso como una verificación de existencias, con instrucciones más directas para contar y documentar diferencias.
- Las ayudas de cantidad y observación están enlazadas a sus controles mediante atributos accesibles.
- Se añadió una prueba Feature para comprobar las asociaciones de los filtros del historial.

Se conservan los parámetros de búsqueda, nombres de campos, reglas de validación, rutas y comportamiento de aprobación.


### Guía de inicio para nuevos usuarios

El panel principal incorpora una guía desplegable de tres pasos. Su primer paso cambia según el rol: el administrador recibe el acceso al registro de productos y el empleado recibe orientación para consultar el catálogo y solicitar un alta al administrador. Todos los usuarios ven cómo registrar movimientos y cómo solicitar una verificación de existencias. La guía utiliza enlaces a las pantallas existentes y no agrega acciones ni permisos nuevos.


### Guía por rol y claridad de compras

- Se añade una prueba que confirma que el empleado recibe la guía de consulta, movimientos y verificación, pero no instrucciones para crear productos.
- El formulario de órdenes de compra aclara qué proveedor, referencia, cantidad y costo debe registrar el administrador.
- Las ayudas se enlazan a los controles para que puedan ser identificadas por lectores de pantalla y tecnologías de asistencia.
- Se mantienen los nombres técnicos enviados al servidor y las validaciones existentes.


### Edición y consulta del catálogo

- La edición de productos ahora explica la función del código, la categoría, el proveedor, el nivel mínimo y los precios por unidad.
- El saldo actual se presenta como unidades disponibles y recuerda que los ajustes deben registrarse mediante entradas o salidas para conservar la trazabilidad.
- Los encabezados de la tabla explican mejor qué representa cada dato y el buscador informa que también puede encontrar productos por proveedor.
- Se añadieron pruebas para verificar la ayuda accesible de la edición y la búsqueda por nombre de proveedor.
