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

    /** @throws SinContenido si todavía no se cargó (ni fila en la base ni snapshot) */
    public function documento(): array
    {
        return self::completar($this->guardado());
    }

    /**
     * Los textos del Catálogo. El Catálogo no depende de que la landing ya esté cargada: sin documento, son los
     * valores por defecto (sin «Sobre nuestras creaciones» ni «Cómo comprar», así que no se muestran).
     */
    public function textosDelCatalogo(): array
    {
        try {
            return $this->documento()['catalogo'];
        } catch (SinContenido) {
            return TextosDelCatalogo::POR_DEFECTO;
        }
    }

    /**
     * Guardar es publicar: valida, guarda en la base y reescribe el snapshot.
     * @param list<string> $vacios rutas obligatorias que se aceptan vacías: solo para la carga inicial (CargaInicial::VACIOS)
     * @throws DocumentoInvalido sin tocar la base ni el snapshot
     */
    public function guardar(array $documento, array $vacios = []): void
    {
        $errores = Validacion::errores($documento, opcionales: $vacios);
        if ($errores) {
            throw new DocumentoInvalido($errores);
        }

        $this->conLock(function () use ($documento): void {
            ($this->db)()->prepare(
                'INSERT INTO landing_contenido (id, documento) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE documento = VALUES(documento)'
            )->execute([self::ID, json_encode($documento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)]);

            $this->publicar($documento);
        });
    }

    /** Un documento guardado antes de que existieran los textos del Catálogo los toma por defecto */
    private static function completar(array $documento): array
    {
        $documento['catalogo'] = ($documento['catalogo'] ?? []) + TextosDelCatalogo::POR_DEFECTO;

        return $documento;
    }

    /** El documento tal como está publicado; si falta el snapshot, lo regenera desde la base */
    private function guardado(): array
    {
        if (is_file($this->snapshot)) {
            return require $this->snapshot;
        }

        return $this->conLock(function (): array {
            // Mientras esperábamos el lock, un guardar() u otro pedido pudo haberlo publicado
            clearstatcache(true, $this->snapshot);
            if (is_file($this->snapshot)) {
                return require $this->snapshot;
            }

            $documento = $this->deLaBase();
            if ($documento === null) {
                throw new SinContenido('No hay contenido de la landing en la base: correr app/bin/cargar-contenido-landing.php');
            }
            $this->publicar($documento);

            return $documento;
        });
    }

    /**
     * Vuelve a publicar el snapshot con lo que está en la base, para cuando cambia algo del Catálogo
     * que la landing muestra (por ejemplo, al guardar una Categoría). Sin contenido en la base, no hace nada.
     */
    public function regenerar(): void
    {
        $this->conLock(function (): void {
            $documento = $this->deLaBase();
            if ($documento !== null) {
                $this->publicar($documento);
            }
        });
    }

    private function deLaBase(): ?array
    {
        $json = ($this->db)()->query('SELECT documento FROM landing_contenido WHERE id = ' . self::ID)->fetchColumn();

        return $json === false ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Guardar y regenerar pasan de a uno por un lock en var/: así una regeneración que leyó la fila
     * antes de un guardar() no pisa el snapshot nuevo.
     */
    private function conLock(Closure $accion): mixed
    {
        $dir = dirname($this->snapshot);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("No se pudo crear {$dir}");
        }

        $lock = @fopen("{$dir}/landing.lock", 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException("No se pudo tomar el lock de {$dir}/landing.lock");
        }

        try {
            return $accion();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Escribe el snapshot de forma atómica: un temporal en el mismo directorio (para que rename sea atómico)
     * que se renombra solo si quedó entero. Nadie llega a leer un archivo vacío o a medio escribir.
     */
    private function publicar(array $documento): void
    {
        $dir = dirname($this->snapshot);
        $php = "<?php\n\n// Generado al guardar el contenido de la landing. No editar a mano.\n\nreturn " . var_export($documento, true) . ";\n";

        // Si no puede crear el archivo en $dir, tempnam usa el temp del sistema (con un aviso): para nosotros es un error
        $temporal = @tempnam($dir, 'landing-');
        if ($temporal === false || dirname($temporal) !== realpath($dir)) {
            if ($temporal !== false) {
                @unlink($temporal);
            }
            throw new \RuntimeException("No se pudo crear un archivo temporal en {$dir}");
        }

        try {
            if (@file_put_contents($temporal, $php) !== strlen($php)) {
                throw new \RuntimeException("No se pudo escribir {$temporal}");
            }
            chmod($temporal, 0644);
            if (!@rename($temporal, $this->snapshot)) {
                throw new \RuntimeException("No se pudo publicar {$this->snapshot}");
            }
        } catch (\RuntimeException $e) {
            @unlink($temporal);
            throw $e;
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->snapshot, true);
        }
    }
}
