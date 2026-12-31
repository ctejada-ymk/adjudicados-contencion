<?php
// Catálogo de campos del panel (tabla campos_panel).
//
// Reglas:
//   - columna IS NOT NULL -> campo del sistema: el valor vive en una columna
//     real de `registros`; se puede renombrar/reordenar, pero no eliminar.
//   - columna IS NULL     -> campo nuevo creado por el Administrador: el valor
//     vive en registros_campos.valor y sí se puede eliminar (con respaldo).
//
// El catálogo define las pestañas (grupo), etiquetas, tipos, opciones, orden,
// columnas de la tabla, filtros y el historial de eventos.

const CAMPOS_PANEL_TIPOS = ['texto', 'texto_largo', 'numero', 'fecha', 'telefono', 'lista', 'checkbox'];
const CAMPOS_PANEL_TIPOS_NUEVOS = ['texto', 'texto_largo', 'numero', 'fecha', 'telefono', 'lista', 'checkbox'];
const CAMPOS_PANEL_TIPOS_LABEL = [
    'texto'       => 'Texto corto',
    'texto_largo' => 'Texto largo',
    'numero'      => 'Número',
    'fecha'       => 'Fecha',
    'telefono'    => 'Teléfono',
    'lista'       => 'Lista desplegable',
    'checkbox'    => 'Casillas (varias opciones)',
];

// Claves que ya existen como columna real o campo interno: una etiqueta nueva
// que genere una de estas claves recibe un sufijo para no pisar la original.
const CAMPOS_PANEL_CLAVES_RESERVADAS = [
    'id', 'codigo', 'creado_en', 'actualizado_en',
    'tipo', 'id_registro', 'fecha_registro', 'asesor', 'ofe', 'grupo', 'orden', 'solicitud',
    'nombre_apellido', 'fecha_pagos', 'forma', 'estado_pedido', 'estado_cupon',
    'estado_carpeta_crediticia', 'fecha_aprobacion_carpeta', 'estado_civil', 'coodeudor',
    'telefono', 'observaciones_adjudicacion', 'color', 'condicion_fiscal', 'tipo_factura',
    'fecha_aprobacion_adjudicacion',
    'fecha_comunicacion_15', 'estado_15', 'forma_15', 'observaciones_15',
    'fecha_envio_30', 'estado_30', 'forma_30', 'observaciones_30',
    'fecha_comunicacion_45', 'estado_45', 'forma_45', 'estado_asignacion_45', 'observaciones_45',
    'fecha_60', 'fecha_comunicacion_65', 'estado_65', 'forma_65', 'estado_reclamo_65', 'campana_65',
    'estado_asignacion_facturacion', 'fecha_envio_asignacion_facturacion', 'fecha_firma_legajo',
    'fecha_envio_placa', 'estado_placa', 'observaciones_48', 'fecha_recepcion_chapa', 'fecha_entrega',
    'horario', 'tipo_cliente', 'observaciones_53', 'fecha_llamado', 'observaciones_call_center',
    'fecha_llamada', 'plan_ejecutado', 'observaciones_58', 'restriccion_fecha',
];

// Campos que no se pueden editar manualmente (ni renombrar): se generan o
// calculan automáticamente en el servidor.
const CAMPOS_PANEL_BLOQUEADOS = [
    'id_registro',            // ID aleatorio único
    'fecha_comunicacion_45',  // fecha_envio_30 + 15 días
    'fecha_60',               // fecha_comunicacion_45 + 15 días
    'fecha_comunicacion_65',  // fecha_60 + 15 días
];

// Campos del sistema retirados: no aparecen en ninguna pantalla, importación ni
// exportación de datos. Su columna y sus valores siguen en la base; para volver
// a mostrar uno alcanza con sacarlo de esta lista.
const CAMPOS_PANEL_RETIRADOS = ['restriccion_fecha'];

