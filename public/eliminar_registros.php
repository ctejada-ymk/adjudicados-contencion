<?php
// Elimina varios registros a la vez desde la tabla del panel (solo
// Administrador, POST + CSRF). Responde JSON; las tablas hijas se borran por
// ON DELETE CASCADE. Es todo o nada: si algo falla no se elimina ninguno.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

function eliminar_varios_json(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    eliminar_varios_json(405, ['ok' => false, 'msg' => 'Método no permitido.']);
}
if (!es_admin(current_user())) {
    eliminar_varios_json(403, ['ok' => false, 'msg' => 'Solo el Administrador puede eliminar registros.']);
}
if (!csrf_valido()) {
    eliminar_varios_json(403, ['ok' => false, 'msg' => 'Sesión expirada. Recargá la página.']);
}

// Los IDs llegan en un solo campo separado por comas para no depender de max_input_vars.
$crudo = $_POST['ids'] ?? '';
if (!is_string($crudo) || !preg_match('/^\d{1,10}(?:,\d{1,10})*$/', $crudo)) {
    eliminar_varios_json(422, ['ok' => false, 'msg' => 'Seleccioná al menos un registro.']);
}
$ids = array_values(array_unique(array_map('intval', explode(',', $crudo))));
if (count($ids) > 5000) {
    eliminar_varios_json(422, ['ok' => false, 'msg' => 'Se pueden eliminar hasta 5000 registros por vez.']);
}

$eliminados = 0;
try {
    $pdo->beginTransaction();
    foreach (array_chunk($ids, 500) as $grupo) {
        $marcas = implode(',', array_fill(0, count($grupo), '?'));
        $st = $pdo->prepare("DELETE FROM registros WHERE id IN ({$marcas})");
        $st->execute($grupo);
        $eliminados += $st->rowCount();
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Eliminar registros: ' . $e->getMessage());
    eliminar_varios_json(500, ['ok' => false, 'msg' => 'No se pudieron eliminar los registros. No se borró ninguno.']);
}

if ($eliminados === 0) {
    eliminar_varios_json(404, ['ok' => false, 'msg' => 'Los registros seleccionados ya no existen. Recargá la página.']);
}
// La notificación se muestra al recargar el panel.
flash_set($eliminados === 1 ? 'Se eliminó 1 registro.' : 'Se eliminaron ' . $eliminados . ' registros.');
eliminar_varios_json(200, ['ok' => true, 'eliminados' => $eliminados]);
