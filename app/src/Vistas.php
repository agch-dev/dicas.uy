<?php

declare(strict_types=1);

namespace App;

use App\Images\ImageStore;
use App\Landing\Imagen;
use App\Landing\TextosDelCatalogo;
use App\Twig\Iconos;
use App\Twig\Instagram;
use Slim\Views\Twig;
use Twig\Extension\CoreExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** Twig con lo que comparten todas las páginas: `base`, `sitio`, `disponibilidades`, `estados`, `origenes`, `icono()`, `miniatura()`, `imagen_categoria()`, `imagen_landing()`, `con_instagram`, `parrafos` y `en_una_linea`. Lo del admin lo agrega MarcoAdmin. */
final class Vistas
{
    /**
     * Cómo se muestra cada Disponibilidad en el sitio y en el admin: su `etiqueta`, la `clase` con su color
     * (en resources/css/app.css) y si `atenuada` (las fotos de una Creación Sin stock se ven más pálidas).
     */
    public const DISPONIBILIDADES = [
        'disponible' => ['etiqueta' => 'Disponible', 'clase' => 'disponibilidad-disponible', 'atenuada' => false],
        'por_encargo' => ['etiqueta' => 'Por encargo', 'clase' => 'disponibilidad-por-encargo', 'atenuada' => false],
        'sin_stock' => ['etiqueta' => 'Sin stock', 'clase' => 'disponibilidad-sin-stock', 'atenuada' => true],
    ];

    /** Cómo se muestra cada estado de una Creación en el admin (y en la Importación) */
    public const ESTADOS = [Catalogo::PUBLICADA => 'Publicada', Catalogo::OCULTA => 'Oculta'];

    /**
     * @param string $base URL donde vive el sitio: '' en la raíz del dominio, '/galeria' si está en una subcarpeta
     * @param ?string $uploads la carpeta de los medios (public/uploads), para la versión de cada miniatura
     */
    public static function crear(Sitio $sitio, string $base, string|false $cache, ?string $uploads = null): Twig
    {
        $twig = Twig::create(__DIR__ . '/../templates', [
            'cache' => $cache,
            'auto_reload' => true,
        ]);
        $env = $twig->getEnvironment();
        $env->addGlobal('base', $base);
        $env->addGlobal('sitio', $sitio);
        $env->addGlobal('disponibilidades', self::DISPONIBILIDADES);
        $env->addGlobal('estados', self::ESTADOS);
        $env->addGlobal('origenes', Cambios::ORIGENES);
        // Uruguay no tiene horario de verano: siempre UTC-3 (el año del pie cambia a medianoche de acá)
        $env->getExtension(CoreExtension::class)->setTimezone('America/Montevideo');

        $iconos = new Iconos(__DIR__ . '/../templates/iconos');
        $env->addFunction(new TwigFunction('icono', $iconos->svg(...), ['is_safe' => ['html']]));
        // La imagen 5:2 de una Categoría (`imagen` de Catalogo::categorias), subida a mano en el admin:
        // la de 1600 de ancho o, con 'chica', la de 800 para el celular ({nombre}-chica.webp, ver ImageStore::storeRecorte)
        $env->addFunction(new TwigFunction('imagen_categoria', fn (string $nombre, string $version = '') => "{$base}/uploads/categorias/{$nombre}" . ($version === 'chica' ? '-chica' : '') . '.webp'));
        // La miniatura de un medio de una Creación ({tipo, archivo}): la de una foto o el póster de un Reel.
        // Con la fecha del archivo en la URL: una miniatura rehecha (ImageStore::regenerarMiniatura) conserva su nombre,
        // y sin eso el navegador podría seguir mostrando la anterior durante días
        $env->addFunction(new TwigFunction('miniatura', function (array $medio) use ($base, $uploads): string {
            $archivo = ImageStore::miniatura($medio['tipo'], $medio['archivo']);
            $fecha = $uploads !== null ? @filemtime("{$uploads}/{$archivo}") : false;

            return "{$base}/uploads/{$archivo}" . ($fecha !== false ? "?v={$fecha}" : '');
        }));
        $env->addFunction(new TwigFunction('imagen_landing', fn (string $nombre, string $formato = 'webp') => $base . Imagen::ruta($nombre, $formato)));
        $env->addFilter(new TwigFilter('con_instagram', Instagram::conLinks(...), ['is_safe' => ['html']]));
        // Texto plano en párrafos (los separa una línea en blanco); cada uno se escapa al mostrarlo
        $env->addFilter(new TwigFilter('parrafos', TextosDelCatalogo::parrafos(...)));
        // El precio puede tener varias líneas: en las listas van en una sola, separadas con « / »
        $env->addFilter(new TwigFilter('en_una_linea', Formato::enUnaLinea(...)));

        return $twig;
    }
}
