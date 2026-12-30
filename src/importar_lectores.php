<?php
// Lectores de archivos para la importación: CSV, XLSX, XLS (BIFF/OLE) y
// variantes HTML/SpreadsheetML que suelen venir con extensión .xls.

/** Punto de entrada: lee el archivo y devuelve filas crudas (incluye encabezado). */
function importar_leer_archivo(string $path, string $nombre_original): array
{
    $ext = strtolower(pathinfo($nombre_original, PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
        throw new RuntimeException('Formato no permitido. Usá un archivo .csv, .xlsx o .xls.');
    }
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('No se pudo leer el archivo subido.');
    }
    $size = (int)filesize($path);
    if ($size <= 0) throw new RuntimeException('El archivo está vacío.');
    if ($size > IMPORTAR_MAX_BYTES) {
        throw new RuntimeException('El archivo supera el tamaño máximo de ' . (IMPORTAR_MAX_BYTES / 1048576) . ' MB.');
    }

    $fh = fopen($path, 'rb');
    $cab = $fh ? fread($fh, 8) : '';
    if ($fh) fclose($fh);
    $cab = (string)$cab;

    if ($ext === 'csv') {
        return ['filas' => importar_csv($path), 'formato' => 'CSV'];
    }
    if (substr($cab, 0, 4) === "PK\x03\x04") {
        return ['filas' => importar_xlsx($path), 'formato' => 'XLSX'];
    }
    if ($cab === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
        return ['filas' => importar_xls($path), 'formato' => 'XLS'];
    }
    if ($ext === 'xlsx') {
        throw new RuntimeException('El archivo .xlsx no es válido o está dañado.');
    }
    // .xls que en realidad llega como XML SpreadsheetML, tabla HTML o texto.
    $raw = (string)file_get_contents($path);
    if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3);
    $ini = ltrim(substr($raw, 0, 600));
    if ($ini !== '' && ($ini[0] === '<')) {
        return ['filas' => importar_xml_o_html($raw), 'formato' => 'XML/HTML (.xls)'];
    }
    return ['filas' => importar_csv($path), 'formato' => 'Texto (.xls)'];
}

