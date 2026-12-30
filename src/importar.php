<?php
// Importación de registros desde CSV / XLSX / XLS:
// catálogo importable, emparejamiento de columnas y validación de filas.

const IMPORTAR_MAX_BYTES = 5 * 1024 * 1024; // 5 MB
const IMPORTAR_MAX_FILAS = 5000;
const IMPORTAR_MAX_COLUMNAS = 200;
const IMPORTAR_LOTE = 30; // filas por request al importar

// El esquema permite registros parciales, así que hoy no hay campos
// obligatorios. Si en el futuro se exige alguno, agregar su clave acá.
const IMPORTAR_CAMPOS_OBLIGATORIOS = [];

// ---------------------------------------------------------------------------
// Catálogo, sugerencias y validación
// ---------------------------------------------------------------------------

/** Campos activos que el usuario puede importar (editables y no automáticos). */
function importar_campos_disponibles(PDO $pdo, array $u): array
{
    $todos = campos_panel_listar($pdo, true);
    $duplicadas = campos_panel_etiquetas_duplicadas($todos);
    $out = [];
    foreach ($todos as $c) {
        if (campo_panel_bloqueado($c)) continue;
        if (!puede_editar_campo($u, $c)) continue;
        $out[] = [
            'clave'       => (string)$c['clave'],
            'etiqueta'    => (string)$c['etiqueta'],
            'etiqueta_ui' => campo_panel_etiqueta_historial($c, $duplicadas),
            'tipo'        => (string)$c['tipo'],
            'grupo'       => (string)$c['grupo'],
            'grupo_label' => GRUPOS_CAMPOS[$c['grupo']] ?? (string)$c['grupo'],
            'numero'      => !empty($c['numero']) ? (int)$c['numero'] : null,
        ];
    }
    return $out;
}

/** Campos completos del catálogo que el usuario puede importar (clave => fila). */
function importar_campos_para_validar(PDO $pdo, array $u): array
{
    $out = [];
    foreach (campos_panel_listar($pdo, true) as $c) {
        if (campo_panel_bloqueado($c)) continue;
        if (!puede_editar_campo($u, $c)) continue;
        $out[(string)$c['clave']] = $c;
    }
    return $out;
}

/** Normaliza texto para comparar encabezados y opciones (sin acentos ni signos). */
function importar_normalizar(string $texto): string
{
    $t = trim($texto);
    if ($t === '') return '';
    $t = mb_strtolower($t, 'UTF-8');
    $t = strtr($t, [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
        'à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','â'=>'a','ê'=>'e',
        'î'=>'i','ô'=>'o','û'=>'u','ç'=>'c',
    ]);
    if (function_exists('iconv')) {
        $c = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        if ($c !== false) $t = $c;
    }
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim((string)$t);
}

/**
 * Sugiere un mapeo automático columna del archivo -> campo del catálogo.
 * Devuelve un array indexado por número de columna con la clave o ''.
 */
function importar_sugerir_mapeo(array $headers, array $campos): array
{
    $sug = array_fill(0, count($headers), '');
    $candidatos = [];

    foreach ($headers as $i => $h) {
        $orig = (string)$h;
        $num = null;
        if (preg_match('/\(\s*n\.?\s*[º°o]\s*(\d+)\s*\)/iu', $orig, $m)) {
            $num = (int)$m[1];
            $orig = trim((string)preg_replace('/\(\s*n\.?\s*[º°o]\s*\d+\s*\)/iu', '', $orig));
        }
        $norm = importar_normalizar($orig);
        if ($norm === '') continue;

        foreach ($campos as $c) {
            $nEt = importar_normalizar((string)$c['etiqueta']);
            $nCl = importar_normalizar(str_replace('_', ' ', (string)$c['clave']));
            $score = 0.0;

            // Si el encabezado trae "N.º X" (como la exportación CSV), sólo
            // puede corresponder a un campo con ese número original.
            if ($num !== null && (empty($c['numero']) || (int)$c['numero'] !== $num)) {
                continue;
            }
            if ($norm === $nEt || $norm === $nCl) {
                $score = 100.0;
            } elseif (mb_strlen($norm) >= 4) {
                similar_text($norm, $nEt, $pct1);
                similar_text($norm, $nCl, $pct2);
                $pct = max($pct1, $pct2);
                if ($pct >= 82.0) $score = $pct;
            }

            if ($score > 0) {
                $candidatos[] = ['col' => (int)$i, 'clave' => (string)$c['clave'], 'score' => $score];
            }
        }
    }

    usort($candidatos, fn($a, $b) => $b['score'] <=> $a['score']);
    $usados = [];
    foreach ($candidatos as $cd) {
        if ($sug[$cd['col']] !== '' || isset($usados[$cd['clave']])) continue;
        $sug[$cd['col']] = $cd['clave'];
        $usados[$cd['clave']] = true;
    }
    return $sug;
}

