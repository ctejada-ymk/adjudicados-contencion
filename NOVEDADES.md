# Novedades

Registro de cambios del sistema **FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta**. Se muestra dentro del sistema en **Novedades**.

## v1.0.17 · 30/12/2026

### Se quitó la columna Restricción

- **Restricción** ya no aparece en la tabla, la tarjeta, los filtros, el calendario, la importación ni las exportaciones CSV y Excel.
- Las fechas que ya estaban cargadas no se borraron: siguen guardadas en la base.

## v1.0.16 · 30/12/2026

### Edición en la tabla más prolija

- Los recuadros al pasar el mouse, al editar y al guardar tienen la misma forma redondeada y el mismo tamaño.
- Al editar, la letra conserva su tamaño y la columna casi no cambia de ancho.

## v1.0.15 · 30/12/2026

### Edición directa en la tabla

- Hacé clic en una celda para cambiar su valor **sin abrir la tarjeta**. Solo se editan los campos permitidos para tu rol.
- **Enter** o hacer clic afuera guarda, **Esc** cancela y **Tab** guarda y pasa a la celda siguiente. En textos largos, **Shift + Enter** agrega un renglón.
- Para abrir la tarjeta, hacé clic en el **ID**. Si esa columna está oculta, usá el ícono que aparece al inicio de la fila.
- Cada cambio queda en el historial. Si otra persona modificó el mismo dato mientras tanto, el sistema avisa y no lo pisa.

## v1.0.14 · 30/12/2026

### Copia de seguridad también en Excel

- El ZIP semanal ahora trae, además de la base, un **Excel** con cuatro hojas: Registros, Comentarios, Historial y Usuarios (sin contraseñas).
- El Excel es para consultar los datos; para restaurar el sistema se usa el archivo `.sql`.

## v1.0.13 · 30/12/2026

### Hora correcta en historial y comentarios

- El historial, los comentarios y los correos registrados ahora usan la **hora argentina**: antes figuraban 3 horas adelantados.
- Lo guardado antes de esta versión conserva la hora anterior.

## v1.0.12 · 30/12/2026

### Copia de seguridad semanal por email

- Nueva pantalla **Administración → Copia de seguridad** (solo Administrador): elegís el email que la recibe y la contraseña del archivo.
- Cada lunes desde las 06:00 llega un ZIP protegido con la base completa. También podés enviarla en el momento con **Enviar una copia ahora**.
- La copia solo viaja adjunta en el email: no queda guardada en el servidor.
- La pantalla muestra la última copia enviada, el último error y si la tarea programada está funcionando.

## v1.0.11 · 30/12/2026

### Historial y comentarios sin scroll propio

- En la tarjeta, el **Historial de eventos** y los **Comentarios** se muestran completos: solo se desplaza la tarjeta.
- Los comentarios de varios renglones conservan los saltos de línea.

## v1.0.10 · 30/12/2026

### Encabezados fijos en la tabla

- Al bajar por la tabla, los títulos de las columnas y los buscadores quedan siempre a la vista.
- La fila de encabezados tiene el mismo gris que las columnas fijas.

## v1.0.9 · 30/12/2026

### Columnas fijas más visibles

- Las columnas fijadas a la izquierda o a la derecha ahora tienen un fondo **gris apenas más claro** que las distingue del resto de la tabla.

## v1.0.8 · 30/12/2026

### Eliminar varios registros a la vez

- El **Administrador** ahora ve una casilla en cada fila de la tabla y otra en el encabezado para seleccionar todas las filas visibles.
- Al marcar filas aparece la cantidad seleccionada y el botón **Eliminar**, que pide confirmación y muestra los códigos antes de borrar.
- Las filas ocultas por la búsqueda por columna se desmarcan: solo se elimina lo que está a la vista.

## v1.0.7 · 30/12/2026

### Importación de planillas con fórmulas

- Los `0` que dejan las fórmulas en celdas sin datos ahora se importan como **vacíos**, en lugar de rechazar la fila. Lo mismo con los números sueltos (`15`, `30`…) y las fechas de 1900 en columnas de fecha.
- La vista previa informa cuántos valores se dejan vacíos.
- En los campos agregados desde Administración, el `0` de texto o número se conserva.

