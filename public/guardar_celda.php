<?php
// Guarda un solo campo editado desde la tabla del panel (POST + CSRF, JSON).
// Usa el mismo guardado que la tarjeta: permisos por rol, validación, historial
// y recálculo de fechas. Devuelve cómo quedan las celdas afectadas.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

function guardar_celda_json(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Celdas del registro tal como las muestra la tabla: clave => [texto, crudo]. */
function guardar_celda_leer(PDO $pdo, int $id, array $campos): ?array
{
    $registro = registro_cargar($pdo, $id);
    if (!$registro) return null;
    $nuevos = registros_campos_cargar($pdo, [$id])[$id] ?? [];
    $out = [];
    foreach ($campos as $c) {
        $out[(string)$c['clave']] = [
            'texto' => campo_panel_valor($c, $registro, $nuevos),
            'crudo' => campo_panel_valor_crudo($c, $registro, $nuevos),
        ];
    }
    return $out;
}

$u = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    guardar_celda_json(405, ['ok' => false, 'msg' => 'Método no permitido.']);
}
if (!csrf_valido()) {
    guardar_celda_json(403, ['ok' => false, 'msg' => 'Sesión expirada. Recargá la página.']);
}

$id = (int)($_POST['registro_id'] ?? 0);
$clave = $_POST['clave'] ?? '';
$valor = $_POST['valor'] ?? null;
$anterior = $_POST['anterior'] ?? null;
if ($id <= 0 || !is_string($clave) || !is_string($valor) || !is_string($anterior)) {
    guardar_celda_json(422, ['ok' => false, 'msg' => 'Datos inválidos.']);
}

$por_clave = campos_panel_por_clave($pdo);
$campo = $por_clave[$clave] ?? null;
if (!$campo) {
    guardar_celda_json(404, ['ok' => false, 'msg' => 'Ese campo ya no existe. Recargá la página.']);
}
if (!puede_editar_campo($u, $campo) || campo_panel_bloqueado($campo)) {
    guardar_celda_json(403, ['ok' => false, 'msg' => 'No tenés permiso para editar «' . $campo['etiqueta'] . '».']);
}

// Las fechas calculadas dependen de otra: se devuelven juntas para refrescar la fila.
$afectados = array_intersect_key($por_clave, array_flip([$clave, ...array_diff(CAMPOS_PANEL_BLOQUEADOS, ['id_registro'])]));
$celdas = guardar_celda_leer($pdo, $id, $afectados);
if ($celdas === null) {
    guardar_celda_json(404, ['ok' => false, 'msg' => 'El registro ya no existe. Recargá la página.']);
}

// La tabla puede estar abierta hace rato: no se pisa lo que cambió otra persona.
$normal = static fn(string $s): string => trim(str_replace(["\r\n", "\r"], "\n", $s));
if ($normal($anterior) !== $normal($celdas[$clave]['crudo'])) {
    guardar_celda_json(409, [
        'ok' => false,
        'msg' => 'Otro usuario cambió «' . $campo['etiqueta'] . '» mientras tanto. Se muestra el valor actual y no se guardó el tuyo.',
        'celdas' => $celdas,
    ]);
}

$res = registro_guardar_cambios($pdo, $id, $u, [$clave => $valor]);
if (!$res['ok']) guardar_celda_json(422, ['ok' => false, 'msg' => $res['msg']]);
guardar_celda_json(200, ['ok' => true, 'cambios' => $res['cambios'], 'celdas' => guardar_celda_leer($pdo, $id, $afectados) ?? []]);
