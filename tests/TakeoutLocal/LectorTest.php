<?php

declare(strict_types=1);

namespace Tests\TakeoutLocal;

use App\Importacion\Takeout;
use App\Importacion\TakeoutLocal\Lector;
use App\Importacion\TakeoutLocal\Medio;
use PHPUnit\Framework\TestCase;

/** El lector del script local, sobre una carpeta de Takeout armada para cada test. */
final class LectorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/takeout-lector-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testUnAlbumValidoDaSusFotosPorNumeroYDespuesSusReels(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f2');
        $this->archivo('CAT_ACC-001', 'PXL_2.mp4', 'r1');
        $this->archivo('CAT_ACC-001', 'PXL_3.jpg', 'f1');
        $this->archivo('CAT_ACC-001', 'PXL_4.jpg', 'f5');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame(['ACC-001'], array_keys($lectura->albumes));
        $this->assertSame(
            [['foto', 1, 'PXL_3.jpg'], ['foto', 2, 'PXL_1.jpg'], ['foto', 5, 'PXL_4.jpg'], ['reel', 1, 'PXL_2.mp4']],
            self::resumen($lectura->albumes['ACC-001']),
        );
        $this->assertSame([], $lectura->errores);
        $this->assertSame([], $lectura->ignorados);
    }

    public function testLosAlbumesSinCatSeIgnoranYElPrefijoNoDistingueMayusculasNiEspacios(): void
    {
        $this->archivo('Vacaciones 2026', 'PXL_1.jpg', 'f1');
        $this->archivo(' cat_ acc-002 ', 'PXL_2.jpg', ' F 1 ');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame(['Vacaciones 2026'], $lectura->ignorados);
        $this->assertSame(['ACC-002'], array_keys($lectura->albumes));
        $this->assertSame([['foto', 1, 'PXL_2.jpg']], self::resumen($lectura->albumes['ACC-002']));
    }

    public function testLosArchivosSinDescripcionSeIgnoran(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $this->archivo('CAT_ACC-001', 'PXL_2.jpg', '');
        $this->archivo('CAT_ACC-001', 'PXL_3.mp4', '');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([['foto', 1, 'PXL_1.jpg']], self::resumen($lectura->albumes['ACC-001']));
    }

    public function testUnIndiceRepetidoDejaElAlbumConErrorYNoSeTocaLaCreacion(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $this->archivo('CAT_ACC-001', 'PXL_2.jpg', 'F1');
        $this->archivo('CAT_ACC-002', 'PXL_3.jpg', 'f1');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame(['ACC-002'], array_keys($lectura->albumes));
        $this->assertSame(['ACC-001' => ['Hay dos archivos con f1: PXL_1.jpg y PXL_2.jpg.']], $lectura->errores);
    }

    public function testUnAlbumSinArchivosConDescripcionQuedaConError(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', '');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([], $lectura->albumes);
        $this->assertSame(['ACC-001' => ['No tiene archivos con f<n> o r<n> en la descripción.']], $lectura->errores);
    }

    public function testEmparejaLosJsonAunqueSuNombreVengaEnOtroFormatoRecortadoOConElNumeroDeCopiaCorrido(): void
    {
        $this->archivo('CAT_ACC-001', 'viejo.jpg', 'f1', json: 'viejo.jpg.json');
        $this->archivo('CAT_ACC-001', 'IMG_20261021_154856801_un_nombre_bastante_largo.jpg', 'f2', json: 'IMG_20261021_154856801_un_nombre_bastante_largo.jpg.supplemental-me.json');
        $this->archivo('CAT_ACC-001', 'IMG_20261021_154856801_otro_nombre_muy_muy_largo_que_se_recorta.jpg', 'f3', json: 'IMG_20261021_154856801_otro_nombre_muy_muy_l.json');
        $this->archivo('CAT_ACC-001', 'IMG.jpg', 'f4');
        $this->archivo('CAT_ACC-001', 'IMG(1).jpg', 'f5', json: 'IMG.jpg.supplemental-metadata(1).json');
        $this->archivo('CAT_ACC-001', 'VID(2).mp4', 'r1', json: 'VID.mp4(2).json');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([], $lectura->errores);
        $this->assertSame([
            ['foto', 1, 'viejo.jpg'],
            ['foto', 2, 'IMG_20261021_154856801_un_nombre_bastante_largo.jpg'],
            ['foto', 3, 'IMG_20261021_154856801_otro_nombre_muy_muy_largo_que_se_recorta.jpg'],
            ['foto', 4, 'IMG.jpg'],
            ['foto', 5, 'IMG(1).jpg'],
            ['reel', 1, 'VID(2).mp4'],
        ], self::resumen($lectura->albumes['ACC-001']));
    }

    public function testSiElAlbumTraeLaVersionEditadaSeUsaEsa(): void
    {
        $carpeta = dirname($this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f1'));
        file_put_contents("{$carpeta}/PXL_1-editado.jpg", 'la editada, sin JSON');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([['foto', 1, 'PXL_1-editado.jpg']], self::resumen($lectura->albumes['ACC-001']));
    }

    public function testLeeTambienLaCarpetaTakeoutOLaDeGoogleFotos(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        rename($this->dir, "{$this->dir}-Takeout");
        mkdir($this->dir);
        rename("{$this->dir}-Takeout", "{$this->dir}/Takeout");

        $this->assertSame(['ACC-001'], array_keys((new Lector())->leer($this->dir)->albumes));
        $this->assertSame(['ACC-001'], array_keys((new Lector())->leer("{$this->dir}/Takeout/Google\u{00A0}Fotos")->albumes));
    }

    public function testSinGoogleFotosFallaConUnMensaje(): void
    {
        mkdir($this->dir);

        $this->expectExceptionMessage('No encontré la carpeta «Google Fotos»');
        (new Lector())->leer($this->dir);
    }

    public function testUnaDescripcionQueNoEsUnIndiceSeIgnoraConUnAviso(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $this->archivo('CAT_ACC-001', 'PXL_2.jpg', 'linda foto');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([['foto', 1, 'PXL_1.jpg']], self::resumen($lectura->albumes['ACC-001']));
        $this->assertSame(['ACC-001' => ['Se ignora PXL_2.jpg: su descripción («linda foto») no es f<n> ni r<n>.']], $lectura->avisos);
    }

    public function testUnaFotoMarcadaComoReelEsUnError(): void
    {
        $this->archivo('CAT_ACC-001', 'PXL_1.jpg', 'r1');

        $this->assertSame(['ACC-001' => ['PXL_1.jpg tiene r1, pero no sirve para un Reel.']], (new Lector())->leer($this->dir)->errores);
    }

    public function testEmparejaUnNombreConTildeAunqueElArchivoYElJsonLaEscribanDistinto(): void
    {
        if (!class_exists(\Normalizer::class)) {
            $this->markTestSkipped('Sin la extensión intl no se normalizan los nombres.');
        }
        $nfd = \Normalizer::normalize('Mañana en el taller.jpg', \Normalizer::FORM_D);
        $nfc = \Normalizer::normalize('Mañana en el taller.jpg', \Normalizer::FORM_C);
        $this->assertNotSame($nfd, $nfc);
        $carpeta = dirname($this->archivo('CAT_ACC-001', $nfd, 'f1', json: "{$nfc}.supplemental-metadata.json"));
        // El JSON trae el nombre en NFC y el archivo quedó en NFD: no hay ninguno que empiece igual byte a byte
        file_put_contents("{$carpeta}/{$nfc}.supplemental-metadata.json", json_encode(['title' => $nfc, 'description' => 'f1']));

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([], $lectura->errores);
        $this->assertSame([['foto', 1, $nfd]], self::resumen($lectura->albumes['ACC-001']));
    }

    public function testEnUnaLivePhotoUsaLaFotoParaUnaFYElVideoParaUnaR(): void
    {
        // La foto y el video de una Live Photo se llaman igual; un JSON sin extensión no dice de cuál es
        $this->archivo('CAT_ACC-001', 'IMG_1.HEIC', 'f1', json: 'IMG_1.json');
        file_put_contents("{$this->dir}/Google\u{00A0}Fotos/CAT_ACC-001/IMG_1.MP4", 'el video de la Live Photo');
        $this->archivo('CAT_ACC-002', 'IMG_2.MOV', 'r1', json: 'IMG_2.json');
        file_put_contents("{$this->dir}/Google\u{00A0}Fotos/CAT_ACC-002/IMG_2.HEIC", 'la foto de la Live Photo');
        foreach (['CAT_ACC-001/IMG_1.json' => 'IMG_1', 'CAT_ACC-002/IMG_2.json' => 'IMG_2'] as $json => $titulo) {
            $ruta = "{$this->dir}/Google\u{00A0}Fotos/{$json}";
            file_put_contents($ruta, json_encode(['title' => $titulo] + json_decode(file_get_contents($ruta), true)));
        }

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([], $lectura->errores);
        $this->assertSame([['foto', 1, 'IMG_1.HEIC']], self::resumen($lectura->albumes['ACC-001']));
        $this->assertSame([['reel', 1, 'IMG_2.MOV']], self::resumen($lectura->albumes['ACC-002']));
    }

    public function testLaVersionEditadaPuedeTenerOtraExtension(): void
    {
        $carpeta = dirname($this->archivo('CAT_ACC-001', 'IMG_1.HEIC', 'f1'));
        file_put_contents("{$carpeta}/IMG_1-editado.jpg", 'la editada, en JPG');

        $this->assertSame([['foto', 1, 'IMG_1-editado.jpg']], self::resumen((new Lector())->leer($this->dir)->albumes['ACC-001']));
    }

    public function testSiHayVariasVersionesEditadasSeUsaLaOriginalConUnAviso(): void
    {
        $carpeta = dirname($this->archivo('CAT_ACC-001', 'IMG_1.jpg', 'f1'));
        file_put_contents("{$carpeta}/IMG_1-editado.jpg", 'una editada');
        file_put_contents("{$carpeta}/IMG_1-editado.png", 'otra editada');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([['foto', 1, 'IMG_1.jpg']], self::resumen($lectura->albumes['ACC-001']));
        $this->assertSame(
            ['ACC-001' => ['IMG_1.jpg tiene varias versiones editadas (IMG_1-editado.jpg, IMG_1-editado.png): se usa la original.']],
            $lectura->avisos,
        );
    }

    public function testUnCodigoConCaracteresQueLaApiNoAceptaEsUnErrorDelAlbum(): void
    {
        $this->archivo('CAT_ACCÉ-001', 'PXL_1.jpg', 'f1');

        $lectura = (new Lector())->leer($this->dir);

        $this->assertSame([], $lectura->albumes);
        $this->assertSame(['ACCÉ-001' => ['El Código «ACCÉ-001» tiene caracteres que no se aceptan. ' . Takeout::CODIGO_INVALIDO]], $lectura->errores);
    }

    /**
     * Un archivo del álbum con su JSON, como los exporta Takeout: `<archivo>.supplemental-metadata.json` con el
     * nombre original en `title`. Sin descripción, el JSON la trae vacía.
     */
    private function archivo(string $album, string $nombre, string $descripcion, ?string $json = null, string $contenido = ''): string
    {
        $carpeta = "{$this->dir}/Google\u{00A0}Fotos/{$album}";
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
            file_put_contents("{$carpeta}/metadatos.json", json_encode(['title' => $album, 'description' => '']));
        }
        file_put_contents("{$carpeta}/{$nombre}", $contenido !== '' ? $contenido : "contenido de {$album}/{$nombre}");
        file_put_contents(
            "{$carpeta}/" . ($json ?? "{$nombre}.supplemental-metadata.json"),
            json_encode(['title' => $nombre, 'description' => $descripcion]),
        );

        return "{$carpeta}/{$nombre}";
    }

    /** @param list<Medio> $medios */
    private static function resumen(array $medios): array
    {
        return array_map(fn (Medio $medio) => [$medio->tipo->value, $medio->numero, basename($medio->ruta)], $medios);
    }
}
