# PLAN — Adjudicación y Contención (Fiat Fadua)

## 1. Objetivo

Reemplazar el seguimiento manual de casos de **Adjudicación** y **Contención** por un sistema web único donde el equipo:

- Cargue y actualice los campos del catálogo (59 en la base; **Restricción** está retirado y no se muestra) en una tarjeta por caso o directo en la tabla.
- Vea los registros en una tabla filtrable/ordenable o en un calendario por fecha.
- Tenga trazabilidad completa de quién cambió qué y cuándo (**Historial de eventos**).
- Discuta cada caso en un hilo de **Comentarios** que notifica por email a todo el equipo activo.
- Exporte la información a CSV o a un volcado MySQL (Administrador).
- Administre usuarios, roles, campos nuevos y la configuración de correo desde el propio sistema.

## 2. Alcance funcional

### 2.1 Acceso y cuentas

- **Login** con email y contraseña; bloqueo temporal tras 5 intentos fallidos en 15 minutos.
- **Crear cuenta**: nombre, email, teléfono opcional y contraseña. La cuenta nace como `espectador` en estado `pendiente_confirmacion`; se envía un email con enlace único (24 h) para confirmar; al confirmar pasa a `pendiente_aprobacion` y se avisa a los administradores activos; el Administrador aprueba (`activa`) o rechaza desde **Ver usuarios**.
- **Recuperar contraseña**: enlace único por email (60 min, un solo uso); la respuesta es siempre genérica para no revelar si el email existe.
- **Editar mi cuenta**: nombre, email, teléfono y cambio de contraseña opcional.
- **Cuentas creadas por el Administrador** (`/administracion/usuarios/nuevo.php`): quedan `activa` al instante, con el rol elegido; se envía aviso por email sin contraseña.

### 2.2 Roles

| Rol | Clave | Edita Adjudicación | Edita Contención | Administración |
| --- | --- | --- | --- | --- |
| Administrador | `administrador` | Sí | Sí | Usuarios, campos, SMTP, eliminar registros, exportar MySQL |
| Editor de Adjudicación | `editor_adjudicacion` | Sí | No | No |
| Editor de Contención | `editor_contencion` | No | Sí | No |
| Editor Global | `editor_global` | Sí | Sí | No |
| Espectador | `espectador` | No | No | No |

- Todos los usuarios activos pueden **comentar** en cualquier registro.
- Los campos que el rol no puede editar se muestran en solo lectura con una nota que explica el motivo, y el servidor ignora cualquier valor enviado para ellos.
- Sólo los roles con edición (cualquiera menos Espectador) pueden crear registros nuevos.

### 2.3 Panel (`/panel.php`)

**Vista Tabla** (por defecto, `?vista=tabla`):

- Columnas configurables por usuario (drawer **Columnas**): elegir columnas, reordenarlas (▲▼), fijarlas a la izquierda y restaurar las 11 columnas por defecto. Se persiste en `preferencias_usuario` (`columnas_panel`, `columnas_fijas`).
- Orden por clic en el encabezado (cliente, numérico o alfabético) y búsqueda por columna (filtra las filas ya cargadas).
- Filtros del servidor (drawer **Filtros**): búsqueda general `q`, rango `desde`/`hasta` sobre *Fecha de registro*, y un desplegable por cada campo de tipo lista (`f_<clave>`).
- Filtros guardados: chips con nombre sobre la tabla, guardar la combinación activa con un nombre y eliminar con un clic (`filtros_guardados` por usuario).
- Botones: **Columnas**, **Exportar CSV**, **Exportar MySQL** (sólo Administrador), **Nuevo registro** (POST a `/crear_registro.php`).
- Clic en una celda editable → se edita ahí mismo, según el rol (ver [EDICION_TABLA.md](EDICION_TABLA.md)). Clic en el ID o en una celda no editable → tarjeta modal.

**Vista Calendario** (`?vista=calendario`):

- Grilla mensual (lunes a domingo) con navegación mes anterior/siguiente.
- Selector `cal_campo` para elegir cualquiera de los campos de fecha del catálogo (por defecto *Fecha de registro*); parámetro `mes=YYYY-MM`.
- Los filtros activos también se aplican al calendario.
- Cada día muestra hasta 4 registros (con contador si hay más); clic abre la tarjeta modal. "Hoy" se resalta con borde rojo.

### 2.4 Tarjeta del registro (`/registro.php`)

- Cabecera: código (`REG-000001`), nombre y apellido (o "Registro sin nombre"), fechas de creación y última actualización; botones **Guardar**, **Eliminar** (sólo Administrador) y cerrar.
- Pestañas verticales **Adjudicación** (campos 1–23) y **Contención** (campos 24–59); dentro, grilla de dos columnas con el input adecuado al tipo (texto, texto largo, número, fecha, teléfono, lista, casillas).
- Los campos nuevos agregados desde Administración aparecen al final de su pestaña.
- Debajo: **Historial de eventos** (más reciente primero) y **Comentarios** (hilo único cronológico + formulario).
- Guardar redirige a `/panel.php?<volver>&abrir=ID` para reabrir la tarjeta.

### 2.5 Historial de eventos

Cada alta y cada cambio real de un campo genera una fila en `historial_eventos`:

- Alta: `Carlos Tejada ha creado el registro REG-000001 el 29/12/26 a hs 10:30 Hs.`
- Cambio: `Carlos Tejada ha cambiado el 'Estado de cupón pos pedido' de 'Enviado' a 'Pagado' el 29/12/26 a hs 10:30 Hs.`
- Valores vacíos: `(vacío)`.
- Etiquetas repetidas: se desambiguan con su número original (`Observaciones (N.º 48)`).
- Fechas formateadas `dd/mm/aaaa`.
- Guardar sin cambios no genera eventos ni modifica `actualizado_en`.

