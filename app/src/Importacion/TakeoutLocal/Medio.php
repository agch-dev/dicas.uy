<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

/** Un archivo de un álbum que va a la Creación: una foto (`f<n>`) o un Reel (`r<n>`), con su número y su ruta. */
final readonly class Medio
{
    public function __construct(public string $tipo, public int $numero, public string $ruta)
    {
    }
}
