<?php
// Copia de seguridad semanal de la base, enviada por email.
// - La copia es un ZIP cifrado con contraseña (AES-256) con dos archivos: el
//   volcado SQL de toda la base (para restaurar) y un Excel (para consultar). Nunca se envía sin cifrar.
// - No queda guardada en el servidor: el SQL y el Excel se arman en memoria y el ZIP cifrado
//   (ZipArchive necesita un archivo) se borra del temporal del sistema al leerlo.
// - La dispara el cron de correos (bin/reintentar_correos.php): una por semana,
//   desde los lunes a las 06:00. Si falla, se reintenta cada una hora.
// - El destino, la contraseña (cifrada con app.secret_key) y el resultado del
//   último envío viven en configuracion_sistema.

// Tablas que van solo con su estructura: enlaces temporales y cola de correos
// (los cuerpos pueden incluir enlaces de recuperación de contraseña).
const COPIA_TABLAS_SIN_DATOS = ['tokens_usuario', 'correos'];
const COPIA_MAX_BYTES = 17 * 1024 * 1024; // en base64 ocupa ~23 MB; el límite habitual es 25 MB
const COPIA_MAX_SQL = 150 * 1024 * 1024;  // tope del volcado en memoria
const COPIA_CLAVE_MIN = 10;
const COPIA_EMAIL_DEFECTO = 'ctejada@yuhmak.com'; // sugerido en la pantalla hasta que se active

/**
 * Configuración y estado: email, clave (en claro), activa, ultima, intento, error, cron.
 */
function copia_config(PDO $pdo): array
{
    $aj = ajustes_leer($pdo);
    $email = (string)($aj['copia_email'] ?? '');
    $clave = (string)(descifrar_texto((string)($aj['copia_clave_cifrada'] ?? '')) ?? '');
    return [
        'email'   => $email,
        'clave'   => $clave,
        'activa'  => $email !== '',
        'ultima'  => (string)($aj['copia_ultima'] ?? ''),
        'intento' => (string)($aj['copia_intento'] ?? ''),
        'error'   => (string)($aj['copia_error'] ?? ''),
        'cron'    => (string)($aj['cron_ultimo'] ?? ''),
    ];
}

/**
 * Lunes a las 06:00 más reciente (hora de la app).
 */
function copia_ultimo_turno(?int $ahora = null): int
{
    $ahora ??= time();
    $lunes = strtotime('monday this week 06:00', $ahora);
    return $lunes <= $ahora ? $lunes : strtotime('-1 week', $lunes);
}

function copia_corresponde(array $cfg, ?int $ahora = null): bool
{
    $ahora ??= time();
    if (!$cfg['activa']) return false;
    if ($cfg['ultima'] !== '' && strtotime($cfg['ultima']) >= copia_ultimo_turno($ahora)) return false;
    // Tras un fallo se espera una hora antes de volver a intentar.
    return $cfg['error'] === '' || $cfg['intento'] === '' || strtotime($cfg['intento']) <= $ahora - 3600;
}

/**
 * Devuelve el volcado SQL completo de la base (en memoria, sin tocar el disco).
 */
function copia_volcar_sql(PDO $pdo): string
{
    $sql = '';
    $escribir = function (string $s) use (&$sql): void {
        $sql .= $s;
        if (strlen($sql) > COPIA_MAX_SQL) throw new RuntimeException('La base es demasiado grande para enviarla por email.');
    };

    // Foto consistente: los cambios que se hagan mientras se copia no la mezclan.
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    try {
        $escribir("-- Copia de seguridad completa · FADUA S.A.\n-- Generada: " . date('d/m/Y H:i:s') . "\n"
            . "-- Restaurar: phpMyAdmin > Importar. REEMPLAZA las tablas existentes.\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tablas as $t) {
            $id = '`' . str_replace('`', '``', (string)$t) . '`';
            $create = $pdo->query("SHOW CREATE TABLE $id")->fetch(PDO::FETCH_NUM);
            $escribir("DROP TABLE IF EXISTS $id;\n" . $create[1] . ";\n\n");
            if (in_array($t, COPIA_TABLAS_SIN_DATOS, true)) continue;

            // Sin buffer: las filas se leen de a una y no se carga la tabla en memoria.
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $st = $pdo->query("SELECT * FROM $id");
                $lote = [];
                $peso = 0;
                while (($fila = $st->fetch(PDO::FETCH_NUM)) !== false) {
                    $v = '(' . implode(',', array_map(fn($x) => $x === null ? 'NULL' : $pdo->quote((string)$x), $fila)) . ')';
                    $lote[] = $v;
                    $peso += strlen($v);
                    if ($peso > 500000) {
                        $escribir("INSERT INTO $id VALUES\n" . implode(",\n", $lote) . ";\n");
                        $lote = [];
                        $peso = 0;
                    }
                }
                if ($lote) $escribir("INSERT INTO $id VALUES\n" . implode(",\n", $lote) . ";\n");
                $st->closeCursor();
            } finally {
                $st = null;
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
            $escribir("\n");
        }
        // Última línea: si falta, el archivo quedó cortado.
        $escribir("SET FOREIGN_KEY_CHECKS = 1;\n-- Fin de la copia\n");
    } finally {
        $pdo->exec('COMMIT');
    }
    return $sql;
}

