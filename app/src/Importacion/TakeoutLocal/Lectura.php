<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

/** Lo que el Lector sacó de una carpeta del Takeout. */
final readonly class Lectura
{
    /**
     * @param array<string, list<Medio>> $albumes los medios de cada álbum válido, por Código, en orden
     * @param list<string> $ignorados los álbumes que no son `CAT_<Código>`
     * @param array<string, list<string>> $errores por Código: esa Creación no se toca
     * @param array<string, list<string>> $avisos por Código: archivos con una descripción que no es f<n> ni r<n>
     */
    public function __construct(public array $albumes, public array $ignorados, public array $errores, public array $avisos = [])
    {
    }
}
