<?php
// Compatibilidad: el alta de registros ahora se hace desde la tarjeta
// (?nuevo=1&modal=1) y el registro se crea recién al guardar. Este endpoint ya
// no inserta filas vacías: solo redirige al panel abriendo la tarjeta nueva.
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

$destino = panel_url_volver($volver);
$destino .= (str_contains($destino, '?') ? '&' : '?') . 'nuevo=1';
header('Location: ' . $destino);
exit;
