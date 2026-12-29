<?php
// Configuración persistente del sistema (tabla configuracion_sistema) y
// cifrado en reposo de la contraseña SMTP (AES-256-GCM, clave en config.local.php).

function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/config.local.php';
        if (!is_array($cfg)) $cfg = [];
    }
    return $cfg;
}

function ajustes_leer(PDO $pdo): array
{
    try {
        $rows = $pdo->query("SELECT clave, valor FROM configuracion_sistema")->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

function ajuste_set(PDO $pdo, string $clave, string $valor): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO configuracion_sistema (clave, valor) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE valor = ?, actualizado_en = NOW()"
    );
    $stmt->execute([$clave, $valor, $valor]);
}

function ajuste_borrar(PDO $pdo, string $clave): void
{
    $pdo->prepare("DELETE FROM configuracion_sistema WHERE clave = ?")->execute([$clave]);
}

// ---------------------------------------------------------------------------
// Cifrado en reposo
// ---------------------------------------------------------------------------

function clave_cifrado(): string
{
    $k = (string)(app_config()['app']['secret_key'] ?? '');
    if ($k === '' || str_starts_with($k, 'CAMBIAR')) return '';
    return $k;
}

function cifrado_disponible(): bool
{
    return function_exists('openssl_encrypt')
        && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)
        && clave_cifrado() !== '';
}

/**
 * Cifra un texto con AES-256-GCM. Formato: "v1:" + base64(nonce[12] . tag[16] . ciphertext).
 */
function cifrar_texto(string $plain): string
{
    if (!cifrado_disponible()) {
        throw new RuntimeException('Falta app.secret_key en config.local.php (o la extensión openssl) para cifrar la configuración SMTP.');
    }
    $key = hash('sha256', clave_cifrado(), true);
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($cipher === false) {
        throw new RuntimeException('No se pudo cifrar la configuración SMTP.');
    }
    return 'v1:' . base64_encode($nonce . $tag . $cipher);
}

function descifrar_texto(string $guardado): ?string
{
    if (!str_starts_with($guardado, 'v1:') || !cifrado_disponible()) return null;
    $raw = base64_decode(substr($guardado, 3), true);
    if ($raw === false || strlen($raw) < 29) return null;
    $nonce = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', hash('sha256', clave_cifrado(), true), OPENSSL_RAW_DATA, $nonce, $tag);
    return $plain === false ? null : $plain;
}

// ---------------------------------------------------------------------------
// Configuración SMTP (guardada cifrada en configuracion_sistema)
// ---------------------------------------------------------------------------

const SMTP_CIFRADOS = ['ssl', 'tls', 'none'];

function smtp_valores_normalizar(array $in): array
{
    $cifrado = strtolower(trim((string)($in['encryption'] ?? 'ssl')));
    if (!in_array($cifrado, SMTP_CIFRADOS, true)) $cifrado = 'ssl';
    $puerto = (int)($in['port'] ?? 465);
    if ($puerto < 1 || $puerto > 65535) $puerto = ($cifrado === 'tls' ? 587 : 465);
    $timeout = (int)($in['timeout'] ?? 15);
    if ($timeout < 5 || $timeout > 60) $timeout = 15;
    return [
        'host'       => trim((string)($in['host'] ?? '')),
        'port'       => $puerto,
        'encryption' => $cifrado,
        'user'       => trim((string)($in['user'] ?? '')),
        'pass'       => (string)($in['pass'] ?? ''),
        'timeout'    => $timeout,
    ];
}

function smtp_config_guardar(PDO $pdo, array $smtp): void
{
    $json = json_encode(smtp_valores_normalizar($smtp), JSON_UNESCAPED_UNICODE);
    ajuste_set($pdo, 'smtp_config_cifrado', cifrar_texto((string)$json));
}

function smtp_config_borrar(PDO $pdo): void
{
    ajuste_borrar($pdo, 'smtp_config_cifrado');
}

/**
 * Devuelve la configuración SMTP activa (host, port, encryption, user, pass, timeout)
 * o null. Prioridad: base de datos (cifrada) → respaldo config.local.php → null.
 */
function smtp_config_leer(PDO $pdo, ?array $ajustes = null): ?array
{
    $aj = $ajustes ?? ajustes_leer($pdo);
    if (!empty($aj['smtp_config_cifrado'])) {
        $json = descifrar_texto((string)$aj['smtp_config_cifrado']);
        if ($json === null) return null;
        $arr = json_decode($json, true);
        if (!is_array($arr) || empty($arr['host'])) return null;
        return smtp_valores_normalizar($arr);
    }
    $local = app_config()['mail']['smtp'] ?? null;
    if (is_array($local) && !empty($local['host'])) {
        return smtp_valores_normalizar($local);
    }
    return null;
}
