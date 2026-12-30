<?php
// Endpoint AJAX de importación (CSV / XLSX / XLS).
// Acciones: analizar (subir y leer), validar (vista previa), importar (lotes) y cancelar.
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
@set_time_limit(120);

function importar_api_responder(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    importar_api_responder(['ok' => false, 'msg' => 'Método no permitido.'], 405);
}

$u = current_user();

// POST demasiado grande: PHP vacía $_POST/$_FILES y CSRF fallaría con un mensaje confuso.
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    importar_api_responder([
        'ok' => false,
        'msg' => 'El archivo supera el tamaño aceptado por el servidor (' . ini_get('post_max_size') . ').',
    ], 413);
}

if (!csrf_valido()) {
    importar_api_responder(['ok' => false, 'msg' => 'Sesión inválida. Recargá la página e intentá de nuevo.'], 403);
}
if (!puede_editar_algo($u)) {
    importar_api_responder(['ok' => false, 'msg' => 'Tu rol es de solo lectura: no podés importar registros.'], 403);
}

if (!isset($_SESSION['importaciones']) || !is_array($_SESSION['importaciones'])) {
    $_SESSION['importaciones'] = [];
}
$tokens = &$_SESSION['importaciones'];

// Limpiar tokens vencidos (1 hora) y archivos temporales huérfanos (2 horas).
$ahora = time();
foreach ($tokens as $tk => $info) {
    if (!is_array($info) || $ahora - (int)($info['creado'] ?? 0) > 3600) {
        $f = (string)($info['archivo'] ?? '');
        if ($f !== '' && is_file($f) && str_starts_with(basename($f), 'fadua_import_')) @unlink($f);
        unset($tokens[$tk]);
    }
}
$patronTmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fadua_import_*.json';
foreach (glob($patronTmp) ?: [] as $f) {
    if (is_file($f) && $ahora - (int)@filemtime($f) > 7200) @unlink($f);
}

$tokenValido = static function (string $token) use (&$tokens): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $token) || !isset($tokens[$token]) || !is_array($tokens[$token])) {
        return null;
    }
    return $tokens[$token];
};
$cargarDatos = static function (array $info): array {
    $archivo = (string)($info['archivo'] ?? '');
    if ($archivo === '' || !is_file($archivo)) {
        throw new RuntimeException('La importación expiró. Volvé a subir el archivo.');
    }
    $raw = file_get_contents($archivo);
    $data = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($data) || !isset($data['rows'], $data['columnas']) || !is_array($data['rows'])) {
        throw new RuntimeException('El archivo temporal de la importación está dañado. Volvé a subirlo.');
    }
    return $data;
};
$etiquetaCampo = static function (array $camposPorClave, string $clave): string {
    $duplicadas = campos_panel_etiquetas_duplicadas(array_values($camposPorClave));
    return isset($camposPorClave[$clave])
        ? campo_panel_etiqueta_historial($camposPorClave[$clave], $duplicadas)
        : $clave;
};

$accion = (string)($_POST['accion'] ?? '');

