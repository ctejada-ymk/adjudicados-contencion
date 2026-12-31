# Copias de seguridad semanales

Guía para activar, probar, revisar y restaurar la copia que el sistema envía por email. El detalle técnico está en [DECISIONES.md](DECISIONES.md), sección 16.

## Qué hace

- Cada lunes, desde las 06:00 (hora argentina), envía un email con un ZIP adjunto.
- El ZIP está protegido con contraseña (AES-256) y trae dos archivos:

| Archivo | Para qué sirve | Contenido |
| --- | --- | --- |
| `copia_adjudicados_AAAA-MM-DD_HHMM.sql` | **Restaurar** el sistema | La base completa |
| `copia_adjudicados_AAAA-MM-DD_HHMM.xlsx` | **Consultar** los datos en Excel | Registros, Comentarios, Historial y Usuarios (sin contraseñas) |

- **La copia no queda guardada** en el servidor, en el sitio web ni en Git: solo existe como adjunto del email. Si se borra el correo, se pierde esa copia.

No están en la copia: el código del sistema (está en GitHub), `config/config.local.php` (credenciales de la base y `app.secret_key`), los correos enviados o pendientes y los enlaces de recuperación de cuenta.

## Activarla

Solo un Administrador puede hacerlo.

1. Configurar el correo en **Administración → Correo · diagnóstico** (ver [DEPLOY.md](DEPLOY.md), paso 6).
2. Entrar a **Administración → Copia de seguridad**.
3. Escribir el email que recibe la copia y una contraseña de 10 caracteres o más.
4. Tocar **Activar copia semanal** y después **Enviar una copia ahora** para comprobar que llega.
5. Revisar que no aparezca el aviso amarillo de la tarea programada. Si aparece, crearla como se indica abajo.

**Guardá la contraseña fuera del sistema.** Sin ella no se puede abrir ninguna copia. Si se cambia, la nueva vale solo para las copias siguientes: las anteriores se abren con la contraseña que tenían.

## Tarea programada en Hostinger

La copia la envía la misma tarea que reintenta los correos; no hace falta otra. En hPanel → **Avanzado → Cron Jobs**:

1. Marcar **Personalizado**.
2. Pegar el comando completo, con la ruta real (la pantalla **Copia de seguridad** la muestra cuando la tarea no está funcionando):

   ```bash
   /usr/bin/php /home/uXXXXXXXX/domains/fadua.ar/public_html/pdaadjcon/bin/reintentar_correos.php 30
   ```

3. Minuto `*/10` y todo lo demás en `*`.

Corre cada 10 minutos, pero envía **una sola copia por semana**. No hay que programarla como semanal, porque también se ocupa de los correos pendientes.

## Cuándo se envía

- En la primera ejecución de la tarea a partir del lunes a las 06:00.
- Si se activa y nunca se envió ninguna, sale en la próxima ejecución, sin esperar al lunes.
- **Enviar una copia ahora** no reemplaza a la del lunes siguiente.
- Si el envío falla, se reintenta cada una hora. El error se ve en la pantalla.

## Revisar que una copia esté bien

1. Abrir el ZIP con 7-Zip o WinRAR (el explorador de Windows no abre este cifrado).
2. Tiene que traer el `.sql` y el `.xlsx`.
3. La última línea del `.sql` tiene que ser `-- Fin de la copia`. Si falta, el archivo está cortado.
4. El Excel tiene que abrir con sus cuatro hojas y una cantidad de registros lógica (el email indica cuántos son).

La única prueba completa es restaurar el `.sql` en una base **de prueba**. Conviene hacerla cada dos o tres meses.

Al terminar, borrar los archivos extraídos y vaciar la papelera: fuera del ZIP no tienen contraseña y contienen datos de clientes. No subirlos al repositorio, que es público.

## Restaurar

> **Atención:** importar el `.sql` reemplaza todos los datos actuales por los de la copia. Lo cargado después de esa fecha se pierde, y los usuarios vuelven a la contraseña que tenían ese día.

1. Si la base actual todavía funciona, tocar antes **Enviar una copia ahora**, para poder volver atrás.
2. Extraer el `.sql` del ZIP.
3. En hPanel → **phpMyAdmin**, elegir la base de este sistema → **Importar** → el `.sql`.
4. Entrar al sistema y revisar el panel, algunos registros y los usuarios.
5. Si el sistema se reinstaló con otra `app.secret_key`, volver a cargar la contraseña SMTP y la de la copia: están cifradas con la clave anterior.

El Excel no sirve para restaurar.

## Problemas frecuentes

| Qué se ve | Causa | Solución |
| --- | --- | --- |
| Aviso amarillo en la pantalla | La tarea programada no corrió en las últimas 24 horas | Crear o corregir la tarea en Hostinger |
| `Permission denied` en el resultado de la tarea | El comando se ejecuta sin PHP adelante | Usar **Personalizado** con el comando completo, que empieza con `/usr/bin/php` |
| `No hay SMTP configurado…` | Falta la configuración de correo | Cargarla en **Correo · diagnóstico** |
| La pantalla dice que se envió, pero no llega | Filtro de spam o email mal escrito | Revisar spam y el email de destino |
| El correo avisa que no se incluyó el Excel | Falló o el ZIP superaba el tamaño máximo | El `.sql` está completo; revisar el motivo que indica el correo |
| `La copia pesa … MB y no entra en un email` | El ZIP supera los 17 MB aun sin el Excel | Usar las copias de Hostinger y revisar el método de envío |
| `No se pudo leer la contraseña de la copia` | Cambió `app.secret_key` | Volver a escribir la contraseña en la pantalla |

Estas copias complementan las de Hostinger; no las reemplazan.
