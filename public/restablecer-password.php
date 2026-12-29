<?php
require_once __DIR__ . '/../src/bootstrap.php';

if (is_logged_in()) { header('Location: /panel.php'); exit; }

$titulo = 'Restablecer contraseña';
$errors = [];
$msg = '';
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$token_valido = false;
$user_id = 0;

if ($token !== '') {
    $stmt = $pdo->prepare("SELECT * FROM tokens_usuario WHERE token_hash = ? AND tipo = 'recuperacion'");
    $stmt->execute([hash('sha256', $token)]);
    $tok = $stmt->fetch();
    if ($tok && $tok['usado_en'] === null && strtotime((string)$tok['expira_en']) >= time()) {
        $token_valido = true;
        $user_id = (int)$tok['usuario_id'];
    }
}

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token_valido) {
    if (!csrf_valido()) {
        $errors[] = 'Sesión inválida.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'La contraseña debe tener mínimo 8 caracteres, al menos una letra y un número.';
        }
        if ($password !== $password2) $errors[] = 'Las contraseñas no coinciden.';
        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE usuarios SET password_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user_id]);
                // Se invalidan todos los tokens de recuperación pendientes de ese usuario.
                $pdo->prepare("UPDATE tokens_usuario SET usado_en = NOW() WHERE usuario_id = ? AND tipo = 'recuperacion' AND usado_en IS NULL")
                    ->execute([$user_id]);
                $pdo->commit();
                $msg = 'Contraseña restablecida. Ya podés iniciar sesión.';
                $token_valido = false;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'No se pudo restablecer la contraseña. Intentá de nuevo.';
            }
        }
    }
}

$ocultar_cta_header = true;
require __DIR__ . '/../views/header.php';
?>
<section class="pantalla relative flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-b from-[#111113] via-carbon to-[#111113] px-6 py-16">
  <div class="orbe -top-20 right-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative w-full max-w-md">
    <div class="glass p-8 md:p-10">
      <h2 class="mb-2 text-2xl font-semibold tracking-tight">Restablecer contraseña</h2>
      <?php if ($msg !== ''): ?>
        <p class="mt-4 text-sm text-emerald-300"><?= e($msg) ?></p>
        <div class="mt-6"><a href="/ingresar.php" class="cta">Iniciar sesión</a></div>
      <?php elseif ($token === ''): ?>
        <p class="mt-4 text-sm text-rose-300">Enlace inválido.</p>
        <div class="mt-6"><a href="/recuperar-password.php" class="cta-sec">Pedir un enlace nuevo</a></div>
      <?php elseif (!$token_valido): ?>
        <p class="mt-4 text-sm text-rose-300">El enlace venció o ya fue utilizado.</p>
        <div class="mt-6"><a href="/recuperar-password.php" class="cta-sec">Pedir un enlace nuevo</a></div>
      <?php else: ?>
        <?php if ($errors): ?>
          <div class="mt-4 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
            <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <form method="post" action="/restablecer-password.php" class="mt-6 space-y-5">
          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <div>
            <label class="etiqueta">Nueva contraseña</label>
            <input name="password" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
          <div>
            <label class="etiqueta">Repetir contraseña</label>
            <input name="password2" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
          <p class="text-xs text-white/40">Mínimo 8 caracteres, al menos una letra y un número.</p>
          <button type="submit" class="cta w-full">Restablecer</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
