<?php
// Administración → Correo · diagnóstico: configuración SMTP (cifrada en la
// base), remitente, transporte, envío de prueba, últimos 30 correos y reintento
// de pendientes.
require_once __DIR__ . '/../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$u = current_user();
$titulo = 'Correo · diagnóstico';

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
        header('Location: /administracion/correo.php');
        exit;
    }
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'guardar_smtp') {
        $actual = smtp_config_leer($pdo) ?? [];
        $pass = (string)($_POST['pass'] ?? '');
        // Contraseña vacía = conservar la guardada.
        if ($pass === '') $pass = (string)($actual['pass'] ?? '');

        $mail_from = trim((string)($_POST['mail_from'] ?? ''));
        $mail_from_name = trim((string)($_POST['mail_from_name'] ?? ''));
        $transporte = (string)($_POST['mail_transport'] ?? '');
        if (!in_array($transporte, ['', 'smtp', 'mail'], true)) $transporte = '';

        $smtp = smtp_valores_normalizar([
            'host' => (string)($_POST['host'] ?? ''),
            'port' => (string)($_POST['port'] ?? ''),
            'encryption' => (string)($_POST['encryption'] ?? 'ssl'),
            'user' => (string)($_POST['user'] ?? ''),
            'pass' => $pass,
            'timeout' => (string)($_POST['timeout'] ?? '15'),
        ]);

        $errs = [];
        if (!filter_var($mail_from, FILTER_VALIDATE_EMAIL)) $errs[] = 'El email remitente no es válido.';
        if ($smtp['host'] === '') $errs[] = 'Ingresá el servidor SMTP (host).';
        if ($smtp['user'] === '') $errs[] = 'Ingresá el usuario SMTP.';
        if ($transporte !== 'mail' && $smtp['pass'] === '') $errs[] = 'Ingresá la contraseña SMTP.';

        if ($errs) {
            foreach ($errs as $e) flash_set($e, 'error');
            header('Location: /administracion/correo.php');
            exit;
        }
        if (!cifrado_disponible()) {
            flash_set('No se puede guardar: falta app.secret_key en config.local.php o la extensión openssl.', 'error');
            header('Location: /administracion/correo.php');
            exit;
        }
        try {
            if ($transporte !== 'mail') smtp_config_guardar($pdo, $smtp);
            ajuste_set($pdo, 'mail_from', $mail_from);
            ajuste_set($pdo, 'mail_from_name', $mail_from_name !== '' ? $mail_from_name : 'FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta');
            ajuste_set($pdo, 'mail_transport', $transporte);
            flash_set('Configuración de correo guardada. La contraseña SMTP quedó cifrada en la base.');
        } catch (Throwable $e) {
            flash_set('No se pudo guardar: ' . $e->getMessage(), 'error');
        }
        header('Location: /administracion/correo.php');
        exit;
    }

    if ($accion === 'borrar_smtp') {
        smtp_config_borrar($pdo);
        ajuste_borrar($pdo, 'mail_transport');
        flash_set('Configuración SMTP de la base eliminada. Se usará el respaldo de config.local.php / mail().');
        header('Location: /administracion/correo.php');
        exit;
    }

    if ($accion === 'probar') {
        $dest = trim((string)($_POST['test_email'] ?? ''));
        if (!filter_var($dest, FILTER_VALIDATE_EMAIL)) {
            flash_set('Ingresá un email de destino válido para la prueba.', 'error');
            header('Location: /administracion/correo.php');
            exit;
        }
        $cuerpo = correo_plantilla(
            'Correo de prueba',
            '<p>Este es un correo de prueba enviado desde <strong>Administración → Correo · diagnóstico</strong>.</p>'
            . '<p>Si lo estás leyendo, el envío funciona correctamente.</p>'
            . '<p style="font-size:13px;color:#9CA3AF;">Enviado el ' . e(fmt_datetime(date('Y-m-d H:i:s'))) . ' por ' . e((string)$u['nombre']) . '.</p>'
        );
        $t = mail_transporte();
        $ok = enviar_email($pdo, null, $dest, 'Prueba de envío · FADUA S.A.', $cuerpo, $t !== '' ? $t : null);
        if ($ok) {
            flash_set('Correo de prueba enviado a ' . $dest . '. Revisá la bandeja de entrada (y spam).');
        } else {
            $st = $pdo->prepare("SELECT ultimo_error FROM correos WHERE destinatario = ? AND asunto LIKE 'Prueba de envío%' ORDER BY id DESC LIMIT 1");
            $st->execute([$dest]);
            $err = (string)$st->fetchColumn();
            flash_set('No se pudo enviar el correo de prueba.' . ($err !== '' ? ' Detalle: ' . $err : ''), 'error');
        }
        header('Location: /administracion/correo.php');
        exit;
    }

    if ($accion === 'reintentar') {
        $st = $pdo->query("SELECT id FROM correos WHERE enviado_en IS NULL AND intentos < 10 ORDER BY id ASC LIMIT 20");
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        $enviados = 0;
        foreach ($ids as $cid) {
            if (enviar_correo_registrado($pdo, (int)$cid)) $enviados++;
        }
        flash_set('Pendientes procesados: ' . count($ids) . ' · enviados ahora: ' . $enviados . '.');
        header('Location: /administracion/correo.php');
        exit;
    }

    header('Location: /administracion/correo.php');
    exit;
}