### 2.6 Comentarios y emails

- Un solo hilo por registro (`comentarios`), con instantánea de `autor_nombre` y `autor_email`.
- Anti-duplicado: se rechaza el mismo texto del mismo autor en el mismo registro dentro de 15 segundos.
- Cada comentario nuevo encola un email para **todos los usuarios activos** (`estado_cuenta = 'activa'`), uno por destinatario, sin Cc, deduplicado case-insensitive.
- Asunto fijo: `[REG-000001] Nuevo comentario`. El cuerpo incluye autor, texto, enlace a `/panel.php?abrir=ID` y se registra en `correos` con `registro_id` para que el envío arme `In-Reply-To`/`References` y los clientes lo agrupen en un hilo.

### 2.7 Exportaciones (`/exportar.php`)

- `tipo=csv`: todos los registros filtrados, con código, fechas de creación/actualización y los campos del sistema no retirados (más campos nuevos activos). Separador `;`, comillas `"`, BOM UTF-8 y fechas `dd/mm/aaaa` para abrir directo en Excel. Disponible para cualquier usuario autenticado.
- `tipo=sql`: sólo Administrador. Volcado MySQL con estructura y datos de `campos_panel`, `registros` (filtrados), `registros_campos`, `historial_eventos` y `comentarios`, con `SET FOREIGN_KEY_CHECKS=0` para restaurar sin conflictos. No incluye usuarios ni `configuracion_sistema` (credenciales).

### 2.8 Administración

- **Campos del panel** (`/administracion/campos.php`): listado por pestaña, renombrar (todos), reordenar (▲▼ dentro del grupo), agregar campo nuevo (etiqueta, pestaña, tipo, opciones) y eliminar campos nuevos con respaldo en `campos_panel_respaldos`. Los 59 campos del sistema (`protegido = 1`) no se eliminan ni cambian de tipo.
- **Usuarios** (`/administracion/usuarios/index.php`, `nuevo.php`, `editar.php`): listado con estado y rol, aprobar/rechazar pendientes (con email), crear usuario activo, editar nombre/email/teléfono/rol/estado/contraseña, eliminar (no a uno mismo). Un administrador no puede quitarse su propio rol ni desactivarse.
- **Correo · diagnóstico** (`/administracion/correo.php`): ver configuración activa, editar remitente/nombre/transporte y SMTP (contraseña cifrada, dejarla vacía para conservar), quitar SMTP de la base, enviar correo de prueba, ver últimos 30 correos con estado/error e intentos, reintentar pendientes.

### 2.9 Novedades (`/novedades.php`)

- Render mínimo de Markdown (títulos, listas, negrita, código, enlaces) de `NOVEDADES.md`.

## 3. Modelo de datos

`database/esquema.sql` crea:

| Tabla | Uso |
| --- | --- |
| `usuarios` | Cuentas: nombre, email único, teléfono, `password_hash`, rol, `estado_cuenta`, intentos fallidos, bloqueo |
| `tokens_usuario` | Tokens de confirmación y recuperación (hash SHA-256, vencimiento, uso único) |
| `preferencias_usuario` | JSON por usuario y clave: `columnas_panel`, `columnas_fijas`, `filtros_guardados` |
| `configuracion_sistema` | Clave/valor: `mail_from`, `mail_from_name`, `mail_transport`, `smtp_config_cifrado` |
| `registros` | Una fila por caso: `codigo` único, timestamps y las 59 columnas reales tipadas |
| `campos_panel` | Catálogo de campos: clave, etiqueta, tipo, opciones (una por línea), columna física o NULL, grupo, número original, orden, protegido, activo |
| `registros_campos` | Valores de campos nuevos (sin columna física) por registro |
| `campos_panel_respaldos` | Copia de definición + valores al eliminar un campo nuevo |
| `historial_eventos` | Eventos `creacion`/`cambio` con etiqueta, valores formateados y snapshot del usuario |
| `comentarios` | Hilo por registro con snapshot de autor |
| `correos` | Cola y registro de todos los emails: destinatario, asunto, cuerpo, `message_id`, intentos, error, reserva, envío |

Los 59 campos del sistema están mapeados 1 a 1 con columnas de `registros`; el seed carga sus definiciones en `campos_panel` con `numero` 1–23 (Adjudicación) y 24–59 (Contención) y `orden` 10, 20, 30… dentro de cada grupo.

## 4. Flujo de trabajo del equipo

1. El Administrador despliega y configura SMTP desde **Correo · diagnóstico** y prueba el envío.
2. Cada integrante crea su cuenta (o el Administrador la crea); el Administrador asigna el rol correspondiente.
3. Un editor crea un registro con **Nuevo registro**, completa los campos y guarda.
4. Los cambios quedan en el historial; los compañeros reciben email cuando hay un comentario nuevo y responden desde el sistema.
5. Se usan filtros guardados (por ejemplo "Contención · sin comunicar") y el calendario para el seguimiento diario.
6. Periódicamente el Administrador exporta CSV para análisis o un volcado MySQL como respaldo.

## 5. Fuera de alcance (v1.0)

- Adjuntos en comentarios y notificaciones por otros canales (WhatsApp, etc.).
- Importación masiva desde Excel/CSV.
- Edición en línea celda por celda dentro de la tabla.
- Historial de cambios de configuración (campos, usuarios, SMTP) más allá del respaldo de campos eliminados.
- API pública o aplicación móvil.
