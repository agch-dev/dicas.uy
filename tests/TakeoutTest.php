<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
use App\Creaciones;
use App\Importacion\Gancho;
use App\Importacion\Motor;
use App\Importacion\Takeout;
use App\Settings;
use App\Valores;
use DI\Container;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

/** La Importación de fotos del Takeout de punta a punta, por la API que llama el script local. */
final class TakeoutTest extends BaseDeDatosTestCase
{
    private const TOKEN = 'token-del-script';
    private const API = '/admin/api/importaciones/takeout';

    private App $app;
    private Motor $motor;
    private Takeout $takeout;
    private Catalogo $catalogo;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/takeout-test-' . bin2hex(random_bytes(4));
        $this->catalogo = new Catalogo($this->db);
        $this->armar();

        foreach (['ACC-001', 'ACC-002'] as $codigo) {
            $this->catalogo->crear(
                ['codigo' => $codigo, 'nombre' => "Creación {$codigo}"],
                [['categoria' => 'accesorios', 'subcategoria' => null]],
            );
        }
    }

    /** Arma la app con un Takeout que recibe hasta `$maxArchivos` archivos por pedido. */
    private function armar(int $maxArchivos = 100): void
    {
        $this->takeout = new Takeout($this->db, "{$this->dir}/uploads", "{$this->dir}/temporal", $maxArchivos);
        $takeout = $this->takeout;
        $this->motor = new Motor($this->db, [Motor::TAKEOUT => $takeout]);

        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Settings::class, new Settings(false, [], '', '', self::TOKEN));
        $container->set(Motor::class, $this->motor);
        $container->set(Takeout::class, $takeout);

        AppFactory::setContainer($container);
        $this->app = AppFactory::create();
        $this->app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($this->app);
        $this->app->addErrorMiddleware(false, false, false);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testAbrirSubirDosCreacionesCerrarYAplicarDejaLosMediosEnOrden(): void
    {
        $id = $this->abrir();

        $this->assertSame(200, $this->subir($id, 'ACC-001', [$this->foto('a1'), $this->foto('a2'), $this->reel('a3')])->getStatusCode());
        $this->assertSame(200, $this->subir($id, 'ACC-002', [$this->foto('b1')])->getStatusCode());
        $cerrar = $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->assertSame(200, $cerrar->getStatusCode());
        $this->assertSame(['ACC-001' => 'actualiza', 'ACC-002' => 'actualiza'], self::json($cerrar)['creaciones']);
        $this->assertNull($this->catalogo->porCodigo('ACC-001')['medios'][0] ?? null, 'Nada se escribe antes de aplicar.');

        $this->motor->aplicar($id, ['ACC-001', 'ACC-002']);

        $medios = $this->catalogo->porCodigo('ACC-001')['medios'];
        $this->assertSame(['foto', 'foto', 'reel'], array_column($medios, 'tipo'));
        $this->assertSame([self::hash('a1'), self::hash('a2'), self::hash('a3')], array_column($medios, 'hash'));
        $this->assertSame([self::hash('b1')], array_column($this->catalogo->porCodigo('ACC-002')['medios'], 'hash'));
        foreach ($medios as $medio) {
            $archivos = $medio['tipo'] === 'foto' ? ['.webp', '-thumb.webp'] : ['.mp4', '-poster.webp'];
            foreach ($archivos as $sufijo) {
                $this->assertFileExists("{$this->dir}/uploads/{$medio['archivo']}{$sufijo}");
            }
        }
        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$id}", 'El área temporal queda vacía.');
        $this->assertSame('Script del Takeout', (new Cambios($this->db))->historial($medios[0]['creacion_id'])[0]['autor']);
    }

    public function testSinTokenOConUnTokenInvalidoDevuelve401(): void
    {
        foreach ([null, 'otro-token', ''] as $token) {
            foreach ([['POST', self::API], ['GET', self::API . '/hashes'], ['POST', self::API . '/1/cerrar']] as [$metodo, $ruta]) {
                $respuesta = $this->pedir($metodo, $ruta, token: $token);
                $this->assertSame(401, $respuesta->getStatusCode(), "{$metodo} {$ruta} con " . var_export($token, true));
            }
        }
        $this->assertNull($this->motor->pendiente(Motor::TAKEOUT));
    }

    public function testLaApiNoUsaLaSesionNiElCsrfNiElMarcoDelAdmin(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $respuesta = $this->pedir('POST', self::API);

        $this->assertSame(201, $respuesta->getStatusCode(), 'Un POST sin `_csrf` pasa.');
        $this->assertNotSame(PHP_SESSION_ACTIVE, session_status(), 'No abre sesión.');
        $this->assertSame('application/json', $respuesta->getHeaderLine('Content-Type'));
    }

    public function testSinTokenEnLaConfiguracionLaApiQuedaCerrada(): void
    {
        $this->app->getContainer()->set(Settings::class, new Settings(false, [], '', '', ''));

        $this->assertSame(401, $this->pedir('POST', self::API, token: '')->getStatusCode());
    }

    public function testAbrirDescartaLaPendienteAnteriorYBorraSusArchivos(): void
    {
        $anterior = $this->abrir();
        $this->subir($anterior, 'ACC-001', [$this->foto('a1')]);
        $this->assertDirectoryExists("{$this->dir}/temporal/{$anterior}");

        $id = $this->abrir();

        $this->assertNotSame($anterior, $id);
        $this->assertSame('descartada', $this->motor->importacion($anterior)['estado']);
        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$anterior}");
    }

    public function testLosHashesQueYaTieneCadaCodigo(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1'), $this->reel('a2')]]);

        $respuesta = $this->pedir('GET', self::API . '/hashes');

        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame(['ACC-001' => [self::hash('a1'), self::hash('a2')], 'ACC-002' => []], self::json($respuesta));
    }

    public function testUnMedioQueElServidorYaTieneNoNecesitaSusArchivosYLosQueDejanDeUsarseSeBorran(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1'), $this->foto('a2')]]);
        [$a1, $a2] = array_column($this->catalogo->porCodigo('ACC-001')['medios'], 'archivo');

        $this->importar(['ACC-001' => [$this->foto('a3'), $this->foto('a1', conArchivos: false)]]);

        $medios = $this->catalogo->porCodigo('ACC-001')['medios'];
        $this->assertSame([self::hash('a3'), self::hash('a1')], array_column($medios, 'hash'));
        $this->assertSame($a1, $medios[1]['archivo'], 'El medio que ya estaba conserva su archivo.');
        $this->assertFileExists("{$this->dir}/uploads/{$a1}.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$a2}.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$a2}-thumb.webp");
    }

    public function testUnMedioNuevoSinSusArchivosSeRechaza(): void
    {
        $id = $this->abrir();

        $respuesta = $this->subir($id, 'ACC-001', [$this->foto('a1', conArchivos: false)]);

        $this->assertSame(422, $respuesta->getStatusCode());
        $this->assertStringContainsString('grande', self::json($respuesta)['error']);
    }

    public function testUnMedioQueElServidorTieneComoOtroTipoEsNuevo(): void
    {
        $this->importar(['ACC-001' => [$this->reel('a1')]]);
        $id = $this->abrir();
        $this->subir($id, 'ACC-002', [$this->reel('b1')]);

        $this->assertSame(422, $this->subir($id, 'ACC-001', [$this->foto('a1', conArchivos: false)])->getStatusCode());
        $this->assertSame(422, $this->subir($id, 'ACC-002', [$this->foto('b1', conArchivos: false)])->getStatusCode());
    }

    public function testUnConjuntoInvalidoSeRechaza(): void
    {
        $id = $this->abrir();
        $casos = [
            'Reel antes que foto' => [$this->reel('a1'), $this->foto('a2')],
            'hash repetido' => [$this->foto('a1'), $this->foto('a1')],
            'tipo desconocido' => [['tipo' => 'audio', 'hash' => self::hash('a1'), 'archivos' => []]],
            'hash mal formado' => [['tipo' => 'foto', 'hash' => 'abc', 'archivos' => []]],
            'vacío' => [],
            'miniatura que no es WebP' => [$this->foto('a1', miniatura: 'no es una imagen')],
            'WebP que no se puede decodificar' => [$this->foto('a1', miniatura: "RIFF\x10\0\0\0WEBPVP8 roto")],
            'póster que no es WebP' => [['tipo' => 'reel', 'hash' => self::hash('a1'), 'archivos' => ['mp4' => $this->archivo(self::mp4()), 'poster' => $this->archivo(self::mp4())]]],
        ];

        foreach ($casos as $caso => $medios) {
            $this->assertSame(422, $this->subir($id, 'ACC-001', $medios)->getStatusCode(), $caso);
        }
        $this->assertSame([], glob("{$this->dir}/temporal/{$id}/*") ?: [], 'Un conjunto rechazado no deja archivos.');
    }

    public function testUnCodigoMalFormadoOMasLargoQueLaColumnaSeRechaza(): void
    {
        $id = $this->abrir();

        foreach ([str_repeat('A', 33), 'ACC%20001', '-ACC'] as $codigo) {
            $respuesta = $this->subir($id, $codigo, [$this->foto('a1')]);
            $this->assertSame(422, $respuesta->getStatusCode(), $codigo);
            $this->assertStringContainsString('32', self::json($respuesta)['error']);
        }
        $this->assertSame(200, $this->subir($id, str_repeat('A', 32), [$this->foto('a1')])->getStatusCode());
    }

    public function testSiPhpDescartaArchivosPorElLimiteDelPedidoElMensajeLoDice(): void
    {
        $this->armar(maxArchivos: 2);
        $id = $this->abrir();
        // PHP recibió los dos primeros archivos y descartó los que seguían
        $respuesta = $this->subir($id, 'ACC-001', [$this->foto('a1'), $this->foto('a2', conArchivos: false)]);

        $this->assertSame(422, $respuesta->getStatusCode());
        $this->assertStringContainsString('max_file_uploads', self::json($respuesta)['error']);
        $this->assertStringNotContainsString('max_file_uploads', self::json($this->subir($id, 'ACC-001', [$this->foto('a2', conArchivos: false)]))['error']);
    }

    public function testUnArchivoMasGrandeQueElLimiteSeRechaza(): void
    {
        $id = $this->abrir();
        $reel = $this->reel('a1');
        $reel['archivos']['mp4'] = $this->archivo(self::mp4() . str_repeat("\0", Takeout::MAX_BYTES));

        $respuesta = $this->subir($id, 'ACC-001', [$reel]);

        $this->assertSame(422, $respuesta->getStatusCode());
        $this->assertStringContainsString('MB', self::json($respuesta)['error']);
    }

    public function testUnCodigoQueNoExisteQuedaComoErrorEnElPlan(): void
    {
        $id = $this->abrir();

        $this->assertSame(200, $this->subir($id, 'ACC-999', [$this->foto('a1')])->getStatusCode());
        $this->subir($id, 'ACC-001', [$this->foto('a2')]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");

        $plan = $this->motor->importacion($id)['vista_previa']['creaciones'];
        $this->assertSame('error', $plan['ACC-999']['tipo']);
        $this->assertSame(['ACC-999'], array_keys($this->motor->aplicar($id, ['ACC-001', 'ACC-999'])['salteadas']));
        $this->assertCount(1, $this->catalogo->porCodigo('ACC-001')['medios']);
    }

    public function testVolverASubirUnaCreacionReemplazaSuConjunto(): void
    {
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);

        $this->subir($id, 'ACC-001', [$this->foto('a2'), $this->foto('a1', conArchivos: false)]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->motor->aplicar($id, ['ACC-001']);

        $medios = $this->catalogo->porCodigo('ACC-001')['medios'];
        $this->assertSame([self::hash('a2'), self::hash('a1')], array_column($medios, 'hash'));
        $this->assertFileExists("{$this->dir}/uploads/{$medios[1]['archivo']}.webp");
    }

    public function testDescartarBorraLosArchivosDelAreaTemporal(): void
    {
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);

        $this->motor->descartar($id);

        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$id}");
        $this->assertSame([], glob("{$this->dir}/uploads/*") ?: []);
    }

    public function testMantenerLoActualEnUnaDiscrepanciaNoTocaLosArchivos(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1')]]);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        // Como si el admin hubiera guardado las fotos: el último Cambio de los medios es suyo
        (new Cambios($this->db))->registrar($creacion['id'], Cambios::ADMIN, 'Agustina', ['medios' => []], ['medios' => Valores::de($creacion)['medios']]);
        $a1 = $creacion['medios'][0]['archivo'];

        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a2')]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->assertSame('discrepancia', $this->motor->importacion($id)['vista_previa']['creaciones']['ACC-001']['tipo']);
        $this->motor->aplicar($id, ['ACC-001']);

        $this->assertSame([$a1], array_column($this->catalogo->porCodigo('ACC-001')['medios'], 'archivo'));
        $this->assertFileExists("{$this->dir}/uploads/{$a1}.webp");
        $this->assertCount(2, glob("{$this->dir}/uploads/*"), 'La foto que no se tomó no queda en uploads.');
    }

    public function testDespuesDeReordenarEnElAdminUnTakeoutConOtroOrdenEsUnaDiscrepanciaYNoVuelveASubirLasFotos(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1'), $this->foto('a2'), $this->foto('a3')]]);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        [$a1, $a2, $a3] = array_column($creacion['medios'], 'archivo');
        (new Creaciones($this->db, $this->catalogo, new Cambios($this->db)))->guardarMedios($creacion['id'], [$a1, $a2, $a3], [$a3, $a1, $a2], [], 'Admin');

        $this->assertSame([self::hash('a3'), self::hash('a1'), self::hash('a2')], $this->takeout->hashes()['ACC-001'], 'El script no las vuelve a subir.');
        // En el álbum también se reordenaron, distinto que en el admin
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a2', conArchivos: false), $this->foto('a1', conArchivos: false), $this->foto('a3', conArchivos: false)]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");

        $this->assertSame('discrepancia', $this->motor->importacion($id)['vista_previa']['creaciones']['ACC-001']['tipo']);
        $this->motor->aplicar($id, ['ACC-001']);
        $this->assertSame([$a3, $a1, $a2], array_column($this->catalogo->porCodigo('ACC-001')['medios'], 'archivo'), 'Sin elegir el álbum, queda el orden del admin.');
    }

    public function testNoSeSubeAUnaImportacionQueNoEstaPendienteYNoQuedaNadaEscrito(): void
    {
        $id = $this->abrir();
        $this->motor->descartar($id);

        $this->assertSame(409, $this->subir($id, 'ACC-001', [$this->foto('a1')])->getStatusCode());
        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$id}");
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM takeout_subidas')->fetchColumn());
        $this->assertSame(409, $this->pedir('POST', self::API . "/{$id}/cerrar")->getStatusCode());
        $this->assertSame(404, $this->pedir('POST', self::API . '/9999/cerrar')->getStatusCode());
    }

    public function testNoSeSubeAUnaImportacionVencida(): void
    {
        $id = $this->abrir();
        $this->db->exec("UPDATE importaciones SET created_at = NOW() - INTERVAL 25 HOUR WHERE id = {$id}");

        $this->assertSame(409, $this->subir($id, 'ACC-001', [$this->foto('a1')])->getStatusCode());
        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$id}");
    }

    public function testDespuesDeCerrarNoSeSubeMasYElPlanSigueApuntandoASusArchivos(): void
    {
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);
        $this->assertFalse($this->motor->importacion($id)['vista_previa']['cerrada'], 'Mientras se sube, no está cerrada.');
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->assertTrue($this->motor->importacion($id)['vista_previa']['cerrada']);

        $respuesta = $this->subir($id, 'ACC-001', [$this->foto('a2')]);

        $this->assertSame(409, $respuesta->getStatusCode());
        $this->assertStringContainsString('cerrada', self::json($respuesta)['error']);
        $this->motor->aplicar($id, ['ACC-001']);
        $medios = $this->catalogo->porCodigo('ACC-001')['medios'];
        $this->assertSame([self::hash('a1')], array_column($medios, 'hash'));
        $this->assertFileExists("{$this->dir}/uploads/{$medios[0]['archivo']}.webp");
    }

    public function testLosArchivosEstanEnUploadsAntesDeQueLaCreacionLosUse(): void
    {
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        // Un Gancho que mira uploads/ justo después de que el del Takeout prepara la Creación, antes de escribirla
        $gancho = new class ($this->takeout, $this->dir) implements Gancho {
            public ?array $vistos = null;

            public function __construct(private Takeout $takeout, private string $dir)
            {
            }

            public function alEscribir(int $importacion, string $codigo): void
            {
                $this->takeout->alEscribir($importacion, $codigo);
                $this->vistos = glob("{$this->dir}/uploads/*");
            }

            public function alAplicar(int $importacion, array $aplicadas): void
            {
                $this->takeout->alAplicar($importacion, $aplicadas);
            }

            public function alDescartar(int $importacion): void
            {
                $this->takeout->alDescartar($importacion);
            }
        };

        (new Motor($this->db, [Motor::TAKEOUT => $gancho]))->aplicar($id, ['ACC-001']);

        $archivo = $this->catalogo->porCodigo('ACC-001')['medios'][0]['archivo'];
        $this->assertSame(["{$this->dir}/uploads/{$archivo}-thumb.webp", "{$this->dir}/uploads/{$archivo}.webp"], $gancho->vistos, 'Ya están en uploads/ cuando se escribe la Creación.');
    }

    public function testSiNoSePuedeMoverUnArchivoLaCreacionSeSalteaYConservaLosSuyos(): void
    {
        $this->importar(['ACC-002' => [$this->foto('b1')]]);
        $b1 = $this->catalogo->porCodigo('ACC-002')['medios'][0]['archivo'];
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);
        $this->subir($id, 'ACC-002', [$this->foto('b2')]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $b2 = $this->db->query("SELECT JSON_VALUE(medios, '$[0].archivo') FROM takeout_subidas WHERE codigo = 'ACC-002'")->fetchColumn();
        unlink("{$this->dir}/temporal/{$id}/{$b2}-thumb.webp");

        $resumen = $this->motor->aplicar($id, ['ACC-001', 'ACC-002']);

        $this->assertSame(['ACC-002'], array_keys($resumen['salteadas']));
        $this->assertStringContainsString('No se pudo pasar', $resumen['salteadas']['ACC-002']);
        $this->assertSame([$b1], array_column($this->catalogo->porCodigo('ACC-002')['medios'], 'archivo'));
        $this->assertFileExists("{$this->dir}/uploads/{$b1}.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$b2}.webp", 'Lo que se llegó a mover y no se usa se borra.');
        $this->assertCount(1, $this->catalogo->porCodigo('ACC-001')['medios']);
    }

    public function testAlAplicarVaciaElAreaTemporalAunqueFalle(): void
    {
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1')]);
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->db->exec('RENAME TABLE medios TO medios_aparte');

        try {
            $this->takeout->alAplicar($id, ['ACC-001']);
            $this->fail('Sin la tabla de medios, alAplicar falla.');
        } catch (\PDOException) {
        } finally {
            $this->db->exec('RENAME TABLE medios_aparte TO medios');
        }

        $this->assertDirectoryDoesNotExist("{$this->dir}/temporal/{$id}");
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM takeout_subidas')->fetchColumn());
    }

    public function testUnReelQueDejaDeUsarseSeBorraConSuPoster(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1'), $this->reel('a2')]]);
        $reel = $this->catalogo->porCodigo('ACC-001')['medios'][1]['archivo'];

        $this->importar(['ACC-001' => [$this->foto('a1', conArchivos: false)]]);

        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$reel}.mp4");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$reel}-poster.webp");
    }

    public function testLaMiniaturaDeCadaMedioSaleDeLoSubidoYNoDeUnaRutaCualquiera(): void
    {
        $this->importar(['ACC-001' => [$this->foto('a1')]]);
        $id = $this->abrir();
        $this->subir($id, 'ACC-001', [$this->foto('a1', conArchivos: false), $this->foto('a2'), $this->reel('a3')]);

        $this->assertMatchesRegularExpression('#^' . preg_quote($this->dir) . '/uploads/[0-9a-f]+-thumb\.webp$#', $this->takeout->miniatura($id, 'ACC-001', 0));
        $this->assertMatchesRegularExpression('#^' . preg_quote($this->dir) . "/temporal/{$id}/[0-9a-f]+-thumb\\.webp$#", $this->takeout->miniatura($id, 'ACC-001', 1));
        $this->assertMatchesRegularExpression('#/temporal/' . $id . '/[0-9a-f]+-poster\.webp$#', $this->takeout->miniatura($id, 'ACC-001', 2));
        $this->assertNull($this->takeout->miniatura($id, 'ACC-001', 3));
        $this->assertNull($this->takeout->miniatura($id, 'ACC-002', 0));
        $this->assertNull($this->takeout->miniatura($id, '../ACC-001', 0));
        $this->assertNull($this->takeout->miniatura($id + 1, 'ACC-001', 1));
    }

    /** Abre, sube, cierra y aplica una Importación del Takeout con todas sus Creaciones. */
    private function importar(array $creaciones): void
    {
        $id = $this->abrir();
        foreach ($creaciones as $codigo => $medios) {
            $respuesta = $this->subir($id, $codigo, $medios);
            $this->assertSame(200, $respuesta->getStatusCode(), (string) $respuesta->getBody());
        }
        $this->pedir('POST', self::API . "/{$id}/cerrar");
        $this->motor->aplicar($id, array_keys($creaciones));
    }

    private function abrir(): int
    {
        $respuesta = $this->pedir('POST', self::API);
        $this->assertSame(201, $respuesta->getStatusCode());

        return self::json($respuesta)['id'];
    }

    /** @param list<array{tipo: string, hash: string, archivos: array<string, UploadedFile>}> $medios */
    private function subir(int $id, string $codigo, array $medios): ResponseInterface
    {
        $campos = [];
        $archivos = [];
        foreach ($medios as $i => $medio) {
            $campos['medios'][$i] = ['tipo' => $medio['tipo'], 'hash' => $medio['hash']];
            if ($medio['archivos'] !== []) {
                $archivos['medios'][$i] = $medio['archivos'];
            }
        }

        return $this->pedir('POST', self::API . "/{$id}/creaciones/{$codigo}", $campos, $archivos);
    }

    private function pedir(string $metodo, string $ruta, array $campos = [], array $archivos = [], ?string $token = self::TOKEN): ResponseInterface
    {
        $pedido = (new ServerRequestFactory())->createServerRequest($metodo, $ruta)
            ->withParsedBody($campos)
            ->withUploadedFiles($archivos);
        if ($token !== null) {
            $pedido = $pedido->withHeader('Authorization', "Bearer {$token}");
        }

        return $this->app->handle($pedido);
    }

    private function foto(string $original, bool $conArchivos = true, ?string $miniatura = null): array
    {
        return [
            'tipo' => 'foto',
            'hash' => self::hash($original),
            'archivos' => $conArchivos
                ? ['grande' => $this->archivo(self::webp()), 'miniatura' => $this->archivo($miniatura ?? self::webp())]
                : [],
        ];
    }

    private function reel(string $original): array
    {
        return [
            'tipo' => 'reel',
            'hash' => self::hash($original),
            'archivos' => ['mp4' => $this->archivo(self::mp4()), 'poster' => $this->archivo(self::webp())],
        ];
    }

    /** Un archivo subido, en un temporal propio (subir lo mueve). */
    private function archivo(string $contenido): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'takeout');
        file_put_contents($ruta, $contenido);

        return new UploadedFile($ruta, basename($ruta), null, strlen($contenido));
    }

    /** El hash del original, que en el script es el sha256 del archivo del Takeout. */
    private static function hash(string $original): string
    {
        return hash('sha256', $original);
    }

    private static function webp(): string
    {
        $imagen = imagecreatetruecolor(3, 4);
        ob_start();
        imagewebp($imagen);

        return ob_get_clean();
    }

    /** Lo justo para que se reconozca como MP4: la caja `ftyp` al principio. */
    private static function mp4(): string
    {
        return "\0\0\0\x18ftypisom\0\0\0\0isomiso2";
    }

    private static function json(ResponseInterface $respuesta): array
    {
        return json_decode((string) $respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