/** Limpia una celda: quita bytes nulos, normaliza a UTF-8 y recorta extremos. */
function importar_limpiar_celda($v): string
{
    if ($v === null) return '';
    $s = is_bool($v) ? ($v ? '1' : '0') : (string)$v;
    $s = str_replace("\0", '', $s);
    if ($s !== '' && !mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    $s = str_replace("\xC2\xA0", ' ', $s);
    return trim($s);
}

/** Detecta el separador de un CSV mirando la primera línea (respeta comillas). */
function importar_detectar_delimitador(string $linea): string
{
    $conteo = [';' => 0, ',' => 0, "\t" => 0];
    $enComillas = false;
    $largo = strlen($linea);
    for ($i = 0; $i < $largo; $i++) {
        $c = $linea[$i];
        if ($c === '"') { $enComillas = !$enComillas; continue; }
        if (!$enComillas && isset($conteo[$c])) $conteo[$c]++;
    }
    arsort($conteo);
    $mejor = (string)array_key_first($conteo);
    return $conteo[$mejor] > 0 ? $mejor : ',';
}

/** Lee un CSV (; , o tabulador) con detección de BOM/UTF-16/codificación. */
function importar_csv(string $path): array
{
    $raw = (string)file_get_contents($path);
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    } elseif (str_starts_with($raw, "\xFF\xFE")) {
        $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    } elseif (str_starts_with($raw, "\xFE\xFF")) {
        $raw = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    } elseif ($raw !== '' && !mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    $fh = fopen('php://temp', 'r+b');
    if (!$fh) throw new RuntimeException('No se pudo procesar el CSV.');
    fwrite($fh, $raw);
    rewind($fh);

    $primera = '';
    while (($linea = fgets($fh)) !== false) {
        if (trim($linea) !== '') { $primera = (string)$linea; break; }
    }
    $delim = importar_detectar_delimitador($primera);
    rewind($fh);

    $rows = [];
    while (($fila = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        if ($fila === [null]) continue;
        $limpia = array_map('importar_limpiar_celda', $fila);
        if (implode('', $limpia) === '') continue;
        $rows[] = $limpia;
    }
    fclose($fh);
    if (!$rows) throw new RuntimeException('El CSV no tiene datos para importar.');
    return $rows;
}

/** Parsea XML SpreadsheetML 2003 o una tabla HTML (archivos .xls "falsos"). */
function importar_xml_o_html(string $raw): array
{
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    if (stripos($raw, 'urn:schemas-microsoft-com:office:spreadsheet') !== false) {
        $ok = $doc->loadXML($raw, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        if (!$ok) throw new RuntimeException('El archivo XML de Excel no es válido.');
        $xp = new DOMXPath($doc);
        $tabla = $xp->query('(//*[local-name()="Worksheet"][1]//*[local-name()="Table"])[1]')->item(0);
        if (!$tabla) throw new RuntimeException('No se encontró una hoja con datos en el archivo.');
        $rows = [];
        foreach ($xp->query('.//*[local-name()="Row"]', $tabla) as $row) {
            $fila = [];
            $col = 0;
            foreach ($xp->query('./*[local-name()="Cell"]', $row) as $cell) {
                $idx = $cell->attributes?->getNamedItem('Index')?->nodeValue ?? $cell->getAttribute('ss:Index');
                if ($idx !== '' && (int)$idx > 0) $col = (int)$idx - 1;
                $data = $xp->query('./*[local-name()="Data"]', $cell)->item(0);
                $val = $data ? importar_limpiar_celda($data->textContent) : '';
                $fila[$col] = $val;
                $col++;
            }
            if (!$fila) continue;
            $max = max(array_keys($fila));
            $out = [];
            for ($i = 0; $i <= $max; $i++) $out[$i] = (string)($fila[$i] ?? '');
            if (implode('', $out) !== '') $rows[] = $out;
        }
        if (!$rows) throw new RuntimeException('El archivo XML no tiene filas para importar.');
        return $rows;
    }

    // Tabla HTML (muchos sistemas exportan .xls así).
    $html = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $raw . '</body></html>';
    $ok = $doc->loadHTML($html, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors(); libxml_internal_errors_restore($prev);
    if (!$ok) throw new RuntimeException('No se pudo interpretar el archivo como tabla.');
    $xp = new DOMXPath($doc);
    $tabla = $xp->query('//table')->item(0);
    if (!$tabla) throw new RuntimeException('No se encontró una tabla en el archivo.');
    $rows = [];
    foreach ($xp->query('.//tr', $tabla) as $tr) {
        $fila = [];
        foreach ($xp->query('./th|./td', $tr) as $td) {
            $fila[] = importar_limpiar_celda($td->textContent);
        }
        if ($fila && implode('', $fila) !== '') $rows[] = $fila;
    }
    if (!$rows) throw new RuntimeException('La tabla no tiene filas para importar.');
    return $rows;
}

function libxml_internal_errors_restore($prev): void
{
    libxml_use_internal_errors($prev);
}

/**
 * Convierte las filas crudas en [headers, rows] normalizados:
 * encabezados únicos, filas completas, límites de filas/columnas.
 */
function importar_normalizar_tabla(array $rows): array
{
    $rows = array_values(array_filter($rows, fn($f) => is_array($f) && implode('', array_map(fn($c) => trim((string)$c), $f)) !== ''));
    if (!$rows) throw new RuntimeException('El archivo está vacío o no tiene filas con datos.');
    if (count($rows) < 2) throw new RuntimeException('El archivo solo tiene la fila de encabezados; no hay registros para importar.');

    $header = array_shift($rows);
    $maxCols = count($header);
    foreach (array_slice($rows, 0, 200) as $r) $maxCols = max($maxCols, count($r));
    // Buscar la última columna con datos en cualquier fila (hasta 200).
    $maxCols = min($maxCols, IMPORTAR_MAX_COLUMNAS);
    if ($maxCols > IMPORTAR_MAX_COLUMNAS) {
        throw new RuntimeException('El archivo tiene más de ' . IMPORTAR_MAX_COLUMNAS . ' columnas.');
    }

    $headers = [];
    $usados = [];
    for ($i = 0; $i < $maxCols; $i++) {
        $h = importar_limpiar_celda($header[$i] ?? '');
        if ($h === '') $h = 'Columna ' . ($i + 1);
        if (mb_strlen($h) > 160) $h = mb_substr($h, 0, 157) . '…';
        $base = $h; $n = 2;
        while (isset($usados[mb_strtolower($h, 'UTF-8')])) {
            $h = $base . ' (' . $n . ')'; $n++;
        }
        $usados[mb_strtolower($h, 'UTF-8')] = true;
        $headers[] = $h;
    }

    // Recortar columnas finales que quedaron totalmente vacías en los datos.
    $ultimaConDatos = -1;
    foreach (array_slice($rows, 0, 500) as $r) {
        $max = min(count($r), $maxCols) - 1;
        for ($i = $max; $i > $ultimaConDatos; $i--) {
            if (trim((string)($r[$i] ?? '')) !== '') { $ultimaConDatos = $i; break; }
        }
    }
    if ($ultimaConDatos < 0) {
        throw new RuntimeException('El archivo no tiene datos en las filas.');
    }
    $ancho = $ultimaConDatos + 1;
    // Si el encabezado tenía más columnas que los datos, conservarlas.
    $ancho = max($ancho, 1);
    $headers = array_slice($headers, 0, $ancho);

    if (count($rows) > IMPORTAR_MAX_FILAS) {
        throw new RuntimeException('El archivo tiene ' . count($rows) . ' filas y el máximo permitido es ' . IMPORTAR_MAX_FILAS . '.');
    }

    $out = [];
    foreach ($rows as $r) {
        $fila = [];
        for ($i = 0; $i < $ancho; $i++) $fila[$i] = importar_limpiar_celda($r[$i] ?? '');
        if (implode('', $fila) === '') continue;
        $out[] = $fila;
    }
    if (!$out) throw new RuntimeException('El archivo no tiene filas con datos.');

    return ['headers' => $headers, 'rows' => $out, 'columnas' => $ancho];
}

// ---------------------------------------------------------------------------
// XLSX (Office Open XML: ZIP + XML)
// ---------------------------------------------------------------------------

/** ¿Un numFmt de Excel corresponde a fecha/hora? */
function importar_es_formato_fecha(int $id, string $code = ''): bool
{
    $builtin = [14,15,16,17,18,19,20,21,22,27,28,29,30,31,32,33,34,35,36,45,46,47,50,51,52,53,54,55,56,57,58];
    if (in_array($id, $builtin, true)) return true;
    if ($code === '') return false;
    $limpio = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $code);
    $limpio = (string)$limpio;
    if (stripos($limpio, 'general') !== false) return false;
    return (bool)preg_match('/[ymdhs]/i', $limpio);
}

/** Encuentra la primera hoja del libro XLSX y devuelve su ruta dentro del ZIP. */
function importar_xlsx_ruta_hoja(ZipArchive $zip): string
{
    $ruta = '';
    $wb = $zip->getFromName('xl/workbook.xml');
    if ($wb !== false) {
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        if (@$doc->loadXML($wb, LIBXML_NONET | LIBXML_COMPACT)) {
            $ns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $hoja = $doc->getElementsByTagNameNS('*', 'sheet')->item(0);
            $rid = '';
            if ($hoja) {
                $rid = (string)$hoja->getAttributeNS($ns, 'id');
                if ($rid === '' && $hoja->attributes) {
                    foreach ($hoja->attributes as $attr) {
                        if (strtolower($attr->localName ?? '') === 'id') { $rid = (string)$attr->value; break; }
                    }
                }
            }
            $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if ($rid !== '' && $rels !== false) {
                $rdoc = new DOMDocument();
                if (@$rdoc->loadXML($rels, LIBXML_NONET | LIBXML_COMPACT)) {
                    foreach ($rdoc->getElementsByTagNameNS('*', 'Relationship') as $rel) {
                        if ((string)$rel->getAttribute('Id') !== $rid) continue;
                        $target = str_replace('\\', '/', (string)$rel->getAttribute('Target'));
                        if ($target === '') break;
                        $ruta = $target[0] === '/' ? ltrim($target, '/') : (str_starts_with($target, 'xl/') ? $target : 'xl/' . $target);
                        $partes = [];
                        foreach (explode('/', $ruta) as $p) {
                            if ($p === '' || $p === '.') continue;
                            if ($p === '..') { array_pop($partes); continue; }
                            $partes[] = $p;
                        }
                        $ruta = implode('/', $partes);
                        break;
                    }
                }
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
    }
    if ($ruta !== '' && $zip->locateName($ruta) !== false) return $ruta;
    // Respaldo: primera hoja por nombre.
    $hojas = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = (string)$zip->getNameIndex($i);
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $n)) $hojas[] = $n;
    }
    sort($hojas);
    if (!$hojas) throw new RuntimeException('El archivo XLSX no contiene hojas de cálculo.');
    return $hojas[0];
}

/** Devuelve [indiceXf => bool esFecha] desde xl/styles.xml. */
function importar_xlsx_estilos_fecha(ZipArchive $zip): array
{
    $xml = $zip->getFromName('xl/styles.xml');
    if ($xml === false) return [];
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = @$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) return [];

    $formatos = [];
    foreach ($doc->getElementsByTagNameNS('*', 'numFmt') as $nf) {
        $formatos[(int)$nf->getAttribute('numFmtId')] = (string)$nf->getAttribute('formatCode');
    }
    $out = [];
    $cellXfs = $doc->getElementsByTagNameNS('*', 'cellXfs')->item(0);
    if (!$cellXfs) return [];
    $i = 0;
    foreach ($cellXfs->childNodes as $xf) {
        if ($xf->nodeType !== XML_ELEMENT_NODE || $xf->localName !== 'xf') continue;
        $id = (int)$xf->getAttribute('numFmtId');
        $out[$i] = importar_es_formato_fecha($id, $formatos[$id] ?? '');
        $i++;
    }
    return $out;
}

/** Convierte la referencia de celda (B12) en índice de columna 0-based. */
function importar_xlsx_col_indice(string $ref): int
{
    if (!preg_match('/^([A-Z]+)/i', $ref, $m)) return 0;
    $letras = strtoupper($m[1]);
    $n = 0;
    for ($i = 0; $i < strlen($letras); $i++) $n = $n * 26 + (ord($letras[$i]) - 64);
    return max(0, $n - 1);
}

/** Lee la primera hoja de un XLSX y devuelve filas de texto. */
function importar_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('El servidor no tiene activada la extensión ZIP necesaria para leer .xlsx. Guardá el archivo como .csv e intentá de nuevo.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('No se pudo abrir el archivo .xlsx (¿está dañado?).');
    }
    try {
        // Cadenas compartidas.
        $shared = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $doc = new DOMDocument();
            $prev = libxml_use_internal_errors(true);
            $ok = @$doc->loadXML($ssXml, LIBXML_NONET | LIBXML_COMPACT);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            if (!$ok) throw new RuntimeException('El archivo XLSX tiene textos compartidos ilegibles.');
            foreach ($doc->getElementsByTagNameNS('*', 'si') as $si) {
                $txt = '';
                foreach ($si->getElementsByTagNameNS('*', 't') as $t) $txt .= $t->textContent;
                $shared[] = $txt;
            }
        }

        $date1904 = false;
        $wbXml = $zip->getFromName('xl/workbook.xml');
        if ($wbXml !== false && preg_match('/<workbookPr[^>]*date1904="(1|true)"/i', $wbXml)) $date1904 = true;

        $rutaHoja = importar_xlsx_ruta_hoja($zip);
        $hojaXml = $zip->getFromName($rutaHoja);
        if ($hojaXml === false) throw new RuntimeException('No se pudo leer la hoja del archivo XLSX.');
        $fechasXf = importar_xlsx_estilos_fecha($zip);
        $rows = importar_xlsx_leer_hoja($hojaXml, $shared, $fechasXf, $date1904);
        if (!count($rows)) throw new RuntimeException('La hoja del XLSX está vacía.');
        return $rows;
    } finally {
        $zip->close();
    }
}

