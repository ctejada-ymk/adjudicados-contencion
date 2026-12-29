<?php
// Helpers de autenticación y sesión.

function current_user(): ?array
{
    // Refresca los datos de la sesión contra la base una vez por request: si el
    // Administrador cambió el rol, el email o el estado de la cuenta (o la
    // eliminó), el cambio se aplica de inmediato.
    static $resuelto = false;
    if (!$resuelto) {
        $resuelto = true;
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!empty($_SESSION['user']['id']) && $pdo instanceof PDO) {
            try {
                $st = $pdo->prepare("SELECT id, nombre, email, telefono, rol, estado_cuenta FROM usuarios WHERE id = ?");
                $st->execute([(int)$_SESSION['user']['id']]);
                $row = $st->fetch();
                if (!$row || $row['estado_cuenta'] !== 'activa') {
                    unset($_SESSION['user']);
                } else {
                    $_SESSION['user'] = $row;
                }
            } catch (Throwable $e) {
                // Si la base no responde, se conserva la sesión tal cual.
            }
        }
    }
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_auth(): void
{
    if (!is_logged_in()) {
        header('Location: /ingresar.php');
        exit;
    }
}

function require_role(array $roles): void
{
    require_auth();
    $u = current_user();
    if (!in_array($u['rol'] ?? null, $roles, true)) {
        http_response_code(403);
        echo 'Acceso denegado.';
        exit;
    }
}

/**
 * Intenta iniciar sesión con email y contraseña.
 * Devuelve ['ok' => bool, 'message' => string].
 */
function attempt_login(PDO $pdo, string $email, string $password): array
{
    $email = trim($email);

    if ($email === '' || $password === '') {
        return ['ok' => false, 'message' => 'Email o contraseña incorrectos'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, nombre, email, password_hash, rol, estado_cuenta,
                intentos_fallidos, bloqueado_hasta
         FROM usuarios WHERE email = ?'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'message' => 'Email o contraseña incorrectos'];
    }

    // Bloqueo temporal por intentos fallidos.
    if (!empty($user['bloqueado_hasta']) && strtotime($user['bloqueado_hasta']) > time()) {
        $min = (int) ceil((strtotime($user['bloqueado_hasta']) - time()) / 60);
        return ['ok' => false, 'message' => 'Cuenta bloqueada temporalmente. Intentá nuevamente en ' . $min . ' minutos.'];
    }

    // Estados de cuenta que no pueden iniciar sesión.
    if ($user['estado_cuenta'] === 'pendiente_confirmacion') {
        return ['ok' => false, 'message' => 'Tenés que confirmar tu email desde el enlace que te enviamos al crear la cuenta.'];
    }
    if ($user['estado_cuenta'] === 'pendiente_aprobacion') {
        return ['ok' => false, 'message' => 'Tu cuenta todavía está pendiente de aprobación por el Administrador.'];
    }
    if ($user['estado_cuenta'] === 'rechazada') {
        return ['ok' => false, 'message' => 'Tu cuenta fue rechazada.'];
    }
    if ($user['estado_cuenta'] !== 'activa') {
        return ['ok' => false, 'message' => 'Tu cuenta no está activa.'];
    }

    if (!password_verify($password, $user['password_hash'])) {
        $intentos = (int) $user['intentos_fallidos'] + 1;
        $bloqueado = null;
        if ($intentos >= 5) {
            $bloqueado = date('Y-m-d H:i:s', time() + 15 * 60);
            $intentos = 0;
        }
        $upd = $pdo->prepare('UPDATE usuarios SET intentos_fallidos = ?, bloqueado_hasta = ? WHERE id = ?');
        $upd->execute([$intentos, $bloqueado, $user['id']]);

        if ($bloqueado !== null) {
            return ['ok' => false, 'message' => 'Cuenta bloqueada por 15 minutos por intentos fallidos.'];
        }
        return ['ok' => false, 'message' => 'Email o contraseña incorrectos'];
    }

    // Éxito: reset de intentos y registro de sesión.
    $upd = $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?');
    $upd->execute([$user['id']]);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'     => (int) $user['id'],
        'nombre' => $user['nombre'],
        'email'  => $user['email'],
        'rol'    => $user['rol'],
    ];
    // Token CSRF nuevo por sesión autenticada.
    $_SESSION['csrf'] = bin2hex(random_bytes(32));

    return ['ok' => true, 'message' => ''];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
