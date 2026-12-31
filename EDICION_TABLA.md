# Edición directa en la tabla

Guía para cambiar datos desde la tabla del panel, sin abrir la tarjeta. El detalle técnico está en [DECISIONES.md](DECISIONES.md), sección 18.

## Cómo se usa

1. En **Panel → Tabla**, hacer clic en la celda.
2. Cambiar el valor.
3. Guardar con **Enter** o haciendo clic afuera.

| Acción | Cómo |
| --- | --- |
| Guardar | **Enter** o clic afuera |
| Cancelar | **Esc** |
| Guardar y pasar a la celda siguiente | **Tab** (**Shift + Tab** para la anterior) |
| Agregar un renglón en un texto largo | **Shift + Enter** |
| Guardar una lista | Elegir la opción: se guarda sola |
| Guardar casillas | Marcar las que correspondan y hacer clic afuera, **Tab** hasta salir o **Enter** |

El color del recuadro indica el estado: **rojo suave** al pasar el mouse por una celda editable, **rojo** mientras se edita y **verde** por un momento cuando se guardó.

## Quién puede editar

| Rol | Qué edita |
| --- | --- |
| Administrador y Editor Global | Adjudicación y Contención |
| Editor de Adjudicación | Solo los campos de Adjudicación |
| Editor de Contención | Solo los campos de Contención |
| Espectador | Nada |

Nadie edita el **ID** ni las fechas calculadas (45, 60 y 65 días). Las fechas se actualizan solas al cambiar la fecha de envío a los 30 días.

## Abrir la tarjeta

- Clic en el **ID** o en cualquier celda no editable.
- Si la columna ID está oculta y la primera celda es editable, usar el ícono que aparece al inicio de la fila.

## Historial

Cada cambio queda en el historial del registro con usuario, fecha y valores anterior y nuevo, igual que desde la tarjeta. Si el valor no cambió, no se registra nada.

## Si algo no sale

| Qué pasa | Qué significa |
| --- | --- |
| «Otro usuario cambió … mientras tanto» | Alguien modificó ese dato después de que se abrió la tabla. No se guardó el cambio: se muestra el valor actual y hay que volver a escribirlo si corresponde. |
| «Fecha inválida», «Valor numérico inválido» u «Opción inválida» | El valor no sirve para ese campo. La celda queda abierta para corregirlo, o **Esc** para cancelar. |
| «Tu sesión expiró» o «Sesión expirada» | Recargar la página e ingresar de nuevo si lo pide. |
| «Revisá la conexión» | No se pudo guardar. Lo escrito sigue en la celda: volver a intentar con **Enter**. |
| El clic abre la tarjeta en vez de editar | Ese campo no está permitido para el rol, o es automático. |
| La fila no cambió de lugar | El orden se aplica al volver a ordenar o recargar. |