/** Recorre el XML de una hoja XLSX con XMLReader y devuelve filas de texto. */
function importar_xlsx_leer_hoja(string $xml, array $shared, array $fechasXf, bool $date1904): array
{
    $reader = new XMLReader();
    $prev = libxml_use_internal_errors(true);
    if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        throw new RuntimeException('No se pudo interpretar la hoja del XLSX.');
    }

    $rows = [];
    $curRow = null;
    $rowNum = 0;
    $lastRowNum = 0;
    $nextCol = 0;
    $cell = null;

    while ($reader->read()) {
        $type = $reader->nodeType;
        if ($type === XMLReader::ELEMENT) {
            $name = $reader->localName;
            if ($name === 'row') {
                $r = (string)$reader->getAttribute('r');
                $lastRowNum = ($r !== '' && ctype_digit($r)) ? (int)$r : ($lastRowNum + 1);
                $rowNum = $lastRowNum;
                $curRow = [];
                $nextCol = 0;
            } elseif ($name === 'c' && $curRow !== null) {
                $ref = (string)$reader->getAttribute('r');
                $col = $ref !== '' ? importar_xlsx_col_indice($ref) : $nextCol;
                $nextCol = $col + 1;
                $cell = [
                    'col' => $col,
                    't' => (string)$reader->getAttribute('t'),
                    's' => $reader->getAttribute('s'),
                    'v' => '',
                    'is' => '',
                    'inV' => false,
                    'inT' => false,
                    'inIs' => false,
                ];
            } elseif ($cell !== null) {
                if ($name === 'v') $cell['inV'] = true;
                elseif ($name === 'is') $cell['inIs'] = true;
                elseif ($name === 't' && ($cell['t'] === 'inlineStr' || $cell['inIs'])) $cell['inT'] = true;
            }
        } elseif ($type === XMLReader::TEXT || $type === XMLReader::CDATA || $type === XMLReader::SIGNIFICANT_WHITESPACE) {
            if ($cell !== null) {
                if ($cell['inV']) $cell['v'] .= $reader->value;
                elseif ($cell['inT']) $cell['is'] .= $reader->value;
            }
        } elseif ($type === XMLReader::END_ELEMENT) {
            $name = $reader->localName;
            if ($name === 'v' && $cell !== null) {
                $cell['inV'] = false;
            } elseif ($name === 't' && $cell !== null) {
                $cell['inT'] = false;
            } elseif ($name === 'is' && $cell !== null) {
                $cell['inIs'] = false;
            } elseif ($name === 'c' && $cell !== null && $curRow !== null) {
                $t = $cell['t'];
                $v = $cell['v'];
                $val = '';
                if ($t === 's') {
                    $val = $shared[(int)$v] ?? '';
                } elseif ($t === 'inlineStr') {
                    $val = $cell['is'];
                } elseif ($t === 'str') {
                    $val = $v;
                } elseif ($t === 'b') {
                    $val = trim($v) === '1' ? '1' : '0';
                } elseif ($t === 'e') {
                    $val = '';
                } elseif ($t === 'd') {
                    $val = $v;
                } else {
                    $vTrim = trim($v);
                    if ($vTrim !== '' && is_numeric($vTrim)) {
                        $esFecha = false;
                        if ($cell['s'] !== null && $cell['s'] !== '') {
                            $idx = (int)$cell['s'];
                            $esFecha = !empty($fechasXf[$idx]);
                        }
                        if ($esFecha) $val = importar_serial_a_fecha((float)$vTrim, $date1904);
                        else $val = importar_formatear_numero((float)$vTrim);
                    } else {
                        $val = $vTrim;
                    }
                }
                $curRow[$cell['col']] = importar_limpiar_celda($val);
                $cell = null;
            } elseif ($name === 'row' && $curRow !== null) {
                if ($curRow) {
                    ksort($curRow);
                    $max = max(array_keys($curRow));
                    $fila = [];
                    for ($i = 0; $i <= $max; $i++) $fila[$i] = (string)($curRow[$i] ?? '');
                    if (implode('', $fila) !== '') $rows[] = $fila;
                }
                $curRow = null;
            }
        }
    }
    $reader->close();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    return $rows;
}