// ---------------------------------------------------------------------------
// Paso 1: subir y analizar el archivo
// ---------------------------------------------------------------------------
if ($accion === 'analizar') {
    if (empty($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
        importar_api_responder(['ok' => false, 'msg' => 'Elegí un archivo para importar.'], 400);
    }
    $file = $_FILES['archivo'];
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $msg = match ($err) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite de carga del servidor (' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_NO_FILE => 'No se recibió ningún archivo.',
            UPLOAD_ERR_PARTIAL => 'La carga del archivo se interrumpió. Probá de nuevo.',
            default => 'No se pudo subir el archivo (código ' . $err . ').',
        };
        importar_api_responder(['ok' => false, 'msg' => $msg], 400);
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        importar_api_responder(['ok' => false, 'msg' => 'No se pudo recibir el archivo. Probá de nuevo.'], 400);
    }
    $nombre = str_replace(["\0", "\r", "\n"], '', (string)($file['name'] ?? 'archivo'));
    $tam = (int)($file['size'] ?? 0);
    if ($tam <= 0) {
        importar_api_responder(['ok' => false, 'msg' => 'El archivo está vacío.'], 422);
    }
    if ($tam > IMPORTAR_MAX_BYTES) {
        importar_api_responder(['ok' => false, 'msg' => 'El archivo supera el tamaño máximo de ' . (IMPORTAR_MAX_BYTES / 1048576) . ' MB.'], 422);
    }

    try {
        $lectura = importar_leer_archivo($tmp, $nombre);
        $tabla = importar_normalizar_tabla($lectura['filas']);
    } catch (Throwable $e) {
        importar_api_responder(['ok' => false, 'msg' => $e->getMessage()], 422);
    }

    $campos = importar_campos_disponibles($pdo, $u);
    if (!$campos) {
        importar_api_responder(['ok' => false, 'msg' => 'Tu rol no tiene campos editables disponibles para importar.'], 403);
    }
    $headers = $tabla['headers'];
    $filas = $tabla['rows'];
    $sugerido = importar_sugerir_mapeo($headers, $campos);

    $columnas = [];
    foreach ($headers as $i => $h) {
        $ejemplo = '';
        foreach ($filas as $fila) {
            $v = trim((string)($fila[$i] ?? ''));
            if ($v !== '') {
                $ejemplo = mb_strlen($v) > 80 ? mb_substr($v, 0, 77) . '…' : $v;
                break;
            }
        }
        $columnas[] = ['indice' => $i, 'nombre' => (string)$h, 'ejemplo' => $ejemplo];
    }

    $token = bin2hex(random_bytes(16));
    $archivoTmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fadua_import_' . $token . '.json';
    $json = json_encode(['headers' => $headers, 'columnas' => (int)$tabla['columnas'], 'rows' => $filas], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false || @file_put_contents($archivoTmp, $json, LOCK_EX) === false) {
        importar_api_responder(['ok' => false, 'msg' => 'No se pudo guardar el archivo temporal para procesar la importación.'], 500);
    }
    $tokens[$token] = [
        'archivo'         => $archivoTmp,
        'creado'          => time(),
        'nombre'          => $nombre,
        'formato'         => (string)$lectura['formato'],
        'columnas'        => (int)$tabla['columnas'],
        'total'           => count($filas),
        'siguiente'       => 0,
        'insertados'      => 0,
        'errores'         => 0,
        'vacias'          => 0,
        'errores_detalle' => [],
    ];

    $avisos = [];
    if (!array_filter($sugerido, fn($v) => $v !== '')) {
        $avisos[] = 'No se detectaron coincidencias automáticas con los campos de la base: emparejalos manualmente.';
    }
    importar_api_responder([
        'ok'             => true,
        'token'          => $token,
        'archivo'        => $nombre,
        'formato'        => (string)$lectura['formato'],
        'total_filas'    => count($filas),
        'columnas'       => $columnas,
        'campos'         => $campos,
        'mapeo_sugerido' => array_values($sugerido),
        'avisos'         => $avisos,
    ]);
}

// ---------------------------------------------------------------------------
// Paso 2/3 y confirmación: requieren token
// ---------------------------------------------------------------------------
$token = (string)($_POST['token'] ?? '');
$info = $tokenValido($token);
if (!$info) {
    importar_api_responder(['ok' => false, 'msg' => 'La importación expiró o ya fue procesada. Volvé a subir el archivo.'], 404);
}

if ($accion === 'cancelar') {
    $f = (string)($info['archivo'] ?? '');
    if ($f !== '' && is_file($f)) @unlink($f);
    unset($tokens[$token]);
    importar_api_responder(['ok' => true]);
}

if (!in_array($accion, ['validar', 'importar'], true)) {
    importar_api_responder(['ok' => false, 'msg' => 'Acción inválida.'], 400);
}

try {
    $datos = $cargarDatos($info);
} catch (Throwable $e) {
    unset($tokens[$token]);
    importar_api_responder(['ok' => false, 'msg' => $e->getMessage()], 404);
}

$camposPorClave = importar_campos_para_validar($pdo, $u);
$mapa = importar_mapeo_limpiar($_POST['mapeo'] ?? '', $camposPorClave, (int)$datos['columnas']);
$dup = importar_mapeo_duplicado($mapa);
if ($dup !== '') {
    importar_api_responder(['ok' => false, 'msg' => 'El campo «' . $etiquetaCampo($camposPorClave, $dup) . '» está asignado a más de una columna del archivo.'], 422);
}
if (!$mapa) {
    importar_api_responder(['ok' => false, 'msg' => 'Asigná al menos un campo de la base de datos a una columna del archivo (o elegí otro archivo).'], 422);
}

