<?php

// Carga inicial, una sola vez: los textos de la hoja «Textos web» (app/seeds/textos_web.php) en las intros de
// Categorías y Subcategorías y en «Sobre mis creaciones» y «Cómo comprar» (una Pregunta frecuente). Solo completa lo vacío, así que
// correrlo de nuevo no cambia nada. Los textos generales van en el contenido de la landing: correrlo después de
// cargar-contenido-landing.php (si no, carga las intros y avisa).
//
// Uso local:
//   docker compose exec php php app/bin/cargar-textos-web.php
// En el hosting (no hay consola), lo mismo por HTTP: POST /_textos-web con X-Migrate-Token (TextosWebController).

declare(strict_types=1);

use App\Database;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\TextosWeb;
use App\Settings;

require dirname(__DIR__) . '/vendor/autoload.php';

$settings = Settings::load(dirname(__DIR__) . '/config.php');
$db = Database::connect($settings->db);
$contenido = new Contenido(fn () => $db, dirname(__DIR__) . '/var/landing.php');

try {
    $informe = (new TextosWeb($db, $contenido))->cargar(require dirname(__DIR__) . '/seeds/textos_web.php');
} catch (DocumentoInvalido $e) {
    // Las intros ya quedaron cargadas; el documento no se tocó
    fwrite(STDERR, "El contenido de la landing guardado no es válido, no se cargaron los textos generales:\n");
    foreach ($e->errores as $campo => $error) {
        fwrite(STDERR, "  {$campo}: {$error}\n");
    }
    exit(1);
}

$lista = fn (array $nombres): string => $nombres ? "\n  " . implode("\n  ", $nombres) : ' ninguno';
echo 'Cargados:' . $lista($informe['cargados']) . "\n";
echo 'Ya tenían texto (no se tocaron):' . $lista($informe['ya_tenian']) . "\n";

if ($informe['no_encontrados']) {
    fwrite(STDERR, 'No se encontraron (¿se renombraron en el admin?):' . $lista($informe['no_encontrados']) . "\n");
}
if ($informe['sin_contenido']) {
    fwrite(STDERR, 'Sin contenido de la landing todavía, no se cargaron:' . $lista($informe['sin_contenido'])
        . "\nCorrer app/bin/cargar-contenido-landing.php y después este script otra vez.\n");
}

exit($informe['no_encontrados'] || $informe['sin_contenido'] ? 1 : 0);
