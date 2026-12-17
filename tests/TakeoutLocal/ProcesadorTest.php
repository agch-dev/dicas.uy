<?php

declare(strict_types=1);

namespace Tests\TakeoutLocal;

use App\Importacion\TakeoutLocal\Procesador;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Tests\Images\ImageStoreTest;

/** El procesado del script local: las fotos a WebP y los Reels con ffmpeg. */
final class ProcesadorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/takeout-procesador-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testUnaFotoQuedaEnUnWebpDe1600YUnaMiniaturaDe600(): void
    {
        $ruta = $this->jpg(4080, 3072);

        $foto = (new Procesador($this->dir))->foto($ruta);

        $this->assertSame([1600, 1205, IMAGETYPE_WEBP], self::medidas($foto['grande']));
        $this->assertSame([600, 452, IMAGETYPE_WEBP], self::medidas($foto['miniatura']));
    }

    #[DataProviderExternal(ImageStoreTest::class, 'fotosDeCadaProporcion')]
    public function testLaMiniaturaEsLaFotoEnteraSinRecortarNiAgrandar(array $foto, array $miniatura): void
    {
        // La mitad izquierda es roja y la derecha negra
        $ruta = (new Procesador($this->dir))->foto($this->jpg(...$foto))['miniatura'];

        $this->assertSame([...$miniatura, IMAGETYPE_WEBP], self::medidas($ruta));
        $imagen = imagecreatefromwebp($ruta);
        $this->assertGreaterThan(150, imagecolorat($imagen, 2, 2) >> 16 & 0xFF);
        $this->assertLessThan(60, imagecolorat($imagen, $miniatura[0] - 3, $miniatura[1] - 3) >> 16 & 0xFF);
    }

    public function testUnaFotoChicaNoSeAgranda(): void
    {
        $foto = (new Procesador($this->dir))->foto($this->jpg(900, 1200));

        $this->assertSame([900, 1200, IMAGETYPE_WEBP], self::medidas($foto['grande']));
    }

    public function testCorrigeLaRotacionExif(): void
    {
        if (!extension_loaded('exif')) {
            $this->markTestSkipped('Sin la extensión exif, PHP no lee la rotación.');
        }

        // Guardada acostada, con la marca EXIF de girarla 90°
        $foto = (new Procesador($this->dir))->foto($this->jpg(1200, 900, orientacion: 6));

        $this->assertSame([900, 1200, IMAGETYPE_WEBP], self::medidas($foto['grande']));
    }

    public function testUnReelQuedaEn720pConSuPoster(): void
    {
        $this->conFfmpeg();
        $video = $this->video(1080, 1920, segundos: 2);

        $reel = (new Procesador($this->dir))->reel($video);

        $this->assertNotNull($reel);
        $this->assertSame([720, 1280], $this->dimensiones($reel['mp4']));
        $this->assertSame('ftyp', substr((string) file_get_contents($reel['mp4'], length: 8), 4, 4));
        $this->assertSame([720, 1280, IMAGETYPE_WEBP], self::medidas($reel['poster']));
    }

    public function testUnReelQueNoEntraEnElLimiteSeSaltea(): void
    {
        $this->conFfmpeg();
        $video = $this->video(1080, 1920, segundos: 2);

        $this->assertNull((new Procesador($this->dir, maxBytesReel: 2_000))->reel($video));
    }

    private function conFfmpeg(): void
    {
        if (trim((string) shell_exec('command -v ffmpeg')) === '') {
            $this->markTestSkipped('Falta ffmpeg.');
        }
    }

    /** Un JPG con ruido (así pesa como una foto), opcionalmente con la orientación EXIF. */
    private function jpg(int $ancho, int $alto, ?int $orientacion = null): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        imagefilledrectangle($imagen, 0, 0, intdiv($ancho, 2), $alto, imagecolorallocate($imagen, 200, 40, 40));
        ob_start();
        imagejpeg($imagen, quality: 90);
        $jpg = (string) ob_get_clean();

        if ($orientacion !== null) {
            // APP1 con un TIFF little-endian de una sola entrada: Orientation (0x0112), SHORT, 1 valor
            $tiff = "II\x2A\x00" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $orientacion, 0) . pack('V', 0);
            $app1 = "Exif\x00\x00" . $tiff;
            $jpg = substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpg, 2);
        }

        $ruta = "{$this->dir}/" . bin2hex(random_bytes(4)) . '.jpg';
        file_put_contents($ruta, $jpg);

        return $ruta;
    }

    private function video(int $ancho, int $alto, int $segundos): string
    {
        $ruta = "{$this->dir}/" . bin2hex(random_bytes(4)) . '.mp4';
        exec(sprintf(
            'ffmpeg -v error -f lavfi -i testsrc=size=%dx%d:rate=30:duration=%d -f lavfi -i sine=duration=%d -c:v libx264 -c:a aac -shortest %s',
            $ancho, $alto, $segundos, $segundos, escapeshellarg($ruta),
        ), result_code: $codigo);
        $this->assertSame(0, $codigo, 'No se pudo armar el video de prueba.');

        return $ruta;
    }

    /** @return array{0: int, 1: int} */
    private function dimensiones(string $video): array
    {
        $salida = (string) shell_exec('ffprobe -v error -select_streams v:0 -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg($video));

        return array_map('intval', explode(',', trim($salida)));
    }

    private static function medidas(string $ruta): array
    {
        return array_slice(getimagesize($ruta), 0, 3);
    }
}
