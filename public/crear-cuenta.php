<?php
require_once __DIR__ . '/../src/bootstrap.php';

if (is_logged_in()) {
    header('Location: /panel.php');
    exit;
}

$errors = [];
$ok_msg = '';

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } else {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) $errors[] = 'El nombre debe tener entre 3 y 100 caracteres.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';
        if ($telefono !== '' && !preg_match('/^[0-9+()\-\s]{6,20}$/', $telefono)) $errors[] = 'Teléfono inválido (solo números, +, guiones o paréntesis).';
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'La contraseña debe tener mínimo 8 caracteres, al menos una letra y un número.';
        }
        if ($password !== $password2) $errors[] = 'Las contraseñas no coinciden.';

        if (empty($errors)) {
            $chk = $pdo->prepare("SELECT 1 FROM usuarios WHERE email = ?");
            $chk->execute([$email]);
            if ($chk->fetchColumn()) $errors[] = 'Ya existe una cuenta con ese email.';
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // Las cuentas creadas por registro propio nacen como Espectador y
                // pendientes de confirmación + aprobación del Administrador.
                $ins = $pdo->prepare("INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, estado_cuenta) VALUES (?,?,?,?, 'espectador', 'pendiente_confirmacion')");
                $ins->execute([$nombre, $email, $telefono, $hash]);
                $usuario_id = (int)$pdo->lastInsertId();

                $token = bin2hex(random_bytes(32));
                $expira = date('Y-m-d H:i:s', time() + 24 * 3600);
                $pdo->prepare("INSERT INTO tokens_usuario (usuario_id, tipo, token_hash, expira_en) VALUES (?, 'confirmacion', ?, ?)")
                    ->execute([$usuario_id, hash('sha256', $token), $expira]);

                $pdo->commit();

                $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
                $enlace = $base . '/confirmar-cuenta.php?token=' . urlencode($token);
                $asunto = 'Confirmá tu cuenta · FADUA S.A.';
                $cuerpo = correo_plantilla(
                    'Confirmá tu cuenta',
                    '<p>Hola ' . e($nombre) . ',</p>'
                    . '<p>Para confirmar tu dirección de email hacé clic en el siguiente enlace (vence en 24 horas):</p>'
                    . '<p><a href="' . e($enlace) . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Confirmar mi cuenta</a></p>'
                    . '<p style="font-size:13px;color:#9CA3AF;">Si el botón no funciona, copiá y pegá este enlace en tu navegador:<br>' . e($enlace) . '</p>'
                    . '<p style="font-size:13px;color:#9CA3AF;">Después de confirmar, el Administrador revisará tu solicitud y te avisaremos cuando la cuenta quede activa.</p>'
                );
                enviar_email_diferido($pdo, null, $email, $asunto, $cuerpo);

                $ok_msg = 'Te enviamos un email para confirmar tu dirección. Revisá tu bandeja de entrada (y spam).';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Error al crear la cuenta: ' . $e->getMessage();
            }
        }
    }
}

$titulo = 'Crear cuenta';
$ocultar_cta_header = true;
require __DIR__ . '/../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-gradient-to-br from-carbon via-[#111113] to-carbon px-6 py-16 md:py-24">
  <div class="orbe -left-24 top-10 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto max-w-xl px-0 pt-10">
    <div class="glass p-8 md:p-10">
      <p class="mb-1 text-[10px] font-semibold uppercase leading-relaxed tracking-[.14em] text-acentoClaro">Registos de Adjudicados y Contención - Plan de Ahorro Salta</p>
      <h2 class="mb-2 text-2xl font-semibold tracking-tight">Crear cuenta de usuario</h2>
      <p class="mb-6 text-sm text-white/55">Completá tus datos. Te enviaremos un email para confirmar tu dirección y luego el Administrador aprobará tu cuenta.</p>

      <?php if ($ok_msg): ?>
        <div class="mensaje rounded-md border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">
          <?= e($ok_msg) ?>
          <div class="mt-4"><a href="/ingresar.php" class="cta-sec px-4 py-2 text-sm">Volver a iniciar sesión</a></div>
        </div>
      <?php endif; ?>

      <?php if ($errors): ?>
        <div class="mensaje mb-5 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (!$ok_msg): ?>
      <form method="post" action="/crear-cuenta.php" class="space-y-5">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <div>
          <label for="cc-nombre" class="etiqueta">Nombre completo</label>
          <input id="cc-nombre" name="nombre" class="campo" required minlength="3" maxlength="100" value="<?= e($_POST['nombre'] ?? '') ?>">
        </div>
        <div>
          <label for="cc-email" class="etiqueta">Email</label>
          <input id="cc-email" name="email" type="email" class="campo" required value="<?= e($_POST['email'] ?? '') ?>">
        </div>
        <div>
          <label for="cc-telefono" class="etiqueta">Teléfono (opcional)</label>
          <input id="cc-telefono" name="telefono" type="tel" maxlength="20" class="campo" value="<?= e($_POST['telefono'] ?? '') ?>">
        </div>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label for="cc-pass" class="etiqueta">Contraseña</label>
            <input id="cc-pass" name="password" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
          <div>
            <label for="cc-pass2" class="etiqueta">Repetir contraseña</label>
            <input id="cc-pass2" name="password2" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
        </div>
        <p class="text-xs text-white/40">Mínimo 8 caracteres, al menos una letra y un número.</p>
        <button class="cta w-full" type="submit">Crear cuenta</button>
      </form>
      <p class="mt-5 text-center text-sm text-white/55">¿Ya tenés cuenta? <a href="/ingresar.php" class="text-acento underline-offset-4 hover:underline">Iniciá sesión</a></p>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
