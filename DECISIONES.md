# DECISIONES — Adjudicación y Contención

Registro de las decisiones técnicas y de producto tomadas para este sistema, con su motivo.

## 1. Stack: PHP puro + PDO + Tailwind CDN

- **Decisión**: PHP 8.3+ sin framework, sin Composer y sin build; Tailwind CSS por CDN; Inter desde Google Fonts; estilos del tema en `views/header.php` (paleta carbón `#09090B` / grafito `#111113`, acento rojo `#EF4444`).
- **Motivo**: el hosting es Hostinger compartido; no hay que mantener dependencias ni procesos de build, y se replica la arquitectura ya probada de *Ticketera Talo* cambiando el acento violeta por rojo.
- **Código compartido** en `src/` (fuera del document root); document root en `public/`.
- **Actualización de marca (v1.0.1)**: "Adjudicación y Contención" → "FADUA S.A." y "Fiat Fadua" → "Registos de Adjudicados y Contención - Plan de Ahorro Salta" (se conservó la ortografía exacta del usuario: "Registos", omisión de la "r").

## 2. Base de datos: una tabla `registros` con las 59 columnas reales + catálogo en `campos_panel`

- **Decisión**: los 59 campos del sistema son columnas físicas de `registros` (con su tipo: `VARCHAR`, `DATE`, `TEXT`). El catálogo `campos_panel` describe etiqueta, tipo, opciones, grupo, número original, orden y a qué columna mapea (`columna`). Los campos nuevos que cree el Administrador no usan `ALTER TABLE`: se guardan en `registros_campos` (`registro_id`, `campo_id`, `valor`).
- **Motivo**: los 59 campos son fijos y consultados intensivamente (filtros, tabla, exportaciones); tenerlos como columnas reales simplifica SQL y reportes. Los campos nuevos son un anexo escalable sin riesgo de romper el esquema.
- **Consecuencia**: `REGISTROS_LARGOS_COLUMNAS` replica los largos de columna para validar antes de guardar; el catálogo del seed y las columnas del esquema deben mantenerse sincronizados.

### 2.1 Etiquetas y opciones del catálogo

- Se respetan **exactamente** los textos originales, incluidos errores de tipeo y duplicados: `Coodeudor` (no "Codeudor"), `Fecha de envió` (con tilde), `Estado de cupón pos pedido` (por "post"), `Observaciones` repetido en los campos 19, 27, 31, 36, 48, 53 y 58, `Campaña…`, etc.
- `Restricción` (campo 59) es un campo de tipo **fecha** (`restriccion_fecha`). Retirado en la v1.0.17 (ver sección 19).
- `Tipo de cliente` (campo 52) es columna `tipo_cliente`.
- Las opciones se guardan una por línea en `campos_panel.opciones`; las singularidades se conservan: `OFE` = Noelia, Daiana, Ariana; campo 30 (Forma a los 30 días) y 40 (Forma a los 65 días) usan `Otros`; campos 26 y 29 usan `Otro`.
- **Etiquetas duplicadas en el historial**: `campo_panel_etiqueta_historial()` agrega el número original al final (`Observaciones (N.º 48)`); en la tarjeta, `campo_panel_badge_numero()` muestra el badge `N.º 48` junto a la etiqueta.
- **Orden**: `orden` 10, 20, 30… dentro de cada grupo; los campos nuevos arrancan en `MAX(orden)+10`. `campos_panel_listar()` ordena Adjudicación primero y luego Contención.

## 3. Roles y permisos

- Roles exactos: `administrador`, `editor_adjudicacion`, `editor_contencion`, `editor_global`, `espectador`.
- Los permisos por grupo se resuelven en `src/permisos.php` (`puede_editar_grupo`, `puede_editar_campo`). El formulario de la tarjeta renderiza en solo lectura los grupos no editables, y **el servidor vuelve a filtrar**: `registro_guardar_cambios()` recorre solo los campos que el usuario puede editar e ignora cualquier otro valor recibido (evita escalada por POST manual).
- Cualquier usuario activo puede comentar (`puede_comentar`). Crear registros requiere al menos un grupo editable.
- Sólo el Administrador: eliminar registros, exportar MySQL, administrar usuarios, campos y correo.
- Al cambiar el rol o estado de un usuario, el cambio se aplica en su próxima petición porque `current_user()` refresca la sesión contra la base una vez por request (y cierra la sesión si la cuenta dejó de estar `activa` o fue eliminada).