// Largo máximo de las columnas VARCHAR de `registros` (TEXT = 5000).
const REGISTROS_LARGOS_COLUMNAS = [
    'tipo' => 30, 'id_registro' => 60, 'asesor' => 120, 'ofe' => 40, 'grupo' => 30, 'orden' => 30,
    'solicitud' => 40, 'nombre_apellido' => 180, 'forma' => 120, 'estado_pedido' => 40,
    'estado_cupon' => 60, 'estado_carpeta_crediticia' => 40, 'estado_civil' => 30, 'coodeudor' => 180,
    'telefono' => 40, 'color' => 30, 'condicion_fiscal' => 50, 'tipo_factura' => 20,
    'estado_15' => 30, 'forma_15' => 30, 'estado_30' => 40, 'forma_30' => 30, 'estado_45' => 30,
    'forma_45' => 30, 'estado_asignacion_45' => 30, 'estado_65' => 30, 'forma_65' => 30,
    'estado_reclamo_65' => 50, 'campana_65' => 5000, 'estado_asignacion_facturacion' => 30,
    'estado_placa' => 30, 'horario' => 40, 'tipo_cliente' => 30, 'plan_ejecutado' => 200,
    'observaciones_adjudicacion' => 5000, 'observaciones_15' => 5000, 'observaciones_30' => 5000,
    'observaciones_45' => 5000, 'observaciones_48' => 5000, 'observaciones_53' => 5000,
    'observaciones_call_center' => 5000, 'observaciones_58' => 5000,
];

/** Todos los campos del panel, ordenados: Adjudicación primero y luego Contención. */
function campos_panel_listar(PDO $pdo, bool $solo_activos = false): array
{
    $sql = 'SELECT * FROM campos_panel' . ($solo_activos ? ' WHERE activo = 1' : '') . " ORDER BY (grupo = 'contencion'), orden, id";
    return array_values(array_filter(
        $pdo->query($sql)->fetchAll(),
        fn($c) => !in_array((string)$c['clave'], CAMPOS_PANEL_RETIRADOS, true)
    ));
}

/** Campos activos indexados por clave. */
function campos_panel_por_clave(PDO $pdo, bool $solo_activos = true): array
{
    $out = [];
    foreach (campos_panel_listar($pdo, $solo_activos) as $c) {
        $out[(string)$c['clave']] = $c;
    }
    return $out;
}

/** Campos activos de un grupo ('adjudicacion' | 'contencion'). */
function campos_panel_grupo(PDO $pdo, string $grupo, bool $solo_activos = true): array
{
    return array_values(array_filter(
        campos_panel_listar($pdo, $solo_activos),
        fn($c) => (string)$c['grupo'] === $grupo
    ));
}

/** Opciones de un campo lista/checkbox (una por línea en `opciones`). */
function campo_panel_opciones(array $campo): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)($campo['opciones'] ?? '')) as $op) {
        $op = trim($op);
        if ($op !== '' && !in_array($op, $out, true)) $out[] = $op;
    }
    return $out;
}

/** Mapa etiqueta => cantidad de campos activos que la usan (para desambiguar duplicadas). */
function campos_panel_etiquetas_duplicadas(array $campos): array
{
    $conteo = [];
    foreach ($campos as $c) {
        $et = (string)$c['etiqueta'];
        $conteo[$et] = ($conteo[$et] ?? 0) + 1;
    }
    return array_filter($conteo, fn($n) => $n > 1);
}

/** true si el campo se completa automáticamente (no editable a mano). */
function campo_panel_bloqueado(array $campo): bool
{
    return in_array((string)($campo['clave'] ?? ''), CAMPOS_PANEL_BLOQUEADOS, true);
}

/** Etiqueta para el historial: si está repetida agrega el número original del campo. */
function campo_panel_etiqueta_historial(array $campo, array $conteo_duplicadas): string
{
    $et = (string)$campo['etiqueta'];
    if (!isset($conteo_duplicadas[$et])) return $et;
    $num = !empty($campo['numero']) ? ('N.º ' . (int)$campo['numero']) : (string)$campo['clave'];
    return $et . ' (' . $num . ')';
}