// ---------------------------------------------------------------------------
// XLS binario (OLE Compound File + BIFF8)
// ---------------------------------------------------------------------------

/** Lee la primera hoja de un .xls binario clásico. */
function importar_xls(string $path): array
{
    $data = (string)file_get_contents($path);
    if ($data === '') throw new RuntimeException('El archivo .xls está vacío.');
    $wb = importar_cfb_extraer($data, ['Workbook', 'Book']);
    if ($wb === null || $wb === '') {
        throw new RuntimeException('No se pudo leer el libro del archivo .xls. Guardalo como .xlsx o .csv e intentá de nuevo.');
    }
    return importar_biff($wb);
}

/** Extrae un stream (Workbook/Book) de un contenedor OLE Compound File. */
function importar_cfb_extraer(string $data, array $nombres): ?string
{
    $len = strlen($data);
    if ($len < 512) return null;
    $u16 = static function (int $off) use ($data, $len): int {
        return $off + 2 <= $len ? (int)unpack('v', substr($data, $off, 2))[1] : 0;
    };
    $u32 = static function (int $off) use ($data, $len): int {
        return $off + 4 <= $len ? (int)unpack('V', substr($data, $off, 4))[1] : 0;
    };

    $sectorSize = 1 << $u16(0x1E);
    $miniSectorSize = 1 << $u16(0x20);
    if ($sectorSize < 128 || $sectorSize > 65536 || $miniSectorSize < 8) return null;

    $numFatSectors = $u32(0x2C);
    $firstDir     = $u32(0x30);
    $miniCutoff   = $u32(0x38);
    $firstMiniFat = $u32(0x3C);
    $numMiniFat   = $u32(0x40);
    $firstDifat   = $u32(0x44);
    $numDifat     = $u32(0x48);

    $difat = [];
    for ($i = 0; $i < 109; $i++) {
        $s = $u32(0x4C + $i * 4);
        if ($s >= 0xFFFFFFFE) break;
        $difat[] = $s;
    }
    $sec = $firstDifat;
    $guard = 0;
    while ($sec < 0xFFFFFFFE && $guard < $numDifat + 16) {
        $off = ($sec + 1) * $sectorSize;
        if ($off < 0 || $off + $sectorSize > $len) break;
        $entries = array_values(unpack('V*', substr($data, $off, $sectorSize)));
        $n = count($entries);
        for ($i = 0; $i < $n - 1; $i++) {
            $s = (int)$entries[$i];
            if ($s < 0xFFFFFFFE) $difat[] = $s;
        }
        $sec = (int)($entries[$n - 1] ?? 0xFFFFFFFE);
        $guard++;
    }

    $fat = [];
    $cuantasFat = $numFatSectors > 0 ? min($numFatSectors, count($difat)) : count($difat);
    foreach (array_slice($difat, 0, $cuantasFat) as $fs) {
        $off = ($fs + 1) * $sectorSize;
        if ($off < 0 || $off + $sectorSize > $len) continue;
        foreach (unpack('V*', substr($data, $off, $sectorSize)) as $e) $fat[] = (int)$e;
    }
    if (!$fat) return null;

    $leerCadena = static function (int $start, int $maxBytes = PHP_INT_MAX) use ($data, $fat, $sectorSize, $len): string {
        $out = '';
        $sec = $start;
        $visitas = [];
        while ($sec < 0xFFFFFFFE && !isset($visitas[$sec]) && strlen($out) < $maxBytes) {
            $visitas[$sec] = true;
            $off = ($sec + 1) * $sectorSize;
            if ($off < 0 || $off >= $len) break;
            $out .= substr($data, $off, $sectorSize);
            $sec = $fat[$sec] ?? 0xFFFFFFFE;
        }
        return substr($out, 0, $maxBytes);
    };

    // Directorio.
    $dir = $leerCadena($firstDir);
    if ($dir === '') return null;
    $root = null;
    $target = null;
    $buscar = array_map('strtolower', $nombres);
    $numEntradas = intdiv(strlen($dir), 128);
    for ($i = 0; $i < $numEntradas; $i++) {
        $e = substr($dir, $i * 128, 128);
        if (strlen($e) < 128) break;
        $tipo = ord($e[0x42]);
        if ($tipo === 0) continue;
        $nameLen = (int)unpack('v', substr($e, 0x40, 2))[1];
        $name = $nameLen >= 2 ? (string)mb_convert_encoding(substr($e, 0, $nameLen - 2), 'UTF-8', 'UTF-16LE') : '';
        $start = (int)unpack('V', substr($e, 0x74, 4))[1];
        $size = (int)unpack('V', substr($e, 0x78, 4))[1];
        if ($tipo === 5) {
            $root = ['start' => $start, 'size' => $size];
        } elseif ($tipo === 2 && in_array(strtolower($name), $buscar, true)) {
            $target = ['start' => $start, 'size' => $size, 'name' => $name];
            if (strtolower($name) === 'workbook') break;
        }
    }
    if (!$target) return null;
    $tam = max(0, (int)$target['size']);

    if ($tam < $miniCutoff && $root !== null) {
        // Stream pequeño: vive en el mini stream (root) con la mini FAT.
        $miniStream = $leerCadena((int)$root['start'], max(0, (int)$root['size']));
        $miniFatRaw = $leerCadena($firstMiniFat, max(0, $numMiniFat) * $sectorSize);
        if ($miniFatRaw === '') return $tam > 0 ? '' : null;
        if (strlen($miniFatRaw) % 4 !== 0) $miniFatRaw .= str_repeat("\0", 4 - (strlen($miniFatRaw) % 4));
        $miniFat = array_values(unpack('V*', $miniFatRaw));
        $out = '';
        $sec = (int)$target['start'];
        $vis = [];
        while ($sec < 0xFFFFFFFE && !isset($vis[$sec]) && strlen($out) < $tam) {
            $vis[$sec] = true;
            $off = $sec * $miniSectorSize;
            if ($off < 0 || $off >= strlen($miniStream)) break;
            $out .= substr($miniStream, $off, $miniSectorSize);
            $sec = (int)($miniFat[$sec] ?? 0xFFFFFFFE);
        }
        return substr($out, 0, $tam);
    }

    return $leerCadena((int)$target['start'], $tam);
}

