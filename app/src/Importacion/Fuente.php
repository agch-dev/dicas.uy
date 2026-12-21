<?php

declare(strict_types=1);

namespace App\Importacion;

/**
 * Cómo se nombra cada fuente de Importación en el admin. Es el único lugar con los textos de cada una: las
 * pantallas arman con `la` y `de` los textos que la nombran («No está en la planilla», «Tomar todo del Takeout»).
 */
final class Fuente
{
    /**
     * @var array<string, array{etiqueta: string, icono: string, la: string, de: string, nombre: ?string, corregir: string}>
     *      `nombre` es el de una Importación sin archivo (la de la planilla se nombra por su archivo); `corregir`
     *      va después de los errores de una Creación (los del Takeout ya dicen qué hacer)
     */
    public const TEXTOS = [
        Motor::PLANILLA => ['etiqueta' => 'Planilla', 'icono' => 'file-spreadsheet', 'la' => 'la planilla', 'de' => 'de la planilla', 'nombre' => null, 'corregir' => 'Corregí la planilla y volvé a subirla.'],
        Motor::TAKEOUT => ['etiqueta' => 'Fotos (Takeout)', 'icono' => 'library-photo', 'la' => 'el Takeout', 'de' => 'del Takeout', 'nombre' => 'fotos (Takeout)', 'corregir' => ''],
    ];

    /** @return array{etiqueta: string, icono: string, la: string, de: string, nombre: ?string, corregir: string} */
    public static function textos(string $fuente): array
    {
        return self::TEXTOS[$fuente];
    }

    /** «catalogo.ods» o «fotos (Takeout)». */
    public static function nombre(array $importacion): string
    {
        return $importacion['archivo'] ?? self::TEXTOS[$importacion['fuente']]['nombre'] ?? '';
    }
}
