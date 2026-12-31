<?php
// Envío de email.
// - La configuración activa (remitente, transporte y SMTP) se lee de la base
//   de datos (tabla configuracion_sistema; la contraseña SMTP está cifrada).
//   Si todavía no hay nada guardado, usa como respaldo config.local.php → mail.
// - Transporte: SMTP autenticado por sockets, mail() del hosting, o automático
//   (SMTP y, si falla, mail()).
// - Todos los correos se registran en la tabla `correos`; los diferidos se
//   envían al terminar la respuesta y el cron reintenta los pendientes.

function mail_config(): array
{
    $cfg = app_config();
    $base = is_array($cfg['mail'] ?? null) ? $cfg['mail'] : [];
    $base += [
        'from'                 => 'no-responder@pdaadjcon.fadua.ar',
        'from_name'            => 'FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta',
        'transport'            => '',
        'dominios_bloqueados'  => ['ejemplo.com', 'example.com', 'example.org', 'example.net'],
    ];

    global $pdo;
    if ($pdo instanceof PDO) {
        try {
            $aj = ajustes_leer($pdo);
            if (!empty($aj['mail_from'])) $base['from'] = (string)$aj['mail_from'];
            if (!empty($aj['mail_from_name'])) $base['from_name'] = (string)$aj['mail_from_name'];
            if (array_key_exists('mail_transport', $aj)) $base['transport'] = (string)$aj['mail_transport'];
            // La base manda: si hay SMTP guardado (o no hay respaldo local), se usa eso.
            unset($base['smtp']);
            $smtp = smtp_config_leer($pdo, $aj);
            if ($smtp) $base['smtp'] = $smtp;
        } catch (Throwable $e) {
            // Si la base no responde, quedan los valores de respaldo de config.local.php.
        }
    }
    return $base;
}

function mail_dominio(string $from): string
{
    $pos = strrpos($from, '@');
    $dom = $pos === false ? '' : trim(substr($from, $pos + 1));
    return $dom !== '' ? $dom : 'pdaadjcon.local';
}

// Codifica encabezados con acentos para que los clientes los muestren bien.
function mail_encabezado(string $valor): string
{
    if (preg_match('/[\x80-\xFF]/', $valor)) {
        return '=?UTF-8?B?' . base64_encode($valor) . '?=';
    }
    return $valor;
}

/**
 * Configuración SMTP activa, o null si no hay SMTP definido (se usa mail()).
 */
function smtp_config(): ?array
{
    $mc = mail_config();
    $smtp = $mc['smtp'] ?? null;
    if (!is_array($smtp) || empty($smtp['host'])) return null;
    return $smtp;
}

/**
 * Transporte de envío: 'smtp', 'mail' o vacío (automático).
 */
function mail_transporte(): string
{
    $mc = mail_config();
    $t = strtolower(trim((string)($mc['transport'] ?? '')));
    if ($t === 'smtp' || $t === 'mail') return $t;
    return '';
}

function smtp_leer($fp, array $esperados, string $paso): string
{
    $respuesta = '';
    while (($linea = fgets($fp, 2048)) !== false) {
        $respuesta .= $linea;
        if (strlen($linea) < 4 || $linea[3] !== '-') break;
    }
    if ($respuesta === '') {
        throw new RuntimeException($paso . ': el servidor cerró la conexión');
    }
    $codigo = (int)substr($respuesta, 0, 3);
    if (!in_array($codigo, $esperados, true)) {
        throw new RuntimeException($paso . ': respuesta ' . $codigo . ' ' . trim(substr($respuesta, 4)));
    }
    return $respuesta;
}

function smtp_cmd($fp, string $cmd, array $esperados, string $paso): string
{
    fwrite($fp, $cmd . "\r\n");
    return smtp_leer($fp, $esperados, $paso);
}

/**
 * Envía un mensaje por SMTP autenticado (un solo destinatario, sin Cc).
 * Devuelve [bool enviado, ?string error].
 */
