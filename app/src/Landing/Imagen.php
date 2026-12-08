<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * Dónde se sirven las imágenes de la landing (las que guarda ImageStore::storeLarge en public/uploads/landing).
 * En las páginas se usa con imagen_landing(); og:image y el schema van en JPG, que no siempre aceptan WebP.
 */
final class Imagen
{
    /** "ban-acc" → "/uploads/landing/ban-acc.webp", relativa a donde vive el sitio */
    public static function ruta(string $nombre, string $formato = 'webp'): string
    {
        return "/uploads/landing/{$nombre}.{$formato}";
    }
}
