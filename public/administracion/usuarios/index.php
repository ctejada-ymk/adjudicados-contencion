<?php
// Administración → Ver usuarios: aprobar / rechazar cuentas pendientes, editar y eliminar.
require_once __DIR__ . '/../../../src/bootstrap.php';
require_auth();
require_role(['administrador']);

$u = current_user();
$titulo = 'Ver usuarios';

$estados_label = [
    'activa' => ['Activa', 'border-emerald-400/30 bg-emerald-400/10 text-emerald-300'],
    'pendiente_confirmacion' => ['Pendiente de confirmar email', 'border-amber-400/30 bg-amber-400/10 text-amber-200'],
    'pendiente_aprobacion' => ['Pendiente de aprobación', 'border-amber-400/30 bg-amber-400/10 text-amber-200'],
    'rechazada' => ['Rechazada', 'border-rose-400/30 bg-rose-400/10 text-rose-300'],
];

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido()) {
        flash_set('Sesión inválida. Recargá la página.', 'error');
        header('Location: /administracion/usuarios/');
        exit;
    }
    $accion = (string)($_POST['accion'] ?? '');
    $uid = (int)($_POST['user_id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
    $st->execute([$uid]);
    $target = $st->fetch();

    if (!$target) {
        flash_set('Usuario no encontrado.', 'error');
        header('Location: /administracion/usuarios/');
        exit;
    }

    $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
    $login_url = $base . '/ingresar.php';

    if ($accion === 'aprobar') {
        if ($target['estado_cuenta'] !== 'pendiente_aprobacion') {
            flash_set('Esa cuenta no está pendiente de aprobación.', 'error');
        } else {
            $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'activa' WHERE id = ?")->execute([$uid]);
            $cuerpo = correo_plantilla(
                'Tu cuenta fue aprobada',
                '<p>Hola ' . e((string)$target['nombre']) . ',</p>'
                . '<p>El Administrador aprobó tu cuenta en <strong>FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta</strong>. Ya podés iniciar sesión con tu email y la contraseña que registraste.</p>'
                . '<p><a href="' . e($login_url) . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Iniciar sesión</a></p>'
            );
            enviar_email_diferido($pdo, null, (string)$target['email'], 'Tu cuenta fue aprobada · FADUA S.A.', $cuerpo);
            flash_set('Cuenta de ' . $target['nombre'] . ' aprobada. Se le avisó por email.');
        }
    } elseif ($accion === 'rechazar') {
        if ((int)$target['id'] === (int)$u['id']) {
            flash_set('No podés rechazar tu propia cuenta.', 'error');
        } elseif (!in_array($target['estado_cuenta'], ['pendiente_aprobacion', 'pendiente_confirmacion'], true)) {
            flash_set('Solo se pueden rechazar cuentas pendientes.', 'error');
        } else {
            $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'rechazada' WHERE id = ?")->execute([$uid]);
            $cuerpo = correo_plantilla(
                'Tu solicitud de cuenta fue rechazada',
                '<p>Hola ' . e((string)$target['nombre']) . ',</p>'
                . '<p>Un Administrador revisó tu solicitud de cuenta y la rechazó. Si creés que es un error, respondé a este correo o contactá al Administrador del sistema.</p>'
            );
            enviar_email_diferido($pdo, null, (string)$target['email'], 'Solicitud de cuenta rechazada · FADUA S.A.', $cuerpo);
            flash_set('Cuenta de ' . $target['nombre'] . ' rechazada.');
        }
    } elseif ($accion === 'eliminar') {
        if ((int)$target['id'] === (int)$u['id']) {
            flash_set('No podés eliminarte a vos mismo.', 'error');
        } else {
            $pdo->prepare("DELETE FROM usuarios WHERE id = ?")->execute([$uid]);
            flash_set('Usuario ' . $target['nombre'] . ' eliminado.');
        }
    }
    header('Location: /administracion/usuarios/');
    exit;
}

$usuarios = $pdo->query("SELECT * FROM usuarios ORDER BY (estado_cuenta IN ('pendiente_aprobacion','pendiente_confirmacion')) DESC, creado_en DESC, id DESC")->fetchAll();
$pendientes = count(array_filter($usuarios, fn($us) => in_array($us['estado_cuenta'], ['pendiente_aprobacion', 'pendiente_confirmacion'], true)));

require __DIR__ . '/../../../views/header.php';
?>
<section class="pantalla relative overflow-hidden bg-carbon px-4 py-8 md:px-6 md:py-10">
  <div class="orbe -left-24 top-0 h-96 w-96 bg-acento/10"></div>
  <div class="relative mx-auto w-full max-w-7xl">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-[11px] font-semibold uppercase tracking-[.22em] text-acentoClaro">Administración</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">Ver usuarios</h1>
        <p class="mt-1 text-sm text-white/50">Todos los usuarios del sistema, su rol y el estado de su cuenta.<?= $pendientes ? ' Hay ' . $pendientes . ' cuenta' . ($pendientes === 1 ? '' : 's') . ' pendiente' . ($pendientes === 1 ? '' : 's') . '.' : '' ?></p>
      </div>
      <div class="flex flex-wrap gap-2">
        <a href="/administracion/usuarios/nuevo.php" class="cta h-10 px-4 text-[13px]">Crear usuario</a>
        <a href="/panel.php" class="cta-sec h-10 px-4 text-[13px]">Volver al panel</a>
      </div>
    </div>

    <div class="glass overflow-x-auto p-2">
      <table class="w-full min-w-[860px] text-left text-sm">
        <thead class="text-[11px] uppercase tracking-wide text-white/45">
          <tr class="border-b border-white/10">
            <th class="px-4 py-3 font-medium">Nombre</th>
            <th class="px-4 py-3 font-medium">Email</th>
            <th class="px-4 py-3 font-medium">Rol</th>
            <th class="px-4 py-3 font-medium">Estado</th>
            <th class="px-4 py-3 font-medium">Alta</th>
            <th class="px-4 py-3 text-right font-medium">Acciones</th>
          </tr>
        </thead>
        <tbody class="text-white/80">
          <?php foreach ($usuarios as $us):
            $es_self = (int)$us['id'] === (int)$u['id'];
            $est = $estados_label[$us['estado_cuenta']] ?? [$us['estado_cuenta'], 'border-white/15 bg-white/5 text-white/60'];
          ?>
          <tr class="border-b border-white/5 align-middle transition duration-300 hover:bg-acento/[0.05]">
            <td class="px-4 py-3">
              <span class="font-medium text-white/90"><?= e((string)$us['nombre']) ?></span>
              <?php if ($es_self): ?><span class="ml-1.5 rounded bg-acento/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-acentoClaro">Vos</span><?php endif; ?>
              <?php if ((string)$us['telefono'] !== ''): ?><div class="text-[11px] text-white/35"><?= e((string)$us['telefono']) ?></div><?php endif; ?>
            </td>
            <td class="break-all px-4 py-3 text-white/75"><?= e((string)$us['email']) ?></td>
            <td class="px-4 py-3">
              <span class="text-white/85"><?= e(rol_label((string)$us['rol'])) ?></span>
            </td>
            <td class="px-4 py-3">
              <span class="whitespace-nowrap rounded-full border px-2 py-0.5 text-[11px] <?= e($est[1]) ?>"><?= e($est[0]) ?></span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-[12px] text-white/45"><?= e(fmt_date((string)$us['creado_en'])) ?></td>
            <td class="px-4 py-3">
              <div class="flex flex-wrap justify-end gap-2">
                <?php if ($us['estado_cuenta'] === 'pendiente_aprobacion'): ?>
                <form method="post" action="/administracion/usuarios/" class="inline">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="aprobar"><input type="hidden" name="user_id" value="<?= (int)$us['id'] ?>">
                  <button type="submit" class="mini-btn border-emerald-400/30 text-emerald-300 hover:border-emerald-400 hover:text-emerald-200">Aprobar</button>
                </form>
                <?php endif; ?>
                <?php if (in_array($us['estado_cuenta'], ['pendiente_aprobacion', 'pendiente_confirmacion'], true) && !$es_self): ?>
                <form method="post" action="/administracion/usuarios/" class="inline" onsubmit="return confirm('¿Rechazar la solicitud de <?= e((string)$us['nombre']) ?>?');">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="rechazar"><input type="hidden" name="user_id" value="<?= (int)$us['id'] ?>">
                  <button type="submit" class="mini-btn border-amber-400/30 text-amber-200 hover:border-amber-400 hover:text-amber-100">Rechazar</button>
                </form>
                <?php endif; ?>
                <a href="/administracion/usuarios/editar.php?id=<?= (int)$us['id'] ?>" class="mini-btn inline-flex">Editar</a>
                <?php if (!$es_self): ?>
                <form method="post" action="/administracion/usuarios/" class="inline" onsubmit="return confirm('¿Eliminar a <?= e((string)$us['nombre']) ?> (<?= e((string)$us['email']) ?>)? Sus comentarios e historial se conservan sin vínculo al usuario.');">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="accion" value="eliminar"><input type="hidden" name="user_id" value="<?= (int)$us['id'] ?>">
                  <button type="submit" class="mini-btn border-rose-500/30 text-rose-300 hover:border-rose-400 hover:text-rose-200">Eliminar</button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="ayuda mt-5 text-xs leading-relaxed">
      <strong class="text-white/80">Roles:</strong>
      <?php $partes = []; foreach (ROLES_SISTEMA as $r) { $partes[] = '<strong class="text-white/75">' . e(ROLES_LABEL[$r]) . '</strong>: ' . e(ROLES_DESCRIPCION[$r] ?? ''); } echo implode(' · ', $partes); ?>.
    </div>
  </div>
</section>
<?php require __DIR__ . '/../../../views/footer.php'; ?>
