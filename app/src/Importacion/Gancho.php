<?php

declare(strict_types=1);

namespace App\Importacion;

/** Los efectos propios de una fuente de Importación, como mover o borrar los archivos que subió el Takeout. */
interface Gancho
{
    /**
     * Después de escribir las Creaciones aplicadas.
     *
     * @param list<string> $aplicadas Códigos
     */
    public function alAplicar(int $importacion, array $aplicadas): void;

    /** Cuando una Importación pendiente se descarta o vence. */
    public function alDescartar(int $importacion): void;
}
