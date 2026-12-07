<?php

declare(strict_types=1);

// En el hosting, app/ vive dentro de esta carpeta (bloqueada por su .htaccess).
// En local es hermana de public/.
$appDir = is_dir(__DIR__ . '/app') ? __DIR__ . '/app' : dirname(__DIR__) . '/app';

$app = require $appDir . '/bootstrap.php';
$app->run();
