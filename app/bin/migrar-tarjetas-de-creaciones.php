<?php

// Una sola vez, después de desplegar #40: pasa las tarjetas de Creaciones del contenido de la landing de
// (nombre, texto, foto) a (Categoría del Catálogo, texto) y publica el snapshot. Cada tarjeta va a la Categoría
// que se llama como ella («Cemento» → Decoración) y su foto pasa a ser la imagen de la Categoría (recortada al
// centro en 5:2) si todavía no tiene una. Si alguna tarjeta no tiene Categoría, avisa y no migra nada.
// Si el documento ya está migrado, no hace nada.
//
// Uso local:
//   docker compose exec php php app/bin/migrar-tarjetas-de-creaciones.php

declare(strict_types=1);

use App\Database;
use App\Images\ImageStore;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\MigracionDeTarjetas;
use App\Landing\TarjetasSinCategoria;
use App\Settings;

require dirname(__DIR__) . '/vendor/autoload.php';

$settings = Settings::load(dirname(__DIR__) . '/config.php');
// En el hosting app/ vive dentro de la carpeta pública; en local es hermana de public/ (igual que public/index.php)
$publicDir = is_file(dirname(__DIR__, 2) . '/index.php') ? dirname(__DIR__, 2) : dirname(__DIR__, 2) . '/public';
$db = Database::connect($settings->db);
$migracion = new MigracionDeTarjetas(
    $db,
    new Contenido(fn () => $db, dirname(__DIR__) . '/var/landing.php'),
    $publicDir . '/uploads/landing',
    new ImageStore($publicDir . '/uploads/categorias'),
);

try {
    $migro = $migracion->correr();
} catch (TarjetasSinCategoria $e) {
    fwrite(STDERR, "No se migró nada. Estas tarjetas no tienen una Categoría del Catálogo con su nombre:\n");
    foreach ($e->nombres as $nombre) {
        fwrite(STDERR, "  {$nombre}\n");
    }
    exit(1);
} catch (DocumentoInvalido $e) {
    fwrite(STDERR, "El contenido migrado no es válido (las imágenes de las Categorías ya quedaron puestas):\n");
    foreach ($e->errores as $campo => $error) {
        fwrite(STDERR, "  {$campo}: {$error}\n");
    }
    exit(1);
}

foreach ($migracion->informe as $linea) {
    echo "  {$linea}\n";
}
echo $migro ? "Tarjetas migradas y snapshot publicado en app/var/landing.php\n" : "No hay nada que migrar: el contenido ya tiene sus Categorías (o todavía no se cargó).\n";
