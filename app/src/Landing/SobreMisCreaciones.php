<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * La sección `sobre` del documento de contenido: el panel «Sobre mis creaciones» de la landing (`/#sobre`), al que
 * llega el link del detalle de cada Creación. El texto es plano: una línea en blanco separa párrafos.
 */
final class SobreMisCreaciones
{
    /** Sin texto, ni el panel ni el link del detalle se muestran */
    public const POR_DEFECTO = [
        'antetitulo' => 'de mi taller a tus manos',
        'titulo' => 'Sobre mis creaciones',
        'texto' => '',
    ];

    /**
     * El documento con su sección `sobre` completa. Antes el texto era `catalogo.sobre` y se mostraba en /catalogo:
     * un documento guardado así lo conserva como texto de la sección.
     */
    public static function completar(array $documento): array
    {
        $documento['sobre'] = ($documento['sobre'] ?? ['texto' => $documento['catalogo']['sobre'] ?? '']) + self::POR_DEFECTO;
        unset($documento['catalogo']['sobre']);

        return $documento;
    }
}