function smtp_enviar(array $smtp, string $from, string $fromName, string $para, string $asunto, string $cuerpo, array $cabeceras, string $tipo = 'text/html; charset=UTF-8'): array
{
    $host     = (string)$smtp['host'];
    $puerto   = (int)($smtp['port'] ?? 465);
    $cifrado  = strtolower((string)($smtp['encryption'] ?? 'ssl'));
    $timeout  = (int)($smtp['timeout'] ?? 15);
    $usuario  = (string)($smtp['user'] ?? '');
    $clave    = (string)($smtp['pass'] ?? '');

    $remoto = ($cifrado === 'ssl' ? 'ssl://' : '') . $host . ':' . $puerto;
    $fp = @stream_socket_client($remoto, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$fp) {
        return [false, 'No se pudo conectar a ' . $remoto . ' (' . $errno . ' ' . $errstr . ')'];
    }
    stream_set_timeout($fp, $timeout);

    try {
        smtp_leer($fp, [220], 'saludo');
        $ehlo = gethostname() ?: 'localhost';
        // Algunos servidores rechazan EHLO sin un nombre con dominio.
        if (strpos($ehlo, '.') === false) $ehlo = mail_dominio($from);
        smtp_cmd($fp, 'EHLO ' . $ehlo, [250], 'EHLO');

        if ($cifrado === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar TLS');
            }
            smtp_cmd($fp, 'EHLO ' . $ehlo, [250], 'EHLO (TLS)');
        }

        if ($usuario !== '') {
            smtp_cmd($fp, 'AUTH LOGIN', [334], 'AUTH LOGIN');
            smtp_cmd($fp, base64_encode($usuario), [334], 'usuario SMTP');
            smtp_cmd($fp, base64_encode($clave), [235], 'contraseña SMTP');
        }

        smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250], 'MAIL FROM');
        smtp_cmd($fp, 'RCPT TO:<' . $para . '>', [250, 251], 'RCPT TO');
        smtp_cmd($fp, 'DATA', [354], 'DATA');

        $lineas = [
            'Date: ' . date('r'),
            'From: ' . sprintf('%s <%s>', mail_encabezado($fromName), $from),
            'To: ' . $para,
            'Subject: ' . mail_encabezado($asunto),
            'Reply-To: ' . $from,
            'MIME-Version: 1.0',
            'Content-Type: ' . $tipo,
            'Content-Transfer-Encoding: 8bit',
        ];
        foreach ($cabeceras as $c) $lineas[] = $c;

        $cuerpo_normal = str_replace(["\r\n", "\r"], "\n", $cuerpo);
        // Se normaliza solo el cuerpo: los CRLF de los encabezados ya están bien.
        $datos = implode("\r\n", $lineas) . "\r\n\r\n" . str_replace("\n", "\r\n", $cuerpo_normal);
        // Dot-stuffing: una línea que empieza con punto se escapa duplicándolo.
        $datos = preg_replace('/^\./m', '..', $datos);

        // Un mensaje con adjunto puede necesitar varias escrituras.
        $datos .= "\r\n.\r\n";
        for ($i = 0, $total = strlen($datos); $i < $total; $i += $n) {
            $n = fwrite($fp, substr($datos, $i, 65536));
            if (!$n) throw new RuntimeException('envío: se cortó la conexión');
        }
        smtp_leer($fp, [250], 'envío');

        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return [true, null];
    } catch (Throwable $e) {
        @fclose($fp);
        return [false, $e->getMessage()];
    }
}

/**
 * Registra un correo en la tabla `correos` (sin enviarlo) y devuelve su id.
 */
function mail_registrar(PDO $pdo, ?int $registro_id, string $destinatario, string $asunto, string $cuerpo): int
{
    $mc = mail_config();
    $from = (string)($mc['from'] ?? 'no-responder@localhost');
    $dominio = mail_dominio($from);

    $codigo = null;
    if ($registro_id) {
        $stmt = $pdo->prepare("SELECT codigo FROM registros WHERE id = ?");
        $stmt->execute([$registro_id]);
        $c = $stmt->fetchColumn();
        if ($c) $codigo = (string)$c;
    }
    $message_id = '<' . ($codigo ? $codigo . '.' : '') . bin2hex(random_bytes(12)) . '@' . $dominio . '>';

    $ins = $pdo->prepare("INSERT INTO correos (registro_id, destinatario, asunto, cuerpo, message_id, intentos) VALUES (?,?,?,?,?,0)");
    $ins->execute([$registro_id, $destinatario, $asunto, $cuerpo, $message_id]);

    return (int)$pdo->lastInsertId();
}

/**
 * Envía un email y lo registra en la tabla correos (sincrónico).
 */
