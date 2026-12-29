<?php
// Exportaciones del panel:
//   - tipo=csv : registros filtrados, todas las columnas del catálogo (cualquier usuario).
//   - tipo=sql : volcado MySQL de registros filtrados + tablas relacionadas (solo Administrador).
require_once __DIR__ . '/../src/bootstrap.php';
require_auth();

$u = current_user();
$tipo = (string)($_GET['tipo'] ?? 'csv');
if (!in_array($tipo, ['csv', 'sql'], true)) {
    http_response_code(400);
    echo 'Tipo de exportación inválido.';
    exit;
}
if ($tipo === 'sql' && !es_admin($u)) {
    http_response_code(403);
    echo 'Solo el Administrador puede exportar la base MySQL.';
    exit;
}

$campos = campos_panel_listar($pdo, true);
$filtros = panel_filtros_leer($_GET, $campos);
$registros = panel_registros_listar($pdo, $campos, $filtros, 100000);
$ids = array_map(fn($r) => (int)$r['id'], $registros);
$valores_nuevos = registros_campos_cargar($pdo, $ids);
$sello = date('Ymd_His');

if ($tipo === 'csv') {
    @set_time_limit(120);
    $nombre = 'adjudicados_contencion_' . $sello . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    // BOM UTF-8 para que Excel reconozca los acentos.
    fwrite($out, "\xEF\xBB\xBF");

    $duplicadas = campos_panel_etiquetas_duplicadas($campos);
    $encabezado = ['Código', 'Creado', 'Actualizado'];
    foreach ($campos as $c) {
        $encabezado[] = campo_panel_etiqueta_historial($c, $duplicadas);
    }
    fputcsv($out, $encabezado, ';', '"', '\\');

    foreach ($registros as $r) {
        $rid = (int)$r['id'];
        $vn = $valores_nuevos[$rid] ?? [];
        $fila = [
            (string)$r['codigo'],
            fmt_datetime((string)$r['creado_en']),
            fmt_datetime((string)$r['actualizado_en']),
        ];
        foreach ($campos as $c) {
            $v = campo_panel_valor_crudo($c, $r, $vn);
            if ((string)$c['tipo'] === 'fecha' && trim($v) !== '') {
                $fila[] = fmt_date($v);
            } else {
                $fila[] = $v;
            }
        }
        fputcsv($out, $fila, ';', '"', '\\');
    }
    fclose($out);
    exit;
}

// ---------------------------------------------------------------------------
// Volcado MySQL (SQL)
// ---------------------------------------------------------------------------
@set_time_limit(180);
$nombre = 'adjudicados_contencion_' . $sello . '.sql';
header('Content-Type: application/sql; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Cache-Control: no-store');

function sql_valor(PDO $pdo, $v): string
{
    if ($v === null) return 'NULL';
    return $pdo->quote((string)$v);
}

function sql_insert(PDO $pdo, string $tabla, array $filas): void
{
    if (!$filas) return;
    $cols = array_keys($filas[0]);
    $colsSql = implode(', ', array_map(fn($c) => '`' . $c . '`', $cols));
    $bloques = [];
    foreach ($filas as $fila) {
        $vals = [];
        foreach ($cols as $c) $vals[] = sql_valor($pdo, $fila[$c] ?? null);
        $bloques[] = '(' . implode(', ', $vals) . ')';
    }
    echo "INSERT INTO `{$tabla}` ({$colsSql}) VALUES\n" . implode(",\n", $bloques) . ";\n\n";
}

echo "-- =============================================================================\n";
echo "-- Exportación MySQL · FADUA S.A. (Registos de Adjudicados y Contención - Plan de Ahorro Salta)\n";
echo "-- Generado: " . date('d/m/Y H:i:s') . " por " . str_replace(["\r", "\n"], ' ', (string)$u['nombre']) . "\n";
echo "-- Registros exportados: " . count($ids) . " (según filtros aplicados en el panel)\n";
echo "-- Tablas: campos_panel, registros, registros_campos, historial_eventos, comentarios\n";
echo "-- Restaurar con: mysql -u USUARIO -p BASE < archivo.sql\n";
echo "-- =============================================================================\n\n";
echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

// Estructura + datos de campos_panel (catálogo completo, incluso inactivos).
$tablas = ['campos_panel', 'registros', 'registros_campos', 'historial_eventos', 'comentarios'];
foreach ($tablas as $t) {
    $create = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch(PDO::FETCH_NUM);
    echo "DROP TABLE IF EXISTS `{$t}`;\n";
    echo $create[1] . ";\n\n";
}

sql_insert($pdo, 'campos_panel', $pdo->query("SELECT * FROM campos_panel ORDER BY id")->fetchAll());
sql_insert($pdo, 'registros', $registros);

if ($ids) {
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT * FROM registros_campos WHERE registro_id IN ($ph) ORDER BY id");
    $st->execute($ids);
    sql_insert($pdo, 'registros_campos', $st->fetchAll());

    $st = $pdo->prepare("SELECT * FROM historial_eventos WHERE registro_id IN ($ph) ORDER BY id");
    $st->execute($ids);
    sql_insert($pdo, 'historial_eventos', $st->fetchAll());

    $st = $pdo->prepare("SELECT * FROM comentarios WHERE registro_id IN ($ph) ORDER BY id");
    $st->execute($ids);
    sql_insert($pdo, 'comentarios', $st->fetchAll());
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
exit;