/** Normaliza el mapeo recibido del cliente: [colIndex => clave]. */
function importar_mapeo_limpiar($mapeo, array $campos_por_clave, int $total_columnas): array
{
    if (is_string($mapeo)) $mapeo = json_decode($mapeo, true);
    if (!is_array($mapeo)) return [];
    $out = [];
    foreach ($mapeo as $col => $clave) {
        $col = (int)$col;
        $clave = trim((string)$clave);
        if ($clave === '' || $col < 0 || $col >= $total_columnas) continue;
        if (!isset($campos_por_clave[$clave])) continue;
        $out[$col] = $clave;
    }
    ksort($out);
    return $out;
}

/** Devuelve la primera clave duplicada del mapeo, o '' si no hay. */
function importar_mapeo_duplicado(array $mapa): string
{
    $vistos = [];
    foreach ($mapa as $clave) {
        if (isset($vistos[$clave])) return $clave;
        $vistos[$clave] = true;
    }
    return '';
}

/**
 * Convierte una fecha de texto a 'Y-m-d'. Acepta formatos habituales
 * (dd/mm/aaaa, dd-mm-aa, aaaa-mm-dd, con hora) y seriales de Excel.
 */
function importar_fecha_normalizar(string $valor): ?string
{
    $v = trim($valor);
    if ($v === '') return null;
    // Quita hora final tipo " 10:30", " 10:30:00", " 10:30 a. m.".
    $v = preg_replace('/\s+\d{1,2}:\d{2}(?::\d{2})?(?:\s*[ap]\.?\s*m\.?)?$/iu', '', $v);
    $v = trim((string)$v);
    if ($v === '') return null;

    // Serial de Excel (solo si el valor es un número de 5 dígitos).
    if (preg_match('/^\d{5}(?:\.\d+)?$/', $v)) {
        $f = importar_serial_a_fecha((float)$v, false);
        return $f !== '' ? $f : null;
    }

    if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $v, $m)) {
        $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3];
    } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})$/', $v, $m)) {
        $d = (int)$m[1]; $mo = (int)$m[2]; $y = (int)$m[3];
        if (strlen($m[3]) === 2) $y += ($y <= 69 ? 2000 : 1900);
    } else {
        return null;
    }

    if (!checkdate($mo, $d, $y)) return null;
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}

/** Convierte un serial de fecha de Excel a 'Y-m-d'. */
function importar_serial_a_fecha(float $serial, bool $date1904 = false): string
{
    if (!is_finite($serial) || $serial <= 0 || $serial > 2958465) return '';
    $dias = (int)floor($serial);
    try {
        $tz = new DateTimeZone('UTC');
        $dt = new DateTime($date1904 ? '1904-01-01 12:00:00' : '1899-12-30 12:00:00', $tz);
        $dt->modify('+' . $dias . ' days');
        return $dt->format('Y-m-d');
    } catch (Throwable $e) {
        return '';
    }
}

/** Formatea el resultado numérico de una celda de Excel sin notación científica. */
function importar_formatear_numero(float $n): string
{
    if (!is_finite($n)) return '';
    if (abs($n - round($n)) < 1e-9 && abs($n) < 1e15) {
        return (string)(int)round($n);
    }
    $s = rtrim(rtrim(sprintf('%.10F', $n), '0'), '.');
    if ($s === '-0') $s = '0';
    return $s;
}

/**
 * ¿El valor es un relleno de planilla y no un dato? Los Excel con fórmulas
 * dejan 0 en las celdas vacías, y 15, 30… (o fechas de 1900) donde se suman
 * días a una fecha vacía. En los campos creados por el Administrador el 0 de
 * texto o número se respeta, porque puede ser un valor real.
 */
