<?php

declare(strict_types=1);

namespace Tests\TakeoutLocal;

use App\Catalogo;
use App\Importacion\Motor;
use App\Importacion\Takeout;
use App\Importacion\TakeoutLocal\ErrorDeApi;
use App\Importacion\TakeoutLocal\Importador;
use App\Importacion\TakeoutLocal\Informe;
use App\Importacion\TakeoutLocal\Lector;
use App\Importacion\TakeoutLocal\Procesador;
use App\Settings;
use DI\Container;
use PDO;
use Slim\Factory\AppFactory;
use Tests\BaseDeDatosTestCase;

/** El script local de punta a punta contra la API del servidor: lee el Takeout, procesa, sube y cierra. */
final class ImportadorTest extends BaseDeDatosTestCase
{
    private const TOKEN = 'token-del-script';

    private string $dir;
    private Motor $motor;
    private Catalogo $catalogo;
    private ApiEnProceso $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/takeout-importador-' . bin2hex(random_bytes(4));
        $this->catalogo = new Catalogo($this->db);
        foreach (['ACC-001', 'ACC-002', 'ACC-003'] as $codigo) {
            $this->catalogo->crear(['codigo' => $codigo, 'nombre' => "Creación {$codigo}"], [['categoria' => 'accesorios', 'subcategoria' => null]]);
        }