## 4. Tarjeta modal autocontenida

- **Decisión**: `public/registro.php` devuelve sólo el fragmento HTML de la tarjeta cuando recibe `?modal=1` (más `volver`), y la página completa si se abre directo. El modal vive en `panel.php`, que carga el fragmento por `fetch` e inyecta el HTML.
- **Motivo**: mismo patrón que *Ticketera Talo* (`pedido.php`), permite abrir la tarjeta sin perder filtros, vista ni scroll de la tabla.
- **Navegación sin JS complejo**: guardar y comentar son POST normales que redirigen a `/panel.php?<volver>&abrir=ID`; el panel lee `abrir` y reabre la tarjeta. Eliminar usa `fetch` con respuesta JSON.
- **JS de la tarjeta**: como `innerHTML` no ejecuta `<script>`, los botones de la tarjeta llaman a funciones globales (`mostrarTab`, `cerrarTarjeta`, `eliminarRegistro`) definidas en `panel.php`; en la página completa se define un bloque equivalente al final de `registro.php`.
- **Layout y scroll del modal**:
  - Mientras el modal está abierto se bloquea el scroll del fondo con `overflow: hidden` en el `body` (se preserva el estado/clase previa del body del panel y se restaura al cerrar).
  - `#modal-scroll` centra la tarjeta con `overflow: hidden`; la barra de scroll nunca sale al borde de la ventana del navegador.
  - La tarjeta (`[data-scroll-modal]` en `registro.php`) es `display: flex; flex-direction: column; max-height: 90vh; overflow: hidden;` para recortar el contenido en las esquinas redondeadas.
  - La cabecera (código, nombre, fechas, Guardar/Eliminar/Cerrar) es un hijo normal `flex-shrink: 0`, con fondo **sólido** `bg-grafito` (`#111113`, sin transparencia), `border-b` sutil y `z-index` superior; ya no usa `position: sticky`.
  - Todo el contenido posterior a la cabecera (formulario, pestañas, campos, historial y comentarios) vive dentro de `.modal-cuerpo` con `flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain;`. El scroll ocurre solo dentro de la tarjeta y el estilo rojo de la barra (`#EF4444` sobre `#09090B`) está aplicado a `.modal-cuerpo`.

## 5. Historial de eventos

- **Decisión**: un evento por cada campo que realmente cambia, más un evento `creacion` al dar de alta el registro vacío. Los valores se guardan **ya formateados** para mostrar (`valor_anterior`, `valor_nuevo`), vacíos como `(vacío)`, fechas `dd/mm/aaaa`; la etiqueta se guarda desambiguada y el nombre del usuario es una instantánea.
- **Frase**: `historial_frase()` arma `"<Nombre> ha cambiado el '<etiqueta>' de '<anterior>' a '<nuevo>' el DD/MM/YY a hs HH:MM Hs."` (la fecha la produce `evento_fecha_larga()`).
- **Render HTML**: `historial_frase_html()` es la versión para la tarjeta: el nombre del usuario, el valor anterior y la fecha van en negrita; la etiqueta del campo y el valor nuevo en rojo (`text-acento`); el resto del texto en blanco normal. El historial va **arriba** de los comentarios en una sola columna y los textos pueden ocupar varias líneas (`break-words`).
- **Motivo**: el historial es de lectura y no se debe recalcular si el catálogo cambia después; guardar el texto formateado garantiza que se lea igual años más tarde.

## 6. Comentarios y email

- **Decisión**: un solo hilo por registro (lista cronológica, sin respuestas anidadas). Cada comentario nuevo encola un email a **todos los usuarios activos** (`estado_cuenta = 'activa'`), uno por destinatario, sin Cc, deduplicados case-insensitive, con asunto fijo `[REG-000001] Nuevo comentario`.
- **Hilo**: `mail_registrar()` genera un `Message-ID` propio por correo; `enviar_correo_registrado()` agrega `In-Reply-To` y `References` con los `Message-ID` anteriores del mismo registro (más el asunto con el código), de modo que los clientes agrupen la conversación.
- **Anti-duplicado**: se ignora un comentario idéntico (mismo registro, autor y texto) dentro de 15 segundos (doble clic / reenvío).
- **Envío diferido**: los correos se registran en `correos` y se envían al terminar la respuesta (`register_shutdown_function`, `fastcgi_finish_request` si existe). Si falla el envío, quedan pendientes para el cron `bin/reintentar_correos.php` (hasta 10 intentos).
- Detalle completo en [NOTIFICACIONES.md](NOTIFICACIONES.md).

