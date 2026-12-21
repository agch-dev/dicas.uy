<?php

// Carga inicial, una sola vez: pasa el contenido.php de dicas-landing al contenido de la landing,
// baja sus imágenes de dicas.uy, pasa las tarjetas de Creaciones a sus Categorías (MigracionDeTarjetas: la foto
// de cada tarjeta queda como imagen de su Categoría si no tiene) y publica el snapshot.
//
// Uso local:
//   gh api 'repos/agch-dev/dicas-landing/contents/contenido.php' --jq .content | base64 -d > contenido.php
//   docker compose exec php php app/bin/cargar-contenido-landing.php contenido.php

declare(strict_types=1);

use App\Database;
use App\Images\ImageStore;
use App\Landing\CargaInicial;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\MigracionDeTarjetas;
use App\Landing\TarjetasSinCategoria;
use App\Settings;
use App\Sitio;

require dirname(__DIR__) . '/vendor/autoload.php';

$archivo = $argv[1] ?? null;
if ($archivo === null || !is_file($archivo)) {
    fwrite(STDERR, "Uso: php app/bin/cargar-contenido-landing.php ruta/a/contenido.php\n");
    exit(1);
}

$settings = Settings::load(dirname(__DIR__) . '/config.php');
$sitio = Sitio::load(dirname(__DIR__) . '/sitio.php');
// En el hosting app/ vive dentro de la carpeta pública; en local es hermana de public/ (igual que public/index.php)
$publicDir = is_file(dirname(__DIR__, 2) . '/index.php') ? dirname(__DIR__, 2) : dirname(__DIR__, 2) . '/public';
$imagenes = new ImageStore($publicDir . '/uploads/landing');

// Para bajar las fotos: sin seguir redirecciones (no puede terminar en otro servidor) y con un límite de tiempo
$http = stream_context_create(['http' => ['follow_location' => 0, 'timeout' => 20]]);

// contenido.php es código PHP y se ejecuta con require: esto asume una fuente confiable (el repo dicas-landing).
// No usar con un archivo de otro origen.
$viejo = require $archivo;

$documento = CargaInicial::convertir($viejo, function (string $ruta, bool $conJpg) use ($imagenes, $http): string {
    $url = CargaInicial::urlDeFoto($ruta);
    $original = @file_get_contents($url, false, $http);
    $estado = $http_response_header[0] ?? 'sin respuesta';
    if ($original === false || !str_contains($estado, ' 200')) {
        fwrite(STDERR, "No se pudo bajar {$url} ({$estado})\n");
        exit(1);
    }

    $nombre = $imagenes->storeLarge($original, withJpg: $conJpg);
    echo "  {$ruta} → uploads/landing/{$nombre}.webp" . ($conJpg ? ' (+ .jpg)' : '') . "\n";

    return $nombre;
}, $sitio->ciudad());

$db = Database::connect($settings->db);
$contenido = new Contenido(fn () => $db, dirname(__DIR__) . '/var/landing.php');
$migracion = new MigracionDeTarjetas($db, $contenido, $publicDir . '/uploads/landing', new ImageStore($publicDir . '/uploads/categorias'));
try {
    $documento = $migracion->convertir($documento);
} catch (TarjetasSinCategoria $e) {
    fwrite(STDERR, 'Estas tarjetas no tienen una Categoría del Catálogo con su nombre: ' . implode(', ', $e->nombres) . "\n");
    exit(1);
}
foreach ($migracion->informe as $linea) {
    echo "  {$linea}\n";
}

try {
    $contenido->guardar($documento, vacios: CargaInicial::VACIOS);
} catch (DocumentoInvalido $e) {
    fwrite(STDERR, "El contenido convertido no es válido:\n");
    foreach ($e->errores as $campo => $error) {
        fwrite(STDERR, "  {$campo}: {$error}\n");
    }
    exit(1);
}

echo "Contenido guardado y snapshot publicado en app/var/landing.php\n";
echo "Falta el texto de «Sobre mis creaciones»: hasta que se cargue, la landing no muestra la sección. Lo carga app/bin/cargar-textos-web.php.\n";
