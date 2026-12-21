<?php

declare(strict_types=1);

namespace Tests;

use App\Landing\Contenido;
use App\Sitio;
use App\Vistas;
use DI\Container;
use PDO;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;
use Tests\Landing\DocumentoDePrueba;

/** El sitio público de punta a punta: rutas, layout, menú y pie. */
final class SitioPublicoTest extends BaseDeDatosTestCase
{
    private App $app;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        // El Catálogo lee sus textos del contenido
        $this->dir = sys_get_temp_dir() . '/sitio-' . bin2hex(random_bytes(4));
        $contenido = new Contenido(fn () => $this->db, "{$this->dir}/var/landing.php");
        $contenido->guardar(DocumentoDePrueba::valido());

        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(Contenido::class, $contenido);
        $container->set(Twig::class, Vistas::crear(SitioTest::sitio(), base: '', cache: false));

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

    public function testElCatalogoUsaElLayoutDelSitio(): void
    {
        [$status, $html] = $this->get('/catalogo');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<html lang="es-UY">', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#D6B36F">', $html);
        $this->assertStringContainsString('<link rel="icon" href="/favicon.ico">', $html);
        $this->assertStringContainsString('<body class="sitio ', $html);
    }

    public function testElMenuYElPieTomanLosDatosDeLaConfiguracionDelSitio(): void
    {
        [, $html] = $this->get('/catalogo');

        $this->assertStringContainsString('href="https://www.instagram.com/dicas.uy/"', $html);
        $this->assertStringContainsString('href="https://wa.me/59898796918?text=%C2%A1Hola%21%20Quer%C3%ADa%20consultarte%20por%20"', $html);
        $this->assertStringContainsString('@dicas.uy', $html);
        $this->assertStringContainsString('098 796918', $html);
        $this->assertStringContainsString('Malvín, Montevideo', $html);
        $this->assertStringContainsString('© ' . date('Y') . ' DICAS · Creaciones artesanales con identidad propia', $html);
        $this->assertSame(2, substr_count($html, 'class="tira-arpillera"'));
    }

    public function testElNombreDelMenuYDelPieSaleDeLaConfiguracion(): void
    {
        $twig = Vistas::crear(SitioTest::sitio(nombre: 'OTRA MARCA'), base: '', cache: false)->getEnvironment();

        $html = $twig->render('sitio/menu.twig') . $twig->render('sitio/pie.twig');

        $this->assertSame(3, substr_count($html, 'alt="OTRA MARCA"'));
        $this->assertStringContainsString('© ' . date('Y') . ' OTRA MARCA · ', $html);
        $this->assertStringNotContainsString('DICAS', $html);
    }

    public function testLosIconosVanInline(): void
    {
        [, $html] = $this->get('/catalogo');

        $this->assertStringContainsString('<svg class="icono" aria-hidden="true" focusable="false"', $html);
        $this->assertStringNotContainsString('falta el ícono', $html);
    }

    public function testUnIconoQueNoExisteNoRompeLaPagina(): void
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false)->getEnvironment();

        $html = $twig->createTemplate("<p>{{ icono('map-pin') }}{{ icono('no-existe') }}</p>")->render();

        $this->assertStringStartsWith('<p><svg class="icono"', $html);
        $this->assertStringEndsWith('<!-- falta el ícono "no-existe" en app/templates/iconos --></p>', $html);
    }

    public function testLasImagenesDeLaLandingSalenDeUploads(): void
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '/galeria', cache: false)->getEnvironment();

        $html = $twig->createTemplate("{{ imagen_landing('ban-acc') }} {{ imagen_landing('folleto', 'jpg') }}")->render();

        $this->assertSame('/galeria/uploads/landing/ban-acc.webp /galeria/uploads/landing/folleto.jpg', $html);
    }

    public function testElFiltroConInstagramConvierteLosUsuariosEnLinks(): void
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false)->getEnvironment();

        $html = $twig->createTemplate('{{ texto|con_instagram }}')->render([
            'texto' => 'Artesana invitada: @decomar.uy. Escribile <b>ya</b> a hola@dicas.uy',
        ]);

        $this->assertSame(
            'Artesana invitada: <a href="https://www.instagram.com/decomar.uy/" target="_blank" rel="noopener">@decomar.uy</a>. Escribile &lt;b&gt;ya&lt;/b&gt; a hola@dicas.uy',
            $html,
        );
    }

    public function testSinContenidoLaLandingAvisaQueElSitioEstaEnPreparacion(): void
    {
        $this->sinContenido();

        [$status, $html] = $this->get('/');

        $this->assertSame(503, $status);
        $this->assertStringContainsString('<body class="sitio ', $html);
        $this->assertStringContainsString('Sitio en preparación', $html);
        $this->assertStringContainsString('<a href="/catalogo"', $html);
        $this->assertStringContainsString('<title>DICAS · Creaciones artesanales hechas a mano en Montevideo</title>', $html);
        $this->assertStringContainsString('Accesorios, flores y más.</strong>', $html);
        $this->assertStringContainsString(' DICAS · Creaciones artesanales con identidad propia</p>', $html);
    }

    public function testSinContenidoElCalendarioDeLaFeriaNoExiste(): void
    {
        $this->sinContenido();

        [$status] = $this->get('/feria.ics');

        $this->assertSame(404, $status);
    }

    /** La base recién creada: ni fila en landing_contenido ni snapshot */
    private function sinContenido(): void
    {
        $this->db->exec('DELETE FROM landing_contenido');
        unlink("{$this->dir}/var/landing.php");
    }

    /** @return array{int, string} */
    private function get(string $path): array
    {
        $response = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));

        return [$response->getStatusCode(), (string) $response->getBody()];
    }
}
