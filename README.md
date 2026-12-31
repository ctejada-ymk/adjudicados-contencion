# FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta

Sistema de registro y seguimiento de casos de **Adjudicación** (campos 1–23) y **Contención** (campos 24–59) para FADUA S.A. PHP puro (sin framework ni build) + MySQL/MariaDB, pensado para Hostinger y publicado en `https://pdaadjcon.fadua.ar/`.

## Funcionalidades

- **Panel** en `/panel.php` con dos vistas: **Tabla** (por defecto) y **Calendario** (`?vista=calendario`).
- **Tarjeta** de cada registro en modal (`/registro.php?id=N&modal=1`) con pestañas horizontales centradas arriba (**Adjudicación/Contención**), historial de eventos y comentarios. La cabecera (código, nombre, fechas, Guardar/Eliminar/Cerrar) queda fija arriba con fondo sólido; el scroll es solo dentro del cuerpo de la tarjeta (barra roja personalizada) y el fondo bloquea su scroll mientras el modal está abierto.
- **Roles**: Administrador, Editor de Adjudicación, Editor de Contención, Editor Global y Espectador.
- **Historial de eventos** por registro: cada cambio de campo se registra con usuario, fecha/hora y valores anterior/nuevo. En la tarjeta el historial va arriba de los comentarios (una columna): usuario, valor anterior y fecha en negrita; campo y valor nuevo en rojo.
- **Comentarios** en un único hilo por registro: cada comentario nuevo envía email a **todos los usuarios activos**.
- **Filtros** (búsqueda general, rango de fecha de registro, filtros por campo de lista), filtros guardados, cajón de filtros ampliado con distribución en 2 columnas (`sm:grid-cols-2`).
- **Columnas configurables**: encabezados con título clickeable para ordenar (`▲▼` tenue → `▲`/`▼` rojo → vuelve a `▲▼` y restaura el orden) y botón `⋮` para **Fijar a la izquierda / Fijar a la derecha / Desfijar**. Cajón simplificado a solo checkbox + reordenar con **arrastrar y soltar**. Sin columna "Abrir" ni contador de registros.
- **Edición directa en la tabla**: un clic en la celda la edita sin abrir la tarjeta, solo en los campos permitidos para el rol (Enter o clic afuera guarda, Esc cancela, Tab pasa a la siguiente). La tarjeta se abre desde el ID o desde cualquier celda no editable. Guía en [EDICION_TABLA.md](EDICION_TABLA.md).
- **Exportación CSV** y **exportación MySQL** (solo Administrador).
- **Importación CSV / Excel**: botón **Importar** a la izquierda de **Exportar CSV** (para usuarios con permiso de edición) con modal de 3 pasos: archivo (`.csv`, `.xlsx`, `.xls`, arrastrar y soltar), mapeo automático/manual de columnas a campos de la base y vista previa con errores; importa por lotes con barra de progreso y aviso final. Respeta permisos y registra código e historial de cada registro. Guía en [IMPORTACION.md](IMPORTACION.md).
- **Eliminación de varios registros** (solo Administrador): casillas en la tabla para marcar filas y borrarlas juntas. Ver [Eliminar registros](#eliminar-registros).
- **Copia de seguridad semanal por email** (solo Administrador): ZIP con contraseña, la base completa y un Excel de consulta. Guía en [COPIAS.md](COPIAS.md).
- **Campos retirados**: **Restricción** (campo 59) no se muestra en ninguna pantalla; sus datos siguen en la base. Cómo funciona y cómo volver a mostrarlo: [DECISIONES.md](DECISIONES.md), sección 19.
- **Administración**: usuarios (aprobar, rechazar, crear, editar, eliminar), campos del panel (renombrar, agregar/eliminar campos nuevos y reordenar con **arrastrar y soltar**) y **Correo · diagnóstico** (SMTP cifrado en base, prueba de envío, últimos 30 correos, reintento de pendientes).
- **Cuentas**: registro público con confirmación de email + aprobación del Administrador; recuperación de contraseña con enlace único; edición del perfil.
- **Novedades**: `/novedades.php` muestra `NOVEDADES.md` renderizado.
- **Carga y privacidad**: estilos críticos inline + fondo oscuro inmediato para evitar el destello sin CSS; `noindex, nofollow` (meta, `X-Robots-Tag` y `robots.txt`) por ser de uso interno.

## Cambios de la versión 1.0.1

1. **Panel**: toolbar reordenado a `Exportar CSV | Exportar MySQL | Columnas | Nuevo registro`.
2. **Columnas drawer**: simplificado a solo checkbox + arrastrar y soltar para mover; pinning en el menú `⋮` del encabezado.
3. **Administración de campos**: removed both descriptive texts; ID and calculated dates (45/60/65 días) blocked from editing; ID auto-generates randomly per record; dates computed `fecha_envio_30 → +15 → fecha_comunicacion_45 → +15 → fecha_60 → +15 → fecha_comunicacion_65`.
4. **Popup card**: horizontal centered tabs (Adjudicación/Contención); historial arriba de comentarios en una columna; removed empty-comments and help texts; backdrop click close disabled; cabecera fija y scroll interno.
5. **Globales**: "Adjudicación y Contención" → "FADUA S.A."; "Fiat Fadua" → "Registos de Adjudicados y Contención - Plan de Ahorro Salta" (exact user text kept, "Registos").
6. **Nuevo registro**: opens popup without creating DB row; only creates on save; closing without save doesn't persist.
7. **Filtros drawer**: widened horizontally (`drawer-ancha` with `min(780px,100vw)`); fields displayed in 2 columns (`sm:grid-cols-2`).

## Requisitos

- PHP **8.3+** con extensiones `pdo_mysql`, `openssl`, `mbstring`, `zip`, `dom`/`libxml` (recomendadas: `curl`, `iconv`, `intl`). `zip` es necesaria para importar `.xlsx`.
- MySQL 8 / MariaDB 10.6+ (Hostinger MariaDB es compatible; el esquema usa `utf8mb4`).
- Servidor Apache con `mod_rewrite` (o el de Hostinger, que lo incluye) para los `.htaccess`.

## Estructura

```text
config/        config.example.php, database.php (config.local.php NO se versiona)
database/      esquema.sql (tablas) y seed.sql (usuarios iniciales + 59 campos)
src/           lógica compartida (bootstrap, auth, permisos, registros, campos, mail, etc.)
views/         header.php y footer.php (Tailwind CDN, tema carbón/grafito con acento #EF4444)
public/        document root: panel.php, registro.php, importar.php, endpoints, novedades.php, administracion/
bin/           reintentar_correos.php (cron: correos y copia semanal)
.opencode/     definiciones de agentes/subagentes para OpenCode
```

Detalle de la arquitectura y decisiones en [PLAN.md](PLAN.md) y [DECISIONES.md](DECISIONES.md).

## Puesta en marcha local

1. Copiá `config/config.example.php` a `config/config.local.php` y completá `db` y `app.secret_key` (clave larga y aleatoria; generar con `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`).
2. Creá la base e importá el esquema y los datos iniciales:
   ```sql
   SOURCE database/esquema.sql;
   SOURCE database/seed.sql;
   ```
3. Serví `public/` (el document root debe ser `public/`; el `.htaccess` de la raíz es solo plan B):
   ```bash
   php -S localhost:8000 -t public
   ```
   El servidor embebido de PHP no lee `.htaccess`: usá las URLs con `.php` (`/ingresar.php`, `/panel.php`). En Apache las URLs limpias (`/panel`, `/ingresar`, `/novedades`, `/salir`) también funcionan.
4. Ingresá con las cuentas iniciales (ver abajo) y **cambiá las contraseñas de inmediato**.

## Cuentas iniciales (¡cambiar las contraseñas!)

El repositorio es público, por lo que las contraseñas iniciales del seed son conocidas. Apenas se despliegue el sistema:

| Rol | Email | Contraseña inicial |
| --- | --- | --- |
| Administrador | `ctejada@yuhmak.com` | `Admin1234!` |
| Espectador | `ctejada@fadua.ar` | `Espectador1234!` |

Cambialas desde **Editar mi cuenta** (o desde **Administración → Ver usuarios → Editar**). Las contraseñas se guardan con `password_hash()` (bcrypt) en la tabla `usuarios`, nunca en texto plano.

## Roles

| Rol | Clave | Puede editar |
| --- | --- | --- |
| Administrador | `administrador` | Todo, además usuarios, campos, SMTP, eliminar registros y exportar MySQL |
| Editor de Adjudicación | `editor_adjudicacion` | Solo campos de Adjudicación |
| Editor de Contención | `editor_contencion` | Solo campos de Contención |
| Editor Global | `editor_global` | Campos de Adjudicación y Contención |
| Espectador | `espectador` | Nada (solo lectura; puede comentar) |

Todos los usuarios activos pueden comentar en cualquier registro. Al guardar, los campos que el rol no puede editar se ignoran y se muestran en solo lectura.

## Eliminar registros

Solo el **Administrador** puede eliminar. Hay dos formas:

- **Uno solo:** abrir la tarjeta del registro y tocar **Eliminar**.
- **Varios a la vez:** en la vista **Tabla**:
  1. Marcar las casillas de las filas, o la del encabezado para seleccionar todas las visibles.
  2. Revisar la cantidad seleccionada, que aparece junto a **Calendario**, y tocar **Eliminar**. **Quitar selección** desmarca todo.
  3. Confirmar. El aviso muestra los códigos de los registros (los primeros 10, si son más).

Tener en cuenta:

- **La eliminación es definitiva**: también borra el historial y los comentarios, y no hay papelera. Antes de borrar muchos registros, conviene hacer una copia con **Exportar MySQL**.
- Las filas que oculta la búsqueda por columna se desmarcan: solo se elimina lo que está a la vista.
- Se pueden eliminar hasta 5000 registros por vez. Si algo falla, no se borra ninguno.

El detalle técnico está en [DECISIONES.md](DECISIONES.md), sección 15.

## Documentación

- [PLAN.md](PLAN.md) — alcance, modelo de datos y flujo funcional.
- [DECISIONES.md](DECISIONES.md) — decisiones técnicas y de producto.
- [DEPLOY.md](DEPLOY.md) — despliegue en Hostinger, `.htaccess`, cron y verificación.
- [NOTIFICACIONES.md](NOTIFICACIONES.md) — emails, cola de envío, SMTP y reintentos.
- [IMPORTACION.md](IMPORTACION.md) — cómo importar CSV/Excel, reglas de cada campo y problemas frecuentes.
- [EDICION_TABLA.md](EDICION_TABLA.md) — editar datos desde la tabla: uso, permisos y avisos.
- [COPIAS.md](COPIAS.md) — copias de seguridad semanales: activarlas, revisarlas y restaurarlas.
- [NOVEDADES.md](NOVEDADES.md) — changelog visible en el sistema.
- [AGENTS.md](AGENTS.md) — guía para agentes de IA que trabajen en el repo.

## Seguridad

- `config/config.local.php` no se versiona (`.gitignore`) y es el único archivo con credenciales de base y `app.secret_key`.
- La contraseña SMTP se guarda cifrada (AES-256-GCM) en `configuracion_sistema`; la clave vive en `config.local.php`.
- Todas las consultas usan PDO con sentencias preparadas; todos los POST validan token CSRF; las salidas se escapan con `e()`.
- `.htaccess` restringe el host a `pdaadjcon.fadua.ar` (más `localhost`/`127.0.0.1` para desarrollo), fuerza HTTPS, bloquea `src/`, `config/`, `database/`, `views/`, `bin/`, `storage/` y archivos ocultos.