/** Texto chico para mostrar junto a la etiqueta cuando está repetida (ej. "N.º 48"). */
function campo_panel_badge_numero(array $campo, array $conteo_duplicadas): string
{
    $et = (string)$campo['etiqueta'];
    if (!isset($conteo_duplicadas[$et])) return '';
    return !empty($campo['numero']) ? ('N.º ' . (int)$campo['numero']) : '#';
}

/** Largo máximo admitido para el valor de un campo. */
function campo_panel_max_largo(array $campo): int
{
    $col = $campo['columna'] ?? null;
    if ($col !== null && isset(REGISTROS_LARGOS_COLUMNAS[$col])) {
        return (int)REGISTROS_LARGOS_COLUMNAS[$col];
    }
    return match ((string)$campo['tipo']) {
        'texto'       => 255,
        'texto_largo' => 5000,
        'numero'      => 40,
        'telefono'    => 40,
        'fecha'       => 10,
        'lista'       => 120,
        'checkbox'    => 1000,
        default       => 255,
    };
}

/** Valores de los campos nuevos (sin columna propia) para varios registros: [registro_id][clave] => valor. */
function registros_campos_cargar(PDO $pdo, array $registro_ids): array
{
    $out = [];
    $ids = array_values(array_unique(array_map('intval', $registro_ids)));
    if (!$ids) return $out;
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT rc.registro_id, cp.clave, rc.valor
         FROM registros_campos rc
         JOIN campos_panel cp ON cp.id = rc.campo_id
         WHERE cp.activo = 1 AND rc.registro_id IN ($ph)"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) {
        $out[(int)$r['registro_id']][(string)$r['clave']] = (string)($r['valor'] ?? '');
    }
    return $out;
}

/** Valor crudo (tal como se guarda / edita) de un campo para un registro. */
function campo_panel_valor_crudo(array $campo, array $registro, array $valores_nuevos): string
{
    if ($campo['columna'] !== null) {
        return (string)($registro[$campo['columna']] ?? '');
    }
    return (string)($valores_nuevos[$campo['clave']] ?? '');
}

/** Valor ya formateado para mostrar (tabla / tarjeta en solo lectura). */
function campo_panel_valor(array $campo, array $registro, array $valores_nuevos): string
{
    $v = campo_panel_valor_crudo($campo, $registro, $valores_nuevos);
    if (trim($v) === '') return '—';
    if ((string)$campo['tipo'] === 'fecha') return fmt_date($v);
    return $v;
}

/** Clave estable a partir de una etiqueta (sin acentos, minúsculas, guion bajo). */
function slug_clave(string $texto): string
{
    $t = $texto;
    if (function_exists('iconv')) {
        $c = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        if ($c !== false) $t = $c;
    }
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', '_', $t);
    return trim((string)$t, '_');
}

/**
 * Normaliza las opciones enviadas desde el formulario (una por línea).
 */
function campo_panel_opciones_normalizar(string $opciones): string
{
    $lineas = [];
    foreach (preg_split('/\r\n|\r|\n/', $opciones) as $op) {
        $op = trim($op);
        if ($op !== '' && !in_array($op, $lineas, true)) $lineas[] = $op;
    }
    return implode("\n", $lineas);
}

/**
 * Crea o actualiza la definición de un campo del panel.
 * Devuelve ['ok' => bool, 'msg' => string, 'id' => int].
 */
