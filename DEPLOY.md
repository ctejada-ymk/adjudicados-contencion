# DEPLOY — Hostinger · `https://pdaadjcon.fadua.ar/`

Guía paso a paso para publicar el sistema y verificarlo. El repositorio remoto es `https://github.com/ctejada-ymk/adjudicados-contencion` (rama `main`).

## 0. Antes de empezar

- Tener acceso a **hPanel** de Hostinger (dominio `fadua.ar`) y al repositorio de GitHub.
- Elegir/crear la base de datos MySQL en hPanel (**Bases de datos → MySQL**). Anotar: nombre de la base, usuario, contraseña y host (en Hostinger suele ser `localhost`). Los nombres suelen tener prefijo `uXXXXXXXX_`.
- Tener generada una clave aleatoria para `app.secret_key`:
  ```bash
  php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
  ```

## 1. Subdominio `pdaadjcon.fadua.ar`

1. En hPanel → **Dominios → Subdominios**, crear `pdaadjcon` bajo `fadua.ar`.
2. Verificar que el DNS del subdominio apunte al hosting (registro A o CNAME que indique hPanel) y que el certificado SSL quede activo (Let's Encrypt / SSL de Hostinger). El `.htaccess` fuerza HTTPS.
3. La aplicación sólo responde en `pdaadjcon.fadua.ar` (más `localhost`/`127.0.0.1` en desarrollo). Cualquier otro host recibe **403** por diseño.

## 2. Código en el hosting

### Opción A — Git en hPanel (recomendado)

1. En hPanel → **Avanzado → Git** (o "Acceso Git"), conectar el repositorio `https://github.com/ctejada-ymk/adjudicados-contencion`, rama `main`.
2. **Estructura de carpetas (importante):** el repositorio **no** tiene una carpeta `pdaadjcon/` en la raíz. Su raíz contiene directamente `.htaccess`, `public/`, `src/`, `config/`, `database/`, `views/`, `bin/` y la documentación. Por lo tanto:
   - El **source directory** debe ser `./` (la raíz del repo). No usar `pdaadjcon` como source directory: esa carpeta no existe en el repositorio y el deploy falla o queda anidado.
   - El contenido del repo debe quedar directamente en `public_html/pdaadjcon/` (la raíz pública del subdominio), por ejemplo:
     ```text
     public_html/
     └── pdaadjcon/                 ← raíz pública del subdominio
         ├── .htaccess              (plan B: redirige a public/ y bloquea carpetas internas)
         ├── public/
         │   ├── index.php
         │   └── ...
         ├── src/
         ├── config/
         │   └── config.local.php   (se crea a mano en el servidor)
         └── database/
     ```
   - **Evitar el desastre típico:** que el repo quede en `public_html/pdaadjcon/pdaadjcon/`. Si eso pasa, el sitio no responde (`/` da 403/500 y las URLs reales quedan bajo `/pdaadjcon/`), hay que corregir la carpeta destino en el deploy o mover el contenido un nivel arriba (conservando `config/config.local.php` si ya se creó) y volver a desplegar.
3. Configurar el **deploy automático** (webhook de GitHub) si está disponible, o hacer **Pull/Deploy** manual desde hPanel cada vez que se pushee a `main`.
4. **Document root del subdominio (recomendado):** en hPanel → **Dominios → Subdominios → editar** el subdominio, apuntar el document root a `public_html/pdaadjcon/public` (la carpeta `public` dentro del repo). Así `config/`, `src/` y `database/` quedan fuera del alcance web. Si el panel no permite cambiar el document root, usar la Opción B.

### Opción B — document root en la raíz del repo (plan B)

Si no se puede cambiar el document root a `public/`, dejar el document root en `public_html/pdaadjcon` (donde quedó el repo, **sin** una segunda carpeta `pdaadjcon/`). El `.htaccess` de la raíz reescribe todo hacia `public/` y bloquea `src/`, `config/`, `database/`, `views/`, `bin/` y `storage/`. No requiere cambios en el código.

### Diagnóstico rápido de la estructura desplegada

| URL probada | Si el deploy está bien (plan A con docroot en `public/`) | Si el deploy está bien (plan B con docroot en la raíz del repo) | Si el repo quedó anidado en `.../pdaadjcon/pdaadjcon/` |
| --- | --- | --- | --- |
| `/` | Redirige a `/ingresar.php` (o muestra login) | Redirige a `/ingresar.php` (vía `.htaccess`) | **403** (no hay índice en `.../pdaadjcon/`) |
| `/panel.php` | Redirige a `/ingresar.php` | Redirige a `/ingresar.php` | **404** |
| `/pdaadjcon/` | 404 | 404 | **500** (ejecuta el `public/index.php` anidado) |
| `/pdaadjcon/public/panel.php` | 404 | 404 | **500** |
| `/pdaadjcon/database/esquema.sql` | 404 | 404 | **403** (lo bloquea el `.htaccess` del repo anidado) |

### Opción C — Subida por FTP/Archivos

Alternativa si no se usa Git: subir el contenido del repo por **Administrador de archivos** o FTP respetando la misma estructura y aplicar la Opción A (document root a `public/`) o la Opción B.

> **Importante:** `config/config.local.php` no está en el repositorio (está en `.gitignore`). Hay que crearlo a mano en el servidor (ver paso 3). Tampoco viajan `storage/` ni archivos de entorno local.

## 3. Configuración local del servidor

Crear `config/config.local.php` en el servidor (Archivos → Administrador de archivos, o por SSH) tomando como base `config/config.example.php`:

```php
<?php
return [
    'db' => [
        'host'    => 'localhost',                  // el que indique hPanel
        'port'    => 3306,
        'name'    => 'uXXXXXXXX_adjudicados',
        'user'    => 'uXXXXXXXX_adjudicados',
        'pass'    => 'CONTRASEÑA_DE_LA_BASE',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'base_url'   => 'https://pdaadjcon.fadua.ar',
        'debug'      => false,
        'timezone'   => 'America/Argentina/Buenos_Aires',
        'secret_key' => 'LA_CLAVE_ALEATORIA_GENERADA_EN_EL_PASO_0',
    ],
    'mail' => [
        'from'      => '',   // opcional: respaldo si todavía no hay SMTP en la base
        'from_name' => '',
    ],
];
```

- `config.local.php` es el **único** archivo con secretos de infraestructura (base + clave de cifrado). No debe quedar accesible por web (el `.htaccess` bloquea `config/` en el plan B, y en la opción A está fuera del document root).
- Permisos sugeridos: `config.local.php` 600/640.

## 4. Base de datos

En hPanel → **Bases de datos → phpMyAdmin** (o por SSH con `mysql`), seleccionar la base y ejecutar en este orden:

1. `database/esquema.sql` — crea todas las tablas (incluye `SET FOREIGN_KEY_CHECKS = 0/1`).
2. `database/seed.sql` — carga los 2 usuarios iniciales y los 59 campos del catálogo.

Por SSH/CLI:

```bash
mysql -h localhost -u uXXXXXXXX_adjudicados -p uXXXXXXXX_adjudicados < database/esquema.sql
mysql -h localhost -u uXXXXXXXX_adjudicados -p uXXXXXXXX_adjudicados < database/seed.sql
```

- Si la base ya tenía tablas de una prueba, importar primero un `DROP TABLE` o crearla limpia.
- El esquema es compatible con MariaDB 10.6+ (Hostinger) y MySQL 8.

## 5. PHP

- Verificar en hPanel → **Avanzado → Configuración de PHP** que la versión sea **8.3 o superior** y que estén activas las extensiones `pdo_mysql`, `openssl`, `mbstring` (las estándar de Hostinger lo están).
- No hace falta Composer, Node ni build.

## 6. Correo (SMTP)

1. Crear una casilla o usar una existente, por ejemplo `no-responder@pdaadjcon.fadua.ar`, en hPanel → **Emails → Cuentas de correo**.
2. Ingresar al sistema como Administrador y abrir **Administración → Correo · diagnóstico**.
3. Completar:
   - **Email remitente**: `no-responder@pdaadjcon.fadua.ar`
   - **Nombre remitente**: `Adjudicación y Contención · Fiat Fadua`
   - **Transporte**: `Automático` (recomendado; intenta SMTP y cae a `mail()`) o `Solo SMTP autenticado`.
   - **Host**: `smtp.hostinger.com` · **Puerto**: `465` · **Cifrado**: `SSL` (o `587` / `TLS`).
   - **Usuario**: la casilla completa (`no-responder@pdaadjcon.fadua.ar`) · **Contraseña**: la de la casilla.
4. **Guardar configuración**. La contraseña queda cifrada en la base (AES-256-GCM con `app.secret_key`).
5. Escribir un destinatario en **Enviar correo de prueba** y confirmar que llega (revisar spam). Si falla, el error aparece en **Últimos 30 correos**.

Detalle del funcionamiento de correo en [NOTIFICACIONES.md](NOTIFICACIONES.md).

## 7. Cron de reintentos de correo

En hPanel → **Avanzado → Cron Jobs**, crear un cron cada 10 minutos:

```bash
php /home/uXXXXXXXX/domains/pdaadjcon.fadua.ar/public_html/bin/reintentar_correos.php 30
```

(Ajustar la ruta al directorio real donde quedó el repo; si el repo está en `.../pdaadjcon` y el document root apunta a `.../pdaadjcon/public`, la ruta del script es `.../pdaadjcon/bin/reintentar_correos.php`.)

El script sólo corre por CLI (si se pide por web devuelve 403). También se puede reintentar a mano desde **Correo · diagnóstico → Reintentar pendientes ahora**.

### Copia de seguridad semanal

La envía este mismo cron, sin crear otro. Se activa en **Administración → Copia de seguridad** con un email y una contraseña para el archivo. Guardá esa contraseña fuera del sistema: sin ella la copia no se puede abrir.

Para restaurar (reemplaza **todos** los datos actuales de esas tablas):

1. Abrir el ZIP con 7-Zip o WinRAR y extraer el `.sql` (el `.xlsx` es solo para consulta; el explorador de Windows no abre este cifrado).
2. En phpMyAdmin, elegir la base → **Importar** → el `.sql`.
3. Si se reinstaló en otro servidor con otra `app.secret_key`, volver a cargar la contraseña SMTP y la de la copia.

## 8. Primer ingreso y tareas inmediatas de seguridad

1. Entrar a `https://pdaadjcon.fadua.ar/` → redirige a `/ingresar.php`.
2. Ingresar con `ctejada@yuhmak.com` / `Admin1234!`.
3. **Cambiar la contraseña del Administrador ya mismo**: menú de usuario → **Editar mi cuenta**.
4. Ingresar con `ctejada@fadua.ar` / `Espectador1234!` y **cambiar también esa contraseña** (o eliminar/reemplazar esa cuenta si no se usa).
5. Revisar en **Ver usuarios** que no haya cuentas desconocidas y asignar los roles definitivos.
6. Configurar SMTP y enviar la prueba (paso 6).

> Las contraseñas iniciales están publicadas en el repositorio (que es público). Cambiarlas es obligatorio antes de cargar datos reales.

## 9. Verificación post-deploy

Con el navegador (o `curl`) comprobar:

| Prueba | Resultado esperado |
| --- | --- |
| `https://pdaadjcon.fadua.ar/` | Redirige a `/ingresar.php` (o a `/panel.php` si hay sesión) |
| `http://pdaadjcon.fadua.ar/` | Redirige a `https://` (301) |
| `https://pdaadjcon.fadua.ar/panel.php` sin sesión | Redirige a `/ingresar.php` |
| Login con Administrador | Abre el panel en vista Tabla, 12 columnas por defecto |
| **Nuevo registro** | Crea `REG-000001`, reabre la tarjeta, historial muestra "ha creado el registro…" |
| Editar un campo de cada pestaña y guardar | Flash de cambios, historial con la frase "ha cambiado el '…' de '…' a '…' el dd/mm/aa a hs HH:MM Hs." |
| Comentar | Aparece en el hilo; en **Correo · diagnóstico** hay un correo por cada usuario activo, sin Cc, asunto `[REG-000001] Nuevo comentario` |
| Vista Calendario | Muestra el registro en la fecha del campo elegido |
| Exportar CSV / Exportar MySQL | Descargas `.csv` (con `;` y BOM) y `.sql` |
| Login como Espectador | Campos en solo lectura, sin botón Guardar ni eliminar; puede comentar |
| `https://pdaadjcon.fadua.ar/config/config.local.php` | 404/403 (nunca mostrar la configuración) |
| Host distinto (IP, dominio de preview) | 403 |
| `php bin/reintentar_correos.php 10` por SSH/cron | Imprime "Pendientes procesados: N \| enviados: M" |

## 10. Actualizaciones

1. Desarrollar y probar en local (`php -l` + smoke test).
2. Actualizar `NOVEDADES.md` con los cambios visibles.
3. `git push origin main`.
4. En Hostinger: si el deploy automático no se disparó, hPanel → **Git → Pull/Deploy** manual (o subir los archivos por FTP).
5. Si hubo cambios de esquema, aplicar el SQL correspondiente en phpMyAdmin (los cambios de datos normales no requieren migración porque los campos nuevos se manejan desde Administración).
6. Verificar la app y la pantalla **Novedades**.

## 11. Ante problemas

- **Error 500**: revisar logs de PHP en hPanel (Avanzado → Registros de errores) y temporalmente `'debug' => true` en `config.local.php` (volver a `false` enseguida). Causas típicas: `config.local.php` ausente o con credenciales incorrectas, versión de PHP < 8.3, extensión `pdo_mysql` inactiva.
- **403 en el dominio correcto**: confirmar que el `Host` sea `pdaadjcon.fadua.ar` y que el `.htaccess` correcto esté activo (Apache con `mod_rewrite` y `AllowOverride All`; en Hostinger es el default). Si el document root apunta a `public/`, el `.htaccess` raíz no aplica; si apunta a la raíz del repo, aplica el raíz.
- **CSS/estilos raros**: verificar acceso a `cdn.tailwindcss.com` y `fonts.googleapis.com` desde el navegador (el diseño depende de CDN).
- **No llegan emails**: ver **Correo · diagnóstico** (últimos 30, error e intentos), probar cambio entre `Automático`, `Solo SMTP` y `Solo mail()`, y revisar que el remitente coincida con la casilla autenticada.
- **Vistas con `?vista=calendario` o `?abrir=N`**: si algún proxy no permite query strings largas, los filtros se conservan dentro de los 3000 caracteres que permite `panel_query_sanitizar()`.
