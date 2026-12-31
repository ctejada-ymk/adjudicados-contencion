<?php
// Administración → Copia de seguridad: destino y contraseña de la copia semanal,
// estado del último envío y envío manual.
require_once __DIR__ . '/../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$titulo = 'Copia de seguridad';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
    } elseif ($accion === 'guardar') {
        $email = trim((string)($_POST['email'] ?? ''));
        $clave = (string)($_POST['clave'] ?? '');
        // Contraseña vacía = conservar la guardada.
        $nueva = $clave !== '';
        if (!$nueva) $clave = copia_config($pdo)['clave'];

        if (!email_envio_valido($email)) {
            flash_set('Ingresá un email de destino válido.', 'error');
        } elseif (mb_strlen($clave) < COPIA_CLAVE_MIN) {
            flash_set('La contraseña de la copia tiene que tener al menos ' . COPIA_CLAVE_MIN . ' caracteres.', 'error');
        } elseif (!cifrado_disponible()) {
            flash_set('No se puede guardar: falta app.secret_key en config.local.php o la extensión openssl.', 'error');
        } else {
            if ($nueva) ajuste_set($pdo, 'copia_clave_cifrada', cifrar_texto($clave));
            ajuste_set($pdo, 'copia_email', $email);
            ajuste_borrar($pdo, 'copia_error');
            flash_set('Copia semanal activada. Se envía a ' . $email . '.');
        }
    } elseif ($accion === 'enviar') {
        [$ok, $msg] = copia_enviar($pdo);
        flash_set($ok ? $msg : 'No se pudo enviar la copia. Detalle: ' . $msg, $ok ? 'ok' : 'error');
    } elseif ($accion === 'desactivar') {
        foreach (['copia_email', 'copia_clave_cifrada', 'copia_error'] as $k) ajuste_borrar($pdo, $k);
        flash_set('Copia semanal desactivada.');
    }
    header('Location: /administracion/copias.php');
    exit;
}

$cfg = copia_config($pdo);
$cron_ok = $cfg['cron'] !== '' && strtotime($cfg['cron']) > time() - 86400;

require __DIR__ . '/../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-8 md:px-6 md:py-10">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-3xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">Copia de seguridad</h1>
      </div>
      <a href="/panel.php" class="cta-sec">Volver al panel</a>
    </div>

    <?php if (!$cron_ok): ?>
    <div class="mb-5 rounded-md border border-amber-400/40 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">
      La tarea programada de Hostinger no se ejecutó en las últimas 24 horas<?= $cfg['cron'] === '' ? ' (todavía no hay ninguna ejecución registrada)' : '' ?>. Sin ella la copia <strong>no sale sola</strong>: creala en hPanel → Avanzado → Cron Jobs, cada 10 minutos, con este comando:
      <code class="mt-2 block break-all font-mono text-[12px] text-white/85">php <?= e(dirname(__DIR__, 2)) ?>/bin/reintentar_correos.php 30</code>
    </div>
    <?php endif; ?>

    <div class="glass p-5 md:p-6">
      <h2 class="text-base font-semibold">Estado</h2>
      <dl class="mt-4 grid gap-x-6 gap-y-2 text-[13px] sm:grid-cols-[170px_1fr]">
        <dt class="text-white/45">Copia semanal</dt>
        <dd class="break-all text-white/85"><?= $cfg['activa'] ? 'Activada · lunes a las 06:00 · ' . e($cfg['email']) : 'Desactivada' ?></dd>
        <dt class="text-white/45">Última copia enviada</dt>
        <dd class="text-white/85"><?= $cfg['ultima'] !== '' ? e(fmt_datetime($cfg['ultima'])) : 'Ninguna todavía' ?></dd>
        <dt class="text-white/45">Tarea programada</dt>
        <dd class="text-white/85"><?= $cfg['cron'] !== '' ? 'Última ejecución: ' . e(fmt_datetime($cfg['cron'])) : 'Sin ejecuciones registradas' ?></dd>
        <?php if ($cfg['error'] !== ''): ?>
        <dt class="text-white/45">Último error</dt>
        <dd class="break-words text-rose-300"><?= e($cfg['error']) ?> <span class="text-white/45">(<?= e(fmt_datetime($cfg['intento'])) ?>)</span></dd>
        <?php endif; ?>
      </dl>

      <form method="post" action="/administracion/copias.php" class="mt-6 space-y-4 border-t border-white/10 pt-5">
        <?= csrf_campo() ?>
        <input type="hidden" name="accion" value="guardar">
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="etiqueta" for="cp-email">Email que recibe la copia</label>
            <input id="cp-email" name="email" type="email" required maxlength="255" class="campo" value="<?= e($cfg['email'] !== '' ? $cfg['email'] : COPIA_EMAIL_DEFECTO) ?>">
          </div>
          <div>
            <label class="etiqueta" for="cp-clave">Contraseña del archivo</label>
            <input id="cp-clave" name="clave" type="password" minlength="<?= COPIA_CLAVE_MIN ?>" maxlength="100" class="campo" autocomplete="new-password"<?= $cfg['clave'] === '' ? ' required' : '' ?> placeholder="<?= $cfg['clave'] !== '' ? 'Dejar vacía para conservar la actual' : 'Mínimo ' . COPIA_CLAVE_MIN . ' caracteres' ?>">
          </div>
        </div>
        <button type="submit" class="cta py-2.5 text-[13px]"><?= $cfg['activa'] ? 'Guardar cambios' : 'Activar copia semanal' ?></button>
      </form>

      <?php if ($cfg['activa']): ?>
      <div class="mt-4 flex flex-wrap items-center gap-2">
        <form method="post" action="/administracion/copias.php">
          <?= csrf_campo() ?>
          <input type="hidden" name="accion" value="enviar">
          <button type="submit" class="cta-sec px-4 py-2 text-[13px]">Enviar una copia ahora</button>
        </form>
        <form method="post" action="/administracion/copias.php" onsubmit="return confirm('¿Desactivar la copia semanal? Dejarás de recibirla por email.');">
          <?= csrf_campo() ?>
          <input type="hidden" name="accion" value="desactivar">
          <button type="submit" class="mini-btn border-rose-500/30 text-rose-300 hover:border-rose-400 hover:text-rose-200">Desactivar</button>
        </form>
      </div>
      <?php endif; ?>
    </div>

    <div class="ayuda mt-6 text-xs leading-relaxed">
      <strong class="text-white/80">Guardá la contraseña fuera del sistema.</strong> Sin ella no se puede abrir ninguna copia. El ZIP se abre con 7-Zip o WinRAR y trae dos archivos: un <strong>Excel</strong> para consultar registros, comentarios, historial y usuarios, y un <strong>.sql</strong> con la base completa para restaurar el sistema. Solo viaja adjunto en el email: no queda guardado en el servidor.
    </div>
  </div>
</section>
<?php require __DIR__ . '/../../views/footer.php'; ?>