function importar_es_relleno(array $campo, string $raw): bool
{
    $tipo = (string)$campo['tipo'];
    $es_cero = (bool)preg_match('/^0(?:[.,]0+)?$/', $raw);

    if ($tipo === 'fecha') {
        if (preg_match('/^\d{1,3}(?:[.,]\d+)?$/', $raw)) return true;
        if (preg_match('/^0{1,2}[\/\-.]0?1[\/\-.](?:19)?00(?:\s|$)/', $raw)) return true; // 00/01/1900
        $f = importar_fecha_normalizar($raw);
        return $f !== null && $f < '1903-01-01';
    }
    if ($tipo === 'lista' || $tipo === 'checkbox') {
        return $es_cero && !in_array($raw, campo_panel_opciones($campo), true);
    }
    return $es_cero && !empty($campo['protegido']);
}

/**
 * Valida y normaliza una fila del archivo según el mapeo.
 * Devuelve ['ok'=>bool,'input'=>[clave=>valor],'vacio'=>bool,'msg'=>string,'rellenos'=>int].
 */
function importar_validar_fila(array $fila, array $mapa, array $campos_por_clave): array
{
    $input = [];
    $rellenos = 0;
    foreach ($mapa as $col => $clave) {
        $campo = $campos_por_clave[$clave] ?? null;
        if (!$campo) continue;
        $raw = (string)($fila[$col] ?? '');
        $raw = trim($raw);
        if ($raw === '') continue;
        if (importar_es_relleno($campo, $raw)) { $rellenos++; continue; }

        $etiqueta = '';
        $etiquetaDe = static function () use (&$etiqueta, $campo, $campos_por_clave): string {
            if ($etiqueta === '') {
                $etiqueta = campo_panel_etiqueta_historial($campo, campos_panel_etiquetas_duplicadas(array_values($campos_por_clave)));
            }
            return $etiqueta;
        };
        $tipo = (string)$campo['tipo'];
        $valor = $raw;

        if ($tipo === 'fecha') {
            $f = importar_fecha_normalizar($raw);
            if ($f === null) {
                return ['ok' => false, 'input' => [], 'vacio' => false,
                    'msg' => 'Fecha inválida en «' . $etiquetaDe() . '»: «' . mb_substr($raw, 0, 60) . '».'];
            }
            $valor = $f;
        } elseif ($tipo === 'lista') {
            $ops = campo_panel_opciones($campo);
            $normRaw = importar_normalizar($raw);
            $encontrada = null;
            foreach ($ops as $op) {
                if (importar_normalizar($op) === $normRaw) { $encontrada = $op; break; }
            }
            if ($encontrada === null) {
                return ['ok' => false, 'input' => [], 'vacio' => false,
                    'msg' => 'Opción inválida en «' . $etiquetaDe() . '»: «' . mb_substr($raw, 0, 60) . '». Valores permitidos: ' . implode(', ', $ops) . '.'];
            }
            $valor = $encontrada;
        } elseif ($tipo === 'checkbox') {
            $ops = campo_panel_opciones($campo);
            $partes = preg_split('/[;|]+|,(?![^()]*\))/u', $raw);
            if ($partes === false) $partes = [$raw];
            $elegidas = [];
            foreach ($partes as $parte) {
                $parte = trim((string)$parte);
                if ($parte === '') continue;
                $normParte = importar_normalizar($parte);
                $ok = null;
                foreach ($ops as $op) {
                    if (importar_normalizar($op) === $normParte) { $ok = $op; break; }
                }
                if ($ok === null) {
                    return ['ok' => false, 'input' => [], 'vacio' => false,
                        'msg' => 'Opción inválida en «' . $etiquetaDe() . '»: «' . mb_substr($parte, 0, 60) . '».'];
                }
                if (!in_array($ok, $elegidas, true)) $elegidas[] = $ok;
            }
            if (!$elegidas) continue;
            $valor = implode(', ', $elegidas);
        } elseif ($tipo === 'numero') {
            if (!preg_match('/^-?\d+(?:[.,]\d+)?$/', $raw)) {
                return ['ok' => false, 'input' => [], 'vacio' => false,
                    'msg' => 'Valor numérico inválido en «' . $etiquetaDe() . '»: «' . mb_substr($raw, 0, 60) . '».'];
            }
            $valor = $raw;
        } elseif ($tipo === 'texto_largo') {
            $valor = str_replace(["\r\n", "\r"], "\n", $raw);
        }

        $max = campo_panel_max_largo($campo);
        if (mb_strlen($valor) > $max) {
            return ['ok' => false, 'input' => [], 'vacio' => false,
                'msg' => '«' . $etiquetaDe() . '» supera el máximo de ' . $max . ' caracteres (fila con ' . mb_strlen($valor) . ').'];
        }
        $input[$clave] = $valor;
    }

    return ['ok' => true, 'input' => $input, 'vacio' => !$input, 'msg' => '', 'rellenos' => $rellenos];
}