/** Decodifica una XLUnicodeString/ShortXLUnicodeString dentro de un registro BIFF. */
function importar_biff_leer_string(string $data, int $off, bool $cch16 = true): array
{
    $len = strlen($data);
    if ($cch16) {
        if ($off + 3 > $len) return ['', $len];
        $cch = (int)unpack('v', substr($data, $off, 2))[1];
        $grbit = ord($data[$off + 2]);
        $off += 3;
    } else {
        if ($off + 2 > $len) return ['', $len];
        $cch = ord($data[$off]);
        $grbit = ord($data[$off + 1]);
        $off += 2;
    }
    $high = ($grbit & 0x01) !== 0;
    $ext = ($grbit & 0x04) !== 0;
    $rich = ($grbit & 0x08) !== 0;
    $cRun = 0;
    $cbExt = 0;
    if ($rich) {
        if ($off + 2 > $len) return ['', $len];
        $cRun = (int)unpack('v', substr($data, $off, 2))[1];
        $off += 2;
    }
    if ($ext) {
        if ($off + 4 > $len) return ['', $len];
        $cbExt = (int)unpack('V', substr($data, $off, 4))[1];
        $off += 4;
    }
    $bytes = $cch * ($high ? 2 : 1);
    $raw = substr($data, $off, $bytes);
    $texto = $high
        ? (string)mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE')
        : (string)mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    $fin = $off + $bytes + $cRun * 4 + $cbExt;
    return [$texto, min($fin, $len)];
}

