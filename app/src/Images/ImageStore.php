<?php

declare(strict_types=1);

namespace App\Images;

use Intervention\Image\Geometry\Rectangle;
use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Guarda cada foto en dos versiones WebP livianas, sin importar cuánto pese la original:
 *   {nombre}.webp        grande, para el detalle de la Creación
 *   {nombre}-thumb.webp  la misma foto entera, reducida para entrar en 600×800, para las grillas y el admin
 * Ninguna se recorta, se rellena ni se agranda: el marco 3:4 y su fondo los pone el CSS.
 * Las imágenes de la landing usan solo la grande (storeLarge), y el folleto y la foto para compartir
 * también en {nombre}.jpg, porque og:image no siempre acepta WebP.
 * Un recorte (storeRecorte, la imagen 5:2 de una Categoría) no tiene miniatura:
 *   {nombre}.webp        hasta 1600 de ancho
 *   {nombre}-chica.webp  hasta 800 de ancho, para el celular
 */
final class ImageStore
{
    /** El lado mayor de la grande y la calidad de cada versión; el script del Takeout procesa igual. */
    public const LARGE_SIZE = 1600;
    public const LARGE_QUALITY = 80;
    public const THUMB_QUALITY = 75;
    /** Hasta cuánto mide la miniatura de cada foto de una Creación; el script del Takeout la achica igual. */
    public const THUMB_WIDTH = 600;
    public const THUMB_HEIGHT = 800;
    private const RECORTE_CHICO = 800;
    /** La terminación de una miniatura a medio escribir: el .htaccess de uploads/ no la sirve */
    private const TEMPORAL = '.tmp';

    /** Más que esto no se decodifica: una imagen chica en bytes puede pedirle a GD gigas de memoria */
    public const MAX_PIXELS = 40_000_000;

    private ImageManager $manager;

