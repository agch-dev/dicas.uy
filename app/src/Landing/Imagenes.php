<?php

declare(strict_types=1);

namespace App\Landing;

use Intervention\Image\ImageManager;

/**
 * Las imágenes del contenido de la landing (folleto, polaroids, foto para compartir, Categorías), en public/uploads/landing/:
 *   {nombre}.webp  para la página
 *   {nombre}.jpg   solo el folleto y la foto para compartir, porque og:image no siempre acepta WebP
 */
final class Imagenes
{
    private const MAX_SIZE = 1600;

    private ImageManager $manager;

    public function __construct(private string $dir)
    {
        $this->manager = ImageManager::gd();

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * @return string el nombre base, que es lo que se guarda en el documento
     * @throws \Intervention\Image\Exceptions\DecoderException si no es una imagen
     */
    public function guardar(string $original, bool $conJpg): string
    {
        $name = bin2hex(random_bytes(8));

        // Intervention gira la foto según su EXIF, así las del celular no quedan acostadas
        $image = $this->manager->read($original)->scaleDown(self::MAX_SIZE, self::MAX_SIZE);
        $image->toWebp(quality: 80)->save("{$this->dir}/{$name}.webp");
        if ($conJpg) {
            $image->toJpeg(quality: 82)->save("{$this->dir}/{$name}.jpg");
        }

        return $name;
    }
}
