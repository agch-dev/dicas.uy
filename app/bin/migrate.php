<?php

// Uso local: docker compose exec php php app/bin/migrate.php

declare(strict_types=1);

use App\Database;
use App\Migrator;
use App\Settings;

require dirname(__DIR__) . '/vendor/autoload.php';

$settings = Settings::load(dirname(__DIR__) . '/config.php');
$applied = (new Migrator(Database::connect($settings->db), dirname(__DIR__) . '/migrations'))->run();

echo $applied
    ? "Migraciones aplicadas:\n  " . implode("\n  ", $applied) . "\n"
    : "No hay migraciones pendientes.\n";