/**
 * Devuelve el contenido de un ZIP cifrado con $archivos (nombre => contenido).
 */
function copia_generar_zip(array $archivos, string $clave): string
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Falta la extensión zip de PHP.');
    if ($clave === '') throw new RuntimeException('No se pudo leer la contraseña de la copia. Volvé a guardarla.');

    $zip = tempnam(sys_get_temp_dir(), 'copia');
    // También se borra si PHP se corta por un error fatal o por tiempo.
    register_shutdown_function(static function () use ($zip): void { @unlink($zip); });
    try {
        $z = new ZipArchive();
        $ok = $z->open($zip, ZipArchive::OVERWRITE) === true;
        foreach ($archivos as $nombre => $contenido) {
            $ok = $ok && $z->addFromString($nombre, $contenido) && $z->setEncryptionName($nombre, ZipArchive::EM_AES_256, $clave);
        }
        if (!$ok || !$z->close()) throw new RuntimeException('No se pudo crear el ZIP cifrado de la copia.');
        $datos = (string)file_get_contents($zip);
    } finally {
        @unlink($zip);
    }
    if ($datos === '') throw new RuntimeException('El ZIP de la copia quedó vacío.');
    return $datos;
}

/**
 * Genera y envía la copia ahora. Devuelve [bool ok, string mensaje].
 */
function copia_enviar(PDO $pdo): array
{
    $cfg = copia_config($pdo);
    if (!$cfg['activa']) return [false, 'La copia semanal no está configurada.'];

    // Evita dos envíos a la vez (cron + botón).
    $candado = $pdo->quote('copia_' . md5((string)$pdo->query('SELECT DATABASE()')->fetchColumn()));
    if ((int)$pdo->query("SELECT GET_LOCK($candado, 0)")->fetchColumn() !== 1) {
        return [false, 'Ya hay una copia en curso.'];
    }
    @set_time_limit(300);
    try {
        ajuste_set($pdo, 'copia_intento', date('Y-m-d H:i:s'));
        try {
            $nombre = 'copia_adjudicados_' . date('Y-m-d_Hi');
            @ini_set('memory_limit', '512M');
            $archivos = [$nombre . '.sql' => copia_volcar_sql($pdo)];
            // El SQL es la copia que restaura el sistema: un problema con el Excel no la frena.
            $aviso = '';
            try {
                $archivos[$nombre . '.xlsx'] = copia_generar_excel($pdo);
            } catch (Throwable $e) {
                $aviso = 'No se pudo incluir el Excel: ' . $e->getMessage() . '.';
            }
            $zip = copia_generar_zip($archivos, $cfg['clave']);
            if (strlen($zip) > COPIA_MAX_BYTES && $aviso === '') {
                $aviso = 'No se incluyó el Excel porque el archivo superaba el tamaño máximo de un email.';
                unset($archivos[$nombre . '.xlsx']);
                $zip = copia_generar_zip($archivos, $cfg['clave']);
            }
            if (strlen($zip) > COPIA_MAX_BYTES) {
                throw new RuntimeException('La copia pesa ' . round(strlen($zip) / 1048576, 1) . ' MB y no entra en un email.');
            }
            unset($archivos);
            $registros = (int)$pdo->query('SELECT COUNT(*) FROM registros')->fetchColumn();
            $peso = number_format(strlen($zip) / 1024, 0, ',', '.') . ' KB';
            $cuerpo = correo_plantilla(
                'Copia de seguridad semanal',
                '<p>Va adjunta la copia completa de la base del ' . e(fmt_datetime(date('Y-m-d H:i:s'))) . '.</p>'
                . '<p>Registros: <strong>' . $registros . '</strong> · Tamaño: <strong>' . e($peso) . '</strong></p>'
                . ($aviso !== ''
                    ? '<p style="color:#FCD34D;">' . e($aviso) . ' La copia de la base (.sql) sí está completa.</p>'
                    : '<p>El <strong>.xlsx</strong> es para consultar los datos en Excel; el <strong>.sql</strong>, para restaurar el sistema.</p>')
                . '<p>El archivo está protegido con la contraseña definida en <strong>Administración → Copia de seguridad</strong>. Se abre con 7-Zip o WinRAR.</p>',
                'Contiene datos de clientes: no reenvíes este correo.'
            );
            [$ok, $error] = enviar_email_adjunto($pdo, $cfg['email'], 'Copia de seguridad ' . date('d/m/Y') . ' · FADUA S.A.', $cuerpo, $nombre . '.zip', $zip);
        } catch (Throwable $e) {
            [$ok, $error] = [false, $e->getMessage()];
        }
        if (!$ok) {
            ajuste_set($pdo, 'copia_error', mb_substr((string)$error, 0, 500));
            return [false, (string)$error];
        }
        ajuste_set($pdo, 'copia_ultima', date('Y-m-d H:i:s'));
        ajuste_borrar($pdo, 'copia_error');
        return [true, 'Copia enviada a ' . $cfg['email'] . ' (' . $peso . ').' . ($aviso !== '' ? ' ' . $aviso : '')];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK($candado)")->fetchColumn();
    }
}