## 7. Seguridad

- **Contraseñas**: `password_hash()` con bcrypt (los hashes del seed son `$2y$12$…`); verificación con `password_verify()` y rehash automático si cambia el costo por defecto.
- **Bloqueo de login**: 5 intentos fallidos → bloqueo 15 minutos (`intentos_fallidos`, `bloqueado_hasta`).
- **Tokens**: se guarda sólo el hash SHA-256 en `tokens_usuario`, con tipo (`confirmacion` / `recuperacion`), vencimiento y `usado_en` para un solo uso.
- **CSRF**: token de sesión (`csrf_token`/`csrf_campo`/`csrf_valido`) validado en todos los POST.
- **XSS**: todas las salidas pasan por `e()`; el Markdown de Novedades escapa antes de aplicar formato y sólo permite enlaces `http(s)://`.
- **SQL**: PDO con sentencias preparadas y `EMULATE_PREPARES = false`; los nombres de columna se validan con regex antes de interpolarlos.
- **Secretos**: sólo en `config/config.local.php` (gitignored). La contraseña SMTP se guarda cifrada con AES-256-GCM (`v1:` + base64(nonce 12 + tag 16 + cipher)); la clave es `app.secret_key`.
- **`.htaccess`**: el host debe ser `pdaadjcon.fadua.ar` (o `localhost`/`127.0.0.1` en desarrollo); cualquier otro host recibe 403. Fuerza HTTPS. Bloquea carpetas internas en el plan B (document root en la raíz del repo).
- **Sesión**: cookie `HttpOnly`, `SameSite=Lax`, `secure` si hay HTTPS.

## 8. Correo: configuración en base y respaldo local

- **Decisión**: la configuración activa (remitente, nombre, transporte y SMTP) se administra desde `/administracion/correo.php` y se lee de `configuracion_sistema` en cada envío; si no hay nada en la base, se usa `config.local.php → mail` como respaldo.
- **Transporte**: `smtp` (sockets crudos con `AUTH LOGIN`, `ssl://` o STARTTLS), `mail` (función del hosting) o automático (intenta SMTP y cae a `mail()`).
- **Dominios bloqueados**: `email_envio_valido()` descarta direcciones de dominios de ejemplo (`ejemplo.com`, `example.com`, etc.) para evitar rebotes en pruebas.
- **Sin Cc**: cada destinatario recibe su propio mensaje; se elimina el riesgo de exponer direcciones entre usuarios.

## 9. Preferencias por usuario

- **Decisión**: `preferencias_usuario` guarda JSON por usuario y clave: `columnas_panel` (lista ordenada de claves visibles), `columnas_fijas` (claves fijadas) y `filtros_guardados` (lista de `{nombre, query}`).
- Las columnas se ordenan: primero las fijadas (en el orden guardado) y luego el resto. Si no hay preferencia, se usan 11 columnas clave por defecto. Al crear un campo nuevo, se agrega a las preferencias existentes; al eliminarlo, se quita.
- Los filtros guardados guardan la query string saneada (sin `vista`, `mes`, `abrir`), por lo que se pueden aplicar en tabla o calendario.

## 10. Exportaciones

- **CSV**: `;` como separador, comillas `"`, BOM UTF-8, fechas `dd/mm/aaaa`; encabezados con las etiquetas del catálogo (desambiguadas con `(N.º X)` si están repetidas) y con código/creado/actualizado. Respeta filtros activos. Disponible para todos los usuarios autenticados.
- **MySQL**: sólo Administrador; volcado de `campos_panel`, `registros` (filtrados), `registros_campos`, `historial_eventos` y `comentarios`, con estructura (`SHOW CREATE TABLE`) y `INSERT`s. **No** exporta `usuarios`, `tokens_usuario`, `preferencias_usuario` ni `configuracion_sistema` para no filtrar hashes de contraseñas ni la clave SMTP cifrada.

