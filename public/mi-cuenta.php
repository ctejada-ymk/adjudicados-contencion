<?php
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();
$titulo = 'Modificar mis datos';
$errors = [];
$msg = '';

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$u['id']]);
$target = $stmt->fetch();
if (!$target) { http_response_code(404); echo 'Usuario no encontrado.'; exit; }

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } else {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) $errors[] = 'El nombre debe tener entre 3 y 100 caracteres.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';
        if ($telefono !== '' && !preg_match('/^[0-9+()\-\s]{6,20}$/', $telefono)) $errors[] = 'Teléfono inválido.';
        if ($password !== '' || $password2 !== '') {
            if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                $errors[] = 'La contraseña debe tener mínimo 8 caracteres, al menos una letra y un número.';
            }
            if ($password !== $password2) $errors[] = 'Las contraseñas no coinciden.';
        }

        if (empty($errors) && strcasecmp($email, (string)$target['email']) !== 0) {
            $chk = $pdo->prepare("SELECT 1 FROM usuarios WHERE email = ? AND id <> ?");
            $chk->execute([$email, $u['id']]);
            if ($chk->fetchColumn()) $errors[] = 'Ya existe una cuenta con ese email.';
        }

        if (empty($errors)) {
            try {
                if ($password !== '') {
                    $pdo->prepare("UPDATE usuarios SET nombre = ?, email = ?, telefono = ?, password_hash = ? WHERE id = ?")
                        ->execute([$nombre, $email, $telefono, password_hash($password, PASSWORD_DEFAULT), $u['id']]);
                } else {
                    $pdo->prepare("UPDATE usuarios SET nombre = ?, email = ?, telefono = ? WHERE id = ?")
                        ->execute([$nombre, $email, $telefono, $u['id']]);
                }
                // Mantener la sesión sincronizada.
                $_SESSION['user']['nombre'] = $nombre;
                $_SESSION['user']['email'] = $email;
                $msg = 'Datos actualizados.';
                $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
                $stmt->execute([$u['id']]);
                $target = $stmt->fetch();
            } catch (Throwable $e) {
                $errors[] = 'No se pudieron guardar los cambios.';
            }
        }
    }
}

require __DIR__ . '/../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-6 py-12 md:py-16">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-lg">
    <div class="glass p-7 md:p-8">
      <h2 class="mb-1 text-xl font-semibold tracking-tight">Modificar mis datos</h2>
      <p class="mb-6 text-sm text-white/55">Rol: <?= e(rol_label((string)$target['rol'])) ?> · Cuenta creada el <?= e(fmt_date((string)$target['creado_en'])) ?></p>

      <?php if ($msg !== ''): ?>
        <div class="mb-4 rounded-md border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200"><?= e($msg) ?></div>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div class="mb-4 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/mi-cuenta.php" class="space-y-4">
        <?= csrf_campo() ?>
        <div><label class="etiqueta" for="mc-nombre">Nombre completo</label><input id="mc-nombre" name="nombre" class="campo" required minlength="3" maxlength="100" value="<?= e($target['nombre']) ?>"></div>
        <div><label class="etiqueta" for="mc-email">Email</label><input id="mc-email" name="email" type="email" class="campo" required value="<?= e($target['email']) ?>"></div>
        <div><label class="etiqueta" for="mc-tel">Teléfono</label><input id="mc-tel" name="telefono" type="tel" maxlength="20" class="campo" value="<?= e((string)$target['telefono']) ?>"></div>
        <div class="grid gap-4 md:grid-cols-2">
          <div><label class="etiqueta" for="mc-pass">Nueva contraseña (opcional)</label><input id="mc-pass" name="password" type="password" class="campo" minlength="8" autocomplete="new-password"></div>
          <div><label class="etiqueta" for="mc-pass2">Repetir contraseña</label><input id="mc-pass2" name="password2" type="password" class="campo" minlength="8" autocomplete="new-password"></div>
        </div>
        <p class="text-xs text-white/40">Dejá la contraseña vacía para conservar la actual.</p>
        <div class="flex justify-end gap-3 pt-2">
          <a href="/panel.php" class="cta-sec">Volver al panel</a>
          <button class="cta" type="submit">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