function campo_panel_guardar(PDO $pdo, array $in, int $edit_id = 0): array
{
    $etiqueta = trim((string)($in['etiqueta'] ?? ''));
    $tipo     = (string)($in['tipo'] ?? 'texto');
    $grupo    = (string)($in['grupo'] ?? 'adjudicacion');
    $opciones = campo_panel_opciones_normalizar((string)($in['opciones'] ?? ''));

    if ($etiqueta === '' || mb_strlen($etiqueta) > 120) {
        return ['ok' => false, 'msg' => 'Ingresá un nombre para el campo (máximo 120 caracteres).', 'id' => 0];
    }

    try {
        if ($edit_id > 0) {
            $st = $pdo->prepare("SELECT * FROM campos_panel WHERE id = ?");
            $st->execute([$edit_id]);
            $campo = $st->fetch();
            if (!$campo) return ['ok' => false, 'msg' => 'Campo no encontrado.', 'id' => 0];

            if (campo_panel_bloqueado($campo)) {
                return ['ok' => false, 'msg' => 'Este campo es automático y no se puede editar.', 'id' => 0];
            }

            if ($campo['protegido']) {
                // Los campos del sistema solo aceptan cambio de etiqueta (y orden desde las flechas).
                $pdo->prepare("UPDATE campos_panel SET etiqueta = ? WHERE id = ?")->execute([$etiqueta, $edit_id]);
                return ['ok' => true, 'msg' => 'Campo actualizado.', 'id' => $edit_id];
            }

            if (!in_array($tipo, CAMPOS_PANEL_TIPOS_NUEVOS, true)) {
                return ['ok' => false, 'msg' => 'Tipo inválido.', 'id' => 0];
            }
            if (!array_key_exists($grupo, GRUPOS_CAMPOS)) {
                return ['ok' => false, 'msg' => 'Grupo inválido.', 'id' => 0];
            }
            if (in_array($tipo, ['lista', 'checkbox'], true) && $opciones === '') {
                return ['ok' => false, 'msg' => 'Agregá al menos una opción.', 'id' => 0];
            }
            $dup = $pdo->prepare("SELECT 1 FROM campos_panel WHERE LOWER(etiqueta) = LOWER(?) AND id <> ?");
            $dup->execute([$etiqueta, $edit_id]);
            if ($dup->fetchColumn()) {
                return ['ok' => false, 'msg' => 'Ya existe un campo con ese nombre.', 'id' => 0];
            }
            $pdo->prepare("UPDATE campos_panel SET etiqueta = ?, tipo = ?, opciones = ?, grupo = ? WHERE id = ?")
                ->execute([
                    $etiqueta, $tipo,
                    in_array($tipo, ['lista', 'checkbox'], true) ? $opciones : null,
                    $grupo, $edit_id,
                ]);
            return ['ok' => true, 'msg' => 'Campo actualizado.', 'id' => $edit_id];
        }

        // ---- Campo nuevo ----
        if (!in_array($tipo, CAMPOS_PANEL_TIPOS_NUEVOS, true)) {
            return ['ok' => false, 'msg' => 'Tipo inválido.', 'id' => 0];
        }
        if (!array_key_exists($grupo, GRUPOS_CAMPOS)) {
            return ['ok' => false, 'msg' => 'Grupo inválido.', 'id' => 0];
        }
        if (in_array($tipo, ['lista', 'checkbox'], true) && $opciones === '') {
            return ['ok' => false, 'msg' => 'Agregá al menos una opción.', 'id' => 0];
        }
        $dup = $pdo->prepare("SELECT 1 FROM campos_panel WHERE LOWER(etiqueta) = LOWER(?)");
        $dup->execute([$etiqueta]);
        if ($dup->fetchColumn()) {
            return ['ok' => false, 'msg' => 'Ya existe un campo con ese nombre.', 'id' => 0];
        }

        $base = slug_clave($etiqueta);
        if ($base === '' || mb_strlen($base) > 46) $base = substr($base !== '' ? $base : 'campo', 0, 46);
        $clave = $base;
        $n = 2;
        $reservadas = CAMPOS_PANEL_CLAVES_RESERVADAS;
        $existe = $pdo->prepare("SELECT 1 FROM campos_panel WHERE clave = ?");
        while (in_array($clave, $reservadas, true)) {
            $clave = $base . '_' . $n;
            $n++;
        }
        $existe->execute([$clave]);
        while ($existe->fetchColumn()) {
            $clave = $base . '_' . $n;
            $n++;
            $existe->execute([$clave]);
        }

        $stOrden = $pdo->prepare("SELECT COALESCE(MAX(orden), 0) + 10 FROM campos_panel WHERE grupo = ?");
        $stOrden->execute([$grupo]);
        $orden = (int)$stOrden->fetchColumn();

        $pdo->prepare("INSERT INTO campos_panel (clave, etiqueta, tipo, opciones, columna, grupo, numero, orden, protegido, activo) VALUES (?,?,?,?,NULL,?,NULL,?,0,1)")
            ->execute([$clave, $etiqueta, $tipo, in_array($tipo, ['lista', 'checkbox'], true) ? $opciones : null, $grupo, $orden]);
        $id = (int)$pdo->lastInsertId();

        // Que aparezca ya marcado en "Columnas" para los usuarios que ya tienen preferencias guardadas.
        $pdo->prepare(
            "UPDATE preferencias_usuario
                SET valor = JSON_ARRAY_APPEND(valor, '$', ?)
              WHERE clave = 'columnas_panel' AND JSON_VALID(valor)
                AND JSON_SEARCH(valor, 'one', ?) IS NULL"
        )->execute([$clave, $clave]);

        return ['ok' => true, 'msg' => 'Campo agregado.', 'id' => $id];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'id' => 0];
    }
}

