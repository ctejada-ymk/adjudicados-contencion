# AGENTS.md — Guía para agentes

Este archivo orienta a cualquier agente de IA (OpenCode u otro) que trabaje en este repositorio. Leé también [PLAN.md](PLAN.md), [DECISIONES.md](DECISIONES.md) y [DEPLOY.md](DEPLOY.md) antes de cambios grandes.

## El proyecto en una frase

Sistema interno de **Adjudicación y Contención** (Fiat Fadua): PHP 8.3+ puro sin framework ni build, MySQL/MariaDB, Tailwind CDN (tema carbón/grafito, acento rojo `#EF4444`), pensado para Hostinger con document root en `public/`.

## Reglas de oro

1. **No tocar el catálogo de 59 campos del sistema sin pedido explícito** (para ocultar uno: `CAMPOS_PANEL_RETIRADOS`; hoy, `Restricción`). Las etiquetas y opciones son exactas, con sus errores de tipeo a propósito (`Coodeudor`, `Fecha de envió`, `Estado de cupón pos pedido`, `Restricción` es fecha, etc.). Ver `database/seed.sql`.
2. **Los campos nuevos no se agregan con `ALTER TABLE`**: se crean desde `/administracion/campos.php` y sus valores viven en `registros_campos`. `campo_panel_guardar()`/`campo_panel_eliminar()` manejan el catálogo y los respaldos.
3. **Todo POST valida CSRF** con `csrf_valido()` / `csrf_campo()`. Toda salida de datos dinámicos pasa por `e()`. Toda consulta usa PDO preparado; los nombres de columna sólo se interpolan tras validar `/^[a-z0-9_]+$/`.
4. **Nunca commitear `config/config.local.php` ni `storage/`.** Están en `.gitignore`. No escribir credenciales reales en docs, seeds ni código.
5. **Los cambios de campos hechos por usuarios se registran en `historial_eventos`** (dentro de `registro_guardar_cambios()`, no en cada página) con la etiqueta que devuelve `campo_panel_etiqueta_historial()`.
6. **Los permisos se resuelven en `src/permisos.php`** (`puede_editar_grupo`, `puede_editar_campo`, `es_admin`, `registros_visibilidad`). El servidor ignora los campos que el rol no puede editar aunque lleguen en el POST. No confiar en el HTML.
7. **No romper el patrón de la tarjeta**: `public/registro.php` es un fragmento autocontenido cuando `?modal=1` (se inyecta por `fetch` en `panel.php`) y una página completa si no. El JS del modal vive en `panel.php`; el de página completa, al final de `registro.php`. Si agregás interactividad a la tarjeta, usá atributos `onclick` a funciones globales o delegación en `panel.php`, porque los `<script>` inyectados por `innerHTML` no se ejecutan.
8. **Los emails se encolan con `enviar_email_diferido()` / `enviar_email_por_destinatario_diferido()`**; nunca llames a `mail()` directamente. El asunto de comentarios es fijo: `[REG-000001] Nuevo comentario`.
9. **Las URLs internas usan `.php`** (`/panel.php`, `/registro.php`, etc.) para funcionar también con el servidor embebido de PHP, que ignora `.htaccess`. Las URLs limpias son un extra opcional en Apache.
10. **Esquema**: si cambiás `database/esquema.sql` o `seed.sql`, actualizá también `DECISIONES.md` y probá la importación completa en una base limpia (MariaDB 11 o MySQL 8).

## Dónde está cada cosa

| Necesito… | Archivo |
| --- | --- |
| Bootstrap, sesión, PDO | `src/bootstrap.php`, `config/database.php` |
| Login, sesión, bloqueo por intentos | `src/auth.php` |
| Roles y permisos | `src/permisos.php` |
| CSRF, formato de fechas, flash, `volver` | `src/helpers.php` |
| Preferencias de usuario (JSON) | `src/preferencias.php` |
| Ajustes de sistema y cifrado SMTP | `src/ajustes.php` |
| Correo: cola, SMTP, plantilla, destinatarios | `src/mail.php` |
| Catálogo de campos y campos nuevos | `src/campos_panel.php` |
| Alta/guardado/historial de registros | `src/registros.php` |
| Filtros, consultas de tabla y calendario | `src/consultas.php` |
| Render de inputs de la tarjeta | `src/formulario.php` |
| Markdown de Novedades | `src/novedades.php` |
| Header/footer y estilos globales | `views/header.php`, `views/footer.php` |
| Panel (tabla, calendario, drawers, modal) | `public/panel.php` |
| Tarjeta del registro | `public/registro.php` |
| Endpoints de la tarjeta | `guardar_registro.php`, `agregar_comentario.php`, `crear_registro.php`, `eliminar_registro.php` |
| Eliminación en grupo desde la tabla | `public/eliminar_registros.php` |
| Edición directa de una celda de la tabla (guía: `EDICION_TABLA.md`) | `public/guardar_celda.php` + JS «Edición directa en la celda» en `panel.php` |
| Exportaciones | `public/exportar.php` |
| Importación CSV/XLSX/XLS (guía: `IMPORTACION.md`) | `public/importar.php`, `src/importar.php`, `src/importar_lectores.php` |
| Administración | `public/administracion/{campos,correo,copias}.php`, `public/administracion/usuarios/*.php` |
| Cron de correos y de la copia semanal | `bin/reintentar_correos.php` |
| Copia de seguridad por email (guía: `COPIAS.md`) | `src/copias.php`, `src/copias_excel.php`, `public/administracion/copias.php` |
| Esquema y seed | `database/esquema.sql`, `database/seed.sql` |