## 11. Campos nuevos y eliminación con respaldo

- Los campos nuevos (`protegido = 0`, `columna = NULL`) admiten todos los tipos y grupo; su `clave` se genera con `slug_clave()` (sin acentos, minúsculas, `_`) y se reservan claves internas.
- Al eliminar un campo nuevo, se copia su definición y todos sus valores a `campos_panel_respaldos` (`datos_json`, `valores_json`, `borrado_por`) y luego se borra; `registros_campos` se limpia por `ON DELETE CASCADE`. La clave se quita de las preferencias de columnas de todos los usuarios.
- Los 59 campos del sistema no se pueden eliminar ni cambiar de tipo; sólo renombrar y reordenar. Para ocultar uno, ver sección 19.

## 12. URLs y `.htaccess`

- Los enlaces internos usan `.php` (`/panel.php`, `/registro.php`, `/administracion/...`) para que todo funcione con el servidor embebido de PHP, que ignora `.htaccess`.
- En Apache, `public/.htaccess` agrega URLs limpias opcionales (`/panel`, `/ingresar`, `/login`, `/salir`, `/novedades`) y el `RewriteRule` de la raíz es un plan B para cuando el document root no se puede mover a `public/`.
- El `.htaccess` raíz redirige todo a `public/` y bloquea `src`, `config`, `database`, `views`, `bin`, `storage`.

## 13. Cuentas iniciales

- El seed crea un Administrador (`ctejada@yuhmak.com`) y un Espectador (`ctejada@fadua.ar`) con contraseñas conocidas porque el repositorio es público. La documentación y el propio seed insisten en cambiarlas inmediatamente tras el despliegue.

## 14. Importación CSV / XLSX / XLS

- **Botón Importar** visible si `puede_editar_algo($u)`, ubicado inmediatamente a la izquierda de **Exportar CSV** con estilo `cta-sec` e ícono de subida. Abre un modal propio en `panel.php` de 3 pasos (Archivo → Columnas → Vista previa) con cabecera fija, cuerpo `.modal-cuerpo` scrolleable y el mismo bloqueo de scroll del fondo que la tarjeta.
- **Endpoint** `public/importar.php` (JSON, POST con CSRF y `puede_editar_algo`) con acciones `analizar`, `validar`, `importar` y `cancelar`. El archivo se lee una sola vez y las filas normalizadas se guardan en un JSON temporal en `sys_get_temp_dir()` asociado a un token aleatorio en `$_SESSION['importaciones']` (vence a la hora; se borra al finalizar, cancelar o por limpieza de huérfanos de más de 2 horas).
- **Lectores** en `src/importar_lectores.php`:
  - CSV: separador `;`, `,` o tabulador detectado en la primera fila; BOM UTF-8/UTF-16; Windows-1252; comillas y saltos de línea estándar.
  - XLSX: `ZipArchive` + XML (streaming con `XMLReader`); primera hoja; textos compartidos, inline strings, números y fechas por estilo/`numFmt` (incluye serial 1904).
  - XLS: contenedor OLE/CFB + BIFF8 (primera hoja, SST, LABEL/RSTRING/LABELSST, NUMBER, RK, MULRK, BOOLERR, FORMULA cacheada y fechas por XF). Si el `.xls` es en realidad XML SpreadsheetML o una tabla HTML, se parsea como tal; si es texto plano, como CSV.