/**
 * Valida todas las filas sin escribir en la base.
 * Devuelve totales, primeros errores y una muestra de filas válidas.
 */
function importar_validar_todo(array $filas, array $mapa, array $campos_por_clave, int $max_errores = 20, int $max_muestra = 5): array
{
    $validas = 0; $invalidas = 0; $vacias = 0; $rellenos = 0;
    $errores = []; $muestra = [];
    $duplicadas = campos_panel_etiquetas_duplicadas(array_values($campos_por_clave));

    foreach ($filas as $i => $fila) {
        $res = importar_validar_fila($fila, $mapa, $campos_por_clave);
        if (!$res['ok']) {
            $invalidas++;
            if (count($errores) < $max_errores) {
                $errores[] = ['fila' => $i + 2, 'msg' => $res['msg']];
            }
            continue;
        }
        if ($res['vacio']) { $vacias++; continue; }
        $validas++;
        $rellenos += (int)$res['rellenos'];
        if (count($muestra) < $max_muestra) {
            $valores = [];
            foreach ($mapa as $col => $clave) {
                if (!isset($res['input'][$clave])) continue;
                $campo = $campos_por_clave[$clave] ?? null;
                if (!$campo) continue;
                $valores[] = [
                    'etiqueta' => campo_panel_etiqueta_historial($campo, $duplicadas),
                    'valor' => (string)$res['input'][$clave],
                ];
            }
            $muestra[] = ['fila' => $i + 2, 'valores' => $valores];
        }
    }

    return [
        'total'     => count($filas),
        'validas'   => $validas,
        'invalidas' => $invalidas,
        'vacias'    => $vacias,
        'rellenos'  => $rellenos,
        'errores'   => $errores,
        'muestra'   => $muestra,
    ];
}

/**
 * Importa un lote de filas (desde $offset) creando registros reales con
 * historial y permisos, igual que la tarjeta. Devuelve el resultado del lote.
 */
function importar_procesar_lote(PDO $pdo, array $u, array $filas, array $mapa, array $campos_por_clave, int $offset): array
{
    $lote = IMPORTAR_LOTE;
    $total = count($filas);
    $fin = min($total, $offset + $lote);
    $insertados = 0; $errores = 0; $vacias = 0;
    $detalle = [];

    for ($i = $offset; $i < $fin; $i++) {
        $res = importar_validar_fila($filas[$i] ?? [], $mapa, $campos_por_clave);
        if (!$res['ok']) {
            $errores++;
            if (count($detalle) < 10) $detalle[] = ['fila' => $i + 2, 'msg' => $res['msg']];
            continue;
        }
        if ($res['vacio']) { $vacias++; continue; }

        $creado = registro_crear_con_cambios($pdo, $u, $res['input']);
        if (!$creado['ok']) {
            $errores++;
            if (count($detalle) < 10) {
                $detalle[] = ['fila' => $i + 2, 'msg' => (string)($creado['msg'] ?? 'No se pudo crear el registro.')];
            }
            continue;
        }
        $insertados++;
    }

    return [
        'siguiente'  => $fin,
        'total'      => $total,
        'insertados' => $insertados,
        'errores'    => $errores,
        'vacias'     => $vacias,
        'detalle'    => $detalle,
        'finalizado' => $fin >= $total,
    ];
}
