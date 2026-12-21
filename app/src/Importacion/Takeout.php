<?php

declare(strict_types=1);

namespace App\Importacion;

use App\Catalogo;
use App\Images\ImageStore;
use App\Valores;
use DomainException;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;
use PDO;
use Psr\Http\Message\UploadedFileInterface;

/**
 * El lado servidor de la Importación de fotos. El script local sube, por Código, el conjunto completo de medios de
 * cada Creación en orden (primero las fotos y después los Reels), identificados por el hash del original, con los
 * archivos ya procesados solo de los que el servidor no tiene. Los archivos nuevos esperan en el área temporal
 * hasta que se aplica la Importación (pasan a uploads/ antes de que la Creación los use) o se descarta o vence
 * (y se borran). Las subidas corren con la Importación bloqueada (Motor::conPendiente), así no quedan archivos de
 * una Importación que se descartó o se aplicó mientras tanto.
 *
 * En uploads/, cada medio es un nombre base (`archivo`) con los archivos de ARCHIVOS: una foto es
 * {archivo}.webp y {archivo}-thumb.webp, como las que sube el admin; un Reel es {archivo}.mp4 y {archivo}-poster.webp.
 * ImageStore::delete los borra.
 */
final class Takeout implements Gancho
{
    /** El autor de los Cambios que registra la Importación de fotos. */
    public const AUTOR = 'Script del Takeout';

    /** El tamaño máximo de cada archivo procesado: los Reels llegan comprimidos por debajo de MAX_BYTES_REEL. */
    public const MAX_BYTES = 20 * 1024 * 1024;

    /** Hasta cuánto comprime el script cada Reel; el que no entra se saltea. */
    public const MAX_BYTES_REEL = 15 * 1024 * 1024;

    /** Los Códigos que acepta la API, y qué decir cuando uno no sirve. */
    public const CODIGO = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/';
    public const CODIGO_INVALIDO = 'El Código tiene que tener hasta 32 letras, números, puntos, guiones o guiones bajos.';

    /** Los archivos de cada tipo de medio: el campo con que llegan y el sufijo con que se guardan. */
    public const ARCHIVOS = [
        'foto' => ['grande' => '.webp', 'miniatura' => '-thumb.webp'],
        'reel' => ['mp4' => '.mp4', 'poster' => '-poster.webp'],
    ];

    private Catalogo $catalogo;
    private ImageStore $imagenes;
    private int $maxArchivos;

    /**
     * @param string $uploads donde quedan los medios del Catálogo (public/uploads)
     * @param string $temporal el área temporal: una carpeta por Importación
     * @param ?int $maxArchivos cuántos archivos recibe PHP por pedido; por defecto, `max_file_uploads`
     */
    public function __construct(private PDO $db, private string $uploads, private string $temporal, ?int $maxArchivos = null)
    {
        $this->catalogo = new Catalogo($db);
        $this->imagenes = new ImageStore($uploads);
        $this->maxArchivos = $maxArchivos ?? (int) ini_get('max_file_uploads');
    }

    /**
     * Los hashes de los medios que ya tiene cada Creación, para que el script no vuelva a procesar ni subir lo que
     * no cambió. Están todas las Creaciones, también las que no tienen medios.
     *
     * @return array<string, list<string>> por Código
     */
    public function hashes(): array
    {
        $hashes = [];
        foreach ($this->db->query('SELECT codigo FROM creaciones ORDER BY codigo')->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
            $hashes[$codigo] = [];
        }
        $medios = $this->db->query(
            "SELECT c.codigo, m.hash FROM medios m JOIN creaciones c ON c.id = m.creacion_id
             WHERE m.hash IS NOT NULL ORDER BY c.codigo, m.tipo = 'reel', m.posicion, m.id"
        );
        foreach ($medios as $medio) {
            $hashes[$medio['codigo']][] = $medio['hash'];
        }

        return $hashes;
    }

