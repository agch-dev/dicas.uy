<?php

declare(strict_types=1);

namespace Tests\Images;

use App\Catalogo;
use App\Images\ImageStore;
use App\Images\Miniaturas;
use App\Migrator;
use App\Settings;
use DI\Container;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\BaseDeDatosTestCase;

/** La regeneración por tandas de las miniaturas que eran un recorte 3:4. */
final class MiniaturasTest extends BaseDeDatosTestCase
{
    private string $dir;
    private ImageStore $imagenes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/miniaturas-' . bin2hex(random_bytes(4));
        $this->imagenes = new ImageStore($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testRehaceLasRecortadasUnaSolaVez(): void
    {
        $this->foto('cuadrada', 1600, 1600);
        $this->foto('cuatro-quintos', 1280, 1600);
        $this->foto('apaisada', 1600, 1200);
        $this->foto('chica', 300, 200);
        $this->foto('tres-cuartos', 1200, 1600);
        $this->creacion('ACC-001', ['cuadrada', 'cuatro-quintos', 'apaisada', 'chica', 'tres-cuartos']);

        $primera = $this->miniaturas()->regenerar();

        $this->assertSame(['regeneradas' => 4, 'al_dia' => 1, 'fallidas' => [], 'siguiente' => null], $primera);
        $this->assertSame([600, 600], $this->medidas('cuadrada'));
        $this->assertSame([600, 750], $this->medidas('cuatro-quintos'));
        $this->assertSame([600, 450], $this->medidas('apaisada'));
        $this->assertSame([300, 200], $this->medidas('chica'));
        $this->assertSame([600, 800], $this->medidas('tres-cuartos'));

        $antes = $this->huellas();
        $this->assertSame(['regeneradas' => 0, 'al_dia' => 5, 'fallidas' => [], 'siguiente' => null], $this->miniaturas()->regenerar());
        $this->assertSame($antes, $this->huellas());
    }

    public function testVaPorTandasYSiSeCortaSeRetoma(): void
    {
        foreach (['a', 'b', 'c'] as $nombre) {
            $this->foto($nombre, 800, 800);
        }
        $this->creacion('ACC-001', ['a', 'b', 'c']);
        $deAUna = $this->miniaturas(segundos: 0);

        $tanda = $deAUna->regenerar();
        $this->assertSame(1, $tanda['regeneradas']);
        $this->assertNotNull($tanda['siguiente']);
        $this->assertSame([[600, 600], [600, 800], [600, 800]], array_map($this->medidas(...), ['a', 'b', 'c']));

        // Se cortó y se perdió por dónde iba: empieza de nuevo, saltea la que ya está y sigue
        $tandas = [];
        $desde = 0;
        do {
            $tandas[] = $tanda = $deAUna->regenerar($desde);
            $desde = $tanda['siguiente'];
        } while ($desde !== null);

        $this->assertSame([0, 1, 1], array_column($tandas, 'regeneradas'));
        $this->assertSame([[600, 600], [600, 600], [600, 600]], array_map($this->medidas(...), ['a', 'b', 'c']));
    }

    public function testUnaFotoRotaSeInformaConservaSuMiniaturaYLasDemasSiguen(): void
    {
        foreach (['rota', 'cortada', 'sin-grande', 'sana'] as $nombre) {
            $this->foto($nombre, 800, 800);
        }
        file_put_contents("{$this->dir}/rota.webp", 'no es una imagen');
        // La cabecera está bien, los datos no
        file_put_contents("{$this->dir}/cortada.webp", substr(file_get_contents("{$this->dir}/cortada.webp"), 0, 60));
        unlink("{$this->dir}/sin-grande.webp");
        $this->creacion('ACC-001', ['rota', 'cortada', 'sin-grande', 'sana']);

        $tanda = $this->miniaturas()->regenerar();

        $this->assertSame(1, $tanda['regeneradas']);
        $this->assertNull($tanda['siguiente']);
        $this->assertSame(['rota', 'cortada', 'sin-grande'], array_column($tanda['fallidas'], 'archivo'));
        $this->assertSame(['ACC-001'], array_unique(array_column($tanda['fallidas'], 'codigo')));
        $this->assertSame([600, 800], $this->medidas('rota'));
        $this->assertSame([600, 800], $this->medidas('cortada'));
        $this->assertSame([600, 600], $this->medidas('sana'));
    }

    public function testSiNoSePuedeGuardarQuedaLaAnteriorSinRestos(): void
    {
        $this->foto('a', 800, 800);
        // Una carpeta con el nombre de la miniatura: el reemplazo falla
        unlink("{$this->dir}/a-thumb.webp");
        mkdir("{$this->dir}/a-thumb.webp");
        $this->creacion('ACC-001', ['a']);

        $this->assertCount(1, $this->miniaturas()->regenerar()['fallidas']);
        $this->assertSame([], glob("{$this->dir}/*.tmp"));
    }

    public function testBorraLoQueQuedoAMedioEscribirDeUnaCorridaVieja(): void
    {
        touch("{$this->dir}/a-thumb.webp.1234.tmp", time() - 7200);
        touch("{$this->dir}/b-thumb.webp.5678.tmp");

        $this->miniaturas()->regenerar();

        $this->assertSame(["{$this->dir}/b-thumb.webp.5678.tmp"], glob("{$this->dir}/*.tmp"));
    }

    public function testNoTocaLosReelsNiLasImagenesQueNoSonDeUnaCreacion(): void
    {
        $this->foto('reel', 900, 1600);
        $this->foto('suelta', 800, 800);
        $id = $this->creacion('ACC-001', []);
        $this->db->prepare("INSERT INTO medios (creacion_id, tipo, archivo, posicion) VALUES (?, 'reel', 'reel', 1)")->execute([$id]);
        $antes = $this->huellas();

        $this->assertSame(['regeneradas' => 0, 'al_dia' => 0, 'fallidas' => [], 'siguiente' => null], $this->miniaturas()->regenerar());
        $this->assertSame($antes, $this->huellas());
    }

    public function testLaRutaPideElTokenDeLasMigraciones(): void
    {
        $this->foto('a', 800, 800);
        $this->creacion('ACC-001', ['a']);

        $this->assertSame(403, $this->pedir('')[0]);
        $this->assertSame(403, $this->pedir('otro')[0]);
        $this->assertSame(403, $this->pedir('', configurado: '')[0]);
        $this->assertSame([600, 800], $this->medidas('a'));

        [$status, $cuerpo] = $this->pedir('secreto');
        $this->assertSame(200, $status);
        $this->assertSame(['regeneradas' => 1, 'al_dia' => 0, 'fallidas' => [], 'siguiente' => null], json_decode($cuerpo, true));
        $this->assertSame([600, 600], $this->medidas('a'));
        $this->assertSame(0, json_decode($this->pedir('secreto', '?desde=999')[1], true)['al_dia'], 'Sigue desde donde se le dice');
    }

    /** @return array{int, string} */
    private function pedir(string $token, string $query = '', string $configurado = 'secreto'): array
    {
        $container = new Container();
        $container->set(Settings::class, new Settings(false, [], '', $configurado, ''));
        $container->set(Migrator::class, new Migrator($this->db, $this->dir));
        $container->set(Miniaturas::class, $this->miniaturas());
        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        $respuesta = $app->handle((new ServerRequestFactory())->createServerRequest('POST', "/_miniaturas{$query}")->withHeader('X-Migrate-Token', $token));

        return [$respuesta->getStatusCode(), (string) $respuesta->getBody()];
    }

    private function miniaturas(float $segundos = 10): Miniaturas
    {
        return new Miniaturas($this->db, $this->imagenes, $segundos);
    }

    /** Una foto como las guardaba el sitio antes: la grande entera y la miniatura 600×800. */
    private function foto(string $nombre, int $ancho, int $alto): void
    {
        imagewebp(imagecreatetruecolor($ancho, $alto), "{$this->dir}/{$nombre}.webp");
        imagewebp(imagecreatetruecolor(600, 800), "{$this->dir}/{$nombre}-thumb.webp");
    }

    /** @param list<string> $fotos */
    private function creacion(string $codigo, array $fotos): int
    {
        $catalogo = new Catalogo($this->db);
        $this->db->prepare('INSERT INTO creaciones (codigo, slug, nombre) VALUES (?, ?, ?)')->execute([$codigo, strtolower($codigo), $codigo]);
        $id = (int) $this->db->lastInsertId();
        $catalogo->actualizar($id, [], medios: array_map(fn ($archivo) => ['tipo' => 'foto', 'archivo' => $archivo], $fotos));

        return $id;
    }

    /** @return array{int, int} */
    private function medidas(string $nombre): array
    {
        clearstatcache();

        return array_slice(getimagesize("{$this->dir}/{$nombre}-thumb.webp"), 0, 2);
    }

    /** @return array<string, string> el contenido y el inodo de cada archivo: cambia el inodo si se reescribió */
    private function huellas(): array
    {
        clearstatcache();
        $huellas = [];
        foreach (glob("{$this->dir}/*") as $ruta) {
            $huellas[basename($ruta)] = md5_file($ruta) . ' ' . fileinode($ruta);
        }

        return $huellas;
    }
}