## v1.0.6 · 30/12/2026

### Importación de datos desde CSV y Excel

- **Botón Importar** en la barra del panel, a la izquierda de **Exportar CSV** (visible para usuarios con permiso de edición).
- **Modal de 3 pasos** con cabecera fija y scroll interno:
  1. **Archivo**: arrastrar y soltar o elegir archivo; acepta `.csv`, `.xlsx` y `.xls` (hasta 5 MB).
  2. **Columnas**: muestra cada columna del archivo con un ejemplo y un selector para emparejarla con los campos de la base de datos o elegir **No importar / Ignorar**. Las coincidencias exactas o parecidas se preseleccionan automáticamente y un mismo campo no puede asignarse a dos columnas.
  3. **Vista previa**: resumen de filas a importar, errores de formato, filas sin datos, avisos y botón **Confirmar importación**.
- **Progreso y resultado**: durante la importación se muestra una barra de avance; al terminar el modal se cierra, el panel se actualiza solo y aparece la notificación con la cantidad de registros importados y de filas omitidas.
- Cada registro importado genera su código y su historial, respeta los permisos del rol y aplica las mismas validaciones que la tarjeta. Fechas `dd/mm/aaaa`, `aaaa-mm-dd` y fechas de Excel se normalizan; los CSV aceptan separador `;`, `,` o tabulador y UTF-8 o Windows-1252.

## v1.0.5 · 30/12/2026

### Ajustes de tabla, administración y tarjeta

- **Orden de columnas**: el icono `▲▼` queda tenue cuando la columna no está ordenada; al hacer clic se activa mostrando `▲` o `▼` en rojo y al volver a hacer clic se desactiva y restaura el orden original.
- **Panel más limpio**: se eliminó la columna **Abrir** (toda la fila sigue abriendo la tarjeta), el contador de registros y el icono de hamburguesa del botón **Columnas**.
- **Campos del panel**: se reemplazaron los botones ▲ ▼ por **arrastrar y soltar** para reordenar los campos.
- **Correo**: se quitó el texto descriptivo del encabezado de la página.
- **Tarjeta (popup)**: la cabecera con el código, nombre, fechas y botones queda **fija arriba** (con fondo sólido) y el scroll aparece únicamente dentro del cuerpo de la tarjeta, con la barra roja personalizada. Mientras el modal está abierto se bloquea el scroll del fondo. En el historial, el nombre del usuario también se muestra en rojo.
- **Carga más prolija**: la página ya no muestra el diseño sin CSS al cargar (fondo oscuro inmediato y transición cuando Tailwind está listo).

## v1.0.4 · 30/12/2026

### Encabezados de tabla y privacidad

- **Encabezados más limpios**: se quitaron los 4 botones en cuadrícula. Ahora todo el título de la columna es clickeable para ordenar (alterna ascendente/descendente) y muestra un icono `▲` tenue (desactivado), que al activarse pasa a `▲` o `▼` rojo según el orden.
- **Fijar columnas**: se reemplazaron ◄ ► por un botón `⋮` al extremo derecho visible al pasar el mouse (o siempre en rojo si la columna está fijada). Al hacer clic abre un menú con **Fijar a la izquierda**, **Fijar a la derecha** y **Desfijar**, con soporte de teclado y tooltips.
- **Fila de filtros**: más compacta, con bordes sutiles y alineada al ancho real de cada columna.
- **No indexar**: se agregó `noindex, nofollow` (meta tag, cabecera `X-Robots-Tag` y `robots.txt`) ya que la aplicación es de uso interno.

## v1.0.3 · 30/12/2026

### Ajustes de interfaz

- **Encabezados de columna**: los botones de orden (▲ ▼) y de fijado (◄ ►) ahora se muestran en una grilla de 2 columnas por 2 filas (▲▼ arriba, ◄ ► abajo).
- **Cajón de columnas**: se reemplazaron los botones ▲ ▼ por **arrastrar y soltar** para reordenar las columnas.
- **Tarjeta · Historial y Comentarios**: el Historial de eventos queda **arriba** de los Comentarios en una sola columna. Los textos de ambos pueden ocupar varias líneas.
- **Colores del historial**: usuario, valor anterior y fecha en **negrita**; campo y valor nuevo en **rojo** (acento); el resto del texto en blanco normal.