- **Mapeo**: se ofrecen solo campos activos no bloqueados y editables por el rol (`puede_editar_campo`); el servidor vuelve a filtrar el mapeo recibido y rechaza campos duplicados. Los bloqueados (`id_registro`, fechas calculadas) nunca se importan: los recalcula el servidor. La sugerencia automática compara etiqueta y clave normalizadas (sin acentos ni signos); si el encabezado trae `(N.º X)` —formato de la exportación CSV— solo puede mapear al campo con ese número. Los campos nuevos se guardan igual que desde la tarjeta.
- **Validación previa** en servidor (`importar_validar_todo`) para la vista previa: fechas `dd/mm/aaaa`, `dd-mm-aa`, `aaaa-mm-dd`, con hora o seriales de Excel → `Y-m-d`; opciones de lista/casillas sin distinguir mayúsculas ni acentos; números; largo máximo. Las filas con error se omiten y se informan; las que no tienen datos en los campos mapeados se cuentan como vacías. Hoy no hay campos obligatorios (`IMPORTAR_CAMPOS_OBLIGATORIOS = []`); si se agrega uno, alcanza con listar su clave allí.
- **Rellenos de planilla** (`importar_es_relleno`): el `0` en los campos del sistema, en listas y en casillas, y los números de 1 a 3 cifras o fechas anteriores a 1903 en campos de fecha, se toman como celda vacía. En campos nuevos de texto o número el `0` se conserva, y en listas también si es una opción válida.
- **Importación** por lotes de 30 filas (`importar_procesar_lote`) usando `registro_crear_con_cambios()`: cada registro genera código `REG-`, historial de creación/cambios, recálculo de fechas y valores de campos nuevos, respetando permisos. El cliente itera hasta `finalizado` mostrando barra de progreso; al terminar el servidor guarda un flash de sesión con el resultado y el cliente recarga el panel para mostrar la notificación.
- **Límites y seguridad**: 5 MB, 5000 filas y 200 columnas; extensión `.csv`, `.xlsx` o `.xls`; el archivo se valida también por firma (ZIP/OLE) y nunca se guarda en `public/`. Todos los textos provenientes del archivo se renderizan con `textContent` o escape HTML para evitar XSS. Para `.xlsx` se requiere la extensión `zip` de PHP.

## 15. Eliminación de varios registros

- **Solo Administrador**, igual que la eliminación individual. Las casillas no se muestran a los demás roles y `public/eliminar_registros.php` lo valida en el servidor (POST + CSRF, respuesta JSON).
- Los IDs viajan en un solo campo separado por comas (hasta 5000) para no depender de `max_input_vars`. El borrado corre en una transacción: se eliminan todos o ninguno.
- La casilla del encabezado marca solo las filas visibles, y una fila que queda oculta por la búsqueda por columna se desmarca.
- La columna de selección es fija a la izquierda; `aplicarFijas()` suma su ancho al desplazamiento de las columnas fijadas.

## 16. Copia de seguridad semanal por email

- **Decisión**: `src/copias.php` vuelca toda la base en SQL (sin `mysqldump`, que puede no estar en el hosting) y la envía como ZIP cifrado con AES-256. La contraseña es obligatoria porque la copia lleva datos de clientes; nunca sale sin cifrar.
- **Excel** (`src/copias_excel.php`): va en el mismo ZIP cifrado, solo para consulta. Se escribe sin librerías y en memoria (`ZipArchive` obligaría a dejarlo sin cifrar en disco). Las fechas son fechas de Excel y el resto es texto. No lleva hashes de contraseñas. Si falla o no entra en el email, la copia SQL sale igual y el correo lo avisa.
- **Disparo**: la llama el mismo cron `bin/reintentar_correos.php`, para no sumar otra tarea. Sale en la primera ejecución desde el lunes a las 06:00 (o apenas se activa, si nunca hubo una) y, si falla, se reintenta cada una hora.
- **Sin cola**: `correos` no guarda adjuntos, así que la copia se envía directo y solo se anota si salió. El último error queda en `configuracion_sistema`.
- **No se guarda en el servidor ni en Git**: el SQL se arma en memoria; el ZIP ya cifrado pasa por el temporal del sistema (fuera de la web) y se borra enseguida. Solo existe como adjunto del email.
- `tokens_usuario` y `correos` van solo con su estructura (pueden contener enlaces de recuperación). `config.local.php` no está en la copia.
- **Límite**: 17 MB de ZIP (unos 23 MB en el email). Si se supera, no se envía y la pantalla muestra el error.

## 17. Hora de la base

- `config/database.php` fija `time_zone` en cada conexión con el desplazamiento de `app.timezone`, para que `NOW()`/`CURRENT_TIMESTAMP` coincidan con `date()` de PHP. El MySQL de Hostinger está en UTC.
- Los `DATETIME` guardados antes de la v1.0.13 por la base quedaron en UTC (+3 h) y no se convirtieron.

