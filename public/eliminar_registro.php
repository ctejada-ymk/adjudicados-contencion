<?php
// Elimina un registro (solo Administrador, POST + CSRF). Responde JSON para
// el fetch del modal; las tablas hijas se borran por ON DELETE CASCADE.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();

function eliminar_json(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$quiere_json = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

if (!es_admin($u)) {
    if ($quiere_json) eliminar_json(403, ['ok' => false, 'msg' => 'Solo el Administrador puede eliminar registros.']);
    flash_set('Solo el Administrador puede eliminar registros.', 'error');
    header('Location: /panel.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($quiere_json) eliminar_json(405, ['ok' => false, 'msg' => 'Método no permitido.']);
    http_response_code(405);
    echo 'Método no permitido.';
    exit;
}
if (!csrf_valido()) {
    if ($quiere_json) eliminar_json(403, ['ok' => false, 'msg' => 'Sesión expirada. Recargá la página.']);
    flash_set('Sesión expirada. Volvé a intentar.', 'error');
    header('Location: /panel.php');
    exit;
}

$id = (int)($_POST['registro_id'] ?? 0);
$volver = panel_query_sanitizar((string)($_POST['volver'] ?? ''));
$registro = $id > 0 ? registro_cargar($pdo, $id) : null;
if (!$registro) {
    if ($quiere_json) eliminar_json(404, ['ok' => false, 'msg' => 'Registro no encontrado.']);
    flash_set('Registro no encontrado.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}

try {
    $pdo->prepare("DELETE FROM registros WHERE id = ?")->execute([$id]);
} catch (Throwable $e) {
    if ($quiere_json) eliminar_json(500, ['ok' => false, 'msg' => 'No se pudo eliminar el registro.']);
    flash_set('No se pudo eliminar el registro.', 'error');
    header('Location: ' . panel_url_volver($volver, $id));
    exit;
}

if ($quiere_json) eliminar_json(200, ['ok' => true, 'msg' => 'Registro eliminado.']);
flash_set('Registro ' . $registro['codigo'] . ' eliminado.');
header('Location: ' . panel_url_volver($volver));
exit;
