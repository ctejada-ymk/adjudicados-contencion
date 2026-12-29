<?php
// Crea un registro vacío (POST + CSRF) y reabre la tarjeta en el panel.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Método no permitido.';
    exit;
}

$volver = panel_query_sanitizar((string)($_POST['volver'] ?? ''));

if (!csrf_valido()) {
    flash_set('Sesión expirada. Volvé a intentar.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}

if (!puede_editar_algo($u)) {
    flash_set('Tu rol es de solo lectura: no podés crear registros.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}

$res = registro_crear($pdo, $u);
if ($res['ok']) {
    flash_set('Registro ' . $res['codigo'] . ' creado. Completá los campos y guardá.');
    header('Location: ' . panel_url_volver($volver, (int)$res['id']));
    exit;
}
flash_set('No se pudo crear el registro: ' . $res['msg'], 'error');
header('Location: ' . panel_url_volver($volver));
exit;
