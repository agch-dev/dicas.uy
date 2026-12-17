<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * Los textos del documento de contenido que antes estaban fijos en las plantillas de la landing y en el pie (que sale
 * en todas las páginas). Los del Catálogo están en TextosDelCatalogo.
 */
final class TextosDelSitio
{
    /** Por sección: para un documento guardado antes de que fueran editables y para el pie sin ningún documento */
    public const POR_DEFECTO = [
        'sitio' => [
            'titulo' => 'DICAS · Creaciones artesanales hechas a mano en Montevideo',
        ],
        'creaciones' => [
            'antetitulo' => 'Dicas y sus productos',
            'titulo' => 'Un poco de todo, hecho por mí.',
        ],
        'cuadro_contacto' => [
            'titulo' => 'Escribime y lo coordinamos.',
            'texto' => 'Encargos y colores personalizados: respondo por WhatsApp e Instagram.',
        ],
        'encabezado_preguntas' => [
            'antetitulo' => '¿tenés dudas?',
        ],
        'pie' => [
            'titulo' => 'Accesorios, flores y más.',
            'lema' => 'Creaciones artesanales con identidad propia',
        ],
    ];

    /** El documento con los textos que le falten; los que ya tiene no cambian */
    public static function completar(array $documento): array
    {
        foreach (self::POR_DEFECTO as $seccion => $textos) {
            $documento[$seccion] = ($documento[$seccion] ?? []) + $textos;
        }

        return $documento;
    }
}
