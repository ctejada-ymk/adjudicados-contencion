<?php
require_once __DIR__ . '/../src/bootstrap.php';

if (is_logged_in()) { header('Location: /panel.php'); exit; }

$titulo = 'Recuperar contraseña';
$errors = [];
$msg = '';

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

// Acepta POST del formulario o GET con email (enlace desde el login).
$email = strtolower(trim((string)($_POST['email'] ?? $_GET['email'] ?? '')));
$enviar = ($_SERVER['REQUEST_METHOD'] === 'POST') || (isset($_GET['email']) && $_GET['email'] !== '');

if ($enviar) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valido()) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email inválido.';
    } else {
        $stmt = $pdo->prepare("SELECT id, nombre, estado_cuenta FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && $user['estado_cuenta'] !== 'rechazada') {
            $token = bin2hex(random_bytes(32));
            $expira = date('Y-m-d H:i:s', time() + 60 * 60);
            $pdo->prepare("INSERT INTO tokens_usuario (usuario_id, tipo, token_hash, expira_en) VALUES (?, 'recuperacion', ?, ?)")
                ->execute([$user['id'], hash('sha256', $token), $expira]);

            $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
            $enlace = $base . '/restablecer-password.php?token=' . urlencode($token);
            $cuerpo = correo_plantilla(
                'Recuperá tu contraseña',
                '<p>Hola ' . e($user['nombre']) . ',</p>'
                . '<p>Recibimos un pedido para restablecer tu contraseña. Hacé clic en el botón (el enlace vence en 60 minutos y sirve una sola vez):</p>'
                . '<p><a href="' . e($enlace) . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Restablecer contraseña</a></p>'
                . '<p style="font-size:13px;color:#9CA3AF;">Si no pediste este cambio, ignorá este correo: tu contraseña actual sigue funcionando.</p>'
                . '<p style="font-size:13px;color:#9CA3AF;">Enlace directo:<br>' . e($enlace) . '</p>'
            );
            enviar_email_diferido($pdo, null, $email, 'Recuperación de contraseña · Adjudicación y Contención', $cuerpo);
        }
        // Respuesta genérica: no revela si el email existe.
        $msg = 'Si el email pertenece a una cuenta, te enviamos un enlace para restablecer la contraseña. El enlace vence en 60 minutos.';
    }
}

$ocultar_cta_header = true;
require __DIR__ . '/../views/header.php';
?>
<section class="pantalla relative flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-b from-[#111113] via-carbon to-[#111113] px-6 py-16">
  <div class="orbe -top-20 right-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative w-full max-w-md">
    <div class="glass p-8 md:p-10">
      <h2 class="mb-2 text-2xl font-semibold tracking-tight">Recuperar contraseña</h2>
      <p class="mb-6 text-sm text-white/55">Ingresá el email de tu cuenta y te enviaremos un enlace para restablecerla.</p>

      <?php if ($msg): ?>
        <div class="mensaje mb-5 rounded-md border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200"><?= e($msg) ?></div>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div class="mensaje mb-5 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/recuperar-password.php" class="space-y-5">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <div>
          <label for="rc-email" class="etiqueta">Email de tu cuenta</label>
          <input id="rc-email" name="email" type="email" class="campo" required value="<?= e($email) ?>">
        </div>
        <button type="submit" class="cta-sec w-full">Enviar enlace de recuperación</button>
      </form>
      <p class="mt-5 text-center text-sm text-white/55"><a href="/ingresar.php" class="text-acento underline-offset-4 hover:underline">Volver a iniciar sesión</a></p>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