if ($accion === 'validar') {
    $res = importar_validar_todo($datos['rows'], $mapa, $camposPorClave);
    $obligatoriosFaltantes = [];
    foreach (IMPORTAR_CAMPOS_OBLIGATORIOS as $req) {
        if (!in_array($req, $mapa, true)) {
            $obligatoriosFaltantes[] = isset($camposPorClave[$req]) ? $etiquetaCampo($camposPorClave, $req) : (string)$req;
        }
    }
    $avisos = [];
    if ($res['validas'] === 0) {
        $avisos[] = 'No hay filas válidas para importar con este emparejamiento.';
    }
    if ($res['invalidas'] > 0) {
        $avisos[] = 'Se omitirán ' . $res['invalidas'] . ' fila' . ($res['invalidas'] === 1 ? '' : 's') . ' con errores de formato.';
    }
    if ($res['rellenos'] > 0) {
        $avisos[] = $res['rellenos'] === 1
            ? 'Se dejará vacío 1 valor de relleno de la planilla (0 o un número suelto en una fecha).'
            : 'Se dejarán vacíos ' . $res['rellenos'] . ' valores de relleno de la planilla (0 o números sueltos en fechas).';
    }
    if ($res['vacias'] > 0) {
        $avisos[] = 'Se ignorarán ' . $res['vacias'] . ' fila' . ($res['vacias'] === 1 ? '' : 's') . ' sin datos en los campos emparejados.';
    }
    importar_api_responder([
        'ok'                     => true,
        'total'                  => $res['total'],
        'validas'                => $res['validas'],
        'invalidas'              => $res['invalidas'],
        'vacias'                 => $res['vacias'],
        'errores'                => $res['errores'],
        'muestra'                => $res['muestra'],
        'mapeados'               => count($mapa),
        'obligatorios_faltantes' => $obligatoriosFaltantes,
        'avisos'                 => $avisos,
    ]);
}

// ---- Importar siguiente lote ----
try {
    $res = importar_procesar_lote($pdo, $u, $datos['rows'], $mapa, $camposPorClave, (int)$info['siguiente']);
} catch (Throwable $e) {
    error_log('Importación: ' . $e->getMessage());
    importar_api_responder(['ok' => false, 'msg' => 'No se pudo completar el lote de importación. Intentá de nuevo.'], 500);
}

$acum = [
    'insertados' => (int)$info['insertados'] + (int)$res['insertados'],
    'errores'    => (int)$info['errores'] + (int)$res['errores'],
    'vacias'     => (int)$info['vacias'] + (int)$res['vacias'],
];
$tokens[$token]['siguiente'] = (int)$res['siguiente'];
$tokens[$token]['insertados'] = $acum['insertados'];
$tokens[$token]['errores'] = $acum['errores'];
$tokens[$token]['vacias'] = $acum['vacias'];
foreach ($res['detalle'] as $det) {
    if (count($tokens[$token]['errores_detalle']) < 30) $tokens[$token]['errores_detalle'][] = $det;
}
$respuesta = [
    'ok'              => true,
    'siguiente'       => (int)$res['siguiente'],
    'total'           => (int)$res['total'],
    'insertados'      => $acum['insertados'],
    'errores'         => $acum['errores'],
    'vacias'          => $acum['vacias'],
    'lote_insertados' => (int)$res['insertados'],
    'lote_errores'    => (int)$res['errores'],
    'detalle'         => $res['detalle'],
    'finalizado'      => (bool)$res['finalizado'],
];
if ($res['finalizado']) {
    $f = (string)($info['archivo'] ?? '');
    if ($f !== '' && is_file($f)) @unlink($f);
    unset($tokens[$token]);
    $msg = $acum['insertados'] > 0
        ? 'Se importaron ' . $acum['insertados'] . ' registro' . ($acum['insertados'] === 1 ? '' : 's') . ' correctamente.'
        : 'No se importaron registros.';
    if ($acum['errores'] > 0) {
        $msg .= ' Se omitieron ' . $acum['errores'] . ' fila' . ($acum['errores'] === 1 ? '' : 's') . ' con errores.';
    }
    // La notificación se muestra al recargar el panel (flash de sesión).
    flash_set($msg, $acum['insertados'] > 0 ? 'ok' : 'error');
}
importar_api_responder($respuesta);