## 18. Edición directa en la tabla

- `public/guardar_celda.php` guarda **un** campo y pasa por `registro_guardar_cambios()`, igual que la tarjeta: mismos permisos, validación, historial y recálculo de fechas. El HTML solo decide qué celdas se ven editables.
- **Conflictos**: se envía el valor que mostraba la celda; si en la base ya hay otro, responde 409, no guarda y la celda pasa a mostrar el actual.
- **Un clic edita**, así que en las celdas editables ya no abre la tarjeta: la abren el ID, las celdas no editables y, si el ID está oculto y la primera celda es editable, un botón en ella. Para un Espectador toda la fila sigue abriendo la tarjeta.
- No se recarga la página al guardar, para no perder el orden, la búsqueda ni el scroll. La fila no se reordena hasta volver a ordenar.
- **Recuadros**: el borde al pasar el mouse y al guardar es un `::after` dentro de la celda (`views/header.php`), con el mismo margen y radio (6px) que el campo al editar. No usar `outline` en el `td`: queda recto y desparejo.
- **Ancho**: el editor toma el ancho de la celda (con un mínimo según el tipo) para que la columna casi no se mueva.

## 19. Campos retirados

- `CAMPOS_PANEL_RETIRADOS` (`src/campos_panel.php`) oculta campos del sistema en todas las pantallas, la importación, el CSV y el Excel. Hoy: `restriccion_fecha`, a pedido del usuario.
- **No se borra la columna ni sus valores**: siguen en `registros`, en la exportación MySQL, en el `.sql` de la copia semanal y en el historial. Para volver a mostrar el campo, sacarlo de la lista. No hace falta tocar la base al publicar.
- El catálogo de la base sigue teniendo 59 campos; en pantalla se ven 58.

## Cambios de la versión 1.0.1 (aplicados en esta sesión)

- **Panel**: toolbar ordenado a `Exportar CSV | Exportar MySQL | Columnas | Nuevo registro`.
- **Columnas drawer**: solo checkbox para mostrar/ocultar y reordenar verticalmente con **arrastrar y soltar** (sin botones ▲▼); pinning vive en el menú `⋮` del encabezado (Fijar a la izquierda / derecha / Desfijar).
- **Encabezados de tabla**: título clickeable para ordenar con ciclo `▲▼` (inactivo) → `▲` (asc) → `▼` (desc) → `▲▼` (restaura orden original); icono `⋮` a la derecha para fijar/desfijar (visible al hover o siempre rojo si está fijada). Sin columna "Abrir" (toda la fila abre la tarjeta) ni contador de registros. `X-Robots-Tag`/meta `noindex, nofollow` por ser app interna.
- **Administración de campos**: removed both descriptive texts; ID and calculated dates (45/60/65 días) blocked from editing; ID auto-generates randomly and uniquely per record; dates computed `fecha_envio_30 → +15 → fecha_comunicacion_45 → +15 → fecha_60 → +15 → fecha_comunicacion_65`. El orden de los campos se cambia arrastrando y soltando (POST `accion=reordenar`, orden 10,20,30…).
- **Popup card**: horizontal centered tabs (Adjudicación/Contención); Historial de eventos arriba de Comentarios en una sola columna y con textos que pueden ocupar varias líneas; cabecera fija (sticky) al hacer scroll; colores del historial: usuario y valores/fecha en negrita/destacados y campo/valor nuevo en rojo; removed "Todavía no hay comentarios" and "Cada cambio que guardes" texts; backdrop click close disabled.
- **Globales**: "Adjudicación y Contención" → "FADUA S.A."; "Fiat Fadua" → "Registos de Adjudicados y Contención - Plan de Ahorro Salta" (exact user text kept, "Registos"). Carga sin destello: estilos críticos inline, fondo oscuro inmediato y `body` oculto hasta que Tailwind está listo.
- **Nuevo registro**: opens popup without creating DB row; only creates on save; closing without save doesn't persist.
- **Filtros drawer**: widened horizontally (`drawer-ancha` with `min(780px,100vw)`); fields displayed in 2 columns (`sm:grid-cols-2`).
- **Correo**: se quitó el texto descriptivo del encabezado de `administracion/correo.php`.