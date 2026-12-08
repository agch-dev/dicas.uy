<?php

// Genera config.php a partir de variables de entorno. Lo usa el workflow de deploy:
//   php app/bin/make-config.php > app/config.php

declare(strict_types=1);

$env = function (string $name): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        fwrite(STDERR, "Falta la variable de entorno {$name}\n");
        exit(1);
    }

    return $value;
};

$adminPasswordHash = trim($env('ADMIN_PASSWORD_HASH'));
if (password_get_info($adminPasswordHash)['algo'] === null) {
    fwrite(STDERR, "ADMIN_PASSWORD_HASH no es un hash válido: tiene que empezar con \$2y\$ y no tener nada más (ojo con el % que agrega zsh al copiar)\n");
    exit(1);
}

$config = [
    'debug' => false,
    'db' => [
        'host' => $env('DB_HOST'),
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'name' => $env('DB_NAME'),
        'user' => $env('DB_USER'),
        'password' => $env('DB_PASSWORD'),
    ],
    'adminPasswordHash' => $adminPasswordHash,
    'migrateToken' => $env('MIGRATE_TOKEN'),
    // Opcional: sin TAKEOUT_TOKEN, la API del Takeout queda cerrada
    'takeoutToken' => (string) getenv('TAKEOUT_TOKEN'),
];

echo "<?php\n\nreturn " . var_export($config, true) . ";\n";