    /**
     * Recibe el conjunto completo de medios de una Creación y reemplaza lo que se haya subido antes para ese
     * Código en esta Importación. Hay que llamarla con la Importación bloqueada (Motor::conPendiente). Un medio que la Creación ya tiene, o que ya se subió en esta Importación, no
     * necesita sus archivos (si vienen, se ignoran); uno nuevo los necesita todos. Si algo no es válido, no guarda
     * nada. Un Código que no existe se anota igual, sin archivos, y queda como error en el plan.
     *
     * @param mixed $medios lista de {tipo, hash} como llegó
     * @param array<int, array<string, UploadedFileInterface>> $archivos por posición en `$medios`
     * @return ?string un aviso si el Código no existe
     * @throws DomainException si el conjunto o algún archivo no es válido
     */
    public function subir(int $importacion, string $codigo, mixed $medios, array $archivos): ?string
    {
        if (!preg_match(self::CODIGO, $codigo)) {
            throw new DomainException(self::CODIGO_INVALIDO);
        }
        $medios = self::validarConjunto($medios);
        $creacion = $this->catalogo->porCodigo($codigo);
        if ($creacion === null) {
            $this->guardar($importacion, $codigo, array_map(fn ($medio) => $medio + ['archivo' => null, 'nuevo' => false], $medios));

            return "No hay una Creación con el Código {$codigo}: queda como error en el plan.";
        }

        $subidos = self::archivosPorMedio(array_filter($this->subidos($importacion, $codigo), fn ($medio) => $medio['nuevo']));
        $enLaCreacion = self::archivosPorMedio($creacion['medios']);

        $guardados = [];
        $aMover = [];
        $recortado = self::contar($archivos) >= $this->maxArchivos;
        foreach ($medios as $i => $medio) {
            if (isset($subidos[self::clave($medio)])) {
                $guardados[] = $medio + ['archivo' => $subidos[self::clave($medio)], 'nuevo' => true];
                continue;
            }
            if (isset($enLaCreacion[self::clave($medio)])) {
                $guardados[] = $medio + ['archivo' => $enLaCreacion[self::clave($medio)], 'nuevo' => false];
                continue;
            }
            $archivo = bin2hex(random_bytes(8));
            foreach (self::ARCHIVOS[$medio['tipo']] as $campo => $sufijo) {
                $aMover["{$archivo}{$sufijo}"] = $this->validarArchivo($archivos[$i][$campo] ?? null, $campo, $medio, $i, $recortado);
            }
            $guardados[] = $medio + ['archivo' => $archivo, 'nuevo' => true];
        }

        $carpeta = "{$this->temporal}/{$importacion}";
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        foreach ($aMover as $nombre => $subido) {
            $subido->moveTo("{$carpeta}/{$nombre}");
        }
        // Lo que se había subido antes en esta Importación y ya no está en el conjunto
        foreach (array_diff($subidos, array_column($guardados, 'archivo')) as $archivo) {
            (new ImageStore($carpeta))->delete($archivo);
        }
        $this->guardar($importacion, $codigo, $guardados);

        return null;
    }

    /**
     * La lectura para Motor::planear con lo subido a la Importación: los medios de cada Código como {tipo, hash,
     * archivo}. Un medio que el servidor ya tenía tiene que seguir en la Creación; si no, la Creación queda con
     * error. Anota los archivos que tiene ahora cada Creación, para borrar al aplicar los que dejan de usarse.
     *
     * @return array{creaciones: array<string, array{medios: list<array>}>, errores: array<string, list<string>>, avisos: array}
     */
    public function lectura(int $importacion): array
    {
        $lectura = ['creaciones' => [], 'errores' => [], 'avisos' => []];
        $anotar = $this->db->prepare('UPDATE takeout_subidas SET anteriores = ? WHERE importacion_id = ? AND codigo = ?');

        foreach ($this->filas($importacion) as $codigo => $medios) {
            $creacion = $this->catalogo->porCodigo((string) $codigo);
            $enLaCreacion = self::archivosPorMedio($creacion['medios'] ?? []);

            $resueltos = [];
            foreach ($medios as $medio) {
                if ($creacion !== null && !$medio['nuevo']) {
                    if (!isset($enLaCreacion[self::clave($medio)])) {
                        $lectura['errores'][$codigo][] = "La Creación ya no tiene el medio {$medio['hash']}: volvé a correr el script.";
                        continue;
                    }
                    $medio['archivo'] = $enLaCreacion[self::clave($medio)];
                }
                $resueltos[] = ['tipo' => $medio['tipo'], 'hash' => $medio['hash'], 'archivo' => $medio['archivo']];
            }
            if (!isset($lectura['errores'][$codigo])) {
                $lectura['creaciones'][$codigo] = ['medios' => $resueltos];
            }
            if ($creacion !== null) {
                $anotar->execute([Valores::json(array_column($creacion['medios'], 'archivo')), $importacion, $codigo]);
            }
        }

        return $lectura;
    }