/**
 * Elimina un campo nuevo y TODOS sus valores (sin datos huérfanos).
 * Antes copia definición + valores a `campos_panel_respaldos`.
 */
function campo_panel_eliminar(PDO $pdo, int $campo_id, int $usuario_id): array
{
    $st = $pdo->prepare("SELECT * FROM campos_panel WHERE id = ?");
    $st->execute([$campo_id]);
    $campo = $st->fetch();
    if (!$campo) return ['ok' => false, 'msg' => 'Campo no encontrado.'];
    if ($campo['protegido'] || $campo['columna'] !== null) {
        return ['ok' => false, 'msg' => 'Este campo es del sistema: no se puede eliminar, solo renombrar.'];
    }

    $valores = $pdo->prepare("SELECT registro_id, valor FROM registros_campos WHERE campo_id = ?");
    $valores->execute([$campo_id]);
    $filas = $valores->fetchAll();

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO campos_panel_respaldos (campo_id, clave, datos_json, valores_json, borrado_por) VALUES (?,?,?,?,?)")
            ->execute([
                $campo_id,
                $campo['clave'],
                json_encode($campo, JSON_UNESCAPED_UNICODE),
                json_encode($filas, JSON_UNESCAPED_UNICODE),
                $usuario_id,
            ]);
        // CASCADE de registros_campos.campo_id limpia todos los valores.
        $pdo->prepare("DELETE FROM campos_panel WHERE id = ?")->execute([$campo_id]);

        // La clave no debe quedar en las columnas guardadas/fijas de cada usuario.
        foreach (['columnas_panel', 'columnas_fijas', 'columnas_fijas_derecha'] as $pref_clave) {
            $prefs = $pdo->prepare("SELECT id, valor FROM preferencias_usuario WHERE clave = ? AND JSON_VALID(valor)");
            $prefs->execute([$pref_clave]);
            foreach ($prefs->fetchAll() as $pref) {
                $cols = json_decode($pref['valor'], true);
                if (!is_array($cols)) continue;
                $limpio = array_values(array_diff($cols, [$campo['clave']]));
                if (count($limpio) !== count($cols)) {
                    $pdo->prepare("UPDATE preferencias_usuario SET valor = ?, actualizado_en = NOW() WHERE id = ?")
                        ->execute([json_encode($limpio, JSON_UNESCAPED_UNICODE), (int)$pref['id']]);
                }
            }
        }
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Campo eliminado (' . count($filas) . ' valores respaldados).'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage()];
    }
}