    public function __construct(private string $dir)
    {
        $this->manager = ImageManager::gd();

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * @return string el nombre base para guardar en la base de datos
     * @throws \Intervention\Image\Exceptions\DecoderException si el archivo no es una imagen
     */
    public function store(UploadedFileInterface $file): string
    {
        $original = (string) $file->getStream();
        $name = $this->storeLarge($original);

        try {
            $this->manager->read($original)
                ->scaleDown(self::THUMB_WIDTH, self::THUMB_HEIGHT)
                ->toWebp(quality: self::THUMB_QUALITY)
                ->save("{$this->dir}/{$name}-thumb.webp");
        } catch (\Throwable $e) {
            $this->delete($name);
            throw $e;
        }

        return $name;
    }

    /**
     * Solo la versión grande: {nombre}.webp y, con $withJpg, {nombre}.jpg.
     * Si algo falla a mitad de camino, no deja archivos.
     * @param string $original los bytes de la imagen
     * @throws ImagenDemasiadoGrande si tiene más de MAX_PIXELS (se mira la cabecera, sin decodificarla)
     * @throws \Intervention\Image\Exceptions\DecoderException si no es una imagen
     * @throws \Intervention\Image\Exceptions\RuntimeException si no se puede procesar o guardar
     */
    public function storeLarge(string $original, bool $withJpg = false): string
    {
        $this->revisarTamano($original);
        $name = bin2hex(random_bytes(8));

        try {
            // Intervention gira la foto según su EXIF, así las del celular no quedan acostadas
            $image = $this->manager->read($original)->scaleDown(self::LARGE_SIZE, self::LARGE_SIZE);
            $image->toWebp(quality: self::LARGE_QUALITY)->save("{$this->dir}/{$name}.webp");
            if ($withJpg) {
                $image->toJpeg(quality: 82)->save("{$this->dir}/{$name}.jpg");
            }
        } catch (\Throwable $e) {
            $this->delete($name);
            throw $e;
        }

        return $name;
    }

    /**
     * Un recorte de proporción fija (la imagen de una Categoría): {nombre}.webp (hasta 1600 de ancho, no se agranda)
     * y {nombre}-chica.webp (hasta 800). Si algo falla a mitad de camino, no deja archivos.
     * @param float $proporcion ancho sobre alto del recorte
     * @param ?array{x: mixed, y: mixed, ancho: mixed} $recorte la esquina y el ancho del recuadro, como fracción
     *        del ancho y del alto de la imagen (ya girada según su EXIF). Si falta o no sirve, se recorta al centro;
     *        si se sale de la imagen, se acomoda adentro.
     * @throws ImagenDemasiadoGrande si tiene más de MAX_PIXELS
     * @throws \Intervention\Image\Exceptions\DecoderException si no es una imagen
     */
    public function storeRecorte(string $original, ?array $recorte, float $proporcion): string
    {
        $this->revisarTamano($original);
        $name = bin2hex(random_bytes(8));

        try {
            $image = $this->manager->read($original);
            [$ancho, $alto] = [$image->width(), $image->height()];
            $w = (int) min($ancho, floor($alto * $proporcion));
            $valido = is_array($recorte) && is_numeric($recorte['x'] ?? null) && is_numeric($recorte['y'] ?? null)
                && is_numeric($recorte['ancho'] ?? null) && $recorte['ancho'] > 0;
            if ($valido) {
                $w = (int) max(1, min($w, round($recorte['ancho'] * $ancho)));
            }
            $h = (int) max(1, round($w / $proporcion));
            $x = $valido ? (int) round($recorte['x'] * $ancho) : intdiv($ancho - $w, 2);
            $y = $valido ? (int) round($recorte['y'] * $alto) : intdiv($alto - $h, 2);
            $x = max(0, min($x, $ancho - $w));
            $y = max(0, min($y, $alto - $h));

            $image->crop($w, $h, $x, $y)->scaleDown(width: self::LARGE_SIZE);
            $image->toWebp(quality: self::LARGE_QUALITY)->save("{$this->dir}/{$name}.webp");
            $image->scaleDown(width: self::RECORTE_CHICO)->toWebp(quality: self::THUMB_QUALITY)->save("{$this->dir}/{$name}-chica.webp");
        } catch (\Throwable $e) {
            $this->delete($name);
            throw $e;
        }

        return $name;
    }

    /**
     * Rehace la miniatura de una foto desde la grande ({nombre}.webp) si no es la foto entera: las de antes eran
     * un recorte 3:4. Se sabe por sus medidas, así que repetirlo no hace nada. La reemplaza de una sola vez: si se
     * corta en el medio, queda la anterior.
     *
     * @return bool si hubo que rehacerla
     * @throws RuntimeException si falta la grande, no se puede leer o no se puede guardar la miniatura
     *         (también ImagenDemasiadoGrande y las de Intervention)
     */
    public function regenerarMiniatura(string $name): bool
    {
        if (!$this->exists($name)) {
            throw new RuntimeException("Falta {$name}.webp");
        }
        $grande = @getimagesize("{$this->dir}/{$name}.webp");
        if ($grande === false) {
            throw new RuntimeException("{$name}.webp no es una imagen");
        }

        $miniatura = "{$this->dir}/{$name}-thumb.webp";
        $esperada = (new Rectangle($grande[0], $grande[1]))->scaleDown(self::THUMB_WIDTH, self::THUMB_HEIGHT);
        $actual = is_file($miniatura) ? @getimagesize($miniatura) : false;
        // La que se hizo desde el original puede diferir en un píxel, por el redondeo de la grande
        if ($actual !== false && abs($actual[0] - $esperada->width()) <= 1 && abs($actual[1] - $esperada->height()) <= 1) {
            return false;
        }

        $original = (string) file_get_contents("{$this->dir}/{$name}.webp");
        $this->revisarTamano($original);
        $webp = (string) $this->manager->read($original)
            ->scaleDown(self::THUMB_WIDTH, self::THUMB_HEIGHT)
            ->toWebp(quality: self::THUMB_QUALITY);

        $temporal = "{$miniatura}." . bin2hex(random_bytes(4)) . self::TEMPORAL;
        try {
            if (@file_put_contents($temporal, $webp) !== strlen($webp) || !@rename($temporal, $miniatura)) {
                throw new RuntimeException("No se pudo guardar {$name}-thumb.webp");
            }
        } finally {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }

        return true;
    }

    /** Borra lo que dejó a medio escribir una regeneración que se cortó hace más de una hora (no una que esté corriendo). */
    public function borrarTemporales(): void
    {
        foreach (glob("{$this->dir}/*" . self::TEMPORAL) ?: [] as $temporal) {
            if (filemtime($temporal) < time() - 3600) {
                unlink($temporal);
            }
        }
    }

    /**
     * El archivo de la miniatura de un medio de una Creación: la de una foto o el póster de un Reel del Takeout.
     *
     * @param string $tipo `foto` o `reel`
     */
    public static function miniatura(string $tipo, string $archivo): string
    {
        return $archivo . ($tipo === 'reel' ? '-poster.webp' : '-thumb.webp');
    }

    /** Si hay una imagen guardada con ese nombre base (los nombres que no podría haber devuelto storeLarge, no) */
    public function exists(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1 && is_file("{$this->dir}/{$name}.webp");
    }

    /** @throws ImagenDemasiadoGrande si tiene más de MAX_PIXELS (se mira la cabecera, sin decodificarla) */
    private function revisarTamano(string $original): void
    {
        $tamano = @getimagesizefromstring($original);
        if ($tamano !== false && $tamano[0] * $tamano[1] > self::MAX_PIXELS) {
            throw new ImagenDemasiadoGrande("La imagen tiene {$tamano[0]} × {$tamano[1]} píxeles");
        }
    }

    /** Borra todas las versiones de un nombre base: también las de un recorte ({nombre}-chica.webp) y las de un Reel del Takeout ({nombre}.mp4 y {nombre}-poster.webp). */
    public function delete(string $name): void
    {
        foreach (["{$name}.webp", "{$name}-thumb.webp", "{$name}-chica.webp", "{$name}.jpg", "{$name}.mp4", "{$name}-poster.webp"] as $file) {
            if (is_file("{$this->dir}/{$file}")) {
                unlink("{$this->dir}/{$file}");
            }
        }
    }
}
