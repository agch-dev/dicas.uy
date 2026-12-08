<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

/** La API de la Importación de fotos del servidor (ver TakeoutController), como la usa el script local. */
interface Api
{
    /** Abre una Importación del Takeout (descarta la pendiente anterior) y devuelve su id. */
    public function abrir(): int;

    /** @return array<string, list<string>> los hashes de los medios que ya tiene cada Creación, por Código */
    public function hashes(): array;

    /**
     * Sube el conjunto de una Creación (o el principio, si va en varios pedidos), en orden.
     *
     * @param list<array{tipo: string, hash: string, archivos: array<string, string>}> $medios los archivos de
     *        cada medio, por campo (grande, miniatura, mp4, poster), solo si el servidor no los tiene
     * @return array la respuesta
     * @throws ErrorDeApi
     */
    public function subir(int $importacion, string $codigo, array $medios): array;

    /**
     * Cierra la Importación y arma el plan para la vista previa del admin.
     *
     * @return array{creaciones: array<string, string>, errores: array<string, list<string>>}
     * @throws ErrorDeApi
     */
    public function cerrar(int $importacion): array;
}
