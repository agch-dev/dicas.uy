<?php

declare(strict_types=1);

namespace App\Landing;

/** Al migrar las tarjetas de Creaciones, alguna no tiene una Categoría del Catálogo que le corresponda. */
final class TarjetasSinCategoria extends \RuntimeException
{
    /** @param list<string> $nombres los nombres de esas tarjetas */
    public function __construct(public readonly array $nombres)
    {
        parent::__construct('Estas tarjetas de Creaciones no tienen Categoría: ' . implode(', ', $nombres));
    }
}
