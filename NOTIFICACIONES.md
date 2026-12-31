# NOTIFICACIONES — Emails del sistema

Todo el correo saliente del sistema pasa por `src/mail.php`. Ninguna página llama a `mail()` directamente: los mensajes se **registran en la tabla `correos`** y se envían en forma diferida o desde el cron de reintentos.

## 1. Tipos de email

| Evento | Destinatarios | Asunto | Disparador |
| --- | --- | --- | --- |
| Nuevo comentario en un registro | **Todos los usuarios activos** (`estado_cuenta = 'activa'`), uno por destinatario, sin Cc | `[REG-000001] Nuevo comentario` (fijo) | `public/agregar_comentario.php` → `enviar_email_por_destinatario_diferido()` |
| Confirmación de cuenta (registro público) | Email ingresado | `Confirmá tu cuenta · Adjudicación y Contención` | `public/crear-cuenta.php` |
| Cuenta pendiente de aprobación | Administradores activos | `Nueva cuenta pendiente de aprobación · Adjudicación y Contención` | `public/confirmar-cuenta.php` |
| Cuenta aprobada | Usuario | `Tu cuenta fue aprobada · Adjudicación y Contención` | `administracion/usuarios/index.php` (Aprobar) o `editar.php` (pasar a activa) |
| Cuenta rechazada | Usuario | `Solicitud de cuenta rechazada · Adjudicación y Contención` | `administracion/usuarios/index.php` (Rechazar) |
| Recuperación de contraseña | Usuario | `Recuperación de contraseña · Adjudicación y Contención` | `public/recuperar-password.php` |
| Cuenta creada por Administrador | Usuario nuevo | `Cuenta creada · Adjudicación y Contención` | `administracion/usuarios/nuevo.php` |
| Correo de prueba | Destinatario indicado | `Prueba de envío · Adjudicación y Contención` | `administracion/correo.php` (envío sincrónico) |

Los cuerpos usan `correo_plantilla($titulo, $contenido_html, $pie = '')`: HTML con cabecera roja `#EF4444`, tipografía de sistema y pie con la URL base.

## 2. Comentarios: reglas exactas

- **Destinatarios**: resultado de `usuarios_emails_activos($pdo)` (`SELECT email FROM usuarios WHERE estado_cuenta = 'activa'`). Incluye al autor del comentario (también recibe su propio aviso, igual que el resto del equipo).
- **Un correo por persona**: `enviar_email_por_destinatario_diferido()` recorre la lista, descarta direcciones inválidas o de dominios bloqueados (`email_envio_valido()`), deduplica comparando en minúsculas y encola un mensaje individual por destinatario. **No se usa Cc ni To múltiple**, así no se exponen direcciones.
- **Asunto fijo**: `'[' . $codigo . '] Nuevo comentario'`, por ejemplo `[REG-000001] Nuevo comentario`.
- **Cuerpo**: nombre del autor, nombre/código del registro, texto del comentario en un bloque con borde rojo, botón **Ver la tarjeta y responder** que apunta a `<base_url>/panel.php?abrir=<id>` y el enlace en texto.
- **Hilo**: `enviar_correo_registrado()` arma `In-Reply-To` y `References` con los `Message-ID` de los correos anteriores del mismo `registro_id` (hasta 25); el `Message-ID` propio tiene el formato `<REG-000001.<aleatorio>@dominio-del-remitente>`. Con el asunto constante, los clientes agrupan todos los avisos del registro en una sola conversación.
- **Anti-duplicado**: si el mismo usuario envía el mismo texto al mismo registro dentro de 15 segundos, `agregar_comentario.php` lo ignora con un mensaje flash y no envía nada.

## 3. Cola y envío diferido

1. `mail_registrar($pdo, $registro_id, $destinatario, $asunto, $cuerpo)` inserta la fila en `correos` con `enviado_en = NULL`, `intentos = 0`, `message_id` y devuelve el id. `$registro_id` es `NULL` en correos de cuentas, avisos de usuarios o pruebas.
2. `enviar_email_diferido(...)` registra el correo y lo agrega a `$GLOBALS['mail_cola']`; en el primer encolado registra `mail_procesar_cola()` como `register_shutdown_function`.
3. Al terminar la respuesta (después de enviar el HTML al navegador), `mail_procesar_cola()` cierra la sesión, llama a `fastcgi_finish_request()` si existe (o `ignore_user_abort(true)`), amplía el time limit y envía cada correo de la cola con `enviar_correo_registrado()`.
4. `enviar_email(...)` (sincrónico) registra y envía en el momento; se usa para el envío de prueba.

### Reserva contra envíos dobles

Antes de enviar, `enviar_correo_registrado()` hace un `UPDATE` condicional que marca `reservado_en = NOW()` sólo si el correo sigue pendiente y no fue reservado en los últimos 5 minutos. Si la cola y el cron se cruzan, el segundo no envía nada. Una reserva abandonada se puede retomar pasados 5 minutos.

