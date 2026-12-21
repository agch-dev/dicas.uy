<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * Lo que el menú del sitio (`sitio/menu.twig`) necesita para linkear solo a las secciones que la landing muestra.
 * Lo usan la landing y el Catálogo, que comparten el menú.
 */
final class Menu
{
    /**
     * @param ?string $feria el texto del link a la Feria («Feria 2026»), o null si no se muestra
     * @return array{menu_sobre: ?string, menu_feria: ?string, menu_preguntas: bool}
     */
    public static function variables(array $documento, ?string $feria): array
    {
        return [
            'menu_sobre' => trim($documento['sobre']['texto']) === '' ? null : $documento['sobre']['titulo'],
            'menu_feria' => $feria,
            'menu_preguntas' => $documento['preguntas'] !== [],
        ];
    }
}