$mc = mail_config();
$smtp = smtp_config_leer($pdo);
$aj = ajustes_leer($pdo);
$smtp_en_base = !empty($aj['smtp_config_cifrado']);
$cifrado_ok = cifrado_disponible();
$transporte_actual = mail_transporte();

$ultimos = $pdo->query("SELECT c.*, r.codigo AS registro_codigo FROM correos c LEFT JOIN registros r ON r.id = c.registro_id ORDER BY c.id DESC LIMIT 30")->fetchAll();
$pendientes = (int)$pdo->query("SELECT COUNT(*) FROM correos WHERE enviado_en IS NULL")->fetchColumn();

$form_smtp = [
    'host' => (string)($smtp['host'] ?? ''),
    'port' => (string)($smtp['port'] ?? 465),
    'encryption' => (string)($smtp['encryption'] ?? 'ssl'),
    'user' => (string)($smtp['user'] ?? ''),
    'timeout' => (string)($smtp['timeout'] ?? 15),
    'pass_configurada' => (string)($smtp['pass'] ?? '') !== '',
];

require __DIR__ . '/../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-8 md:px-6 md:py-10">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-6xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">Correo · diagnóstico</h1>
        <p class="mt-1 max-w-3xl text-sm text-white/50">Configuración del remitente y del servidor SMTP. La contraseña SMTP se guarda cifrada (AES-256-GCM) en la base; la clave está en <code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-[12px] text-acentoClaro">config/config.local.php</code>.</p>
      </div>
      <a href="/panel.php" class="cta-sec">Volver al panel</a>
    </div>

    <?php if (!$cifrado_ok): ?>
    <div class="mb-5 rounded-md border border-amber-400/40 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">
      No se puede cifrar la contraseña SMTP: falta <code class="font-mono">app.secret_key</code> en <code class="font-mono">config/config.local.php</code> o la extensión <code class="font-mono">openssl</code>. Hasta configurarla, solo funciona el respaldo de <code class="font-mono">config.local.php</code> o <code class="font-mono">mail()</code>.
    </div>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-[1.05fr_0.95fr]">
      <!-- Configuración SMTP -->
      <div class="glass p-5 md:p-6">
        <h2 class="text-base font-semibold">Configuración activa</h2>
        <dl class="mt-4 grid gap-x-6 gap-y-2 text-[13px] sm:grid-cols-[150px_1fr]">
          <dt class="text-white/45">Remitente</dt>
          <dd class="break-all text-white/85"><?= e((string)($mc['from'] ?? '')) ?> <span class="text-white/40">· <?= e((string)($mc['from_name'] ?? '')) ?></span></dd>
          <dt class="text-white/45">Transporte</dt>
          <dd class="text-white/85">
            <?php if ($transporte_actual === 'smtp'): ?>SMTP autenticado (obligatorio)
            <?php elseif ($transporte_actual === 'mail'): ?>mail() del hosting (obligatorio)
            <?php else: ?>Automático: intenta SMTP y, si falla, usa <code class="font-mono text-[12px]">mail()</code><?php endif; ?>
          </dd>
          <dt class="text-white/45">Origen del SMTP</dt>
          <dd class="text-white/85"><?= $smtp_en_base ? 'Base de datos (contraseña cifrada)' : ($smtp ? 'Respaldo de config.local.php' : 'Sin SMTP configurado') ?></dd>
          <?php if ($smtp): ?>
            <dt class="text-white/45">Servidor</dt>
            <dd class="break-all text-white/85"><?= e((string)$smtp['host']) ?> : <?= (int)$smtp['port'] ?> · <?= e(strtoupper((string)$smtp['encryption'])) ?></dd>
            <dt class="text-white/45">Usuario</dt>
            <dd class="break-all text-white/85"><?= e((string)$smtp['user']) ?></dd>
            <dt class="text-white/45">Contraseña</dt>
            <dd class="text-white/85"><?= ((string)$smtp['pass'] !== '') ? '•••••••• (guardada)' : '(vacía)' ?></dd>
          <?php endif; ?>
          <dt class="text-white/45">Dominios bloqueados</dt>
          <dd class="break-all text-white/60 text-[12px]"><?= e(implode(', ', mail_dominios_bloqueados())) ?></dd>
        </dl>

        <form method="post" action="/administracion/correo.php" class="mt-6 space-y-4 border-t border-white/10 pt-5">
          <?= csrf_campo() ?>
          <input type="hidden" name="accion" value="guardar_smtp">
          <h3 class="text-sm font-semibold text-white/80">Editar configuración</h3>
          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="etiqueta" for="ce-from">Email remitente</label>
              <input id="ce-from" name="mail_from" type="email" required class="campo" value="<?= e((string)($_POST['mail_from'] ?? ($mc['from'] ?? ''))) ?>" placeholder="no-responder@pdaadjcon.fadua.ar">
            </div>
            <div>
              <label class="etiqueta" for="ce-from-name">Nombre remitente</label>
              <input id="ce-from-name" name="mail_from_name" type="text" maxlength="120" class="campo" value="<?= e((string)($_POST['mail_from_name'] ?? ($mc['from_name'] ?? ''))) ?>">
            </div>
          </div>
          <div>
            <label class="etiqueta" for="ce-transporte">Transporte de envío</label>
            <select id="ce-transporte" name="mail_transport" class="campo">
              <option value=""<?= $transporte_actual === '' ? ' selected' : '' ?>>Automático (SMTP y, si falla, mail())</option>
              <option value="smtp"<?= $transporte_actual === 'smtp' ? ' selected' : '' ?>>Solo SMTP autenticado</option>
              <option value="mail"<?= $transporte_actual === 'mail' ? ' selected' : '' ?>>Solo mail() del hosting</option>
            </select>
          </div>
          <div class="grid gap-4 sm:grid-cols-[1fr_110px_130px]">
            <div>
              <label class="etiqueta" for="ce-host">Servidor SMTP (host)</label>
              <input id="ce-host" name="host" type="text" class="campo" value="<?= e($form_smtp['host']) ?>" placeholder="smtp.hostinger.com" autocomplete="off">
            </div>
            <div>
              <label class="etiqueta" for="ce-port">Puerto</label>
              <input id="ce-port" name="port" type="number" min="1" max="65535" class="campo" value="<?= e($form_smtp['port']) ?>">
            </div>
            <div>
              <label class="etiqueta" for="ce-enc">Cifrado</label>
              <select id="ce-enc" name="encryption" class="campo">
                <?php foreach (['ssl' => 'SSL', 'tls' => 'TLS', 'none' => 'Ninguno'] as $k => $lbl): ?>
                  <option value="<?= e($k) ?>"<?= $form_smtp['encryption'] === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="etiqueta" for="ce-user">Usuario SMTP</label>
              <input id="ce-user" name="user" type="text" class="campo" value="<?= e($form_smtp['user']) ?>" placeholder="no-responder@pdaadjcon.fadua.ar" autocomplete="off">
            </div>
            <div>
              <label class="etiqueta" for="ce-pass">Contraseña SMTP</label>
              <input id="ce-pass" name="pass" type="password" class="campo" value="" placeholder="<?= $form_smtp['pass_configurada'] ? 'Dejar vacía para conservar la actual' : 'Contraseña de la casilla' ?>" autocomplete="new-password">
            </div>
          </div>
          <div class="max-w-[160px]">
            <label class="etiqueta" for="ce-timeout">Timeout (segundos)</label>
            <input id="ce-timeout" name="timeout" type="number" min="5" max="60" class="campo" value="<?= e($form_smtp['timeout']) ?>">
          </div>
          <div class="flex flex-wrap items-center gap-2 pt-1">
            <button type="submit" class="cta py-2.5 text-[13px]">Guardar configuración</button>
          </div>
        </form>

        <?php if ($smtp_en_base): ?>
        <form method="post" action="/administracion/correo.php" class="mt-3" onsubmit="return confirm('¿Quitar la configuración SMTP guardada en la base? Se usará el respaldo de config.local.php o mail().');">
          <?= csrf_campo() ?>
          <input type="hidden" name="accion" value="borrar_smtp">
          <button type="submit" class="mini-btn border-rose-500/30 text-rose-300 hover:border-rose-400 hover:text-rose-200">Quitar SMTP de la base</button>
        </form>
        <?php endif; ?>
      </div>

      <!-- Prueba y acciones -->
      <div class="space-y-6">
        <div class="glass p-5 md:p-6">
          <h2 class="text-base font-semibold">Enviar correo de prueba</h2>
          <p class="mt-1 text-xs text-white/45">Se envía ahora mismo usando la configuración activa y queda registrado en la tabla <code class="font-mono">correos</code>.</p>
          <form method="post" action="/administracion/correo.php" class="mt-4 flex flex-wrap items-end gap-2">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="probar">
            <div class="min-w-[200px] flex-1">
              <label class="etiqueta" for="ce-test">Destinatario de la prueba</label>
              <input id="ce-test" name="test_email" type="email" required class="campo" value="<?= e((string)$u['email']) ?>">
            </div>
            <button type="submit" class="cta-sec h-[46px] px-5">Enviar prueba</button>
          </form>
        </div>

        <div class="glass p-5 md:p-6">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base font-semibold">Correos pendientes</h2>
              <p class="mt-1 text-xs text-white/45"><?= $pendientes ?> correo<?= $pendientes === 1 ? '' : 's' ?> en cola sin enviar. El cron de Hostinger reintenta cada 10 minutos con <code class="font-mono">bin/reintentar_correos.php</code>.</p>
            </div>
            <form method="post" action="/administracion/correo.php">
              <?= csrf_campo() ?>
              <input type="hidden" name="accion" value="reintentar">
              <button type="submit" class="cta-sec px-4 py-2 text-[13px]"<?= $pendientes === 0 ? ' disabled style="opacity:.4;cursor:not-allowed"' : '' ?>>Reintentar pendientes ahora</button>
            </form>
          </div>
        </div>

        <div class="ayuda text-xs leading-relaxed">
          <strong class="text-white/80">Diagnóstico rápido:</strong> si la prueba falla, mirá la columna <em>Error</em> en la tabla de abajo. Los errores típicos son credenciales SMTP incorrectas, puerto/cifrado equivocados (SSL 465 o TLS 587) o que el dominio del remitente no coincida con la casilla autenticada. Cada envío queda registrado con sus intentos.
        </div>
      </div>
    </div>

    <!-- Últimos 30 correos -->
    <div class="glass mt-6 overflow-hidden">
      <div class="flex items-center justify-between border-b border-white/10 px-5 py-4">
        <h2 class="text-base font-semibold">Últimos 30 correos</h2>
        <span class="text-xs text-white/40">Se muestran los más recientes primero</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left text-[12px]">
          <thead class="bg-white/[0.03] text-[11px] uppercase tracking-wide text-white/45">
            <tr>
              <th class="px-4 py-2.5 font-medium">#</th>
              <th class="px-3 py-2.5 font-medium">Fecha</th>
              <th class="px-3 py-2.5 font-medium">Destinatario</th>
              <th class="px-3 py-2.5 font-medium">Asunto</th>
              <th class="px-3 py-2.5 font-medium">Registro</th>
              <th class="px-3 py-2.5 font-medium">Estado</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$ultimos): ?>
              <tr><td colspan="6" class="px-4 py-8 text-center text-white/40">Todavía no hay correos registrados.</td></tr>
            <?php endif; ?>
            <?php foreach ($ultimos as $c): $enviado = $c['enviado_en'] !== null; ?>
            <tr class="border-t border-white/5 align-top">
              <td class="px-4 py-2.5 text-white/35"><?= (int)$c['id'] ?></td>
              <td class="whitespace-nowrap px-3 py-2.5 text-white/60"><?= e(fmt_datetime((string)$c['creado_en'])) ?></td>
              <td class="max-w-[200px] break-all px-3 py-2.5 text-white/80"><?= e((string)$c['destinatario']) ?></td>
              <td class="max-w-[300px] px-3 py-2.5 text-white/70"><?= e((string)$c['asunto']) ?></td>
              <td class="whitespace-nowrap px-3 py-2.5 text-white/55">
                <?php if (!empty($c['registro_id'])): ?>
                  <a href="/panel.php?abrir=<?= (int)$c['registro_id'] ?>" class="text-acento/85 underline-offset-2 hover:underline"><?= e((string)($c['registro_codigo'] ?? ('#' . $c['registro_id']))) ?></a>
                <?php else: ?><span class="text-white/25">—</span><?php endif; ?>
              </td>
              <td class="px-3 py-2.5">
                <?php if ($enviado): ?>
                  <span class="rounded-full border border-emerald-400/30 bg-emerald-400/10 px-2 py-0.5 text-[11px] text-emerald-300">Enviado <?= e(fmt_datetime((string)$c['enviado_en'])) ?></span>
                <?php else: ?>
                  <span class="rounded-full border border-amber-400/30 bg-amber-400/10 px-2 py-0.5 text-[11px] text-amber-200">Pendiente · <?= (int)$c['intentos'] ?> intento<?= (int)$c['intentos'] === 1 ? '' : 's' ?></span>
                  <?php if (!empty($c['ultimo_error'])): ?><div class="mt-1 max-w-[280px] break-words text-[11px] text-rose-300"><?= e((string)$c['ultimo_error']) ?></div><?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../../views/footer.php'; ?>
