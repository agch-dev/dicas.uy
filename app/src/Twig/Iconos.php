<?php

declare(strict_types=1);

namespace App\Twig;

/**
 * Los íconos de Tabler (outline) de app/templates/iconos, insertados inline.
 * Se guardan tal cual se descargan: acá se les saca el tamaño fijo para que
 * el tamaño y el color los maneje el CSS (clase .icono).
 */
final class Iconos
{
    /** @var array<string, string> */
    private array $cache = [];

    public function __construct(private string $dir)
    {
    }

    public function svg(string $nombre): string
    {
        return $this->cache[$nombre] ??= $this->leer($nombre);
    }

    private function leer(string $nombre): string
    {
        $archivo = $this->dir . '/' . $nombre . '.svg';
        if (!preg_match('/^[a-z0-9-]+$/', $nombre) || !is_file($archivo)) {
            return '<!-- falta el ícono "' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '" en app/templates/iconos -->';
        }

        $svg = preg_replace(['/<\?xml.*?\?>/s', '/<!--.*?-->/s'], '', file_get_contents($archivo));
        $svg = preg_replace_callback('/<svg\b[^>]*>/s', function (array $m): string {
            $tag = preg_replace('/\s(width|height|class)="[^"]*"/', '', $m[0]);

            return str_replace('<svg', '<svg class="icono" aria-hidden="true" focusable="false"', $tag);
        }, $svg, 1);

        return trim($svg);
    }
}