        $takeout = new Takeout($this->db, "{$this->dir}/uploads", "{$this->dir}/temporal");
        $this->motor = new Motor($this->db, [Motor::TAKEOUT => $takeout]);
        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Settings::class, new Settings(false, [], '', '', self::TOKEN));
        $container->set(Motor::class, $this->motor);
        $container->set(Takeout::class, $takeout);
        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);
        $this->api = new ApiEnProceso($app, self::TOKEN);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testSubeLosAlbumesValidosEnOrdenYCierraLaImportacion(): void
    {
        $f2 = $this->foto('CAT_ACC-001', 'PXL_1.jpg', 'f2');
        $f1 = $this->foto('CAT_ACC-001', 'PXL_2.jpg', 'f1');
        $b1 = $this->foto('CAT_ACC-002', 'PXL_3.jpg', 'f1');
        $this->foto('CAT_ACC-003', 'PXL_4.jpg', 'f1');
        $this->foto('CAT_ACC-003', 'PXL_5.jpg', 'f1');
        $this->foto('Vacaciones', 'PXL_6.jpg', 'f1');

        $informe = $this->importar();

        $this->assertSame(['ACC-001' => 'actualiza', 'ACC-002' => 'actualiza'], $informe->plan['creaciones']);
        $this->motor->aplicar($informe->importacion, ['ACC-001', 'ACC-002']);
        $this->assertSame([hash_file('sha256', $f1), hash_file('sha256', $f2)], $this->hashes('ACC-001'));
        $this->assertSame([hash_file('sha256', $b1)], $this->hashes('ACC-002'));
        $this->assertSame([], $this->hashes('ACC-003'), 'El álbum con un índice repetido no se toca.');

        $texto = $informe->texto();
        $this->assertStringContainsString('Álbumes leídos: 3', $texto);
        $this->assertStringContainsString('Ignorados (1): Vacaciones', $texto);
        $this->assertStringContainsString('ACC-003: Hay dos archivos con f1: PXL_4.jpg y PXL_5.jpg.', $texto);
        $this->assertStringContainsString('ACC-001: 2 fotos, 0 Reels (2 nuevos)', $texto);
    }

    public function testLoQueElServidorYaTieneNoSeVuelveAProcesarNiASubir(): void
    {
        $this->foto('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $primera = $this->importar();
        $this->motor->aplicar($primera->importacion, ['ACC-001']);
        $nuevo = $this->foto('CAT_ACC-001', 'PXL_2.jpg', 'f2');
        $this->api->subidas = [];

        $segunda = $this->importar();

        $this->assertSame([['codigo' => 'ACC-001', 'medios' => 2, 'archivos' => 2]], $this->api->subidas, 'Solo los archivos de la foto nueva.');
        $this->motor->aplicar($segunda->importacion, ['ACC-001']);
        $this->assertSame(hash_file('sha256', $nuevo), $this->hashes('ACC-001')[1]);
    }

    public function testUnaCreacionQueNoEntraEnUnPedidoSeSubeEnVariosYQuedaCompleta(): void
    {
        $originales = [];
        foreach (range(1, 5) as $n) {
            $originales[] = $this->foto('CAT_ACC-001', "PXL_{$n}.jpg", "f{$n}");
        }

        $informe = $this->importar(maxArchivosPorPedido: 4);

        $this->assertSame([2, 4, 5], array_column($this->api->subidas, 'medios'), 'Cada pedido manda el conjunto hasta ahí.');
        $this->assertSame([4, 4, 2], array_column($this->api->subidas, 'archivos'), 'Y solo los archivos que faltan.');
        $this->motor->aplicar($informe->importacion, ['ACC-001']);
        $this->assertSame(array_map(fn ($ruta) => hash_file('sha256', $ruta), $originales), $this->hashes('ACC-001'));
    }

    public function testUnCodigoSinCreacionSeAvisaYQuedaComoErrorEnElPlan(): void
    {
        $this->foto('CAT_XYZ-999', 'PXL_1.jpg', 'f1');

        $informe = $this->importar();

        $this->assertSame(0, $this->api->subidas[0]['archivos'], 'No se procesa ni se sube ningún archivo.');
        $this->assertArrayHasKey('XYZ-999', $informe->plan['errores']);
        $this->assertStringContainsString('XYZ-999: no hay una Creación con ese Código', $informe->texto());
    }

    public function testUnCodigoSeEmparejaSinDistinguirMayusculas(): void
    {
        $this->foto('cat_acc-001', 'PXL_1.jpg', 'f1');
        $this->db->exec("UPDATE creaciones SET codigo = 'Acc-001' WHERE codigo = 'ACC-001'");

        $informe = $this->importar();

        $this->assertSame(['Acc-001' => 'actualiza'], $informe->plan['creaciones']);
    }

    public function testUnErrorDeLaApiQueNoEsDelAlbumCortaLaImportacionEnElPrimero(): void
    {
        foreach (['ACC-001', 'ACC-002', 'ACC-003'] as $codigo) {
            $this->foto("CAT_{$codigo}", 'PXL_1.jpg', 'f1');
        }
        foreach ([401, 409, null] as $estado) {
            $this->api->subidas = [];
            $this->api->fallas = ['ACC-001' => new ErrorDeApi('Falta el token o no es válido.', $estado)];

            try {
                $this->importar();
                $this->fail('Tenía que cortarse con ' . var_export($estado, true));
            } catch (ErrorDeApi $e) {
                $this->assertSame($estado, $e->estado);
                $this->assertStringStartsWith('Se cortó en ACC-001: Falta el token o no es válido. La Importación', $e->getMessage());
            }
            $this->assertSame(['ACC-001'], array_column($this->api->subidas, 'codigo'), 'No intenta los otros álbumes.');
        }
    }

    public function testSiElServidorRechazaElConjuntoDeUnaCreacionQuedaComoErrorDeEseAlbumYSigue(): void
    {
        $this->foto('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $this->foto('CAT_ACC-002', 'PXL_2.jpg', 'f1');
        $this->api->fallas = ['ACC-001' => new ErrorDeApi('422: El archivo «grande» del medio 1 no es un WebP.', 422)];

        $informe = $this->importar();

        $this->assertSame(['ACC-001' => ['422: El archivo «grande» del medio 1 no es un WebP.']], $informe->errores);
        $this->assertSame(['ACC-002' => 'actualiza'], $informe->plan['creaciones']);
    }

    public function testUnReelQueNoEntraSeAvisaYSeSalteaYElRestoSeSube(): void
    {
        if (trim((string) shell_exec('command -v ffmpeg')) === '') {
            $this->markTestSkipped('Falta ffmpeg.');
        }
        $foto = $this->foto('CAT_ACC-001', 'PXL_1.jpg', 'f1');
        $this->video('CAT_ACC-001', 'PXL_2.mp4', 'r1');

        $informe = $this->importar(maxBytesReel: 2_000);

        $this->motor->aplicar($informe->importacion, ['ACC-001']);
        $this->assertSame([hash_file('sha256', $foto)], $this->hashes('ACC-001'));
        $this->assertStringContainsString('ACC-001: el Reel r1 (PXL_2.mp4) no entra en el límite: se saltea.', $informe->texto());
    }

    public function testUnReelSeSubeComprimidoDespuesDeLasFotos(): void
    {
        if (trim((string) shell_exec('command -v ffmpeg')) === '') {
            $this->markTestSkipped('Falta ffmpeg.');
        }
        $reel = $this->video('CAT_ACC-001', 'PXL_1.mp4', 'r1');
        $foto = $this->foto('CAT_ACC-001', 'PXL_2.jpg', 'f1');

        $informe = $this->importar();

        $this->motor->aplicar($informe->importacion, ['ACC-001']);
        $medios = $this->catalogo->porCodigo('ACC-001')['medios'];
        $this->assertSame(['foto', 'reel'], array_column($medios, 'tipo'));
        $this->assertSame([hash_file('sha256', $foto), hash_file('sha256', $reel)], array_column($medios, 'hash'));
        $this->assertFileExists("{$this->dir}/uploads/{$medios[1]['archivo']}.mp4");
        $this->assertFileExists("{$this->dir}/uploads/{$medios[1]['archivo']}-poster.webp");
    }

    private function importar(int $maxArchivosPorPedido = 98, int $maxBytesReel = Takeout::MAX_BYTES_REEL): Informe
    {
        $importador = new Importador($this->api, new Procesador("{$this->dir}/procesados", $maxBytesReel), maxArchivosPorPedido: $maxArchivosPorPedido);

        return $importador->importar((new Lector())->leer("{$this->dir}/takeout"));
    }

    /** @return list<string> los hashes de los medios de la Creación, en orden */
    private function hashes(string $codigo): array
    {
        return array_column($this->catalogo->porCodigo($codigo)['medios'], 'hash');
    }

    /** Un JPG distinto cada vez, con su JSON. */
    private function foto(string $album, string $nombre, string $descripcion): string
    {
        $imagen = imagecreatetruecolor(400, 300);
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        imagestring($imagen, 5, 10, 10, bin2hex(random_bytes(6)), imagecolorallocate($imagen, 255, 255, 255));
        ob_start();
        imagejpeg($imagen);

        return $this->archivo($album, $nombre, $descripcion, (string) ob_get_clean());
    }

    private function video(string $album, string $nombre, string $descripcion): string
    {
        $ruta = $this->archivo($album, $nombre, $descripcion, '');
        exec(sprintf('ffmpeg -v error -y -f lavfi -i testsrc=size=320x240:rate=30:duration=1 -c:v libx264 %s', escapeshellarg($ruta)), result_code: $codigo);
        $this->assertSame(0, $codigo);

        return $ruta;
    }

    private function archivo(string $album, string $nombre, string $descripcion, string $contenido): string
    {
        $carpeta = "{$this->dir}/takeout/Google\u{00A0}Fotos/{$album}";
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        file_put_contents("{$carpeta}/{$nombre}", $contenido);
        file_put_contents("{$carpeta}/{$nombre}.supplemental-metadata.json", json_encode(['title' => $nombre, 'description' => $descripcion]));

        return "{$carpeta}/{$nombre}";
    }
}
