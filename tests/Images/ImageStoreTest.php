<?php

declare(strict_types=1);

namespace Tests\Images;

use App\Images\ImageStore;
use App\Images\ImagenDemasiadoGrande;
use PHPUnit\Framework\TestCase;

final class ImageStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/image-store-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/*") ?: []);
        @rmdir($this->dir);
    }

    public function testStoreLargeGuardaSoloElWebpGrande(): void
    {
        $nombre = (new ImageStore($this->dir))->storeLarge($this->png(2400, 1200));

        $this->assertSame(["{$nombre}.webp"], $this->archivos());
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 3));
    }

    public function testParaOgImageTambienGuardaUnJpg(): void
    {
        $nombre = (new ImageStore($this->dir))->storeLarge($this->png(632, 250), withJpg: true);

        $this->assertSame(["{$nombre}.jpg", "{$nombre}.webp"], $this->archivos());
        $this->assertSame([632, 250, IMAGETYPE_JPEG], array_slice(getimagesize("{$this->dir}/{$nombre}.jpg"), 0, 3));
    }

    private function archivos(): array
    {
        return array_values(array_diff(scandir($this->dir), ['.', '..']));
    }

    public function testUnaImagenDeMasDe40MegapixelesNoSeDecodifica(): void
    {
        $this->expectException(ImagenDemasiadoGrande::class);

        try {
            // Solo la cabecera: si GD la decodificara, fallaría por otro lado
            (new ImageStore($this->dir))->storeLarge(CabeceraPng::de(8000, 6000));
        } finally {
            $this->assertSame([], array_values(array_diff(scandir($this->dir), ['.', '..'])));
        }
    }

    private function png(int $ancho, int $alto): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        ob_start();
        imagepng($imagen);

        return ob_get_clean();
    }
}
