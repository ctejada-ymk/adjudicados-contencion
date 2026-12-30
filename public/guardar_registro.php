<?php
// Guarda los cambios de la tarjeta (solo POST + CSRF) y registra el historial.
// Si viene de "Nuevo registro" (registro_id = 0 + nuevo = 1), recién acá se crea
// el registro, con los valores ingresados en el formulario.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Método no permitido.';
    exit;
}

$id = (int)($_POST['registro_id'] ?? 0);
$es_nuevo = $id <= 0 && !empty($_POST['nuevo']);
$volver = panel_query_sanitizar((string)($_POST['volver'] ?? ''));

if (!csrf_valido()) {
    flash_set('Sesión expirada. Volvé a intentar.', 'error');
    header('Location: ' . panel_url_volver($volver, $id > 0 ? $id : null));
    exit;
}
if ($id <= 0 && !$es_nuevo) {
    flash_set('Registro inválido.', 'error');
    header('Location: ' . panel_url_volver($volver));
    exit;
}

$input = $_POST['c'] ?? [];
if (!is_array($input)) $input = [];

if ($es_nuevo) {
    if (!puede_editar_algo($u)) {
        flash_set('Tu rol es de solo lectura: no podés crear registros.', 'error');
        header('Location: ' . panel_url_volver($volver));
        exit;
    }
    $res = registro_crear_con_cambios($pdo, $u, $input);
    if (!$res['ok']) {
        registro_borrador_guardar(0, $input);
        flash_set($res['msg'], 'error');
        $destino = panel_url_volver($volver);
        $destino .= (str_contains($destino, '?') ? '&' : '?') . 'nuevo=1';
        header('Location: ' . $destino);
        exit;
    }
    flash_set('Registro ' . $res['codigo'] . ' creado y guardado (' . (int)$res['cambios'] . ' campo' . ($res['cambios'] === 1 ? '' : 's') . ' completado' . ($res['cambios'] === 1 ? '' : 's') . ').');
    header('Location: ' . panel_url_volver($volver, (int)$res['id']));
    exit;
}

$res = registro_guardar_cambios($pdo, $id, $u, $input);
if ($res['ok']) {
    flash_set($res['cambios'] > 0
        ? 'Cambios guardados (' . (int)$res['cambios'] . ' campo' . ($res['cambios'] === 1 ? '' : 's') . ' actualizado' . ($res['cambios'] === 1 ? '' : 's') . ').'
        : 'Sin cambios para guardar.');
} else {
    registro_borrador_guardar($id, $input);
    flash_set($res['msg'], 'error');
}

header('Location: ' . panel_url_volver($volver, $id));
exit;