function enviar_email(PDO $pdo, ?int $registro_id, string $destinatario, string $asunto, string $cuerpo, ?string $transporte = null): bool
{
    $correo_id = mail_registrar($pdo, $registro_id, $destinatario, $asunto, $cuerpo);
    return enviar_correo_registrado($pdo, $correo_id, $transporte);
}

/**
 * Registra el correo y lo deja en cola para enviarlo DESPUÉS de responder al
 * navegador. Evita que el formulario quede esperando los segundos del SMTP.
 */
function enviar_email_diferido(PDO $pdo, ?int $registro_id, string $destinatario, string $asunto, string $cuerpo, ?string $transporte = null): bool
{
    try {
        $correo_id = mail_registrar($pdo, $registro_id, $destinatario, $asunto, $cuerpo);
    } catch (Throwable $e) {
        return false;
    }

    $GLOBALS['mail_cola'][] = [$pdo, $correo_id, $transporte];
    if (empty($GLOBALS['mail_cola_hook'])) {
        $GLOBALS['mail_cola_hook'] = true;
        register_shutdown_function('mail_procesar_cola');
    }
    return true;
}

/**
 * Envía los correos encolados al terminar la respuesta.
 */
function mail_procesar_cola(): void
{
    if (empty($GLOBALS['mail_cola'])) return;

    if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    } else {
        @ignore_user_abort(true);
    }
    @set_time_limit(120);

    foreach ($GLOBALS['mail_cola'] as $item) {
        [$pdo, $correo_id, $transporte] = $item;
        try {
            enviar_correo_registrado($pdo, (int)$correo_id, $transporte);
        } catch (Throwable $e) {
            // Queda registrado en la tabla correos para el cron de reintentos.
        }
    }
    $GLOBALS['mail_cola'] = [];
}

/**
 * Envía (o reenvía) un correo ya registrado en la tabla correos.
 * Si pertenece a un registro, arma el hilo con los Message-ID anteriores.
 */
