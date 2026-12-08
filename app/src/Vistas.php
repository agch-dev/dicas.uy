<?php

declare(strict_types=1);

namespace App;

use App\Admin\Mensajes;
use App\Admin\Navegacion;
use App\Twig\Iconos;
use Slim\Views\Twig;
use Twig\Extension\CoreExtension;
use Twig\TwigFunction;

/** Twig con lo que comparten todas las páginas: `base`, `sitio`, `navegacion` y `mensajes()` (los del admin) e `icono()`. */
final class Vistas
{
    /** @param string $base URL donde vive el sitio: '' en la raíz del dominio, '/galeria' si está en una subcarpeta */
    public static function crear(Sitio $sitio, Navegacion $navegacion, string $base, string|false $cache): Twig
    {
        $twig = Twig::create(__DIR__ . '/../templates', [
            'cache' => $cache,
            'auto_reload' => true,
        ]);
        $env = $twig->getEnvironment();
        $env->addGlobal('base', $base);
        $env->addGlobal('sitio', $sitio);
        $env->addGlobal('navegacion', $navegacion);
        // Uruguay no tiene horario de verano: siempre UTC-3 (el año del pie cambia a medianoche de acá)
        $env->getExtension(CoreExtension::class)->setTimezone('America/Montevideo');

        $iconos = new Iconos(__DIR__ . '/../templates/iconos');
        $env->addFunction(new TwigFunction('icono', $iconos->svg(...), ['is_safe' => ['html']]));
        $env->addFunction(new TwigFunction('mensajes', Mensajes::sacar(...)));

        return $twig;
    }
}