/** Parsea la tabla SST (cadenas compartidas) repartida en registros CONTINUE. */
function importar_biff_sst(array $chunks): array
{
    $numChunks = count($chunks);
    if ($numChunks === 0) return [];
    $ci = 0;
    $pos = 0;

    $leer = static function (int $n) use (&$ci, &$pos, $chunks, $numChunks): string {
        $out = '';
        while ($n > 0 && $ci < $numChunks) {
            $largo = strlen($chunks[$ci]);
            if ($pos >= $largo) { $ci++; $pos = 0; continue; }
            $tomar = min($n, $largo - $pos);
            $out .= substr($chunks[$ci], $pos, $tomar);
            $pos += $tomar;
            $n -= $tomar;
        }
        return $out;
    };
    $u8 = static function () use ($leer): int {
        $b = $leer(1);
        return $b === '' ? 0 : ord($b);
    };
    $u16 = static function () use ($leer): int {
        $b = $leer(2);
        return strlen($b) < 2 ? 0 : (int)unpack('v', $b)[1];
    };
    $u32 = static function () use ($leer): int {
        $b = $leer(4);
        return strlen($b) < 4 ? 0 : (int)unpack('V', $b)[1];
    };

    $total = $u32();
    $unico = min($u32(), 200000);
    $out = [];
    for ($s = 0; $s < $unico; $s++) {
        while ($ci < $numChunks && $pos >= strlen($chunks[$ci])) { $ci++; $pos = 0; }
        if ($ci >= $numChunks) break;

        $cch = $u16();
        $grbit = $u8();
        $high = ($grbit & 0x01) !== 0;
        $ext = ($grbit & 0x04) !== 0;
        $rich = ($grbit & 0x08) !== 0;
        $cRun = 0;
        $cbExt = 0;
        if ($rich) $cRun = $u16();
        if ($ext) $cbExt = $u32();

        $chars = '';
        $rest = $cch;
        while ($rest > 0) {
            while ($ci < $numChunks && $pos >= strlen($chunks[$ci])) {
                $ci++;
                $pos = 0;
                if ($ci >= $numChunks) break 2;
                if (strlen($chunks[$ci]) === 0) continue;
                // El CONTINUE que retoma caracteres empieza con un nuevo grbit.
                $g2 = ord($chunks[$ci][$pos]);
                $pos++;
                $high = ($g2 & 0x01) !== 0;
            }
            if ($ci >= $numChunks) break;
            $ancho = $high ? 2 : 1;
            $disponible = strlen($chunks[$ci]) - $pos;
            $charsChunk = intdiv($disponible, $ancho);
            if ($charsChunk <= 0) {
                $pos = strlen($chunks[$ci]);
                continue;
            }
            $tomar = min($rest, $charsChunk);
            $raw = substr($chunks[$ci], $pos, $tomar * $ancho);
            $pos += $tomar * $ancho;
            $chars .= $high
                ? (string)mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE')
                : (string)mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            $rest -= $tomar;
        }
        $saltar = $cRun * 4 + $cbExt;
        if ($saltar > 0) $leer($saltar);
        $out[] = $chars;
    }
    return $out;
}

