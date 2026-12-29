<?php
// Consultas y filtros del panel (tabla y calendario).

/** Columnas visibles por defecto en la tabla (claves del catálogo). */
function panel_columnas_por_defecto(): array
{
    return [
        'fecha_registro', 'id_registro', 'nombre_apellido', 'asesor', 'ofe', 'tipo',
        'estado_pedido', 'estado_cupon', 'estado_carpeta_crediticia', 'estado_65',
        'estado_placa', 'restriccion_fecha',
    ];
}

/** Columnas activas para la tabla: respeta preferencia guardada y catálogo vigente. */
function panel_columnas_activas(PDO $pdo, int $user_id, array $campos): array
{
    $claves_validas = array_map(fn($c) => (string)$c['clave'], $campos);
    $guardadas = json_decode((string)(get_pref($pdo, $user_id, 'columnas_panel') ?? ''), true);
    if (is_array($guardadas)) {
        $sel = array_values(array_intersect(array_map('strval', $guardadas), $claves_validas));
        if ($sel) return $sel;
    }
    $def = array_values(array_intersect(panel_columnas_por_defecto(), $claves_validas));
    return $def ?: array_slice($claves_validas, 0, 12);
}

/** Claves de columnas fijadas a la izquierda en la tabla. */
function panel_columnas_fijas(PDO $pdo, int $user_id): array
{
    $g = json_decode((string)(get_pref($pdo, $user_id, 'columnas_fijas') ?? ''), true);
    return is_array($g) ? array_values(array_map('strval', $g)) : [];
}

/** Claves de columnas fijadas a la derecha en la tabla. */
function panel_columnas_fijas_derecha(PDO $pdo, int $user_id): array
{
    $g = json_decode((string)(get_pref($pdo, $user_id, 'columnas_fijas_derecha') ?? ''), true);
    return is_array($g) ? array_values(array_map('strval', $g)) : [];
}

/** Campos de tipo lista activos (para filtros y select del calendario). */
function panel_campos_lista(array $campos): array
{
    return array_values(array_filter($campos, fn($c) => (string)$c['tipo'] === 'lista' && campo_panel_opciones($c)));
}

/** Campos de tipo fecha activos (para el calendario). */
function panel_campos_fecha(array $campos): array
{
    return array_values(array_filter($campos, fn($c) => (string)$c['tipo'] === 'fecha'));
}

/**
 * Lee los filtros desde $_GET (o desde el array indicado).
 * Devuelve ['q'=>string,'desde'=>string,'hasta'=>string,'campos'=>[clave=>valor]].
 */
function panel_filtros_leer(array $src, array $campos): array
{
    $f = ['q' => trim((string)($src['q'] ?? '')), 'desde' => '', 'hasta' => '', 'campos' => []];
    $desde = normalizar_fecha(trim((string)($src['desde'] ?? '')));
    $hasta = normalizar_fecha(trim((string)($src['hasta'] ?? '')));
    if ($desde !== null && $desde !== '') $f['desde'] = $desde;
    if ($hasta !== null && $hasta !== '') $f['hasta'] = $hasta;
    foreach (panel_campos_lista($campos) as $c) {
        $k = 'f_' . $c['clave'];
        if (!isset($src[$k])) continue;
        $v = trim((string)$src[$k]);
        if ($v === '') continue;
        if (in_array($v, campo_panel_opciones($c), true)) $f['campos'][(string)$c['clave']] = $v;
    }
    return $f;
}

/** ¿Hay algún filtro activo? */
function panel_filtros_activos(array $f): bool
{
    return $f['q'] !== '' || $f['desde'] !== '' || $f['hasta'] !== '' || !empty($f['campos']);
}

/** Convierte filtros en query string (para URLs y "volver"). */
function panel_filtros_query(array $f): array
{
    $q = [];
    if ($f['q'] !== '') $q['q'] = $f['q'];
    if ($f['desde'] !== '') $q['desde'] = $f['desde'];
    if ($f['hasta'] !== '') $q['hasta'] = $f['hasta'];
    foreach ($f['campos'] as $clave => $v) {
        if ($v !== '') $q['f_' . $clave] = $v;
    }
    return $q;
}

/**
 * Arma WHERE para la tabla/calendario según filtros y visibilidad.
 * Devuelve [$whereSql, $params].
 */
