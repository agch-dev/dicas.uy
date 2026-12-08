<?php

declare(strict_types=1);

namespace Tests\Images;

/** Un PNG que solo tiene firma y cabecera (IHDR): alcanza para getimagesize, no para decodificarlo. */
final class CabeceraPng
{
    public static function de(int $ancho, int $alto): string
    {
        $ihdr = 'IHDR' . pack('NNCCCCC', $ancho, $alto, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr));
    }
}
