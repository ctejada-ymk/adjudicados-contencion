<?php
// Reintenta los correos pendientes (enviado_en NULL) de la cola.
// Uso: php bin/reintentar_correos.php [limite]
// En producción se programa con cron en Hostinger (por ejemplo cada 10 minutos):
//   php /home/USUARIO/domains/pdaadjcon.fadua.ar/public_html/bin/reintentar_correos.php 30
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI');
}

require_once __DIR__ . '/../src/bootstrap.php';

$limite = max(1, (int)($argv[1] ?? 20));
$stmt = $pdo->prepare("SELECT id FROM correos WHERE enviado_en IS NULL AND intentos < 10 ORDER BY id ASC LIMIT " . $limite);
$stmt->execute();
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

$enviados = 0;
foreach ($ids as $id) {
    if (enviar_correo_registrado($pdo, (int)$id)) $enviados++;
}

echo 'Pendientes procesados: ' . count($ids) . ' | enviados: ' . $enviados . PHP_EOL;
