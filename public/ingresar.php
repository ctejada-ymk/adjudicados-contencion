<?php
require_once __DIR__ . '/../src/bootstrap.php';

if (is_logged_in()) {
    header('Location: /panel.php');
    exit;
}

$errors = [];
$email = '';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $res = attempt_login($pdo, $email, $password);
        if ($res['ok']) {
            header('Location: /panel.php');
            exit;
        }
        $errors[] = $res['message'];
    }
}

$titulo = 'Iniciar sesión';
$ocultar_cta_header = true;
require __DIR__ . '/../views/header.php';
?>
<section class="pantalla relative flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-b from-[#111113] via-carbon to-[#111113] px-6 py-16">
  <div class="orbe -top-20 right-0 h-96 w-96 bg-acento/10"></div>
  <div class="orbe -left-24 bottom-0 h-80 w-80 bg-acento/5" style="animation-delay:-4s"></div>
  <div class="relative w-full max-w-md">
    <div class="glass p-8 md:p-10">
      <p class="mb-1 text-[10px] font-semibold uppercase leading-relaxed tracking-[.14em] text-acentoClaro">Registos de Adjudicados y Contención - Plan de Ahorro Salta</p>
      <h1 class="mb-2 text-2xl font-semibold tracking-tight">FADUA S.A.</h1>
      <p class="mb-6 text-sm text-white/55">Ingresá con tu email y tu contraseña.</p>

      <?php if ($errors): ?>
        <div class="mensaje mb-5 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/ingresar.php" class="space-y-5">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <div>
          <label for="in-email" class="etiqueta">Email</label>
          <input id="in-email" name="email" type="email" class="campo" required autofocus autocomplete="username" value="<?= e($email) ?>">
        </div>
        <div>
          <label for="in-pass" class="etiqueta">Contraseña</label>
          <input id="in-pass" name="password" type="password" class="campo" required autocomplete="current-password">
        </div>
        <button type="submit" class="cta w-full">Ingresar</button>
      </form>

      <div class="mt-5 flex items-center justify-between gap-3 text-sm">
        <button class="text-acento/80 underline-offset-4 transition hover:text-acento hover:underline" data-olvide type="button">¿Olvidaste tu contraseña?</button>
        <a href="/crear-cuenta.php" class="font-medium text-white/80 underline-offset-4 transition hover:text-acento hover:underline">Crear cuenta</a>
      </div>

      <form action="/recuperar-password.php" method="get" hidden class="mt-6 space-y-4 border-t border-white/10 pt-6">
        <div>
          <label for="rc-email" class="etiqueta">Email de tu cuenta</label>
          <input id="rc-email" name="email" type="email" class="campo" required>
        </div>
        <button class="cta-sec w-full" type="submit">Enviar enlace de recuperación</button>
      </form>
    </div>
  </div>
</section>
<script>
  document.querySelector('[data-olvide]').addEventListener('click', () => {
    const f = document.querySelector('form[action="/recuperar-password.php"]');
    f.hidden = !f.hidden;
    if (!f.hidden) {
      const email = document.getElementById('in-email').value;
      const rc = f.querySelector('input');
      if (email) rc.value = email;
      rc.focus();
    }
  });
</script>
<?php require __DIR__ . '/../views/footer.php'; ?>