## Flujo de la tarjeta (importante)

1. En la tabla, clic en el ID, en una celda no editable o en el botón **Abrir tarjeta** (un clic en una celda editable la edita) → `panel.php` hace `fetch('/registro.php?id=N&modal=1&volver=<query>')` e inyecta el HTML en `#modal-body`.
2. **Guardar** envía el form `#form-registro` (POST normal) a `/guardar_registro.php` → valida CSRF → `registro_guardar_cambios()` → flash → redirige a `/panel.php?<volver>&abrir=N`.
3. `panel.php` lee `abrir` y reabre la tarjeta automáticamente.
4. **Comentar** → POST a `/agregar_comentario.php` → guarda en `comentarios` → encola un email para cada usuario activo → redirige igual que guardar.
5. **Eliminar** (solo admin) → `eliminarRegistro(id)` hace `fetch` POST a `/eliminar_registro.php` con `X-Requested-With: fetch`; el endpoint responde JSON `{ok, msg}`.
6. Si guardar falla, `registro_borrador_guardar()` deja los valores en la sesión y la tarjeta los recupera una sola vez. Los cambios sin guardar se controlan en `views/tarjeta_guardia.php` (modal y página completa).
7. **Cerrar** → `cerrarTarjeta()` oculta el modal y recarga el panel sin `abrir` (para reflejar cambios en la tabla).

## Cómo probar localmente (Windows, sin instalar nada)

En esta máquina hay un PHP 8.4 portable y un MariaDB 11.4 portable en `C:\Users\Hp-Fadua\AppData\Local\Temp\opencode\`:

```powershell
$php = 'C:\Users\Hp-Fadua\AppData\Local\Temp\opencode\php\php.exe'
$maria = 'C:\Users\Hp-Fadua\AppData\Local\Temp\opencode\mariadb\mariadb-11.4.9-winx64'
# Lint de todos los PHP:
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & $php -l $_.FullName }
# Base de datos (si no está corriendo):
& "$maria\bin\mariadb-install-db.exe" --datadir="$maria\data" --auth-root-authentication-method=normal
& "$maria\bin\mariadbd.exe" --datadir="$maria\data" --port=3307 --bind-address=127.0.0.1 --console   # en otra terminal
# Importar (crear antes la base adjudicados):
& "$maria\bin\mariadb.exe" -h 127.0.0.1 -P 3307 -u root -e "CREATE DATABASE IF NOT EXISTS adjudicados CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
Get-Content database\esquema.sql, database\seed.sql | & "$maria\bin\mariadb.exe" -h 127.0.0.1 -P 3307 -u root adjudicados
# Servidor local:
& $php -S 127.0.0.1:8000 -t public
```

`config/config.local.php` de prueba apunta a `127.0.0.1:3307`, base `adjudicados`, usuario `root`, sin contraseña, y `app.base_url = http://127.0.0.1:8000`.

Smoke test mínimo después de cambiar algo: login admin → crear registro → guardar campos de ambos grupos → verificar historial con la frase legible → comentar (ver que se encolan N correos iguales a usuarios activos, sin Cc) → exportar CSV → exportar SQL → login espectador y confirmar que no edita → admin crea campo nuevo, lo completa y lo elimina.

## Convenciones de código

- PHP en español para nombres de funciones/variables (`registro_guardar_cambios`, `$filtros`, `$u`), comentarios breves en español.
- Sin Composer, sin `node_modules`, sin paso de build. Tailwind se carga por CDN en `views/header.php`; las clases nuevas se escriben directamente en el HTML.
- Los archivos de `public/` hacen `require_once __DIR__ . '/../src/bootstrap.php'` (o `../../src/` en subcarpetas), luego `require_auth()` (y `require_role([...])` si corresponde).
- Mensajes de UI en español rioplatense (voseo: "Ingresá", "Guardá", "Elegí").
- Fechas visibles en `dd/mm/aaaa` con `fmt_date()`; en el historial, `evento_fecha_larga()` produce `el 29/12/26 a hs 10:30 Hs.`.

## Subagentes disponibles

En `.opencode/agents/` hay definiciones para OpenCode (formato V2 Markdown):

- `desarrollador` (primary): implementa features y corrige bugs en el repo.
- `revisor-codigo` (subagent, solo lectura): revisa cambios buscando bugs, problemas de seguridad (CSRF, XSS, SQLi, permisos) y regresiones.
- `qa-local` (subagent, sin edición): levanta PHP + MariaDB portables, corre lint y el smoke test; reporta fallas con pasos de reproducción.

Podés invocarlos desde OpenCode pidiendo, por ejemplo: "usá el subagente revisor-codigo para revisar los últimos cambios".

## Al terminar una tanda de cambios

1. `php -l` sobre todos los archivos PHP tocados.
2. Smoke test local de los flujos afectados (ver arriba).
3. Actualizar `NOVEDADES.md` si el cambio es visible para el usuario.
4. Actualizar la documentación que corresponda (`DECISIONES.md`, `DEPLOY.md`, `NOTIFICACIONES.md`, `README.md`).
5. No hacer commit de `config/config.local.php`, `storage/` ni archivos temporales.
