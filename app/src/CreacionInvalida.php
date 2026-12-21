<?php

declare(strict_types=1);

namespace App;

/** Lo que se quiso guardar de una Creación tiene errores: no se guardó nada. */
final class CreacionInvalida extends \InvalidArgumentException
{
    /** @param array<string, string> $errores por campo ("codigo", "clasificacion"), para mostrarlos junto a cada uno */
    public function __construct(public readonly array $errores)
    {
        parent::__construct('La Creación tiene errores: ' . implode(', ', array_keys($errores)));
    }
}
