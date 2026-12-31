<?php
// Excel (.xlsx) de la copia de seguridad: registros, comentarios, historial y
// usuarios (sin contraseñas), para consultar los datos sin restaurar la base.
// Se arma entero en memoria: el archivo sin cifrar no toca el disco.

const EXCEL_MAX_FILAS = 1048576;
const EXCEL_MAX_XML = 150 * 1024 * 1024; // tope por hoja en memoria
const EXCEL_TITULO = 1;
const EXCEL_FECHA = 2;
const EXCEL_FECHA_HORA = 3;

function excel_columna(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

/**
 * Celda de una fila. Las fechas van como fecha de Excel; todo lo demás como
 * texto, para no perder ceros a la izquierda ni ejecutar fórmulas.
 */
function excel_celda(string $ref, string $valor, int $estilo = 0): string
{
    if (trim($valor) === '') return '';
    if ($estilo === EXCEL_FECHA || $estilo === EXCEL_FECHA_HORA) {
        $t = strtotime($valor . ' UTC');
        // Excel no representa bien las fechas anteriores a marzo de 1900.
        if ($t !== false && $valor >= '1900-03-01') {
            return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . round($t / 86400 + 25569, 8) . '</v></c>';
        }
        $estilo = 0;
    }
    $valor = str_replace(["\r\n", "\r"], "\n", $valor);
    $valor = (string)preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $valor);
    $valor = mb_substr($valor, 0, 32767);
    return '<c r="' . $ref . '" t="inlineStr"' . ($estilo ? ' s="' . $estilo . '"' : '') . '><is><t xml:space="preserve">'
        . htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
}

/**
 * XML de una hoja. $estilos: índice de columna => EXCEL_FECHA | EXCEL_FECHA_HORA.
 */
function excel_hoja(array $titulos, iterable $filas, array $estilos = []): string
{
    $letras = array_map('excel_columna', array_keys($titulos));
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols><col min="1" max="' . count($titulos) . '" width="22" customWidth="1"/></cols><sheetData><row r="1">';
    foreach ($titulos as $i => $t) $xml .= excel_celda($letras[$i] . '1', $t, EXCEL_TITULO);
    $xml .= '</row>';

    $n = 1;
    foreach ($filas as $fila) {
        if (++$n > EXCEL_MAX_FILAS || strlen($xml) > EXCEL_MAX_XML) {
            throw new RuntimeException('hay demasiados datos para una hoja de Excel');
        }
        $xml .= '<row r="' . $n . '">';
        foreach ($fila as $i => $v) $xml .= excel_celda($letras[$i] . $n, (string)$v, $estilos[$i] ?? 0);
        $xml .= '</row>';
    }
    return $xml . '</sheetData><autoFilter ref="A1:' . end($letras) . $n . '"/></worksheet>';
}

/**
 * ZIP mínimo en memoria (ZipArchive solo escribe en disco). $archivos: [[nombre, comprimido, crc, largo], ...].
 */
function excel_zip(array $archivos): string
{
    $zip = '';
    $indice = '';
    foreach ($archivos as [$nombre, $datos, $crc, $largo]) {
        $comun = pack('vvvvvVVVvv', 20, 0, 8, 0, 33, $crc, strlen($datos), $largo, strlen($nombre), 0);
        $indice .= "PK\x01\x02" . pack('v', 20) . $comun . pack('vvvVV', 0, 0, 0, 0, strlen($zip)) . $nombre;
        $zip .= "PK\x03\x04" . $comun . $nombre . $datos;
    }
    $n = count($archivos);
    return $zip . $indice . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($indice), strlen($zip), 0);
}

/** Registros en lotes, con los valores de los campos nuevos. */
function excel_filas_registros(PDO $pdo, array $campos): Generator
{
    $ultimo = 0;
    while (true) {
        $st = $pdo->prepare('SELECT * FROM registros WHERE id > ? ORDER BY id LIMIT 1000');
        $st->execute([$ultimo]);
        $lote = $st->fetchAll();
        if (!$lote) return;
        $nuevos = registros_campos_cargar($pdo, array_column($lote, 'id'));
        foreach ($lote as $r) {
            $ultimo = (int)$r['id'];
            $fila = [$r['codigo'], $r['creado_en'], $r['actualizado_en']];
            foreach ($campos as $c) $fila[] = campo_panel_valor_crudo($c, $r, $nuevos[$ultimo] ?? []);
            yield $fila;
        }
    }
}

