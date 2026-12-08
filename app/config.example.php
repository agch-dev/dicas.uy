<?php

// Copiá este archivo a config.php para desarrollo local.
// En producción config.php lo genera el workflow de deploy a partir de los secrets de GitHub.

return [
    'debug' => true,
    'db' => [
        'host' => 'db',
        'port' => 3306,
        'name' => 'galeria',
        'user' => 'galeria',
        'password' => 'galeria',
    ],
    // Hash de la clave "admin". Para generar otro:
    // docker compose exec php php -r 'echo password_hash("tu-clave", PASSWORD_DEFAULT), "\n";'
    'adminPasswordHash' => '$2y$10$3St4rHoNPDbNzxjfZwQt5.gY4SG/JGD/166uQbBGVsbZvikE/T5zu',
    'migrateToken' => 'dev-token',
    // Lo manda el script del Takeout como `Authorization: Bearer`. Vacío, la API del Takeout queda cerrada.
    'takeoutToken' => 'dev-takeout',
];
