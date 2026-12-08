<?php

declare(strict_types=1);

namespace App\Images;

use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Guarda cada foto en dos versiones WebP livianas, sin importar cuánto pese la original:
 *   {nombre}.webp        grande, para el detalle de la Creación
 *   {nombre}-thumb.webp  cuadrada, para la grilla
 * Las imágenes de la landing usan solo la grande (storeLarge), y el folleto y la foto para compartir
 * también en {nombre}.jpg, porque og:image no siempre acepta WebP.
 */
final class ImageStore
{
    /** El lado mayor de la grande y la calidad de cada versión; el script del Takeout procesa igual. */
    public const LARGE_SIZE = 1600;
    public const LARGE_QUALITY = 80;
    public const THUMB_QUALITY = 75;
    private const THUMB_SIZE = 600;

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
                ->cover(self::THUMB_SIZE, self::THUMB_SIZE)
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
        $tamano = @getimagesizefromstring($original);
        if ($tamano !== false && $tamano[0] * $tamano[1] > self::MAX_PIXELS) {
            throw new ImagenDemasiadoGrande("La imagen tiene {$tamano[0]} × {$tamano[1]} píxeles");
        }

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

    /** Si hay una imagen guardada con ese nombre base (los nombres que no podría haber devuelto storeLarge, no) */
    public function exists(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1 && is_file("{$this->dir}/{$name}.webp");
    }

    /** Borra todas las versiones de un nombre base, también las de un Reel del Takeout ({nombre}.mp4 y {nombre}-poster.webp). */
    public function delete(string $name): void
    {
        foreach (["{$name}.webp", "{$name}-thumb.webp", "{$name}.jpg", "{$name}.mp4", "{$name}-poster.webp"] as $file) {
            if (is_file("{$this->dir}/{$file}")) {
                unlink("{$this->dir}/{$file}");
            }
        }
    }
}
