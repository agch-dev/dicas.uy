<?php

declare(strict_types=1);

namespace App;

/** Configuración tipada: si a config.php le falta o le sobra una clave, falla al arrancar. */
final class Settings
{
    /** @param array{host: string, port: int, name: string, user: string, password: string} $db */
    public function __construct(
        public readonly bool $debug,
        public readonly array $db,
        public readonly string $adminPasswordHash,
        public readonly string $migrateToken,
        /** El token de la API del Takeout; vacío la deja cerrada. */
        public readonly string $takeoutToken,
    ) {
    }

    public static function load(string $file): self
    {
        return new self(...require $file);
    }
}
