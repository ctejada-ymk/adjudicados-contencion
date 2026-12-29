<?php
// Administración → Editar usuario: datos, rol, estado de la cuenta, contraseña.
require_once __DIR__ . '/../../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$u = current_user();
$titulo = 'Editar usuario';
$errors = [];
$msg = '';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo 'ID inválido';
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$id]);
$target = $stmt->fetch();
if (!$target) {
    http_response_code(404);
    echo 'Usuario no encontrado';
    exit;
}

$estados_validos = ['activa', 'pendiente_aprobacion', 'pendiente_confirmacion', 'rechazada'];
$estados_label = [
    'activa' => 'Activa',
    'pendiente_aprobacion' => 'Pendiente de aprobación',
    'pendiente_confirmacion' => 'Pendiente de confirmar email',
    'rechazada' => 'Rechazada',
];

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        $errors[] = 'Sesión inválida. Recargá la página.';
    } else {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $rol = (string)($_POST['rol'] ?? '');
        $estado = (string)($_POST['estado_cuenta'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $es_self = $id === (int)$u['id'];

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) $errors[] = 'El nombre debe tener entre 3 y 100 caracteres.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';
        if ($telefono !== '' && !preg_match('/^[0-9+()\-\s]{6,20}$/', $telefono)) $errors[] = 'Teléfono inválido (solo números, +, guiones o paréntesis).';
        if (!in_array($rol, ROLES_SISTEMA, true)) $errors[] = 'Rol inválido.';
        if (!in_array($estado, $estados_validos, true)) $errors[] = 'Estado de cuenta inválido.';
        if ($es_self) {
            if ($rol !== 'administrador') $errors[] = 'No podés quitarte a vos mismo el rol de Administrador.';
            if ($estado !== 'activa') $errors[] = 'No podés desactivar tu propia cuenta.';
        }
        if ($password !== '') {
            if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
                $errors[] = 'La contraseña debe tener mínimo 8 caracteres, al menos una letra y un número.';
            }
        }

        if (empty($errors)) {
            $chk = $pdo->prepare("SELECT 1 FROM usuarios WHERE email = ? AND id <> ?");
            $chk->execute([$email, $id]);
            if ($chk->fetchColumn()) $errors[] = 'Ya existe una cuenta con ese email.';
        }

        if (empty($errors)) {
            $estado_anterior = (string)$target['estado_cuenta'];
            $rol_anterior = (string)$target['rol'];
            try {
                if ($password !== '') {
                    $pdo->prepare("UPDATE usuarios SET nombre = ?, email = ?, telefono = ?, rol = ?, estado_cuenta = ?, password_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?")
                        ->execute([$nombre, $email, $telefono, $rol, $estado, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    $pdo->prepare("UPDATE usuarios SET nombre = ?, email = ?, telefono = ?, rol = ?, estado_cuenta = ? WHERE id = ?")
                        ->execute([$nombre, $email, $telefono, $rol, $estado, $id]);
                }

                // Si se aprueba manualmente una cuenta pendiente, se avisa por email.
                if ($estado_anterior === 'pendiente_aprobacion' && $estado === 'activa') {
                    $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
                    $cuerpo = correo_plantilla(
                        'Tu cuenta fue aprobada',
                        '<p>Hola ' . e($nombre) . ',</p>'
                        . '<p>El Administrador aprobó tu cuenta. Ya podés iniciar sesión:</p>'
                        . '<p><a href="' . e($base . '/ingresar.php') . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Iniciar sesión</a></p>'
                    );
                    enviar_email_diferido($pdo, null, $email, 'Tu cuenta fue aprobada · Adjudicación y Contención', $cuerpo);
                }

                $stmt->execute([$id]);
                $target = $stmt->fetch();
                $msg = 'Usuario actualizado.' . ($rol !== $rol_anterior ? ' El nuevo rol se aplica cuando el usuario vuelva a iniciar sesión.' : '');
            } catch (Throwable $e) {
                $errors[] = 'No se pudieron guardar los cambios: ' . $e->getMessage();
            }
        }
    }
}

require __DIR__ . '/../../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-10 md:px-6 md:py-14">
  <div class="orbe -right-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-2xl">
    <div class="glass p-6 md:p-9">
      <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
      <h1 class="mt-1 mb-1 text-2xl font-semibold tracking-tight">Editar usuario</h1>
      <p class="mb-6 text-sm text-white/55"><?= e((string)$target['nombre']) ?> · Creado el <?= e(fmt_date((string)$target['creado_en'])) ?> · ID <?= (int)$id ?><?= $id === (int)$u['id'] ? ' · (tu propia cuenta)' : '' ?></p>

      <?php if ($msg !== ''): ?>
        <div class="mb-5 rounded-md border border-emerald-400/30 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200"><?= e($msg) ?></div>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div class="mb-5 rounded-md border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/administracion/usuarios/editar.php?id=<?= $id ?>" class="space-y-5">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="eu-nombre">Nombre completo</label>
            <input id="eu-nombre" name="nombre" class="campo" required minlength="3" maxlength="100" value="<?= e((string)$target['nombre']) ?>">
          </div>
          <div>
            <label class="etiqueta" for="eu-email">Email</label>
            <input id="eu-email" name="email" type="email" class="campo" required value="<?= e((string)$target['email']) ?>">
          </div>
        </div>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="eu-tel">Teléfono (opcional)</label>
            <input id="eu-tel" name="telefono" type="tel" maxlength="20" class="campo" value="<?= e((string)$target['telefono']) ?>">
          </div>
          <div>
            <label class="etiqueta" for="eu-rol">Rol</label>
            <select id="eu-rol" name="rol" class="campo" required>
              <?php foreach (ROLES_SISTEMA as $r): ?>
                <option value="<?= e($r) ?>"<?= (string)$target['rol'] === $r ? ' selected' : '' ?>><?= e(ROLES_LABEL[$r]) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="grid gap-5 md:grid-cols-2">
          <div>
            <label class="etiqueta" for="eu-estado">Estado de la cuenta</label>
            <select id="eu-estado" name="estado_cuenta" class="campo" required>
              <?php foreach ($estados_validos as $es): ?>
                <option value="<?= e($es) ?>"<?= (string)$target['estado_cuenta'] === $es ? ' selected' : '' ?>><?= e($estados_label[$es]) ?></option>
              <?php endforeach; ?>
            </select>
            <p class="mt-1 text-[11px] text-white/40">Solo las cuentas <strong>Activa</strong> pueden iniciar sesión. Aprobar una cuenta pendiente envía el aviso por email.</p>
          </div>
          <div>
            <label class="etiqueta" for="eu-pass">Nueva contraseña (opcional)</label>
            <input id="eu-pass" name="password" type="password" class="campo" minlength="8" autocomplete="new-password" placeholder="Dejar vacía para no cambiar">
            <p class="mt-1 text-[11px] text-white/40">Mínimo 8 caracteres, al menos una letra y un número. También desbloquea la cuenta si estaba bloqueada por intentos fallidos.</p>
          </div>
        </div>
        <div class="ayuda text-xs leading-relaxed">
          <strong class="text-white/80"><?= e(ROLES_LABEL[(string)$target['rol']] ?? (string)$target['rol']) ?>:</strong> <?= e(ROLES_DESCRIPCION[(string)$target['rol']] ?? '') ?>
        </div>
        <div class="flex flex-wrap justify-end gap-3 pt-2">
          <a href="/administracion/usuarios/" class="cta-sec">Volver a usuarios</a>
          <button type="submit" class="cta">Guardar cambios</button>
        </div>
      </form>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../../../views/footer.php'; ?>
