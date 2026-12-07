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

$config = [
    'debug' => false,
    'db' => [
        'host' => $env('DB_HOST'),
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'name' => $env('DB_NAME'),
        'user' => $env('DB_USER'),
        'password' => $env('DB_PASSWORD'),
    ],
    'adminPasswordHash' => $env('ADMIN_PASSWORD_HASH'),
    'migrateToken' => $env('MIGRATE_TOKEN'),
];

echo "<?php\n\nreturn " . var_export($config, true) . ";\n";
