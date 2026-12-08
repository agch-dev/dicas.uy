<?php

// Carga inicial, una sola vez: pasa el contenido.php de dicas-landing al contenido de la landing,
// baja sus imágenes de dicas.uy y publica el snapshot.
//
// Uso local:
//   gh api 'repos/agch-dev/dicas-landing/contents/contenido.php' --jq .content | base64 -d > contenido.php
//   docker compose exec php php app/bin/cargar-contenido-landing.php contenido.php

declare(strict_types=1);

use App\Database;
use App\Landing\CargaInicial;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\Imagenes;
use App\Settings;

require dirname(__DIR__) . '/vendor/autoload.php';

const FOTOS_URL = 'https://dicas.uy';

$archivo = $argv[1] ?? null;
if ($archivo === null || !is_file($archivo)) {
    fwrite(STDERR, "Uso: php app/bin/cargar-contenido-landing.php ruta/a/contenido.php\n");
    exit(1);
}

$settings = Settings::load(dirname(__DIR__) . '/config.php');
$sitio = require dirname(__DIR__) . '/sitio.php';
// En el hosting app/ vive dentro de la carpeta pública; en local es hermana de public/ (igual que public/index.php)
$publicDir = is_file(dirname(__DIR__, 2) . '/index.php') ? dirname(__DIR__, 2) : dirname(__DIR__, 2) . '/public';
$imagenes = new Imagenes($publicDir . '/uploads/landing');

$documento = CargaInicial::convertir(require $archivo, function (string $ruta, bool $conJpg) use ($imagenes): string {
    $url = FOTOS_URL . $ruta;
    $original = @file_get_contents($url);
    if ($original === false) {
        fwrite(STDERR, "No se pudo bajar {$url}\n");
        exit(1);
    }

    $nombre = $imagenes->guardar($original, $conJpg);
    echo "  {$ruta} → uploads/landing/{$nombre}.webp" . ($conJpg ? ' (+ .jpg)' : '') . "\n";

    return $nombre;
}, $sitio['ciudad']);

$contenido = new Contenido(fn () => Database::connect($settings->db), dirname(__DIR__) . '/var/landing.php');
try {
    $contenido->guardar($documento);
} catch (DocumentoInvalido $e) {
    fwrite(STDERR, "El contenido convertido no es válido:\n");
    foreach ($e->errores as $campo => $error) {
        fwrite(STDERR, "  {$campo}: {$error}\n");
    }
    exit(1);
}

echo "Contenido guardado y snapshot publicado en app/var/landing.php\n";