### Reintentos y estados

- Éxito: `enviado_en = NOW()`, `ultimo_error = NULL`.
- Fallo: `intentos = intentos + 1`, se guarda el detalle en `ultimo_error` (máx. 500 caracteres) y `reservado_en` se libera. Un correo con envío fallido nunca se borra.
- La copia de seguridad semanal no pasa por la cola: sale con `enviar_email_adjunto()` (ver `DECISIONES.md`, punto 16).
- `bin/reintentar_correos.php [limite]` (CLI, default 20) toma los pendientes con `intentos < 10` y los vuelve a enviar. En Hostinger se programa por cron cada 10 minutos (ver [DEPLOY.md](DEPLOY.md)).
- **Correo · diagnóstico** muestra los últimos 30 correos con destinatario, asunto, registro, estado (`Enviado` o `Pendiente · N intentos` + error) y permite **Reintentar pendientes ahora** (procesa hasta 20).

## 4. Configuración activa

`mail_config()` se evalúa en cada envío:

1. Toma los valores de respaldo de `config.local.php → mail` (`from`, `from_name`, `transport`, `dominios_bloqueados`).
2. Si hay PDO, lee `configuracion_sistema` (`ajustes_leer`): `mail_from`, `mail_from_name`, `mail_transport` y, si existe, `smtp_config_cifrado` (tiene prioridad sobre el SMTP local).
3. Defaults: `from = no-responder@pdaadjcon.fadua.ar`, `from_name = Adjudicación y Contención · Fiat Fadua`, `transport = ''` (automático), dominios bloqueados `ejemplo.com`, `example.com`, `example.org`, `example.net`.

### SMTP cifrado en la base

- La contraseña SMTP se guarda dentro de `smtp_config_cifrado` con `smtp_config_guardar()` → `cifrar_texto()`: AES-256-GCM, formato `v1:` + base64(`nonce[12] . tag[16] . ciphertext`). La clave deriva de `app.secret_key` de `config.local.php` (`hash('sha256', clave, true)`).
- Si falta `secret_key`, `openssl` o la clave no coincide, `smtp_config_leer()` devuelve `null` y el envío no usa SMTP (cae al respaldo local/`mail()`); la página de correo muestra un aviso.
- Cambiar `secret_key` obliga a volver a cargar la contraseña SMTP desde **Correo · diagnóstico**.
- El campo contraseña del formulario se muestra vacío: dejarlo vacío conserva la contraseña guardada. **Quitar SMTP de la base** borra `smtp_config_cifrado` y `mail_transport`.

### Transportes

| `mail_transport` | Comportamiento |
| --- | --- |
| `''` (Automático) | Intenta SMTP si está configurado; si falla o no hay SMTP, usa `mail()` del hosting |
| `smtp` | Sólo SMTP autenticado por sockets; si falla, el correo queda pendiente para reintento |
| `mail` | Sólo `mail()` del hosting |

Detalle del cliente SMTP (`smtp_enviar()`): conexión `ssl://host:puerto` si `encryption = ssl` (típicamente 465) o conexión plana + `STARTTLS` si `encryption = tls` (típicamente 587); `AUTH LOGIN` con usuario y contraseña; `MAIL FROM`, `RCPT TO` único, `DATA` con cabeceras `From`, `To`, `Subject` (codificado UTF-8 si tiene acentos), `MIME-Version`, `Content-Type: text/html; charset=UTF-8`, `Message-ID`, `Date`, `In-Reply-To`/`References` cuando corresponde; si no hay TLS se agrega `X-Mailer`. Timeout configurable (5–60 s, por defecto 15, máximo 60).

## 5. Diagnóstico rápido

| Síntoma | Qué mirar |
| --- | --- |
| No llega ningún email | **Correo · diagnóstico**: ¿el correo figura como Pendiente? ¿qué dice `ultimo_error`? ¿el transporte es `mail` y el hosting bloquea `mail()`? |
| Falla autenticación SMTP | Usuario debe ser la casilla completa; probar SSL 465 y TLS 587; verificar que la contraseña guardada sea la actual (si se cambió en hPanel, hay que recargarla acá). |
| Error "Falta app.secret_key…" | Completar `app.secret_key` en `config.local.php` y volver a guardar el SMTP. |
| Llega a algunos pero a otros no | Revisar dominios bloqueados y que la cuenta del destinatario esté `activa`; los rechazos del servidor quedan en `ultimo_error`. |
| Los comentarios no se agrupan en un hilo | Verificar que el cliente respete `In-Reply-To`/`References` y que el remitente no cambie entre envíos (mismo dominio de `Message-ID`). |
| El autor no recibe su propio comentario | Es esperado que sí lo reciba (está incluido en los usuarios activos); si no llega, revisar su estado de cuenta y el diagnóstico. |
