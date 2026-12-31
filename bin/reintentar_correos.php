<?php
// Reintenta los correos pendientes (enviado_en NULL) de la cola y, una vez por
// semana, envía la copia de seguridad de la base (src/copias.php).
// Uso: php bin/reintentar_correos.php [limite]
// En producción se programa con cron en Hostinger (por ejemplo cada 10 minutos):
//   /usr/bin/php /home/USUARIO/domains/fadua.ar/public_html/pdaadjcon/bin/reintentar_correos.php 30
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI');
}

require_once __DIR__ . '/../src/bootstrap.php';

// La pantalla Copia de seguridad avisa si esta tarea dejó de ejecutarse.
ajuste_set($pdo, 'cron_ultimo', date('Y-m-d H:i:s'));

$limite = max(1, (int)($argv[1] ?? 20));
$stmt = $pdo->prepare("SELECT id FROM correos WHERE enviado_en IS NULL AND intentos < 10 ORDER BY id ASC LIMIT " . $limite);
$stmt->execute();
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

$enviados = 0;
foreach ($ids as $id) {
    if (enviar_correo_registrado($pdo, (int)$id)) $enviados++;
}

echo 'Pendientes procesados: ' . count($ids) . ' | enviados: ' . $enviados . PHP_EOL;

if (copia_corresponde(copia_config($pdo))) {
    [$ok, $msg] = copia_enviar($pdo);
    echo ($ok ? '' : 'Error en la copia de seguridad: ') . $msg . PHP_EOL;
}