/** Decodifica un valor RK de BIFF. */
function importar_biff_rk_a_numero(int $rk): float
{
    if (($rk & 0x02) !== 0) {
        $v = $rk >> 2;
        if ($v & 0x20000000) $v -= 0x40000000;
        $val = (float)$v;
    } else {
        $bytes = pack('V2', 0, $rk & 0xFFFFFFFC);
        $u = unpack('e', $bytes);
        $val = (float)($u[1] ?? 0.0);
    }
    if (($rk & 0x01) !== 0) $val /= 100.0;
    return $val;
}

/** Convierte un número de celda XLS a texto (o fecha si su XF es de fecha). */
function importar_biff_numero_a_texto(float $n, bool $esFecha, bool $date1904): string
{
    if ($esFecha) return importar_serial_a_fecha($n, $date1904);
    return importar_formatear_numero($n);
}

/** Parsea el stream Workbook de BIFF8 y devuelve filas de la primera hoja. */
function importar_biff(string $wb): array
{
    $len = strlen($wb);
    $u16 = static function (string $d, int $o): int {
        return $o + 2 <= strlen($d) ? (int)unpack('v', substr($d, $o, 2))[1] : 0;
    };
    $u32 = static function (string $d, int $o): int {
        return $o + 4 <= strlen($d) ? (int)unpack('V', substr($d, $o, 4))[1] : 0;
    };

    $pos = 0;
    $version = 0;
    $primero = true;
    $bounds = [];
    $formatos = [];
    $xfs = [];
    $date1904 = false;
    $sstChunks = null;

    // ---- Registros globales del libro ----
    while ($pos + 4 <= $len) {
        $t = (int)unpack('v', substr($wb, $pos, 2))[1];
        $l = (int)unpack('v', substr($wb, $pos + 2, 2))[1];
        $d = (string)substr($wb, $pos + 4, $l);
        $pos += 4 + $l;

        if ($t === 0x0809) {
            if ($primero) { $version = $u16($d, 0); $primero = false; }
            continue;
        }
        if ($t === 0x00FC) { // SST + CONTINUE
            $sstChunks = [$d];
            while ($pos + 4 <= $len) {
                $t2 = (int)unpack('v', substr($wb, $pos, 2))[1];
                if ($t2 !== 0x003C) break;
                $l2 = (int)unpack('v', substr($wb, $pos + 2, 2))[1];
                $sstChunks[] = (string)substr($wb, $pos + 4, $l2);
                $pos += 4 + $l2;
            }
            continue;
        }
        if ($t === 0x0085) { // BOUNDSHEET
            $off = $u32($d, 0);
            $tipoHoja = strlen($d) > 5 ? ord($d[5]) : 0;
            [$nombre] = importar_biff_leer_string($d, 6, false);
            if ($tipoHoja === 0 && $off > 0) $bounds[] = ['offset' => $off, 'nombre' => $nombre];
        } elseif ($t === 0x0022) { // DATEMODE
            $date1904 = $u16($d, 0) === 1;
        } elseif ($t === 0x041E) { // FORMAT
            $ifmt = $u16($d, 0);
            [$code] = importar_biff_leer_string($d, 2, true);
            $formatos[$ifmt] = $code;
        } elseif ($t === 0x00E0) { // XF
            $xfs[] = $u16($d, 2);
        } elseif ($t === 0x000A) { // EOF
            break;
        }
    }

    if ($version !== 0 && $version < 0x0600) {
        throw new RuntimeException('El archivo .xls usa un formato antiguo (Excel 5.0 o anterior). Guardalo como .xlsx o .csv.');
    }
    if (!$bounds) {
        throw new RuntimeException('No se encontró una hoja de cálculo en el archivo .xls.');
    }

    $sst = $sstChunks !== null ? importar_biff_sst($sstChunks) : [];
    $xfFecha = [];
    foreach ($xfs as $i => $ifmt) {
        $xfFecha[$i] = importar_es_formato_fecha((int)$ifmt, $formatos[$ifmt] ?? '');
    }

    // ---- Primera hoja ----
    $pos = (int)$bounds[0]['offset'];
    if ($pos < 0 || $pos >= $len) {
        throw new RuntimeException('La hoja del archivo .xls está dañada.');
    }
    $grid = [];
    $maxCol = 0;
    $pending = null;
    $poner = static function (int $r, int $c, string $v) use (&$grid, &$maxCol): void {
        if ($v === '') return;
        $grid[$r][$c] = $v;
        if ($c > $maxCol) $maxCol = $c;
    };
    $registrosCelda = [0x00FD, 0x0204, 0x00D6, 0x0203, 0x027E, 0x00BD, 0x0205, 0x0006];

    while ($pos + 4 <= $len) {
        $t = (int)unpack('v', substr($wb, $pos, 2))[1];
        $l = (int)unpack('v', substr($wb, $pos + 2, 2))[1];
        $d = (string)substr($wb, $pos + 4, $l);
        $pos += 4 + $l;

        if ($t === 0x000A) break; // EOF de la hoja
        if ($t === 0x0809) continue;

        if ($t === 0x0207) { // STRING (resultado de fórmula textual)
            [$s] = importar_biff_leer_string($d, 0, true);
            if ($pending !== null) {
                $poner((int)$pending[0], (int)$pending[1], $s);
                $pending = null;
            }
            continue;
        }
        if ($pending !== null && in_array($t, $registrosCelda, true)) {
            $pending = null;
        }

        if ($t === 0x00FD) { // LABELSST
            $row = $u16($d, 0); $col = $u16($d, 2);
            $idx = $u32($d, 6);
            $poner($row, $col, (string)($sst[$idx] ?? ''));
        } elseif ($t === 0x0204 || $t === 0x00D6) { // LABEL / RSTRING
            $row = $u16($d, 0); $col = $u16($d, 2);
            [$s] = importar_biff_leer_string($d, 6, true);
            $poner($row, $col, $s);
        } elseif ($t === 0x0203) { // NUMBER
            $row = $u16($d, 0); $col = $u16($d, 2); $xf = $u16($d, 4);
            if (strlen($d) >= 14) {
                $num = unpack('e', substr($d, 6, 8));
                $esFecha = !empty($xfFecha[$xf]);
                $poner($row, $col, importar_biff_numero_a_texto((float)($num[1] ?? 0.0), $esFecha, $date1904));
            }
        } elseif ($t === 0x027E) { // RK
            $row = $u16($d, 0); $col = $u16($d, 2); $xf = $u16($d, 4);
            if (strlen($d) >= 10) {
                $rk = $u32($d, 6);
                $esFecha = !empty($xfFecha[$xf]);
                $poner($row, $col, importar_biff_numero_a_texto(importar_biff_rk_a_numero($rk), $esFecha, $date1904));
            }
        } elseif ($t === 0x00BD) { // MULRK
            $row = $u16($d, 0); $colFirst = $u16($d, 2);
            $n = intdiv(max(0, strlen($d) - 6), 6);
            for ($k = 0; $k < $n; $k++) {
                $off = 4 + $k * 6;
                $xf = $u16($d, $off);
                $rk = $u32($d, $off + 2);
                $esFecha = !empty($xfFecha[$xf]);
                $poner($row, $colFirst + $k, importar_biff_numero_a_texto(importar_biff_rk_a_numero($rk), $esFecha, $date1904));
            }
        } elseif ($t === 0x0205) { // BOOLERR
            $row = $u16($d, 0); $col = $u16($d, 2);
            if (strlen($d) >= 8) {
                $valor = ord($d[6]);
                $esError = ord($d[7]) !== 0;
                if (!$esError) $poner($row, $col, $valor ? '1' : '0');
            }
        } elseif ($t === 0x0006) { // FORMULA (resultado cacheado)
            if (strlen($d) >= 14) {
                $row = $u16($d, 0); $col = $u16($d, 2); $xf = $u16($d, 4);
                $flags = (int)unpack('v', substr($d, 12, 2))[1];
                if ($flags === 0xFFFF) {
                    $tipoRes = ord($d[6]);
                    if ($tipoRes === 0) {
                        $pending = [$row, $col];
                    } elseif ($tipoRes === 1) {
                        $poner($row, $col, ord($d[8]) ? '1' : '0');
                    }
                } else {
                    $num = unpack('e', substr($d, 6, 8));
                    $esFecha = !empty($xfFecha[$xf]);
                    $poner($row, $col, importar_biff_numero_a_texto((float)($num[1] ?? 0.0), $esFecha, $date1904));
                }
            }
        }
    }

    if (!$grid) throw new RuntimeException('La primera hoja del archivo .xls no tiene datos.');
    ksort($grid);
    $out = [];
    foreach ($grid as $cols) {
        if (!is_array($cols)) continue;
        ksort($cols);
        $fila = array_fill(0, $maxCol + 1, '');
        foreach ($cols as $c => $v) $fila[(int)$c] = importar_limpiar_celda((string)$v);
        if (implode('', $fila) !== '') $out[] = $fila;
    }
    if (!$out) throw new RuntimeException('La primera hoja del archivo .xls no tiene datos.');
    return $out;
}
