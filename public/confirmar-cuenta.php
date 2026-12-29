<?php
require_once __DIR__ . '/../src/bootstrap.php';

$titulo = 'Confirmar cuenta';
$mensaje = '';
$ok = false;

$token = trim((string)($_GET['token'] ?? ''));
if ($token === '') {
    $mensaje = 'Enlace inválido.';
} else {
    $stmt = $pdo->prepare(
        "SELECT t.*, u.nombre, u.email, u.estado_cuenta
         FROM tokens_usuario t JOIN usuarios u ON u.id = t.usuario_id
         WHERE t.token_hash = ? AND t.tipo = 'confirmacion'"
    );
    $stmt->execute([hash('sha256', $token)]);
    $tok = $stmt->fetch();
    if (!$tok) {
        $mensaje = 'El enlace no es válido.';
    } elseif ($tok['usado_en'] !== null) {
        $mensaje = 'El enlace ya fue utilizado.';
    } elseif (strtotime((string)$tok['expira_en']) < time()) {
        $mensaje = 'El enlace venció (válido por 24 horas). Pedile al Administrador que te habilite el acceso.';
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE tokens_usuario SET usado_en = NOW() WHERE id = ?")->execute([$tok['id']]);
            $pdo->prepare("UPDATE usuarios SET estado_cuenta = 'pendiente_aprobacion' WHERE id = ? AND estado_cuenta = 'pendiente_confirmacion'")
                ->execute([$tok['usuario_id']]);
            $pdo->commit();
            $ok = true;

            // Aviso a todos los administradores activos.
            $admins = $pdo->query("SELECT email FROM usuarios WHERE rol = 'administrador' AND estado_cuenta = 'activa'")->fetchAll(PDO::FETCH_COLUMN);
            $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
            $cuerpo = correo_plantilla(
                'Nueva cuenta pendiente de aprobación',
                '<p>El usuario <strong>' . e($tok['nombre']) . '</strong> (' . e($tok['email']) . ') confirmó su email y está pendiente de aprobación.</p>'
                . '<p>Podés aprobar o rechazar la cuenta desde Administración → Ver usuarios:</p>'
                . '<p><a href="' . e($base . '/administracion/usuarios/') . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Revisar usuarios</a></p>'
            );
            foreach ($admins as $adminEmail) {
                if (email_envio_valido((string)$adminEmail)) {
                    enviar_email_diferido($pdo, null, (string)$adminEmail, 'Nueva cuenta pendiente de aprobación · Adjudicación y Contención', $cuerpo);
                }
            }

            $mensaje = 'Tu email fue confirmado. Tu cuenta está pendiente de aprobación por el Administrador; te avisaremos por email cuando quede activa.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $mensaje = 'No se pudo confirmar la cuenta. Intentá de nuevo más tarde.';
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
      <h2 class="mb-2 text-2xl font-semibold tracking-tight">Confirmación de cuenta</h2>
      <p class="mt-4 text-sm <?= $ok ? 'text-emerald-300' : 'text-rose-300' ?>"><?= e($mensaje) ?></p>
      <div class="mt-6"><a href="/ingresar.php" class="cta-sec">Ir a iniciar sesión</a></div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../views/footer.php'; ?>
