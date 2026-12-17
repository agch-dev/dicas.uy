<?php

declare(strict_types=1);

namespace Tests\Images;

use App\Images\ImageStore;
use App\Images\ImagenDemasiadoGrande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\UploadedFile;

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

    public function testUnaFotoDeUnaCreacionGuardaLaGrandeYUnaMiniatura(): void
    {
        $nombre = (new ImageStore($this->dir))->store($this->subida($this->png(2400, 1200)));

        $this->assertSame(["{$nombre}-thumb.webp", "{$nombre}.webp"], $this->archivos());
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 3));
        $this->assertSame([600, 300, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}-thumb.webp"), 0, 3));
    }

    /** @return array<string, array{array{int, int}, array{int, int}}> las medidas de la foto y las de su miniatura */
    public static function fotosDeCadaProporcion(): array
    {
        return [
            'cuadrada' => [[1500, 1500], [600, 600]],
            '4:5' => [[1600, 2000], [600, 750]],
            '3:4' => [[1500, 2000], [600, 800]],
            'apaisada' => [[2000, 1500], [600, 450]],
            'chica' => [[300, 200], [300, 200]],
        ];
    }

    #[DataProvider('fotosDeCadaProporcion')]
    public function testLaMiniaturaEsLaFotoEnteraSinRecortarNiAgrandar(array $foto, array $miniatura): void
    {
        $nombre = (new ImageStore($this->dir))->store($this->subida($this->png(...$foto, partida: true)));

        $ruta = "{$this->dir}/{$nombre}-thumb.webp";
        $this->assertSame($miniatura, array_slice(getimagesize($ruta), 0, 2));
        // Los dos bordes siguen ahí: rojo a la izquierda, azul a la derecha, sin relleno
        $imagen = imagecreatefromwebp($ruta);
        [$izquierda, $derecha] = [imagecolorat($imagen, 2, 2), imagecolorat($imagen, $miniatura[0] - 3, $miniatura[1] - 3)];
        $this->assertGreaterThan(200, $izquierda >> 16 & 0xFF);
        $this->assertGreaterThan(200, $derecha & 0xFF);
    }

    private function subida(string $bytes): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'subida-');
        file_put_contents($ruta, $bytes);

        return new UploadedFile($ruta, 'foto.png', 'image/png', strlen($bytes), UPLOAD_ERR_OK);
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

    public function testElRecorteDeUnaCategoriaGuardaLaParteElegidaEn5a2ConUnaVersionChica(): void
    {
        // Mitad izquierda roja, mitad derecha azul: el recorte de la derecha tiene que quedar todo azul
        $nombre = (new ImageStore($this->dir))->storeRecorte($this->png(4000, 2000, partida: true), ['x' => 0.5, 'y' => 0.25, 'ancho' => 0.5], 5 / 2);

        $this->assertSame(["{$nombre}-chica.webp", "{$nombre}.webp"], $this->archivos());
        $this->assertSame([1600, 640, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 3));
        $this->assertSame([800, 320, IMAGETYPE_WEBP], array_slice(getimagesize("{$this->dir}/{$nombre}-chica.webp"), 0, 3));
        $recorte = imagecreatefromwebp("{$this->dir}/{$nombre}.webp");
        foreach ([[5, 5], [1595, 635]] as [$x, $y]) {
            $this->assertGreaterThan(200, imagecolorat($recorte, $x, $y) & 0xFF, 'azul');
        }
    }

    public function testUnaImagenChicaNoSeAgranda(): void
    {
        $nombre = (new ImageStore($this->dir))->storeRecorte($this->png(1000, 1000), ['x' => 0, 'y' => 0, 'ancho' => 1], 5 / 2);

        $this->assertSame([1000, 400], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 2));
        $this->assertSame([800, 320], array_slice(getimagesize("{$this->dir}/{$nombre}-chica.webp"), 0, 2));
    }

    public function testSinRecorteONoValidoSeRecortaAlCentro(): void
    {
        $store = new ImageStore($this->dir);

        foreach ([null, ['x' => 0.9, 'y' => 0.9, 'ancho' => 3], ['x' => 'a']] as $recorte) {
            $nombre = $store->storeRecorte($this->png(2000, 1000, partida: true), $recorte, 5 / 2);
            $this->assertSame([1600, 640], array_slice(getimagesize("{$this->dir}/{$nombre}.webp"), 0, 2));
        }
    }

    public function testUnRecorteDeDemasiadosPixelesNoDejaArchivos(): void
    {
        $this->expectException(ImagenDemasiadoGrande::class);

        try {
            (new ImageStore($this->dir))->storeRecorte(CabeceraPng::de(8000, 6000), null, 5 / 2);
        } finally {
            $this->assertSame([], $this->archivos());
        }
    }

    private function png(int $ancho, int $alto, bool $partida = false): string
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        if ($partida) {
            imagefilledrectangle($imagen, 0, 0, intdiv($ancho, 2) - 1, $alto, imagecolorallocate($imagen, 255, 0, 0));
            imagefilledrectangle($imagen, intdiv($ancho, 2), 0, $ancho, $alto, imagecolorallocate($imagen, 0, 0, 255));
        }
        ob_start();
        imagepng($imagen);

        return ob_get_clean();
    }
}
