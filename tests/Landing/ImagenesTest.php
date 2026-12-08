<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Imagenes;
use PHPUnit\Framework\TestCase;

final class ImagenesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/landing-imagenes-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/*") ?: []);
        @rmdir($this->dir);
    }

    public function testGuardaUnWebpYNoMasDeLaMedidaMaxima(): void
    {
        $nombre = (new Imagenes($this->dir))->guardar($this->png(2400, 1200), conJpg: false);

        $this->assertSame(["{$nombre}.webp"], $this->archivos());
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 3));
    }

    public function testParaOgImageTambienGuardaUnJpg(): void
    {
        $nombre = (new Imagenes($this->dir))->guardar($this->png(632, 250), conJpg: true);

        $this->assertSame(["{$nombre}.jpg", "{$nombre}.webp"], $this->archivos());
        $this->assertSame([632, 250, IMAGETYPE_JPEG], array_slice(getimagesize("{$this->dir}/{$nombre}.jpg"), 0, 3));
    }

    private function archivos(): array
    {
        return array_values(array_diff(scandir($this->dir), ['.', '..']));
    }

    private function png(int $ancho, int $alto): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        ob_start();
        imagepng($imagen);

        return ob_get_clean();
    }
}
