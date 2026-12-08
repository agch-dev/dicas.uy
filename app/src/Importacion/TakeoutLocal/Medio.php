<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

/** Un archivo de un álbum que va a la Creación: una foto (`f<n>`) o un Reel (`r<n>`), con su número y su ruta. */
final readonly class Medio
{
    public function __construct(public TipoDeMedio $tipo, public int $numero, public string $ruta)
    {
    }

    /** Su índice en la descripción, p. ej. `f1`. */
    public function indice(): string
    {
        return $this->tipo->letra() . $this->numero;
    }
}
