# FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta

Sistema de registro y seguimiento de casos de **Adjudicación** (campos 1–23) y **Contención** (campos 24–59) para FADUA S.A. PHP puro (sin framework ni build) + MySQL/MariaDB, pensado para Hostinger y publicado en `https://pdaadjcon.fadua.ar/`.

## Funcionalidades

- **Panel** en `/panel.php` con dos vistas: **Tabla** (por defecto) y **Calendario** (`?vista=calendario`).
- **Tarjeta** de cada registro en modal (`/registro.php?id=N&modal=1`) con pestañas horizontales centradas arriba (**Adjudicación/Contención**), historial de eventos y comentarios.
- **Roles**: Administrador, Editor de Adjudicación, Editor de Contención, Editor Global y Espectador.
- **Historial de eventos** por registro: cada cambio de campo se registra con usuario, fecha/hora y valores anterior/nuevo; las variables se destacan en colores contrastantes.
- **Comentarios** en un único hilo por registro: cada comentario nuevo envía email a **todos los usuarios activos**.
- **Filtros** (búsqueda general, rango de fecha de registro, filtros por campo de lista), filtros guardados, cajón de filtros ampliado con distribución en 2 columnas (`sm:grid-cols-2`).
- **Columnas configurables**: cada columna tiene botones para ordenar (▲ ▼) y fijar a la izquierda (◄) o derecha (►); cajón simplificado a solo checkbox + ▲▼ mover.
- **Exportación CSV** y **exportación MySQL** (solo Administrador).
- **Administración**: usuarios (aprobar, rechazar, crear, editar, eliminar), campos del panel (renombrar, reordenar, agregar y eliminar campos nuevos) y **Correo · diagnóstico** (SMTP cifrado en base, prueba de envío, últimos 30 correos, reintento de pendientes).
- **Cuentas**: registro público con confirmación de email + aprobación del Administrador; recuperación de contraseña con enlace único; edición del perfil.
- **Novedades**: `/novedades.php` muestra `NOVEDADES.md` renderizado.

## Cambios de la versión 1.0.1

1. **Panel**: cada columna tiene botones de orden (▲ ▼) y fijación (◄ ►); toolbar reordenado a `Exportar CSV | Exportar MySQL | Columnas | Nuevo registro`.
2. **Columnas drawer**: simplificado a solo checkbox + ▲▼ mover; removed "Fijar" checkbox; pinning lives in header buttons.
3. **Administración de campos**: removed both descriptive texts; ID and calculated dates (45/60/65 días) blocked from editing; ID auto-generates randomly per record; dates computed `fecha_envio_30 → +15 → fecha_comunicacion_45 → +15 → fecha_60 → +15 → fecha_comunicacion_65`.
4. **Popup card**: horizontal centered tabs (Adjudicación/Contención); single-row history/comments with highlighted contrasting colors; removed empty-comments and help texts; backdrop click close disabled.
5. **Globales**: "Adjudicación y Contención" → "FADUA S.A."; "Fiat Fadua" → "Registos de Adjudicados y Contención - Plan de Ahorro Salta" (exact user text kept, "Registos").
6. **Nuevo registro**: opens popup without creating DB row; only creates on save; closing without save doesn't persist.
7. **Filtros drawer**: widened horizontally (`drawer-ancha` with `min(780px,100vw)`); fields displayed in 2 columns (`sm:grid-cols-2`).

## Requisitos

- PHP **8.3+** con extensiones `pdo_mysql`, `openssl`, `mbstring` (recomendadas: `curl`, `intl`, `zip`).
- MySQL 8 / MariaDB 10.6+ (Hostinger MariaDB es compatible; el esquema usa `utf8mb4`).
- Servidor Apache con `mod_rewrite` (o el de Hostinger, que lo incluye) para los `.htaccess`.

## Estructura

```text
config/        config.example.php, database.php (config.local.php NO se versiona)
database/      esquema.sql (tablas) y seed.sql (usuarios iniciales + 59 campos)
src/           lógica compartida (bootstrap, auth, permisos, registros, campos, mail, etc.)
views/         header.php y footer.php (Tailwind CDN, tema carbón/grafito con acento #EF4444)
public/        document root: panel.php, registro.php, endpoints, novedades.php, administracion/
bin/           reintentar_correos.php (cron)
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

## Documentación

- [PLAN.md](PLAN.md) — alcance, modelo de datos y flujo funcional.
- [DECISIONES.md](DECISIONES.md) — decisiones técnicas y de producto.
- [DEPLOY.md](DEPLOY.md) — despliegue en Hostinger, `.htaccess`, cron y verificación.
- [NOTIFICACIONES.md](NOTIFICACIONES.md) — emails, cola de envío, SMTP y reintentos.
- [NOVEDADES.md](NOVEDADES.md) — changelog visible en el sistema.
- [AGENTS.md](AGENTS.md) — guía para agentes de IA que trabajen en el repo.

## Seguridad

- `config/config.local.php` no se versiona (`.gitignore`) y es el único archivo con credenciales de base y `app.secret_key`.
- La contraseña SMTP se guarda cifrada (AES-256-GCM) en `configuracion_sistema`; la clave vive en `config.local.php`.
- Todas las consultas usan PDO con sentencias preparadas; todos los POST validan token CSRF; las salidas se escapan con `e()`.
- `.htaccess` restringe el host a `pdaadjcon.fadua.ar` (más `localhost`/`127.0.0.1` para desarrollo), fuerza HTTPS, bloquea `src/`, `config/`, `database/`, `views/`, `bin/`, `storage/` y archivos ocultos.