function panel_where_construir(PDO $pdo, array $campos, array $filtros): array
{
    $where = ['1=1'];
    $params = [];

    if ($filtros['q'] !== '') {
        // Búsqueda libre sobre columnas propias y campos nuevos (activos).
        $cols = [];
        foreach (panel_campos_texto_busqueda($campos) as $col) {
            if (preg_match('/^[a-z0-9_]+$/', $col)) $cols[] = "r.`{$col}`";
        }
        $partes = ['r.codigo LIKE ?'];
        $params[] = '%' . $filtros['q'] . '%';
        if ($cols) {
            $partes[] = "CONCAT_WS(' ', " . implode(', ', $cols) . ') LIKE ?';
            $params[] = '%' . $filtros['q'] . '%';
        }
        $partes[] = "EXISTS (SELECT 1 FROM registros_campos rc JOIN campos_panel cp ON cp.id = rc.campo_id AND cp.activo = 1 WHERE rc.registro_id = r.id AND rc.valor LIKE ?)";
        $params[] = '%' . $filtros['q'] . '%';
        $where[] = '(' . implode(' OR ', $partes) . ')';
    }

    if ($filtros['desde'] !== '') {
        $where[] = 'r.fecha_registro >= ?';
        $params[] = $filtros['desde'];
    }
    if ($filtros['hasta'] !== '') {
        $where[] = 'r.fecha_registro <= ?';
        $params[] = $filtros['hasta'];
    }

    $por_clave = [];
    foreach ($campos as $c) $por_clave[(string)$c['clave']] = $c;

    foreach ($filtros['campos'] as $clave => $valor) {
        $c = $por_clave[$clave] ?? null;
        if (!$c) continue;
        if ($c['columna'] !== null) {
            $col = (string)$c['columna'];
            if (!preg_match('/^[a-z0-9_]+$/', $col)) continue;
            $where[] = "r.`{$col}` = ?";
            $params[] = $valor;
        } else {
            $where[] = "EXISTS (SELECT 1 FROM registros_campos rc JOIN campos_panel cp ON cp.id = rc.campo_id WHERE rc.registro_id = r.id AND cp.clave = ? AND rc.valor = ?)";
            $params[] = $clave;
            $params[] = $valor;
        }
    }

    return [implode(' AND ', $where), $params];
}

/** Columnas de texto libre sobre las que busca `q`. */
function panel_campos_texto_busqueda(array $campos): array
{
    $out = [];
    foreach ($campos as $c) {
        if ($c['columna'] === null) continue;
        if (in_array((string)$c['tipo'], ['texto', 'texto_largo', 'telefono', 'numero', 'lista'], true)) {
            $out[] = (string)$c['columna'];
        }
    }
    return array_values(array_unique($out));
}

/**
 * Lista de registros según filtros. Devuelve filas de `registros` ordenadas
 * por id descendente (más nuevos primero).
 */
function panel_registros_listar(PDO $pdo, array $campos, array $filtros, int $limite = 5000): array
{
    [$where, $params] = panel_where_construir($pdo, $campos, $filtros);
    $sql = "SELECT r.* FROM registros r WHERE {$where} ORDER BY r.id DESC LIMIT " . max(1, min(20000, $limite));
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Cantidad de registros que cumplen los filtros. */
function panel_registros_contar(PDO $pdo, array $campos, array $filtros): int
{
    [$where, $params] = panel_where_construir($pdo, $campos, $filtros);
    $st = $pdo->prepare("SELECT COUNT(*) FROM registros r WHERE {$where}");
    $st->execute($params);
    return (int)$st->fetchColumn();
}

/**
 * Registros indexados por fecha (YYYY-MM-DD) para un campo fecha dado, dentro
 * de un rango de meses [desde, hasta] inclusive (primer día / último día).
 * Devuelve [ 'YYYY-MM-DD' => [ ['id'=>, 'codigo'=>, 'titulo'=>], ... ] ].
 */
function panel_calendario_eventos(PDO $pdo, array $campos, array $filtros, string $cal_campo, string $desde, string $hasta): array
{
    $campo = null;
    foreach ($campos as $c) {
        if ((string)$c['clave'] === $cal_campo && (string)$c['tipo'] === 'fecha') { $campo = $c; break; }
    }
    if (!$campo) return [];

    [$where, $params] = panel_where_construir($pdo, $campos, $filtros);
    $col = $campo['columna'] ?? null;

    if ($col !== null) {
        if (!preg_match('/^[a-z0-9_]+$/', (string)$col)) return [];
        $sql = "SELECT r.id, r.codigo, r.nombre_apellido, r.`{$col}` AS f FROM registros r
                WHERE {$where} AND r.`{$col}` IS NOT NULL AND r.`{$col}` <> ''
                  AND r.`{$col}` >= ? AND r.`{$col}` <= ? ORDER BY r.`{$col}`, r.id";
        $params[] = $desde;
        $params[] = $hasta;
    } else {
        $sql = "SELECT r.id, r.codigo, r.nombre_apellido, rc.valor AS f FROM registros r
                JOIN registros_campos rc ON rc.registro_id = r.id
                JOIN campos_panel cp ON cp.id = rc.campo_id AND cp.clave = ?
                WHERE {$where} AND rc.valor >= ? AND rc.valor <= ? ORDER BY rc.valor, r.id";
        array_unshift($params, $cal_campo);
        $params[] = $desde;
        $params[] = $hasta;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $out = [];
    foreach ($st->fetchAll() as $row) {
        $f = normalizar_fecha((string)$row['f']);
        if ($f === null || $f === '') continue;
        $out[$f][] = [
            'id' => (int)$row['id'],
            'codigo' => (string)$row['codigo'],
            'titulo' => trim((string)($row['nombre_apellido'] ?? '')) !== '' ? (string)$row['nombre_apellido'] : (string)$row['codigo'],
        ];
    }
    return $out;
}
