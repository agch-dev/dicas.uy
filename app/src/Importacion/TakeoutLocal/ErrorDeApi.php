<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use RuntimeException;

/** La API respondió con un error (en `error`) o no respondió. */
final class ErrorDeApi extends RuntimeException
{
    /** @param ?int $estado el código HTTP de la respuesta, o null si no hubo respuesta (un problema de red) */
    public function __construct(string $mensaje, public readonly ?int $estado = null)
    {
        parent::__construct($mensaje);
    }

    /** Si vale la pena volver a intentar: sin respuesta, o un error del servidor (5xx). */
    public function esPasajero(): bool
    {
        return $this->estado === null || $this->estado >= 500;
    }

    /** Si el servidor rechazó el conjunto de una Creación (422): es un error de ese álbum, no de toda la Importación. */
    public function esDelConjunto(): bool
    {
        return $this->estado === 422;
    }
}
