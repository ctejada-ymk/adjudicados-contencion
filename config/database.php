<?php
// Bootstrap de conexión PDO. Reutilizable por el resto de la app.
$config = require __DIR__ . '/config.local.php';
$db = $config['db'];

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $db['host'],
    $db['port'],
    $db['name'],
    $db['charset']
);

try {
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    $debug = !empty($config['app']['debug']);
    error_log('Error de conexión a MySQL: ' . $e->getMessage());
    http_response_code(500);
    echo $debug
        ? 'Error de conexión a la base de datos: ' . htmlspecialchars($e->getMessage())
        : 'No pudimos conectar con la base de datos.';
    exit;
}

return $pdo;