/** Mueve un campo una posición arriba (dir -1) o abajo (dir 1) dentro de su grupo. */
function campo_panel_mover(PDO $pdo, int $campo_id, int $dir): array
{
    $st = $pdo->prepare("SELECT * FROM campos_panel WHERE id = ?");
    $st->execute([$campo_id]);
    $campo = $st->fetch();
    if (!$campo) return ['ok' => false, 'msg' => 'Campo no encontrado.'];

    $dir = $dir < 0 ? -1 : 1;
    $signo = $dir < 0 ? '<' : '>';
    $orden_sql = $dir < 0 ? 'orden DESC, id DESC' : 'orden ASC, id ASC';
    $retirados = implode(',', array_map([$pdo, 'quote'], CAMPOS_PANEL_RETIRADOS)) ?: "''";
    $vec = $pdo->prepare("SELECT id, orden FROM campos_panel WHERE activo = 1 AND clave NOT IN ($retirados) AND grupo = ? AND id <> ? AND (orden $signo ? OR (orden = ? AND id $signo ?)) ORDER BY $orden_sql LIMIT 1");
    $vec->execute([$campo['grupo'], $campo_id, (int)$campo['orden'], (int)$campo['orden'], $campo_id]);
    $v = $vec->fetch();
    if (!$v) return ['ok' => true, 'msg' => ''];

    try {
        $pdo->beginTransaction();
        // Si comparten el mismo `orden`, se desempata por id para que el intercambio sea visible.
        $orden_a = (int)$campo['orden'];
        $orden_b = (int)$v['orden'];
        if ($orden_a === $orden_b) {
            if ($dir < 0) { $orden_a = $orden_b - 1; } else { $orden_a = $orden_b + 1; }
        }
        $pdo->prepare("UPDATE campos_panel SET orden = ? WHERE id = ?")->execute([$orden_b, $campo_id]);
        $pdo->prepare("UPDATE campos_panel SET orden = ? WHERE id = ?")->execute([$orden_a, $v['id']]);
        $pdo->commit();
        return ['ok' => true, 'msg' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Reordena todos los campos de un grupo según la lista de IDs recibida
 * (orden 10, 20, 30…). Devuelve ['ok'=>bool,'msg'=>string].
 */
function campo_panel_reordenar(PDO $pdo, array $ids, string $grupo): array
{
    if (!in_array($grupo, ['adjudicacion', 'contencion'], true)) {
        return ['ok' => false, 'msg' => 'Grupo inválido.'];
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) return ['ok' => false, 'msg' => 'No se recibieron campos para reordenar.'];

    $validos = array_map(fn($c) => (int)$c['id'], campos_panel_grupo($pdo, $grupo, false));
    if (count($ids) !== count($validos) || array_diff($ids, $validos)) {
        return ['ok' => false, 'msg' => 'La lista de campos no coincide con los del grupo.'];
    }

    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare("UPDATE campos_panel SET orden = ? WHERE id = ? AND grupo = ?");
        foreach ($ids as $i => $id) {
            $upd->execute([($i + 1) * 10, $id, $grupo]);
        }
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Orden guardado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Guarda el valor de un campo nuevo para un registro (upsert; vacío = borrar).
 * Devuelve true si el valor cambió.
 */
function registros_campos_guardar(PDO $pdo, int $registro_id, string $clave, string $valor): bool
{
    $st = $pdo->prepare("SELECT id FROM campos_panel WHERE clave = ? AND activo = 1 AND columna IS NULL");
    $st->execute([$clave]);
    $campo_id = (int)$st->fetchColumn();
    if ($campo_id <= 0) return false;

    $valor = trim($valor);
    if ($valor === '') {
        $del = $pdo->prepare("DELETE FROM registros_campos WHERE registro_id = ? AND campo_id = ?");
        $del->execute([$registro_id, $campo_id]);
        return $del->rowCount() > 0;
    }
    $ins = $pdo->prepare(
        "INSERT INTO registros_campos (registro_id, campo_id, valor) VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE valor = ?"
    );
    $ins->execute([$registro_id, $campo_id, $valor, $valor]);
    // rowCount: 1 = insertado, 2 = actualizado, 0 = ya tenía ese valor.
    return $ins->rowCount() > 0;
}