function enviar_correo_registrado(PDO $pdo, int $correo_id, ?string $transporte = null): bool
{
    $stmt = $pdo->prepare("SELECT * FROM correos WHERE id = ?");
    $stmt->execute([$correo_id]);
    $correo = $stmt->fetch();
    if (!$correo) return false;

    // Reserva: si otro proceso (envío diferido o cron) ya lo tomó, no se envía dos veces.
    $reserva = $pdo->prepare("UPDATE correos SET reservado_en = NOW()
        WHERE id = ? AND enviado_en IS NULL
          AND (reservado_en IS NULL OR reservado_en < NOW() - INTERVAL 5 MINUTE)");
    $reserva->execute([$correo_id]);
    if ($reserva->rowCount() === 0) return false;

    $mc = mail_config();
    $from = (string)($mc['from'] ?? 'no-responder@localhost');
    $fromName = (string)($mc['from_name'] ?? 'FADUA S.A.');
    $dominio = mail_dominio($from);

    $message_id = (string)($correo['message_id'] ?? '');
    if ($message_id === '') {
        $message_id = '<' . bin2hex(random_bytes(12)) . '@' . $dominio . '>';
        $pdo->prepare("UPDATE correos SET message_id = ? WHERE id = ?")->execute([$message_id, $correo_id]);
    }

    // Hilo del registro: una sola cadena con todos los mensajes. Se combina con
    // el asunto fijo por registro ("[REG-000001] ...").
    $en_respuesta_a = null;
    $referencias = [];
    if ($correo['registro_id']) {
        $prev = $pdo->prepare("SELECT message_id FROM correos
            WHERE registro_id = ? AND message_id IS NOT NULL AND message_id <> '' AND id < ?
            ORDER BY id DESC LIMIT 25");
        $prev->execute([$correo['registro_id'], $correo_id]);
        $referencias = array_reverse(array_column($prev->fetchAll(PDO::FETCH_ASSOC), 'message_id'));
        $en_respuesta_a = $referencias ? end($referencias) : null;
    }

    $hilo = ['Message-ID: ' . $message_id];
    if ($en_respuesta_a) {
        $hilo[] = 'In-Reply-To: ' . $en_respuesta_a;
        $hilo[] = 'References: ' . implode(' ', $referencias);
    }

    $destinatario = (string)$correo['destinatario'];
    $asunto = (string)$correo['asunto'];
    $cuerpo = (string)$correo['cuerpo'];

    $smtp = smtp_config();
    $transporte = $transporte ?? mail_transporte();

    // Orden de intentos según el transporte elegido. Automático: SMTP primero
    // y mail() del hosting como respaldo.
    if ($transporte === 'smtp') {
        $metodos = $smtp ? ['smtp'] : [];
    } elseif ($transporte === 'mail') {
        $metodos = ['mail'];
    } else {
        $metodos = $smtp ? ['smtp', 'mail'] : ['mail'];
    }

    $enviado = false;
    $error = $metodos ? null : 'No hay SMTP configurado y el transporte elegido es SMTP.';

    foreach ($metodos as $metodo) {
        if ($metodo === 'smtp') {
            [$ok, $err] = smtp_enviar($smtp, $from, $fromName, $destinatario, $asunto, $cuerpo, $hilo);
        } else {
            $headers = ['MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8'];
            $headers[] = 'From: ' . sprintf('%s <%s>', mail_encabezado($fromName), $from);
            $headers[] = 'Reply-To: ' . $from;
            $headers = array_merge($headers, $hilo);
            $ok = @mail($destinatario, mail_encabezado($asunto), $cuerpo, implode("\r\n", $headers));
            $err = $ok ? null : 'mail() devolvió false';
        }
        if ($ok) { $enviado = true; $error = null; break; }
        $error = ($metodo === 'smtp' ? 'SMTP' : 'mail()') . ': ' . (string)$err;
    }

    if ($enviado) {
        $pdo->prepare("UPDATE correos SET enviado_en = NOW(), intentos = intentos + 1, ultimo_error = NULL, reservado_en = NULL WHERE id = ?")
            ->execute([$correo_id]);
    } else {
        $pdo->prepare("UPDATE correos SET intentos = intentos + 3, ultimo_error = ?, reservado_en = NULL WHERE id = ?")
            ->execute([mb_substr((string)$error, 0, 500), $correo_id]);
    }
    return $enviado;
}

/**
 * Envía ahora un email con un archivo adjunto. Devuelve [bool enviado, ?string error].
 * No pasa por la cola (la tabla `correos` no guarda adjuntos): solo se anota en
 * `correos` si salió, y quien llama decide si reintenta.
 */
function enviar_email_adjunto(PDO $pdo, string $destinatario, string $asunto, string $cuerpo, string $archivo, string $datos): array
{
    $mc = mail_config();
    $from = (string)$mc['from'];
    $fromName = (string)$mc['from_name'];
    $message_id = '<' . bin2hex(random_bytes(12)) . '@' . mail_dominio($from) . '>';

    $limite = 'adj_' . bin2hex(random_bytes(12));
    $tipo = 'multipart/mixed; boundary="' . $limite . '"';
    $mensaje = "--$limite\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($cuerpo))
        . "--$limite\r\nContent-Type: application/zip; name=\"$archivo\"\r\nContent-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; filename=\"$archivo\"\r\n\r\n"
        . chunk_split(base64_encode($datos))
        . "--$limite--\r\n";

    $smtp = smtp_config();
    $transporte = mail_transporte();
    $errores = [];
    $ok = false;
    if ($transporte !== 'mail' && $smtp) {
        // El servidor puede tardar en aceptar (y analizar) el adjunto.
        $smtp['timeout'] = max(60, (int)$smtp['timeout']);
        [$ok, $err] = smtp_enviar($smtp, $from, $fromName, $destinatario, $asunto, $mensaje, ['Message-ID: ' . $message_id], $tipo);
        if (!$ok) $errores[] = 'SMTP: ' . $err;
    } elseif ($transporte === 'smtp') {
        $errores[] = 'No hay SMTP configurado y el transporte elegido es SMTP.';
    }
    if (!$ok && $transporte !== 'smtp') {
        $ok = @mail($destinatario, mail_encabezado($asunto), $mensaje, implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: ' . $tipo,
            'From: ' . sprintf('%s <%s>', mail_encabezado($fromName), $from),
            'Reply-To: ' . $from,
            'Message-ID: ' . $message_id,
        ]));
        if (!$ok) $errores[] = 'mail(): mail() devolvió false';
    }
    if (!$ok) return [false, implode(' · ', $errores)];

    $pdo->prepare("INSERT INTO correos (destinatario, asunto, cuerpo, message_id, intentos, enviado_en) VALUES (?,?,?,?,1,NOW())")
        ->execute([$destinatario, $asunto, $cuerpo, $message_id]);
    return [true, null];
}

