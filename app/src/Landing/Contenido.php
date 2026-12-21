<?php

declare(strict_types=1);

namespace App\Landing;

use App\Catalogo;
use Closure;
use PDO;

/**
 * El contenido editable de la landing: un documento JSON en la tabla `landing_contenido` (una sola fila),
 * publicado como snapshot en un archivo PHP. La landing lee solo el snapshot; la base se toca al guardar,
 * al regenerarlo porque cambió el Catálogo y, si el snapshot falta, para regenerarlo.
 *
 * El snapshot es el documento con lo que cada tarjeta de Creaciones toma de su Categoría del Catálogo:
 * `nombre`, `slug`, `imagen` (null = placeholder) y `cantidad` de Creaciones Publicadas, como en /catalogo.
 */
final class Contenido
{
    private const ID = 1;

    /** La Pregunta frecuente que reemplaza al viejo texto «Cómo comprar» */
    public const COMO_COMPRAR = '¿Cómo compro una creación?';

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
     * valores por defecto.
     */
    public function textosDelCatalogo(): array
    {
        try {
            return $this->documento()['catalogo'];
        } catch (SinContenido) {
            return TextosDelCatalogo::POR_DEFECTO;
        }
    }

    /** @return list<array{pregunta: string, respuesta: string}> las Preguntas frecuentes; sin documento, ninguna */
    public function preguntas(): array
    {
        try {
            return $this->documento()['preguntas'];
        } catch (SinContenido) {
            return [];
        }
    }

    /** La sección «Sobre mis creaciones», para el link del detalle; sin documento, la de por defecto (sin texto) */
    public function sobre(): array
    {
        try {
            return $this->documento()['sobre'];
        } catch (SinContenido) {
            return SobreMisCreaciones::POR_DEFECTO;
        }
    }

    /** Los textos del pie, que sale en todas las páginas; sin documento, los de por defecto */
    public function pie(): array
    {
        try {
            return $this->documento()['pie'];
        } catch (SinContenido) {
            return TextosDelSitio::POR_DEFECTO['pie'];
        }
    }

    /**
     * Guardar es publicar: valida, guarda en la base y reescribe el snapshot.
     * @param list<string> $vacios rutas obligatorias que se aceptan vacías: solo para la carga inicial (CargaInicial::VACIOS)
     * @throws DocumentoInvalido sin tocar la base ni el snapshot
     */
    public function guardar(array $documento, array $vacios = []): void
    {
        $categorias = array_column($this->categorias(), 'slug');
        $errores = Validacion::errores($documento, opcionales: $vacios, categorias: $categorias);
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

    /**
     * Un documento guardado antes de que existieran «Sobre mis creaciones», los textos del Catálogo o los del sitio
     * (TextosDelSitio) los toma por defecto. Uno de antes de las Preguntas frecuentes empieza con su «Cómo comprar», al que reemplazan, como primera
     * pregunta.
     */
    private static function completar(array $documento): array
    {
        $documento = TextosDelSitio::completar(SobreMisCreaciones::completar($documento));
        $comoComprar = $documento['catalogo']['como_comprar'] ?? '';
        unset($documento['catalogo']['como_comprar']);
        $documento['preguntas'] ??= trim($comoComprar) === '' ? [] : [['pregunta' => self::COMO_COMPRAR, 'respuesta' => $comoComprar]];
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
                throw new SinContenido('No hay contenido de la landing en la base: cargarlo en /admin/contenido');
            }

            return $this->publicar($documento);
        });
    }

    /**
     * Vuelve a publicar el snapshot con lo que está en la base, para cuando cambia algo del Catálogo
     * que la landing muestra: un Cambio de una Creación, una Importación aplicada (una vez) o una Categoría
     * guardada. Sin contenido en la base, no hace nada.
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

    /** El documento guardado en la base (con las secciones que le falten, ver completar), sin los datos de las Categorías; null si no hay */
    public function deLaBase(): ?array
    {
        $json = ($this->db)()->query('SELECT documento FROM landing_contenido WHERE id = ' . self::ID)->fetchColumn();

        return $json === false ? null : self::completar(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    /** Las Categorías del Catálogo, con su `cantidad` de Creaciones Publicadas (Catalogo::categorias) */
    private function categorias(): array
    {
        return (new Catalogo(($this->db)()))->categorias();
    }

    /**
     * Cada tarjeta de Creaciones con el nombre, el slug, la imagen y la cantidad de su Categoría.
     * Una tarjeta cuya Categoría ya no existe no se publica. Una tarjeta vieja, sin Categoría (antes de correr
     * MigracionDeTarjetas), se publica tal cual: la landing la muestra como antes de #40.
     */
    private function conCategorias(array $documento): array
    {
        $categorias = array_column($this->categorias(), null, 'slug');
        $tarjetas = [];
        foreach ($documento['creaciones']['categorias'] ?? [] as $tarjeta) {
            if (!isset($tarjeta['categoria'])) {
                $tarjetas[] = $tarjeta;
                continue;
            }
            $categoria = $categorias[$tarjeta['categoria']] ?? null;
            if ($categoria !== null) {
                $tarjetas[] = $tarjeta + [
                    'nombre' => $categoria['nombre'],
                    'slug' => $categoria['slug'],
                    'imagen' => $categoria['imagen'],
                    'cantidad' => (int) $categoria['cantidad'],
                ];
            }
        }
        $documento['creaciones']['categorias'] = $tarjetas;

        return $documento;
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
     * @return array lo publicado: el documento con los datos de las Categorías de sus tarjetas
     */
    private function publicar(array $documento): array
    {
        $documento = $this->conCategorias($documento);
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

        return $documento;
    }
}
