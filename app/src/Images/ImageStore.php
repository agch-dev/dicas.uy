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
    private const LARGE_SIZE = 1600;
    private const THUMB_SIZE = 600;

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

        $this->manager->read($original)
            ->cover(self::THUMB_SIZE, self::THUMB_SIZE)
            ->toWebp(quality: 75)
            ->save("{$this->dir}/{$name}-thumb.webp");

        return $name;
    }

    /**
     * Solo la versión grande: {nombre}.webp y, con $withJpg, {nombre}.jpg.
     * @param string $original los bytes de la imagen
     * @throws \Intervention\Image\Exceptions\DecoderException si no es una imagen
     */
    public function storeLarge(string $original, bool $withJpg = false): string
    {
        $name = bin2hex(random_bytes(8));

        // Intervention gira la foto según su EXIF, así las del celular no quedan acostadas
        $image = $this->manager->read($original)->scaleDown(self::LARGE_SIZE, self::LARGE_SIZE);
        $image->toWebp(quality: 80)->save("{$this->dir}/{$name}.webp");
        if ($withJpg) {
            $image->toJpeg(quality: 82)->save("{$this->dir}/{$name}.jpg");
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