/** Filas de una consulta, de a una y con índices numéricos. */
function excel_filas_consulta(PDO $pdo, string $sql): Generator
{
    $st = $pdo->query($sql);
    while (($f = $st->fetch(PDO::FETCH_NUM)) !== false) yield $f;
}

/**
 * Devuelve el contenido del .xlsx con los datos del sistema.
 */
function copia_generar_excel(PDO $pdo): string
{
    $campos = campos_panel_listar($pdo, true);
    $duplicadas = campos_panel_etiquetas_duplicadas($campos);
    $titulos = ['Código', 'Creado', 'Actualizado'];
    $estilos = [1 => EXCEL_FECHA_HORA, 2 => EXCEL_FECHA_HORA];
    foreach ($campos as $c) {
        if ((string)$c['tipo'] === 'fecha') $estilos[count($titulos)] = EXCEL_FECHA;
        $titulos[] = campo_panel_etiqueta_historial($c, $duplicadas);
    }
    $roles = 'CASE rol';
    foreach (ROLES_LABEL as $rol => $etiqueta) $roles .= ' WHEN ' . $pdo->quote($rol) . ' THEN ' . $pdo->quote($etiqueta);
    $roles .= ' ELSE rol END';

    $hojas = [
        'Registros' => fn() => excel_hoja($titulos, excel_filas_registros($pdo, $campos), $estilos),
        'Comentarios' => fn() => excel_hoja(['Registro', 'Fecha', 'Autor', 'Email', 'Comentario'], excel_filas_consulta($pdo,
            'SELECT r.codigo, c.creado_en, c.autor_nombre, c.autor_email, c.texto FROM comentarios c JOIN registros r ON r.id = c.registro_id ORDER BY c.id'), [1 => EXCEL_FECHA_HORA]),
        'Historial' => fn() => excel_hoja(['Registro', 'Fecha', 'Usuario', 'Evento', 'Campo', 'Valor anterior', 'Valor nuevo'], excel_filas_consulta($pdo,
            "SELECT r.codigo, h.creado_en, h.usuario_nombre, IF(h.tipo = 'creacion', 'Creación', 'Cambio'), h.campo_etiqueta, h.valor_anterior, h.valor_nuevo
             FROM historial_eventos h JOIN registros r ON r.id = h.registro_id ORDER BY h.id"), [1 => EXCEL_FECHA_HORA]),
        // Sin password_hash: esta hoja es solo de consulta.
        'Usuarios' => fn() => excel_hoja(['Nombre', 'Email', 'Teléfono', 'Rol', 'Estado de la cuenta', 'Creado'], excel_filas_consulta($pdo,
            "SELECT nombre, email, telefono, $roles, REPLACE(estado_cuenta, 'pendiente_', 'pendiente de '), creado_en FROM usuarios ORDER BY id"), [5 => EXCEL_FECHA_HORA]),
    ];

    $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $ct = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    $archivos = [];
    $agregar = function (string $nombre, string $datos) use (&$archivos): void {
        $archivos[] = [$nombre, (string)gzdeflate($datos), crc32($datos), strlen($datos)];
    };

    $tipos = $lista = $rels = $filtros = '';
    $i = 0;
    foreach ($hojas as $nombre => $armar) {
        $i++;
        $xml = $armar();
        preg_match('/<autoFilter ref="A1:([A-Z]+)(\d+)"/', substr($xml, -100), $m);
        $filtros .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . ($i - 1) . '" hidden="1">' . $nombre . '!$A$1:$' . $m[1] . '$' . $m[2] . '</definedName>';
        $agregar("xl/worksheets/sheet$i.xml", $xml);
        unset($xml);
        $tipos .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="' . $ct . 'worksheet+xml"/>';
        $lista .= '<sheet name="' . $nombre . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="' . $rel . '/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
    }
    $agregar('[Content_Types].xml', $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="' . $ct . 'sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $ct . 'styles+xml"/>' . $tipos . '</Types>');
    $agregar('_rels/.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $agregar('xl/workbook.xml', $cab . '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets>' . $lista . '</sheets><definedNames>' . $filtros . '</definedNames></workbook>');
    $agregar('xl/_rels/workbook.xml.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
        . '<Relationship Id="rId' . ($i + 1) . '" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>');
    $agregar('xl/styles.xml', $cab . '<styleSheet xmlns="' . $main . '"><numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy\ hh:mm"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    return excel_zip($archivos);
}