/**
 * Dominios que nunca deben recibir correos (datos de demo, redes de prueba).
 */
function mail_dominios_bloqueados(): array
{
    $mc = mail_config();
    $cfg = $mc['dominios_bloqueados'] ?? null;
    if (is_array($cfg)) return array_map('strtolower', $cfg);
    return ['ejemplo.com', 'example.com', 'example.org', 'example.net'];
}

/**
 * true si la dirección parece entregable (formato válido y dominio no de prueba).
 */
function email_envio_valido(string $email): bool
{
    $email = trim($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

    $pos = strrpos($email, '@');
    $dominio = strtolower($pos === false ? '' : substr($email, $pos + 1));
    if ($dominio === '') return false;

    foreach (mail_dominios_bloqueados() as $bloqueado) {
        if ($dominio === $bloqueado || str_ends_with($dominio, '.' . $bloqueado)) return false;
    }
    foreach (['.invalid', '.test', '.local', '.localhost', '.example'] as $sufijo) {
        if (str_ends_with($dominio, $sufijo)) return false;
    }
    return true;
}

/**
 * Envía el mismo mensaje a varios destinatarios, uno por uno y sin Cc.
 * Deduplica case-insensitive. Deja los correos en cola (envío diferido).
 * Devuelve el mapa email => bool (true si quedó registrado en la cola).
 */
function enviar_email_por_destinatario_diferido(PDO $pdo, ?int $registro_id, array $destinatarios, string $asunto, string $cuerpo): array
{
    $resultado = [];
    $vistos = [];
    foreach ($destinatarios as $d) {
        $d = trim((string)$d);
        if (!email_envio_valido($d)) continue;
        $key = strtolower($d);
        if (isset($vistos[$key])) continue;
        $vistos[$key] = true;
        $resultado[$d] = enviar_email_diferido($pdo, $registro_id, $d, $asunto, $cuerpo);
    }
    return $resultado;
}

/**
 * Emails de todos los usuarios activos del sistema (destinatarios de los
 * comentarios de la tarjeta).
 */
function usuarios_emails_activos(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT email FROM usuarios WHERE estado_cuenta = 'activa' ORDER BY id");
    return array_values(array_filter(array_map('trim', $stmt->fetchAll(PDO::FETCH_COLUMN)), fn($e) => $e !== ''));
}

/**
 * Plantilla HTML común para los correos del sistema.
 */
function correo_plantilla(string $titulo, string $contenido_html, string $pie = ''): string
{
    $base = rtrim((string)(app_config()['app']['base_url'] ?? ''), '/');
    $html  = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>';
    $html .= '<body style="margin:0;padding:0;background:#09090B;color:#ffffff;font-family:Arial,Helvetica,sans-serif;">';
    $html .= '<div style="max-width:620px;margin:0 auto;padding:28px 24px;">';
    $html .= '<div style="border-bottom:2px solid #EF4444;padding-bottom:12px;margin-bottom:22px;">'
           . '<span style="font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#F87171;font-weight:bold;">FADUA S.A.</span>'
           . '<span style="font-size:12px;color:#9CA3AF;"> · Registos de Adjudicados y Contención - Plan de Ahorro Salta</span></div>';
    $html .= '<h1 style="font-size:20px;line-height:1.3;margin:0 0 18px;color:#ffffff;">' . e($titulo) . '</h1>';
    $html .= '<div style="font-size:15px;line-height:1.6;color:#E5E7EB;">' . $contenido_html . '</div>';
    if ($pie !== '') {
        $html .= '<p style="margin-top:24px;font-size:12px;line-height:1.5;color:#9CA3AF;">' . $pie . '</p>';
    }
    $html .= '<p style="margin-top:28px;padding-top:14px;border-top:1px solid #27272A;font-size:11px;color:#71717A;">FADUA S.A. · Registos de Adjudicados y Contención - Plan de Ahorro Salta';
    if ($base !== '') {
        $html .= ' · <a href="' . e($base) . '" style="color:#F87171;">' . e($base) . '</a>';
    }
    $html .= '</p></div></body></html>';
    return $html;
}
