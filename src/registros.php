<?php
// Registros: alta, lectura, guardado con historial de eventos.

function registro_cargar(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare("SELECT * FROM registros WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

function registro_historial(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM historial_eventos WHERE registro_id = ? ORDER BY creado_en ASC, id ASC");
    $st->execute([$id]);
    return $st->fetchAll();
}

function registro_comentarios(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM comentarios WHERE registro_id = ? ORDER BY creado_en ASC, id ASC");
    $st->execute([$id]);
    return $st->fetchAll();
}

/**
 * Conserva en la sesión los valores enviados cuando falla un guardado, para
 * volver a mostrarlos en la tarjeta. $registro_id = 0 es un registro nuevo.
 */
function registro_borrador_guardar(int $registro_id, array $input): void
{
    $valores = [];
    foreach ($input as $clave => $v) {
        if (is_array($v)) {
            $v = implode(', ', array_filter(array_map(fn($x) => is_scalar($x) ? trim((string)$x) : '', $v), fn($x) => $x !== ''));
        }
        $valores[(string)$clave] = (string)$v;
    }
    $_SESSION['registro_borrador'] = ['id' => $registro_id, 'valores' => $valores];
}

/** Devuelve [clave => valor] del borrador de ese registro y lo descarta (se usa una sola vez). */
function registro_borrador_tomar(int $registro_id): array
{
    $b = $_SESSION['registro_borrador'] ?? null;
    unset($_SESSION['registro_borrador']);
    if (!is_array($b) || (int)($b['id'] ?? -1) !== $registro_id) return [];
    return is_array($b['valores'] ?? null) ? $b['valores'] : [];
}

/** Genera un ID aleatorio único para el campo "ID" (N.º 2). */
function registro_generar_id_registro(PDO $pdo): string
{
    for ($i = 0; $i < 15; $i++) {
        $candidato = 'ID-' . strtoupper(bin2hex(random_bytes(8)));
        $st = $pdo->prepare("SELECT 1 FROM registros WHERE id_registro = ? LIMIT 1");
        $st->execute([$candidato]);
        if (!$st->fetchColumn()) return $candidato;
    }
    return 'ID-' . strtoupper(bin2hex(random_bytes(12)));
}

/**
 * Crea un registro vacío y devuelve ['ok'=>bool,'id'=>int,'codigo'=>string,'msg'=>string].
 */
function registro_crear(PDO $pdo, array $u): array
{
    $pdo->beginTransaction();
    try {
        $id_registro = registro_generar_id_registro($pdo);
        $pdo->prepare("INSERT INTO registros (codigo, id_registro) VALUES (NULL, ?)")->execute([$id_registro]);
        $id = (int)$pdo->lastInsertId();
        $codigo = 'REG-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare("UPDATE registros SET codigo = ? WHERE id = ?")->execute([$codigo, $id]);
        $pdo->prepare(
            "INSERT INTO historial_eventos (registro_id, usuario_id, usuario_nombre, tipo, campo_clave, campo_etiqueta, valor_anterior, valor_nuevo)
             VALUES (?,?,?,'creacion',NULL,NULL,NULL,?)"
        )->execute([$id, $u['id'] ?? null, (string)($u['nombre'] ?? 'Sistema'), $codigo]);
        $pdo->commit();
        return ['ok' => true, 'id' => $id, 'codigo' => $codigo, 'msg' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'id' => 0, 'codigo' => '', 'msg' => $e->getMessage()];
    }
}

/** Valor tal como se muestra en el historial: formateado o "(vacío)". */
function registro_valor_historial(array $campo, string $crudo): string
{
    $v = trim($crudo);
    if ($v === '') return '(vacío)';
    if (($campo['tipo'] ?? '') === 'fecha') {
        $f = fmt_date($v);
        return $f === '—' ? $v : $f;
    }
    return $v;
}

/**
 * Frase legible de una fila de historial_eventos.
 * Ej.: Carlos Tejada ha cambiado el 'Estado de cupón pos pedido' de 'Enviado' a 'Pagado' el 29/12/26 a hs 10:30 Hs.
 */
function historial_frase(array $h): string
{
    $quien = (string)($h['usuario_nombre'] ?? 'Sistema');
    $fecha = evento_fecha_larga($h['creado_en'] ?? '');
    if (($h['tipo'] ?? '') === 'creacion') {
        $codigo = (string)($h['valor_nuevo'] ?? '');
        return trim($quien . ' ha creado el registro ' . $codigo . ' ' . $fecha);
    }
    $etiqueta = (string)($h['campo_etiqueta'] ?? '');
    $antes = (string)($h['valor_anterior'] ?? '(vacío)');
    $despues = (string)($h['valor_nuevo'] ?? '(vacío)');
    return trim($quien . " ha cambiado el '" . $etiqueta . "' de '" . $antes . "' a '" . $despues . "' " . $fecha);
}

/**
 * Frase del historial con las variables resaltadas en colores distintos.
 * Los textos se escapan con e().
 */
function historial_frase_html(array $h): string
{
    $quien = '<span class="font-semibold text-acentoClaro">' . e((string)($h['usuario_nombre'] ?? 'Sistema')) . '</span>';
    $fecha = '<span class="text-sky-300">' . e(evento_fecha_larga($h['creado_en'] ?? '')) . '</span>';
    if (($h['tipo'] ?? '') === 'creacion') {
        $codigo = '<span class="font-medium text-emerald-300">' . e((string)($h['valor_nuevo'] ?? '')) . '</span>';
        return $quien . ' <span class="text-white/60">ha creado el registro</span> ' . $codigo . ' ' . $fecha;
    }
    $etiqueta = '<span class="font-medium text-amber-300">' . e((string)($h['campo_etiqueta'] ?? '')) . '</span>';
    $antes = '<span class="font-medium text-emerald-300">' . e((string)($h['valor_anterior'] ?? '(vacío)')) . '</span>';
    $despues = '<span class="font-medium text-violet-300">' . e((string)($h['valor_nuevo'] ?? '(vacío)')) . '</span>';
    return $quien . ' <span class="text-white/60">ha cambiado el</span> \'' . $etiqueta . '\' '
        . '<span class="text-white/60">de</span> \'' . $antes . '\' '
        . '<span class="text-white/60">a</span> \'' . $despues . '\' ' . $fecha;
}

/**
 * Valida y normaliza los valores enviados para los campos editables.
 * Devuelve ['ok'=>bool,'msg'=>string,'cambios'=>[[campo, actual, nuevo],...],
 *           'campos'=>..., 'duplicadas'=>...].
 */
function registro_calcular_cambios(PDO $pdo, array $u, array $input, int $registro_id = 0, ?array $registro = null): array
{
    $campos = campos_panel_listar($pdo, true);
    $vals_nuevos = $registro_id > 0 ? (registros_campos_cargar($pdo, [$registro_id])[$registro_id] ?? []) : [];
    $duplicadas = campos_panel_etiquetas_duplicadas($campos);
    if ($registro === null) {
        $registro = $registro_id > 0 ? (registro_cargar($pdo, $registro_id) ?? []) : [];
    }

    $cambios = [];
    foreach ($campos as $campo) {
        if (!puede_editar_campo($u, $campo)) continue;
        if (campo_panel_bloqueado($campo)) continue; // ID y fechas calculadas: sólo servidor
        $clave = (string)$campo['clave'];
        if (!array_key_exists($clave, $input)) continue;

        $enviado = $input[$clave];
        $actual = campo_panel_valor_crudo($campo, $registro, $vals_nuevos);
        $etiqueta = (string)$campo['etiqueta'];
        $tipo = (string)$campo['tipo'];

        if ($tipo === 'checkbox') {
            $ops = campo_panel_opciones($campo);
            $vals = is_array($enviado) ? $enviado : explode(',', (string)$enviado);
            $limpios = [];
            foreach ($vals as $v) {
                $v = trim((string)$v);
                if ($v !== '' && in_array($v, $ops, true) && !in_array($v, $limpios, true)) $limpios[] = $v;
            }
            $nuevo = implode(', ', $limpios);
        } else {
            // Un campo que no es de casillas sólo admite un valor escalar.
            if (is_array($enviado)) $enviado = '';
            $nuevo = trim((string)$enviado);
            if ($tipo === 'texto_largo') {
                $nuevo = str_replace(["\r\n", "\r"], "\n", $nuevo);
            }
            if ($tipo === 'fecha' && $nuevo !== '') {
                $f = normalizar_fecha($nuevo);
                if ($f === null) {
                    return ['ok' => false, 'msg' => 'Fecha inválida en «' . $etiqueta . '».', 'cambios' => [], 'campos' => $campos, 'duplicadas' => $duplicadas];
                }
                $nuevo = $f;
            } elseif ($tipo === 'lista' && $nuevo !== '') {
                $ops = campo_panel_opciones($campo);
                if (!in_array($nuevo, $ops, true) && $nuevo !== $actual) {
                    return ['ok' => false, 'msg' => 'Opción inválida en «' . $etiqueta . '».', 'cambios' => [], 'campos' => $campos, 'duplicadas' => $duplicadas];
                }
            } elseif ($tipo === 'numero' && $nuevo !== '') {
                if (!preg_match('/^-?\d+(?:[.,]\d+)?$/', $nuevo)) {
                    return ['ok' => false, 'msg' => 'Valor numérico inválido en «' . $etiqueta . '».', 'cambios' => [], 'campos' => $campos, 'duplicadas' => $duplicadas];
                }
            }
            $max = campo_panel_max_largo($campo);
            if ($nuevo !== '' && mb_strlen($nuevo) > $max) {
                return ['ok' => false, 'msg' => '«' . $etiqueta . '» supera el máximo de ' . $max . ' caracteres.', 'cambios' => [], 'campos' => $campos, 'duplicadas' => $duplicadas];
            }
        }

        if ($nuevo === $actual) continue;
        $cambios[] = [$campo, $actual, $nuevo];
    }

    return ['ok' => true, 'msg' => '', 'cambios' => $cambios, 'campos' => $campos, 'duplicadas' => $duplicadas];
}

/** Aplica una lista de cambios y registra el historial (debe llamarse dentro de una transacción). */
function registro_aplicar_cambios(PDO $pdo, int $registro_id, array $u, array $cambios, array $duplicadas): void
{
    $stHist = $pdo->prepare(
        "INSERT INTO historial_eventos (registro_id, usuario_id, usuario_nombre, tipo, campo_clave, campo_etiqueta, valor_anterior, valor_nuevo)
         VALUES (?,?,?,'cambio',?,?,?,?)"
    );
    foreach ($cambios as [$campo, $antes, $despues]) {
        $col = $campo['columna'] ?? null;
        if ($col !== null) {
            if (!preg_match('/^[a-z0-9_]+$/', (string)$col)) throw new RuntimeException('Columna inválida.');
            $pdo->prepare("UPDATE registros SET `{$col}` = ? WHERE id = ?")
                ->execute([$despues === '' ? null : $despues, $registro_id]);
        } else {
            registros_campos_guardar($pdo, $registro_id, (string)$campo['clave'], $despues);
        }
        $stHist->execute([
            $registro_id,
            $u['id'] ?? null,
            (string)($u['nombre'] ?? 'Sistema'),
            (string)$campo['clave'],
            campo_panel_etiqueta_historial($campo, $duplicadas),
            registro_valor_historial($campo, $antes),
            registro_valor_historial($campo, $despues),
        ]);
    }
}

/**
 * Recalcula las fechas derivadas de Contención:
 *   fecha_comunicacion_45 = fecha_envio_30 + 15 días
 *   fecha_60              = fecha_comunicacion_45 + 15 días
 *   fecha_comunicacion_65 = fecha_60 + 15 días
 * Devuelve la cantidad de fechas que cambiaron.
 */
function registro_recalcular_fechas(PDO $pdo, int $registro_id, ?array $u, array $campos, array $duplicadas): int
{
    $st = $pdo->prepare("SELECT * FROM registros WHERE id = ?");
    $st->execute([$registro_id]);
    $reg = $st->fetch();
    if (!$reg) return 0;

    $por_clave = [];
    foreach ($campos as $c) $por_clave[(string)$c['clave']] = $c;

    $base = normalizar_fecha((string)($reg['fecha_envio_30'] ?? '')) ?? '';
    $sumar = static function (string $fecha, int $dias): string {
        if ($fecha === '') return '';
        $t = strtotime($fecha . ' 12:00:00');
        if ($t === false) return '';
        return date('Y-m-d', strtotime('+' . $dias . ' days', $t));
    };

    $f45 = $sumar($base, 15);
    $f60 = $sumar($f45, 15);
    $f65 = $sumar($f60, 15);
    $calculadas = [
        'fecha_comunicacion_45' => $f45,
        'fecha_60' => $f60,
        'fecha_comunicacion_65' => $f65,
    ];

    $stHist = null;
    if ($u !== null) {
        $stHist = $pdo->prepare(
            "INSERT INTO historial_eventos (registro_id, usuario_id, usuario_nombre, tipo, campo_clave, campo_etiqueta, valor_anterior, valor_nuevo)
             VALUES (?,?,?,'cambio',?,?,?,?)"
        );
    }

    $cambios = 0;
    foreach ($calculadas as $clave => $nuevo) {
        $campo = $por_clave[$clave] ?? null;
        if (!$campo) continue;
        $actual = (string)($reg[$clave] ?? '');
        if ($actual === $nuevo) continue;
        if (!preg_match('/^[a-z0-9_]+$/', $clave)) continue;
        $pdo->prepare("UPDATE registros SET `{$clave}` = ? WHERE id = ?")
            ->execute([$nuevo === '' ? null : $nuevo, $registro_id]);
        if ($stHist !== null) {
            $stHist->execute([
                $registro_id,
                $u['id'] ?? null,
                (string)($u['nombre'] ?? 'Sistema'),
                $clave,
                campo_panel_etiqueta_historial($campo, $duplicadas),
                registro_valor_historial($campo, $actual),
                registro_valor_historial($campo, $nuevo),
            ]);
        }
        $reg[$clave] = $nuevo;
        $cambios++;
    }
    return $cambios;
}

/**
 * Crea un registro nuevo y guarda en él los valores enviados (en una sola transacción).
 * Si no hay ningún valor para guardar no crea el registro.
 * Devuelve ['ok'=>bool,'id'=>int,'codigo'=>string,'msg'=>string,'cambios'=>int].
 */
function registro_crear_con_cambios(PDO $pdo, array $u, array $input): array
{
    $calc = registro_calcular_cambios($pdo, $u, $input, 0, []);
    if (!$calc['ok']) {
        return ['ok' => false, 'id' => 0, 'codigo' => '', 'msg' => $calc['msg'], 'cambios' => 0];
    }
    $cambios = $calc['cambios'];
    if (!$cambios) {
        return ['ok' => false, 'id' => 0, 'codigo' => '', 'msg' => 'Completá al menos un campo para crear el registro.', 'cambios' => 0];
    }

    $pdo->beginTransaction();
    try {
        $id_registro = registro_generar_id_registro($pdo);
        $pdo->prepare("INSERT INTO registros (codigo, id_registro) VALUES (NULL, ?)")->execute([$id_registro]);
        $id = (int)$pdo->lastInsertId();
        $codigo = 'REG-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare("UPDATE registros SET codigo = ? WHERE id = ?")->execute([$codigo, $id]);
        $pdo->prepare(
            "INSERT INTO historial_eventos (registro_id, usuario_id, usuario_nombre, tipo, campo_clave, campo_etiqueta, valor_anterior, valor_nuevo)
             VALUES (?,?,?,'creacion',NULL,NULL,NULL,?)"
        )->execute([$id, $u['id'] ?? null, (string)($u['nombre'] ?? 'Sistema'), $codigo]);

        registro_aplicar_cambios($pdo, $id, $u, $cambios, $calc['duplicadas']);
        registro_recalcular_fechas($pdo, $id, $u, $calc['campos'], $calc['duplicadas']);
        $pdo->prepare("UPDATE registros SET actualizado_en = NOW() WHERE id = ?")->execute([$id]);
        $pdo->commit();
        return ['ok' => true, 'id' => $id, 'codigo' => $codigo, 'msg' => '', 'cambios' => count($cambios)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'id' => 0, 'codigo' => '', 'msg' => 'No se pudo crear el registro: ' . $e->getMessage(), 'cambios' => 0];
    }
}

/**
 * Guarda los cambios enviados en $input (clave => valor) para los campos que
 * el usuario puede editar. Registra un evento por cada cambio real.
 * Devuelve ['ok'=>bool, 'msg'=>string, 'cambios'=>int].
 */
function registro_guardar_cambios(PDO $pdo, int $registro_id, array $u, array $input): array
{
    $registro = registro_cargar($pdo, $registro_id);
    if (!$registro) return ['ok' => false, 'msg' => 'Registro no encontrado.', 'cambios' => 0];

    $calc = registro_calcular_cambios($pdo, $u, $input, $registro_id, $registro);
    if (!$calc['ok']) return ['ok' => false, 'msg' => $calc['msg'], 'cambios' => 0];
    $cambios = $calc['cambios'];
    if (!$cambios) return ['ok' => true, 'msg' => 'Sin cambios.', 'cambios' => 0];

    $pdo->beginTransaction();
    try {
        registro_aplicar_cambios($pdo, $registro_id, $u, $cambios, $calc['duplicadas']);
        registro_recalcular_fechas($pdo, $registro_id, $u, $calc['campos'], $calc['duplicadas']);
        // Para campos nuevos el UPDATE de registros no ocurre solo: se toca igual.
        $pdo->prepare("UPDATE registros SET actualizado_en = NOW() WHERE id = ?")->execute([$registro_id]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Cambios guardados.', 'cambios' => count($cambios)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'No se pudo guardar: ' . $e->getMessage(), 'cambios' => 0];
    }
}
