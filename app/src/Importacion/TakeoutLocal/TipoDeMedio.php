<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use App\Importacion\Takeout;

/** Lo que es cada medio de una Creación. Los valores son las claves de Takeout::ARCHIVOS, como los espera la API. */
enum TipoDeMedio: string
{
    case Foto = 'foto';
    case Reel = 'reel';

    /** La letra de su índice en la descripción: `f<n>` o `r<n>`. */
    public static function deLetra(string $letra): self
    {
        return strtolower($letra) === 'f' ? self::Foto : self::Reel;
    }

    public function letra(): string
    {
        return $this === self::Foto ? 'f' : 'r';
    }

    /** @return list<string> los campos de sus archivos en la API (grande y miniatura, o mp4 y póster) */
    public function campos(): array
    {
        return array_keys(Takeout::ARCHIVOS[$this->value]);
    }
}
