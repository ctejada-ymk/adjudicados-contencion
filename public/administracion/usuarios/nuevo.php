<?php
// Administración → Crear usuario: el Administrador crea cuentas ya activas
// (a diferencia del registro público, que requiere confirmación + aprobación).
require_once __DIR__ . '/../../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$u = current_user();
$titulo = 'Crear usuario';
$errors = [];
$ok = false;

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } else {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $rol = (string)($_POST['rol'] ?? 'espectador');
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) $errors[] = 'El nombre debe tener entre 3 y 100 caracteres.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';
        if (!in_array($rol, ROLES_SISTEMA, true)) $errors[] = 'Rol inválido.';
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
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO usuarios (nombre, email, telefono, password_hash, rol, estado_cuenta)
                     VALUES (?,?,?,?,?, 'activa')"
                );
                $ins->execute([$nombre, $email, $telefono, password_hash($password, PASSWORD_DEFAULT), $rol]);

                $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
                $cuerpo = correo_plantilla(
                    'Tu cuenta fue creada',
                    '<p>Hola ' . e($nombre) . ',</p>'
                    . '<p>Un Administrador creó tu cuenta en <strong>FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta</strong> con el rol <strong>' . e(rol_label($rol)) . '</strong>. La cuenta ya está activa.</p>'
                    . '<p>Ingresá con tu email (<strong>' . e($email) . '</strong>) y la contraseña que te entregaron. Por seguridad, cambiala la primera vez desde <em>Editar mi cuenta</em>.</p>'
                    . '<p><a href="' . e($base . '/ingresar.php') . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Iniciar sesión</a></p>'
                );
                enviar_email_diferido($pdo, null, $email, 'Cuenta creada · FADUA S.A.', $cuerpo);
                flash_set('Usuario ' . $nombre . ' creado y activo. Se le envió un aviso por email.');
                header('Location: /administracion/usuarios/');
                exit;
            } catch (Throwable $e) {
                $errors[] = 'No se pudo crear el usuario: ' . $e->getMessage();
            }
        }
    }
}

$val = fn(string $k, string $def = '') => e((string)($_POST[$k] ?? $def));
require __DIR__ . '/../../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-10 md:px-6 md:py-14">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-2xl">
    <div class="glass p-6 md:p-9">
      <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
      <h1 class="mt-1 mb-2 text-2xl font-semibold tracking-tight">Crear usuario</h1>
      <p class="mb-6 text-sm text-white/55">La cuenta queda <strong class="text-white/80">activa</strong> al instante, sin confirmación de email ni aprobación. Se envía un aviso al usuario (sin contraseña).</p>

      <?php if ($errors): ?>
        <div class="mb-5 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/administracion/usuarios/nuevo.php" class="space-y-5">
        <?= csrf_campo() ?>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="nu-nombre">Nombre completo</label>
            <input id="nu-nombre" name="nombre" class="campo" required minlength="3" maxlength="100" value="<?= $val('nombre') ?>">
          </div>
          <div>
            <label class="etiqueta" for="nu-email">Email</label>
            <input id="nu-email" name="email" type="email" class="campo" required value="<?= $val('email') ?>">
          </div>
        </div>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="nu-tel">Teléfono (opcional)</label>
            <input id="nu-tel" name="telefono" type="tel" maxlength="20" class="campo" value="<?= $val('telefono') ?>">
          </div>
          <div>
            <label class="etiqueta" for="nu-rol">Rol</label>
            <select id="nu-rol" name="rol" class="campo" required>
              <?php foreach (ROLES_SISTEMA as $r): ?>
                <option value="<?= e($r) ?>"<?= (($_POST['rol'] ?? 'espectador') === $r) ? ' selected' : '' ?>><?= e(ROLES_LABEL[$r]) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div id="nu-rol-desc" class="ayuda text-xs leading-relaxed">
          <?php foreach (ROLES_SISTEMA as $r): ?>
            <div data-rol-desc="<?= e($r) ?>" class="<?= (($_POST['rol'] ?? 'espectador') === $r) ? '' : 'hidden' ?>"><strong class="text-white/80"><?= e(ROLES_LABEL[$r]) ?>:</strong> <?= e(ROLES_DESCRIPCION[$r] ?? '') ?></div>
          <?php endforeach; ?>
        </div>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="nu-pass">Contraseña</label>
            <input id="nu-pass" name="password" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
          <div>
            <label class="etiqueta" for="nu-pass2">Repetir contraseña</label>
            <input id="nu-pass2" name="password2" type="password" class="campo" required minlength="8" autocomplete="new-password">
          </div>
        </div>
        <p class="text-xs text-white/40">Mínimo 8 caracteres, al menos una letra y un número. Entregale la contraseña al usuario por un canal seguro.</p>
        <div class="flex flex-wrap justify-end gap-3 pt-2">
          <a href="/administracion/usuarios/" class="cta-sec">Volver a usuarios</a>
          <button type="submit" class="cta">Crear usuario</button>
        </div>
      </form>
    </div>
  </div>
</section>
<script>
(function () {
  const sel = document.getElementById('nu-rol');
  const descs = document.querySelectorAll('[data-rol-desc]');
  const sync = () => descs.forEach(d => d.classList.toggle('hidden', d.dataset.rolDesc !== sel.value));
  sel.addEventListener('change', sync); sync();
})();
</script>
<?php require __DIR__ . '/../../../views/footer.php'; ?>
