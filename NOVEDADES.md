# Novedades

Registro de cambios del sistema **Adjudicación y Contención · Fiat Fadua**. Se muestra dentro del sistema en **Novedades**.

## v1.0.0 · 29/12/2026

### Primera versión completa

- **Panel de registros** con vista **Tabla** (por defecto) y vista **Calendario** (mensual, con selector de cualquier campo de fecha; por defecto *Fecha de registro*).
- **Los 59 campos** del catálogo original en dos pestañas verticales dentro de la tarjeta: **Adjudicación** (1–23) y **Contención** (24–59), respetando las etiquetas, opciones y singularidades del catálogo (por ejemplo *Coodeudor*, *Fecha de envió*, *Restricción* como fecha).
- **Tarjeta del registro** en ventana modal: guardar cambios, eliminar (solo Administrador), **Historial de eventos** con el detalle legible de cada cambio y **Comentarios** en un único hilo por registro.
- **Historial de eventos** automático: cada alta y cada cambio de campo queda registrado con usuario, fecha, hora, valor anterior y valor nuevo (los campos vacíos se muestran como `(vacío)`; las etiquetas repetidas se distinguen con su número original, por ejemplo *Observaciones (N.º 48)*).
- **Comentarios**: cada comentario nuevo envía un email a **todos los usuarios activos**, uno por destinatario y sin copias, con asunto `[REG-000001] Nuevo comentario` y el hilo armado con `In-Reply-To` / `References`.
- **Roles y permisos**: Administrador, Editor de Adjudicación, Editor de Contención, Editor Global y Espectador. La edición de campos y los botones se ajustan al rol; los campos no permitidos se muestran en solo lectura.
- **Filtros**: búsqueda general, rango de *Fecha de registro*, filtro por cada campo de lista, combinación guardada como filtros favoritos (chips) y limpieza rápida.
- **Columnas configurables**: elegir columnas visibles, ordenarlas, fijarlas a la izquierda y restaurar las columnas por defecto; se guarda por usuario.
- **Exportaciones**: CSV con todos los campos del catálogo (respeta los filtros activos) y volcado MySQL de las tablas de registros (solo Administrador).
- **Usuarios**: registro público con confirmación de email y aprobación del Administrador; alta directa de usuarios activos por el Administrador; edición de datos, rol, estado y contraseña; aprobación y rechazo desde *Ver usuarios*.
- **Recuperación de contraseña** con enlace único por email (vence en 60 minutos y sirve una sola vez).
- **Administración de campos del panel**: renombrar y reordenar los 59 campos del sistema; agregar campos nuevos (texto, texto largo, número, fecha, teléfono, lista, casillas) sin tocar la estructura de la base, con eliminación segura y respaldo.
- **Correo · diagnóstico**: configuración SMTP desde el panel con contraseña cifrada en la base (AES-256-GCM), remitente, transporte, correo de prueba, últimos 30 envíos y reintento manual de pendientes.
- **Seguridad**: contraseñas con `password_hash` (bcrypt), sesiones PHP con cookies `HttpOnly`/`SameSite=Lax`, token CSRF por formulario, consultas preparadas PDO, `.htaccess` que restringe el acceso a `pdaadjcon.fadua.ar` (y `localhost`/`127.0.0.1` para desarrollo), fuerza HTTPS y bloquea carpetas internas y archivos ocultos.
- **Novedades**: esta pantalla, alimentada desde `NOVEDADES.md`.