## v1.0.2 · 30/12/2026

### Correcciones

- **Orden por fecha**: las columnas de fecha ahora se ordenan por año, mes y día. Los registros sin dato quedan siempre al final.
- **Datos que no se pierden**: si al guardar hay un valor inválido, la tarjeta vuelve a abrirse con lo que habías cargado.
- **Aviso de cambios sin guardar**: al cerrar la tarjeta (botón X o Escape), recargar la página o comentar con cambios pendientes, el sistema pregunta antes de perderlos.
- **Campos de fecha**: el ícono del calendario ahora se ve sobre el fondo oscuro.

## v1.0.1 · 29/12/2026

### Cambios de la versión 1.0.1

#### Panel (7 mejoras)

1. **Encabezado de columnas con orden y fijación**: cada columna de datos ahora tiene botones para ascender (▼) y descender (▲), y para fijar a la izquierda (◄) o derecha (►). El orden de la barra superior ahora es: **Exportar CSV | Exportar MySQL | Columnas | Nuevo registro**.

2. **Cajón de columnas simplificado**: la función del cajón se redujo a mostrar/ocultar columnas mediante checkbox y reordenar verticalmente (▲ ▼). Se eliminó la casilla "Fijar" — el fijado ahora vive exclusivamente en los botones del encabezado de tabla.

3. **Administración de campos**: se eliminaron ambos textos descriptivos de la página. El campo **ID** (`id_registro`) está bloqueado para edición y se genera automáticamente y de forma única por cada registro al guardar. Las fechas calculadas (**Fecha de comunicación a los 45 días**, **Fecha a los 60 días**, **Fecha de comunicación a los 65 días**) también están bloqueadas: se calculan automáticamente a partir de *Fecha de envío a los 30 días* sumando +15 días en cada etapa (`fecha_envio_30 → +15 → fecha_comunicacion_45 → +15 → fecha_60 → +15 → fecha_comunicacion_65`). El servidor bloquea cualquier intento de edición y la UI muestra "Automático"/"Bloqueado".

4. **Tarjeta popup**: las pestañas **Adjudicación/Contención** ahora son horizontales y centradas en la parte superior. El **Historial de eventos** y los **Comentarios** se muestran cada uno en una sola fila, con las variables (usuario, campo, valores, fechas) destacadas en colores contrastantes (`text-acentoClaro`, `text-amber-300`, `text-emerald-300`, `text-violet-300`, `text-sky-300`). Se eliminaron los textos: *"Todavía no hay comentarios. Escribí el primero: se envía por email a todos los usuarios activos"* y *"Cada cambio que guardes queda registrado en el Historial de eventos con tu nombre, la fecha y la hora"*. El popup ya no se cierra al hacer clic en el espacio negro fuera de la tarjeta; el botón X y la tecla Escape siguen funcionando.

5. **Etiquetas globales**: "Adjudicación y Contención" se reemplaza por **"FADUA S.A."** y "Fiat Fadua" por **"Registos de Adjudicados y Contención - Plan de Ahorro Salta"** (se mantuvo la ortografía exacta del usuario: "Registos", con omisión de la "r").

6. **Nuevo registro**: al hacer clic en "Nuevo registro" se abre el popup para un registro sin guardar. **El registro solo se crea en la base de datos cuando el usuario guarda los valores** ingresados en el popup. Si el usuario cierra el popup sin guardar, no se crea ninguna fila. Anteriormente se creaba automáticamente una fila vacía.

7. **Cajón de filtros**: el contenedor se amplió horizontalmente (`drawer drawer-ancha` con `min(780px, 100vw)`) y los campos de filtro ahora se distribuyen en **2 columnas** (grid `grid-cols-1 gap-3 sm:grid-cols-2`) en lugar de una sola columna.

### v1.0.0 · 29/12/2026

*(Versión base — sin los cambios de la presente sesión)*