    /**
     * La miniatura de un medio del conjunto que se subió para un Código, para la vista previa del admin: la del área
     * temporal si es nuevo o la de uploads/ si la Creación ya lo tenía (de un Reel, su póster). Solo sale de lo que
     * está anotado en la Importación, nunca de una ruta que llega en el pedido. Lee solo la fila de ese Código: la
     * vista previa pide una por miniatura.
     *
     * @param int $posicion en el conjunto, empezando por 0
     * @return ?string la ruta del archivo; null si no hay ese medio o su archivo no está
     */
    public function miniatura(int $importacion, string $codigo, int $posicion): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT JSON_EXTRACT(medios, ?) FROM takeout_subidas WHERE importacion_id = ? AND codigo = ?'
        );
        $stmt->execute(["$[{$posicion}]", $importacion, $codigo]);
        $medio = json_decode((string) $stmt->fetchColumn(), true);
        if (!is_array($medio) || !is_string($medio['archivo'] ?? null) || !preg_match('/^[A-Za-z0-9_-]+$/', $medio['archivo'])) {
            return null;
        }
        $sufijo = $medio['tipo'] === 'reel' ? self::ARCHIVOS['reel']['poster'] : self::ARCHIVOS['foto']['miniatura'];
        $ruta = ($medio['nuevo'] ? "{$this->temporal}/{$importacion}" : $this->uploads) . "/{$medio['archivo']}{$sufijo}";

        return is_file($ruta) ? $ruta : null;
    }

    /**
     * Pasa a uploads/ los archivos nuevos de la Creación, antes de que se escriba y los use. Si alguno no se puede
     * mover, la Creación se saltea; lo que ya se movió lo borra alAplicar, porque no queda en uso.
     */
    public function alEscribir(int $importacion, string $codigo): void
    {
        $carpeta = "{$this->temporal}/{$importacion}";
        foreach ($this->subidos($importacion, $codigo) as $medio) {
            if (!$medio['nuevo']) {
                continue;
            }
            foreach (self::ARCHIVOS[$medio['tipo']] as $sufijo) {
                $nombre = "{$medio['archivo']}{$sufijo}";
                if (!@rename("{$carpeta}/{$nombre}", "{$this->uploads}/{$nombre}")) {
                    throw new DomainException("No se pudo pasar {$nombre} del área temporal a uploads/.");
                }
            }
        }
    }

    /**
     * Borra los archivos que tocó la Importación y que ya no usa ningún medio: los que las Creaciones aplicadas
     * dejaron de usar y los nuevos que pasaron a uploads/ pero no se escribieron. Siempre vacía el área temporal:
     * lo que queda ahí no se aplicó (o se mantuvo lo actual), porque alEscribir ya movió lo que se usa.
     */
    public function alAplicar(int $importacion, array $aplicadas): void
    {
        try {
            $stmt = $this->db->prepare('SELECT medios, anteriores FROM takeout_subidas WHERE importacion_id = ?');
            $stmt->execute([$importacion]);
            foreach ($stmt->fetchAll() as $fila) {
                $nuevos = array_column(
                    array_filter(json_decode($fila['medios'], true, flags: JSON_THROW_ON_ERROR), fn ($medio) => $medio['nuevo']),
                    'archivo',
                );
                foreach ([...$nuevos, ...json_decode($fila['anteriores'] ?? '[]', true, flags: JSON_THROW_ON_ERROR)] as $archivo) {
                    if (!$this->enUso($archivo)) {
                        $this->imagenes->delete($archivo);
                    }
                }
            }
        } finally {
            $this->limpiar($importacion);
        }
    }

    /** Borra el área temporal de la Importación y lo que se subió a ella. */
    public function alDescartar(int $importacion): void
    {
        $this->limpiar($importacion);
    }

    /**
     * El conjunto como llegó, validado: una lista no vacía de {tipo, hash}, sin hashes repetidos y con las fotos
     * antes que los Reels (el orden en que el Catálogo los guarda y los compara).
     *
     * @return list<array{tipo: string, hash: string}>
     */
    private static function validarConjunto(mixed $medios): array
    {
        if (!is_array($medios) || $medios === [] || !array_is_list($medios)) {
            throw new DomainException('Falta el conjunto de medios (`medios`), o no es una lista. Si los archivos pesan demasiado todos juntos, el servidor no recibe nada.');
        }

        $validos = [];
        $hayReel = false;
        foreach ($medios as $i => $medio) {
            $n = $i + 1;
            $tipo = $medio['tipo'] ?? null;
            $hash = $medio['hash'] ?? null;
            if (!is_string($tipo) || !isset(self::ARCHIVOS[$tipo])) {
                throw new DomainException("El medio {$n} no es una foto ni un Reel.");
            }
            if (!is_string($hash) || !preg_match('/^[0-9a-f]{64}$/', $hash)) {
                throw new DomainException("El hash del medio {$n} no es un sha256 en hexadecimal.");
            }
            if (in_array($hash, array_column($validos, 'hash'), true)) {
                throw new DomainException("El medio {$n} está repetido (hash {$hash}).");
            }
            if ($tipo === 'foto' && $hayReel) {
                throw new DomainException("La foto {$n} viene después de un Reel: primero van todas las fotos.");
            }
            $hayReel = $hayReel || $tipo === 'reel';
            $validos[] = ['tipo' => $tipo, 'hash' => $hash];
        }

        return $validos;
    }

    /**
     * @param array{tipo: string, hash: string} $medio
     * @param bool $recortado si el pedido trajo tantos archivos como PHP recibe: los que siguen se pierden
     */
    private function validarArchivo(mixed $subido, string $campo, array $medio, int $i, bool $recortado): UploadedFileInterface
    {
        $cual = "El archivo «{$campo}» del medio " . ($i + 1);
        if (!$subido instanceof UploadedFileInterface || $subido->getError() === UPLOAD_ERR_NO_FILE) {
            throw new DomainException($recortado
                ? "{$cual} no llegó: el servidor recibe hasta {$this->maxArchivos} archivos por pedido (max_file_uploads) y descarta los que siguen."
                : "{$cual} no llegó, y el servidor no tiene ese medio (hash {$medio['hash']}).");
        }
        $maximo = intdiv(self::MAX_BYTES, 1024 * 1024);
        if (in_array($subido->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $subido->getSize() > self::MAX_BYTES) {
            throw new DomainException("{$cual} pesa más de {$maximo} MB.");
        }
        if ($subido->getError() !== UPLOAD_ERR_OK) {
            throw new DomainException("{$cual} no se pudo recibir (error {$subido->getError()}).");
        }

        $stream = $subido->getStream();
        $stream->rewind();
        $inicio = $stream->read(12);
        $stream->rewind();
        [$formato, $valido] = str_ends_with(self::ARCHIVOS[$medio['tipo']][$campo], '.mp4')
            ? ['un MP4', substr($inicio, 4, 4) === 'ftyp']
            : ['un WebP', str_starts_with($inicio, 'RIFF') && substr($inicio, 8, 4) === 'WEBP'];
        if ($valido && $formato === 'un WebP') {
            try {
                ImageManager::gd()->read((string) $stream);
            } catch (DecoderException) {
                $valido = false;
            }
            $stream->rewind();
        }
        if (!$valido) {
            throw new DomainException("{$cual} no es {$formato}.");
        }

        return $subido;
    }

    /**
     * Un medio se reconoce por su tipo y el hash del original (los subidos desde el admin no tienen hash).
     *
     * @param iterable<array{tipo: string, hash: ?string, archivo: ?string}> $medios
     * @return array<string, string> el archivo de cada medio, por clave
     */
    private static function archivosPorMedio(iterable $medios): array
    {
        $archivos = [];
        foreach ($medios as $medio) {
            if ($medio['hash'] !== null) {
                $archivos[self::clave($medio)] = $medio['archivo'];
            }
        }

        return $archivos;
    }

    private static function clave(array $medio): string
    {
        return "{$medio['tipo']} {$medio['hash']}";
    }

    /** @param list<array> $medios */
    private function guardar(int $importacion, string $codigo, array $medios): void
    {
        $this->db->prepare('REPLACE INTO takeout_subidas (importacion_id, codigo, medios) VALUES (?, ?, ?)')
            ->execute([$importacion, $codigo, Valores::json($medios)]);
    }

    /** @return list<array{tipo: string, hash: string, archivo: ?string, nuevo: bool}> */
    private function subidos(int $importacion, string $codigo): array
    {
        return $this->filas($importacion)[$codigo] ?? [];
    }

    /** @return array<string, list<array{tipo: string, hash: string, archivo: ?string, nuevo: bool}>> los medios subidos por Código */
    private function filas(int $importacion): array
    {
        $stmt = $this->db->prepare('SELECT codigo, medios FROM takeout_subidas WHERE importacion_id = ? ORDER BY codigo');
        $stmt->execute([$importacion]);

        return array_map(
            fn (string $medios) => json_decode($medios, true, flags: JSON_THROW_ON_ERROR),
            $stmt->fetchAll(PDO::FETCH_KEY_PAIR),
        );
    }

    /** Cuántos archivos trajo el pedido. */
    private static function contar(array $archivos): int
    {
        $total = 0;
        array_walk_recursive($archivos, function ($archivo) use (&$total) {
            $total += $archivo instanceof UploadedFileInterface && $archivo->getError() !== UPLOAD_ERR_NO_FILE ? 1 : 0;
        });

        return $total;
    }

    private function enUso(string $archivo): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM medios WHERE archivo = ? LIMIT 1');
        $stmt->execute([$archivo]);

        return $stmt->fetchColumn() !== false;
    }

    private function limpiar(int $importacion): void
    {
        $carpeta = "{$this->temporal}/{$importacion}";
        foreach (glob("{$carpeta}/*") ?: [] as $archivo) {
            unlink($archivo);
        }
        if (is_dir($carpeta)) {
            rmdir($carpeta);
        }
        $this->db->prepare('DELETE FROM takeout_subidas WHERE importacion_id = ?')->execute([$importacion]);
    }
}
