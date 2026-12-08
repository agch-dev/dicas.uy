<?php

declare(strict_types=1);

namespace App\Importacion;

/** Los efectos propios de una fuente de Importación, como mover o borrar los archivos que subió el Takeout. */
interface Gancho
{
    /**
     * Antes de escribir una Creación al aplicar, dentro de su transacción: si lanza, la Creación no se escribe.
     * Sirve para dejar los archivos en su lugar antes de que el Catálogo los use.
     */
    public function alEscribir(int $importacion, string $codigo): void;

    /**
     * Después de escribir las Creaciones aplicadas.
     *
     * @param list<string> $aplicadas Códigos
     */
    public function alAplicar(int $importacion, array $aplicadas): void;

    /** Cuando una Importación pendiente se descarta o vence. */
    public function alDescartar(int $importacion): void;
}
