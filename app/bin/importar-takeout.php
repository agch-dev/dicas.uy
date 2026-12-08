<?php

// Importación de fotos: lee la carpeta descomprimida del Takeout de Google Fotos, procesa las fotos y los Reels de
// los álbumes CAT_<Código> y los sube a la API del Takeout. Al final cierra la Importación, que queda para revisar
// y aplicar en el admin. Corre en la computadora de quien importa, no en el servidor.
//
// Uso:
//   TAKEOUT_URL=https://dicas.uy TAKEOUT_TOKEN=… php app/bin/importar-takeout.php ruta/al/Takeout
//   php app/bin/importar-takeout.php --simular ruta/al/Takeout   (lee, valida e informa; no sube nada)
//
// Necesita PHP 8.4 con gd (con WebP), exif, curl e intl, ffmpeg y ffprobe, y `composer install` hecho (ver README).

declare(strict_types=1);

use App\Importacion\TakeoutLocal\ApiHttp;
use App\Importacion\TakeoutLocal\ErrorDeApi;
use App\Importacion\TakeoutLocal\Importador;
use App\Importacion\TakeoutLocal\Informe;
use App\Importacion\TakeoutLocal\Lector;
use App\Importacion\TakeoutLocal\Procesador;

require dirname(__DIR__) . '/vendor/autoload.php';

// Una foto de 12 MP abierta con GD ocupa unos 50 MB
ini_set('memory_limit', '1G');

$argumentos = array_slice($argv, 1);
$simular = in_array('--simular', $argumentos, true);
$carpetas = array_values(array_filter($argumentos, fn (string $argumento) => !str_starts_with($argumento, '--')));
if (count($carpetas) !== 1 || !is_dir($carpetas[0])) {
    fwrite(STDERR, "Uso: php app/bin/importar-takeout.php [--simular] ruta/al/Takeout\n");
    exit(1);
}

$faltan = [];
foreach (['gd', 'exif', 'curl', 'intl'] as $extension) {
    if (!extension_loaded($extension)) {
        $faltan[] = "la extensión {$extension} de PHP";
    }
}
if (extension_loaded('gd') && !(gd_info()['WebP Support'] ?? false)) {
    $faltan[] = 'GD con soporte WebP';
}
foreach (['ffmpeg', 'ffprobe'] as $programa) {
    if (trim((string) shell_exec('command -v ' . escapeshellarg($programa))) === '') {
        $faltan[] = $programa;
    }
}
$url = getenv('TAKEOUT_URL') ?: '';
$token = getenv('TAKEOUT_TOKEN') ?: '';
if (!$simular && ($url === '' || $token === '')) {
    $faltan[] = 'las variables TAKEOUT_URL y TAKEOUT_TOKEN';
}
if (!$simular && $faltan !== []) {
    fwrite(STDERR, 'Falta ' . implode(', ', $faltan) . ".\n");
    exit(1);
}

try {
    $lectura = (new Lector())->leer($carpetas[0]);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

if ($simular) {
    echo Informe::simulacion($lectura)->texto();
    exit(0);
}

$temporal = sys_get_temp_dir() . '/dicas-takeout-' . bin2hex(random_bytes(4));
$importador = new Importador(
    new ApiHttp($url, $token),
    new Procesador($temporal),
    progreso: fn (string $linea) => fwrite(STDERR, "{$linea}\n"),
);
try {
    echo "\n" . $importador->importar($lectura)->texto();
} catch (ErrorDeApi $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} finally {
    array_map('unlink', glob("{$temporal}/*") ?: []);
    @rmdir($temporal);
}
