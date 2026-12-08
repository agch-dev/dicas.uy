<?php

declare(strict_types=1);

namespace App\Landing;

use Closure;
use PDO;

/**
 * El contenido editable de la landing: un documento JSON en la tabla `landing_contenido` (una sola fila),
 * publicado como snapshot en un archivo PHP. La landing lee solo el snapshot; la base se toca al guardar
 * y, si el snapshot falta, para regenerarlo.
 */
final class Contenido
{
    private const ID = 1;

    /** @param Closure(): PDO $db se llama solo si hace falta la base, así leer el snapshot no abre conexión */
    public function __construct(private Closure $db, private string $snapshot)
    {
    }

    public function documento(): array
    {
        if (is_file($this->snapshot)) {
            return require $this->snapshot;
        }

        $json = ($this->db)()->query('SELECT documento FROM landing_contenido WHERE id = ' . self::ID)->fetchColumn();
        if ($json === false) {
            throw new \RuntimeException('No hay contenido de la landing en la base: correr app/bin/cargar-contenido-landing.php');
        }

        $documento = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->publicar($documento);

        return $documento;
    }

    /**
     * Guardar es publicar: valida, guarda en la base y reescribe el snapshot.
     * @throws DocumentoInvalido sin tocar la base ni el snapshot
     */
    public function guardar(array $documento): void
    {
        $errores = Validacion::errores($documento);
        if ($errores) {
            throw new DocumentoInvalido($errores);
        }

        // REPLACE funciona igual en MariaDB y en SQLite (los tests)
        ($this->db)()->prepare('REPLACE INTO landing_contenido (id, documento) VALUES (?, ?)')
            ->execute([self::ID, json_encode($documento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);

        $this->publicar($documento);
    }

    /** Escribe el snapshot de forma atómica: nadie llega a leer un archivo a medio escribir */
    private function publicar(array $documento): void
    {
        $dir = dirname($this->snapshot);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $temporal = tempnam($dir, 'landing-');
        file_put_contents($temporal, "<?php\n\n// Generado al guardar el contenido de la landing. No editar a mano.\n\nreturn " . var_export($documento, true) . ";\n");
        chmod($temporal, 0644);
        rename($temporal, $this->snapshot);

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->snapshot, true);
        }
    }
}
