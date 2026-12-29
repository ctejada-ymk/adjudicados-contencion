<?php
// Plantilla de configuración. Copiar como config.local.php y completar.
// config.local.php NO se commitea (está en .gitignore) y es el ÚNICO archivo
// con secretos de infraestructura: credenciales de la base de datos y la clave
// que cifra la configuración SMTP guardada en la base.
//
// La configuración SMTP (servidor, usuario, contraseña, remitente) NO vive acá:
// se administra desde /administracion/correo.php y se guarda cifrada en la
// tabla `configuracion_sistema`.
return [
    'db' => [
        'host'    => 'localhost',          // en Hostinger suele ser localhost
        'port'    => 3306,
        'name'    => 'u000000000_adjudicados',
        'user'    => 'u000000000_adjudicados',
        'pass'    => 'CAMBIAR',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'base_url' => 'https://pdaadjcon.fadua.ar',
        'debug'    => false,               // true solo en local; en producción false
        // Zona horaria de la app. Si se omite, se usa America/Argentina/Buenos_Aires.
        'timezone' => 'America/Argentina/Buenos_Aires',
        // Clave de 32+ caracteres para cifrar en la base la contraseña SMTP
        // (AES-256-GCM). Generar una distinta por entorno, por ejemplo:
        //   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
        // Si se cambia esta clave, hay que volver a cargar la contraseña SMTP
        // desde /administracion/correo.php.
        'secret_key' => 'CAMBIAR_POR_UNA_CLAVE_LARGA_Y_ALEATORIA',
    ],
    // Opcional: valores de correo de respaldo. La configuración activa se
    // administra desde /administracion/correo.php y se guarda en la base;
    // esto solo se usa si todavía no hay nada guardado en la base.
    'mail' => [
        'from'      => '',
        'from_name' => '',
        // 'transport' => '',              // '' (automático) | 'smtp' | 'mail'
        // 'dominios_bloqueados' => ['ejemplo.com', 'example.com', 'example.org', 'example.net'],
        // 'smtp' => ['host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl', 'user' => '', 'pass' => '', 'timeout' => 15],
    ],
];
