<?php
// Bootstrap compartido: sesión, conexión PDO y carga de librerías internas.
$app_config = require __DIR__ . '/../config/config.local.php';
// El PHP del hosting suele estar en UTC; el equipo trabaja en hora argentina.
date_default_timezone_set((string)($app_config['app']['timezone'] ?? 'America/Argentina/Buenos_Aires'));
$app_debug = !empty($app_config['app']['debug']);
ini_set('display_errors', $app_debug ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', 60 * 60 * 24 * 30);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!headers_sent()) {
    // Aplicación interna: no indexar en buscadores.
    header('X-Robots-Tag: noindex, nofollow, noarchive');
}

$pdo = require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permisos.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ajustes.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/copias.php';
require_once __DIR__ . '/copias_excel.php';
require_once __DIR__ . '/preferencias.php';
require_once __DIR__ . '/campos_panel.php';
require_once __DIR__ . '/consultas.php';
require_once __DIR__ . '/registros.php';
require_once __DIR__ . '/importar.php';
require_once __DIR__ . '/importar_lectores.php';
require_once __DIR__ . '/formulario.php';
require_once __DIR__ . '/novedades.php';
