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
 * Crea un registro vacío y devuelve ['ok'=>bool,'id'=>int,'codigo'=>string,'msg'=>string].
 */
function registro_crear(PDO $pdo, array $u): array
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO registros (codigo) VALUES (NULL)")->execute();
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
 * Guarda los cambios enviados en $input (clave => valor) para los campos que
 * el usuario puede editar. Registra un evento por cada cambio real.
 * Devuelve ['ok'=>bool, 'msg'=>string, 'cambios'=>int].
 */
function registro_guardar_cambios(PDO $pdo, int $registro_id, array $u, array $input): array
{
    $registro = registro_cargar($pdo, $registro_id);
    if (!$registro) return ['ok' => false, 'msg' => 'Registro no encontrado.', 'cambios' => 0];

    $campos = campos_panel_listar($pdo, true);
    $vals_nuevos = registros_campos_cargar($pdo, [$registro_id])[$registro_id] ?? [];
    $duplicadas = campos_panel_etiquetas_duplicadas($campos);

    $cambios = [];
    foreach ($campos as $campo) {
        if (!puede_editar_campo($u, $campo)) continue;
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
                    return ['ok' => false, 'msg' => 'Fecha inválida en «' . $etiqueta . '».', 'cambios' => 0];
                }
                $nuevo = $f;
            } elseif ($tipo === 'lista' && $nuevo !== '') {
                $ops = campo_panel_opciones($campo);
                if (!in_array($nuevo, $ops, true) && $nuevo !== $actual) {
                    return ['ok' => false, 'msg' => 'Opción inválida en «' . $etiqueta . '».', 'cambios' => 0];
                }
            } elseif ($tipo === 'numero' && $nuevo !== '') {
                if (!preg_match('/^-?\d+(?:[.,]\d+)?$/', $nuevo)) {
                    return ['ok' => false, 'msg' => 'Valor numérico inválido en «' . $etiqueta . '».', 'cambios' => 0];
                }
            }
            $max = campo_panel_max_largo($campo);
            if ($nuevo !== '' && mb_strlen($nuevo) > $max) {
                return ['ok' => false, 'msg' => '«' . $etiqueta . '» supera el máximo de ' . $max . ' caracteres.', 'cambios' => 0];
            }
        }

        if ($nuevo === $actual) continue;
        $cambios[] = [$campo, $actual, $nuevo];
    }

    if (!$cambios) return ['ok' => true, 'msg' => 'Sin cambios.', 'cambios' => 0];

    $pdo->beginTransaction();
    try {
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
        // Para campos nuevos el UPDATE de registros no ocurre solo: se toca igual.
        $pdo->prepare("UPDATE registros SET actualizado_en = NOW() WHERE id = ?")->execute([$registro_id]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Cambios guardados.', 'cambios' => count($cambios)];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'msg' => 'No se pudo guardar: ' . $e->getMessage(), 'cambios' => 0];
    }
}
