<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Contenido;
use App\Sitio;
use DI\Container;
use PHPUnit\Framework\TestCase;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\SitioTest;

/** GET /feria.ics, el calendario que baja el botón «Agendar» de la landing. */
final class FeriaIcsTest extends TestCase
{
    private string $snapshot;

    protected function setUp(): void
    {
        $this->snapshot = sys_get_temp_dir() . '/landing-' . bin2hex(random_bytes(4)) . '.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->snapshot);
    }

    public function testBajaElCalendarioDeLaFeriaDelSnapshot(): void
    {
        $response = $this->get(DocumentoDePrueba::valido());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/calendar; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('attachment; filename="feria-dicas-2026-11-20.ics"', $response->getHeaderLine('Content-Disposition'));

        $ics = (string) $response->getBody();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("X-WR-CALNAME:Feria Navideña 2026\r\n", $ics);
        $this->assertSame(2, substr_count($ics, "BEGIN:VEVENT\r\n"));
        $this->assertStringContainsString("DESCRIPTION:Sábado 21\\, 11 a 20 hs. Instagram: @dicas.uy\r\n", $ics);
    }

    public function testFuncionaAunqueLaFeriaYaHayaPasado(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['modo'] = 'sin feria';
        $documento['feria']['dias'] = [['fecha' => '2020-11-20', 'abre' => '17:00', 'cierra' => '20:00']];

        $response = $this->get($documento);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString("UID:feria-20201120@dicas.uy\r\n", (string) $response->getBody());
    }

    public function testSinDiasNoHayCalendario(): void
    {
        $response = $this->get(DocumentoDePrueba::conFeriaVacia());

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testConLaFeriaIncompletaNoHayCalendario(): void
    {
        $documento = DocumentoDePrueba::conFeriaVacia();
        $documento['feria']['dias'] = DocumentoDePrueba::valido()['feria']['dias'];

        $response = $this->get($documento);

        $this->assertSame(404, $response->getStatusCode());
    }

    private function get(array $documento): \Psr\Http\Message\ResponseInterface
    {
        file_put_contents($this->snapshot, '<?php return ' . var_export($documento, true) . ';');

        $container = new Container();
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(Contenido::class, new Contenido(fn () => $this->fail('No tiene que tocar la base'), $this->snapshot));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        return $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/feria.ics'));
    }
}
