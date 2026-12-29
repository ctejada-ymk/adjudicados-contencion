<?php
// Agrega un comentario al hilo del registro y notifica por email a TODOS los
// usuarios activos (uno por destinatario, sin Cc).
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Método no permitido.';
    exit;
}

$id = (int)($_POST['registro_id'] ?? 0);
$volver = panel_query_sanitizar((string)($_POST['volver'] ?? ''));
$destino = panel_url_volver($volver, $id > 0 ? $id : null);

if (!csrf_valido()) {
    flash_set('Sesión expirada. Volvé a intentar.', 'error');
    header('Location: ' . $destino);
    exit;
}
if (!puede_comentar($u)) {
    flash_set('Tu rol no permite comentar.', 'error');
    header('Location: ' . $destino);
    exit;
}

$texto = trim(str_replace(["\r\n", "\r"], "\n", (string)($_POST['texto'] ?? '')));
if ($id <= 0 || !registro_cargar($pdo, $id)) {
    flash_set('Registro no encontrado.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}
if (mb_strlen($texto) < 2) {
    flash_set('El comentario está vacío.', 'error');
    header('Location: ' . $destino);
    exit;
}
if (mb_strlen($texto) > 3000) {
    flash_set('El comentario supera el máximo de 3000 caracteres.', 'error');
    header('Location: ' . $destino);
    exit;
}

// Anti-duplicado: mismo autor, mismo registro y mismo texto dentro de 15 segundos.
$dup = $pdo->prepare(
    "SELECT 1 FROM comentarios
     WHERE registro_id = ? AND autor_usuario_id = ? AND texto = ? AND creado_en >= (NOW() - INTERVAL 15 SECOND) LIMIT 1"
);
$dup->execute([$id, (int)$u['id'], $texto]);
if ($dup->fetchColumn()) {
    flash_set('Ese comentario ya se envió hace un instante.', 'error');
    header('Location: ' . $destino);
    exit;
}

try {
    $ins = $pdo->prepare(
        "INSERT INTO comentarios (registro_id, autor_usuario_id, autor_nombre, autor_email, texto)
         VALUES (?,?,?,?,?)"
    );
    $ins->execute([$id, (int)$u['id'], (string)$u['nombre'], (string)$u['email'], $texto]);

    // Notificación por email a todos los usuarios activos.
    $registro = registro_cargar($pdo, $id);
    $codigo = (string)($registro['codigo'] ?? '');
    $nombre_reg = trim((string)($registro['nombre_apellido'] ?? ''));
    $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
    $enlace = $base . '/panel.php?abrir=' . $id;

    $asunto = '[' . $codigo . '] Nuevo comentario';
    $contenido = '<p><strong>' . e((string)$u['nombre']) . '</strong> agregó un comentario' . ($nombre_reg !== '' ? ' en el registro <strong>' . e($codigo . ' · ' . $nombre_reg) . '</strong>' : ' en <strong>' . e($codigo) . '</strong>') . ':</p>'
        . '<div style="margin:14px 0;padding:14px 16px;border-left:3px solid #EF4444;background:#18181B;border-radius:6px;white-space:pre-wrap;color:#F4F4F5;">' . e($texto) . '</div>'
        . '<p><a href="' . e($enlace) . '" style="display:inline-block;background:#EF4444;color:#09090B;font-weight:bold;text-decoration:none;padding:12px 20px;border-radius:6px;">Ver la tarjeta y responder</a></p>'
        . '<p style="font-size:13px;color:#9CA3AF;">Respondé desde el sistema para mantener el hilo del registro. Si el botón no funciona, copiá este enlace:<br>' . e($enlace) . '</p>';

    $cuerpo = correo_plantilla('Nuevo comentario en ' . $codigo, $contenido);
    $destinatarios = usuarios_emails_activos($pdo);
    $res = enviar_email_por_destinatario_diferido($pdo, $id, $destinatarios, $asunto, $cuerpo);
    $n = count($res);

    flash_set($n > 0
        ? 'Comentario agregado. Se notificó por email a ' . $n . ' usuario' . ($n === 1 ? '' : 's') . ' activo' . ($n === 1 ? '' : 's') . '.'
        : 'Comentario agregado. No hay destinatarios de email válidos para notificar.');
} catch (Throwable $e) {
    flash_set('No se pudo agregar el comentario.', 'error');
}

header('Location: ' . $destino);
exit;
