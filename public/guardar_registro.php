<?php
// Guarda los cambios de la tarjeta (solo POST + CSRF) y registra el historial.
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

if (!csrf_valido()) {
    flash_set('Sesión expirada. Volvé a intentar.', 'error');
    header('Location: ' . panel_url_volver($volver, $id > 0 ? $id : null));
    exit;
}
if ($id <= 0) {
    flash_set('Registro inválido.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}

$input = $_POST['c'] ?? [];
if (!is_array($input)) $input = [];

$res = registro_guardar_cambios($pdo, $id, $u, $input);
if ($res['ok']) {
    flash_set($res['cambios'] > 0
        ? 'Cambios guardados (' . (int)$res['cambios'] . ' campo' . ($res['cambios'] === 1 ? '' : 's') . ' actualizado' . ($res['cambios'] === 1 ? '' : 's') . ').'
        : 'Sin cambios para guardar.');
} else {
    flash_set($res['msg'], 'error');
}

header('Location: ' . panel_url_volver($volver, $id));
exit;
