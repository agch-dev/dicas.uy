<?php

declare(strict_types=1);

namespace Tests;

use App\Landing\CargaInicial;
use App\Landing\Contenido;
use App\Settings;
use DI\Container;
use PDO;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Landing\DocumentoDePrueba;

/** POST /_textos-web: la carga de los textos web en el hosting, que no tiene consola. Se llama una vez con curl. */
final class CargaDeTextosWebTest extends BaseDeDatosTestCase
{
    private const TOKEN = 'token-de-prueba';

    private string $dir;
    private Contenido $contenido;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/carga-textos-web-' . bin2hex(random_bytes(4));
        $this->contenido = new Contenido(fn () => $this->db, "{$this->dir}/var/landing.php");
        $documento = DocumentoDePrueba::valido();
        $documento['sobre']['texto'] = '';
        $documento['preguntas'] = [];
        $this->contenido->guardar($documento, vacios: CargaInicial::VACIOS);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testConElTokenCargaElSeedYDevuelveElInforme(): void
    {
        [$status, $informe] = $this->post(self::TOKEN);

        $this->assertSame(200, $status);
        $this->assertContains('Accesorios', $informe['cargados']);
        $this->assertContains('Sobre mis creaciones', $informe['cargados']);
        $this->assertSame([], $informe['no_encontrados']);
        $this->assertSame([], $informe['sin_contenido']);
        $this->assertNotSame('', $this->contenido->sobre()['texto']);
        $this->assertCount(1, $this->contenido->preguntas());
    }

    public function testLlamarloDeNuevoNoCargaNada(): void
    {
        $this->post(self::TOKEN);

        [$status, $informe] = $this->post(self::TOKEN);

        $this->assertSame(200, $status);
        $this->assertSame([], $informe['cargados']);
    }

    public function testSinElTokenONoConfiguradoNoCargaNada(): void
    {
        $this->assertSame(403, $this->post('otro')[0]);
        $this->assertSame(403, $this->post('', configurado: '')[0]);

        $this->assertSame('', $this->contenido->sobre()['texto']);
        $this->assertSame([], $this->contenido->preguntas());
    }

    /** @return array{int, ?array} el estado y el JSON de la respuesta */
    private function post(string $token, string $configurado = self::TOKEN): array
    {
        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Contenido::class, $this->contenido);
        $container->set(Settings::class, new Settings(false, [], '', $configurado, ''));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        $response = $app->handle(
            (new ServerRequestFactory())->createServerRequest('POST', '/_textos-web')->withHeader('X-Migrate-Token', $token)
        );

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }
}
