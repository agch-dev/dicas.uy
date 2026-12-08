<?php

declare(strict_types=1);

namespace App\Landing;

final class DocumentoInvalido extends \InvalidArgumentException
{
    /** @param array<string, string> $errores los de Validacion::errores, para mostrarlos junto a cada campo */
    public function __construct(public readonly array $errores)
    {
        parent::__construct('El contenido de la landing tiene errores: ' . implode(', ', array_keys($errores)));
    }
}
