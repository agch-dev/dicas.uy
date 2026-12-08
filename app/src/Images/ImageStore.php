<?php

declare(strict_types=1);

namespace App\Images;

use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Guarda cada foto en dos versiones WebP livianas, sin importar cuánto pese la original:
 *   {nombre}.webp        grande, para el detalle de la Creación
 *   {nombre}-thumb.webp  cuadrada, para la grilla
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
        $name = bin2hex(random_bytes(8));
        $original = (string) $file->getStream();

        // Intervention gira la foto según su EXIF, así las del celular no quedan acostadas
        $this->manager->read($original)
            ->scaleDown(self::LARGE_SIZE, self::LARGE_SIZE)
            ->toWebp(quality: 80)
            ->save("{$this->dir}/{$name}.webp");

        $this->manager->read($original)
            ->cover(self::THUMB_SIZE, self::THUMB_SIZE)
            ->toWebp(quality: 75)
            ->save("{$this->dir}/{$name}-thumb.webp");

        return $name;
    }

    public function delete(string $name): void
    {
        foreach (["{$name}.webp", "{$name}-thumb.webp"] as $file) {
            if (is_file("{$this->dir}/{$file}")) {
                unlink("{$this->dir}/{$file}");
            }
        }
    }
}
