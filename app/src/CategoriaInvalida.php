<?php

declare(strict_types=1);

namespace App;

/** Lo que se quiso guardar de una Categoría tiene errores: no se guardó nada. */
final class CategoriaInvalida extends \InvalidArgumentException
{
    /** @param array<string, string> $errores por ruta del campo ("nombre", "subcategorias.2.nombre"), para mostrarlos junto a cada uno */
    public function __construct(public readonly array $errores)
    {
        parent::__construct('La Categoría tiene errores: ' . implode(', ', array_keys($errores)));
    }
}
