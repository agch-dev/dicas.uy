<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Catalogo;
use App\Categorias;
use App\Http\Controllers\ContenidoController;
use App\Images\ImageStore;
use App\Landing\Contenido;
use App\Settings;
use App\Sitio;
use App\Vistas;
use DI\Container;
use PDO;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;
use Tests\Landing\DocumentoDePrueba;

/** La intro de cada Categoría y Subcategoría desde «Contenido del sitio» → Catálogo, hasta la página del Catálogo. */
final class AdminIntrosTest extends BaseDeDatosTestCase
{
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private string $dir;
    private Categorias $categorias;

    protected function setUp(): void
    {
        parent::setUp();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true, 'csrf' => self::CSRF];

        $this->dir = sys_get_temp_dir() . '/intros-' . bin2hex(random_bytes(4));
        mkdir("{$this->dir}/uploads", 0755, true);
        $this->categorias = new Categorias($this->db);
        $this->contenido()->guardar(DocumentoDePrueba::valido());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testElCatalogoDeContenidoListaCadaCategoriaYSubcategoriaConSuIntro(): void
    {
        $accesorios = $this->id('accesorios');
        $bolsos = $this->subcategoria($accesorios, 'bolsos-y-carteras');
        $this->categorias->cambiarIntro($accesorios, null, 'Collares, bolsos y más.');
        $this->categorias->cambiarIntro($accesorios, $bolsos, 'De tela y cuero.');

        [$status, $html] = $this->get('/admin/contenido');

        $this->assertSame(200, $status);
        $intros = $this->nodos($html, '//details[@id="catalogo"]//fieldset[@id="intros"]');
        $this->assertCount(1, $intros, 'una subsección dentro de la tarjeta del Catálogo');
        $this->assertStringContainsString('2 de 30 con intro.', $this->texto($html, '//*[@data-intros-resumen]'));

        $links = $this->nodos($html, '//fieldset[@id="intros"]//a');
        $this->assertCount(30, $links, '8 Categorías y 22 Subcategorías, también las Ocultas');
        $this->assertSame("/admin/contenido/intros/{$accesorios}", $links[0]->getAttribute('href'));
        $this->assertSame("/admin/contenido/intros/{$accesorios}/{$bolsos}", $links[1]->getAttribute('href'));
        $this->assertSame(['con', 'con', 'sin'], [
            $links[0]->getAttribute('data-intro-estado'),
            $links[1]->getAttribute('data-intro-estado'),
            $links[2]->getAttribute('data-intro-estado'),
        ]);
        $this->assertStringContainsString('De tela y cuero.', $links[1]->textContent);
        $this->assertStringContainsString('Con intro', $links[1]->textContent);
        $this->assertStringContainsString('Sin intro', $links[2]->textContent);
        $this->assertStringContainsString('Cuellos y puños · Oculta', $this->texto($html, '//fieldset[@id="intros"]//a[contains(., "Cuellos y puños")]'));
    }

    public function testLaPaginaDeLaIntroDeUnaSubcategoria(): void
    {
        $accesorios = $this->id('accesorios');
        $bolsos = $this->subcategoria($accesorios, 'bolsos-y-carteras');
        $this->categorias->cambiarIntro($accesorios, $bolsos, 'De tela & cuero.');

        [$status, $html] = $this->get("/admin/contenido/intros/{$accesorios}/{$bolsos}");

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Intro de Bolsos y carteras · Admin · DICAS</title>', $html);
        $this->assertStringContainsString('Subcategoría de Accesorios · /catalogo/accesorios/bolsos-y-carteras', $html);
        $this->assertMatchesRegularExpression("#<form id=\"intro\" method=\"post\" action=\"/admin/contenido/intros/{$accesorios}/{$bolsos}\"#", $html);
        $this->assertMatchesRegularExpression('#<textarea id="campo-intro" name="intro"[^>]*>De tela &amp; cuero\.</textarea>#', $html);
        $this->assertStringContainsString('href="/catalogo/accesorios/bolsos-y-carteras" target="_blank"', $html);
        $this->assertStringContainsString('href="/admin/contenido#intros"', $html);
        $this->assertStringNotContainsString('Oculta', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Contenido del sitio</span>#s', $html);
    }

    public function testUnaSubcategoriaOcultaAvisaQueSuIntroNoSeVe(): void
    {
        $accesorios = $this->id('accesorios');

        [, $html] = $this->get("/admin/contenido/intros/{$accesorios}/" . $this->subcategoria($accesorios, 'cuellos-y-punos'));

        $this->assertStringContainsString('Esta Subcategoría está Oculta', $html);
    }

    public function testGuardarLaIntroDeUnaSubcategoriaLaMuestraDebajoDelTitulo(): void
    {
        $accesorios = $this->id('accesorios');
        $bolsos = $this->subcategoria($accesorios, 'bolsos-y-carteras');
        (new Catalogo($this->db))->crear(['codigo' => 'ACC-001', 'nombre' => 'Cartera', 'estado' => 'publicada'], [['categoria' => 'accesorios', 'subcategoria' => 'bolsos-y-carteras']]);

        [$status, , $headers] = $this->post("/admin/contenido/intros/{$accesorios}/{$bolsos}", ['intro' => "  De tela y cuero.\r\n\r\nCada una distinta.  "]);

        $this->assertSame(302, $status);
        $this->assertSame('/admin/contenido#intros', $headers['Location'][0]);
        $this->assertSame("De tela y cuero.\n\nCada una distinta.", $this->categorias->lugar($accesorios, $bolsos)['intro']);
        $this->assertNull($this->categorias->una($accesorios)['intro'], 'la de la Categoría no cambia');
        $this->assertStringContainsString('Se guardó la intro de «Bolsos y carteras».', $this->get('/admin/contenido')[1]);

        [, $publica] = $this->get('/catalogo/accesorios/bolsos-y-carteras');
        $this->assertSame('De tela y cuero.', $this->texto($publica, '//header//*[@data-intro]/p[1]'));
        $this->assertSame('Cada una distinta.', $this->texto($publica, '//header//*[@data-intro]/p[2]'));
    }

    public function testDejarlaVaciaLaQuitaYNoSeMuestraNada(): void
    {
        $accesorios = $this->id('accesorios');
        $this->categorias->cambiarIntro($accesorios, null, 'Collares, bolsos y más.');

        [$status] = $this->post("/admin/contenido/intros/{$accesorios}", ['intro' => " \n "]);

        $this->assertSame(302, $status);
        $this->assertNull($this->categorias->una($accesorios)['intro']);
        $this->assertStringContainsString('«Accesorios» quedó sin intro.', $this->get('/admin/contenido')[1]);
        $this->assertCount(0, $this->nodos($this->get('/catalogo/accesorios')[1], '//*[@data-intro]'));
    }

    public function testUnaSubcategoriaDeOtraCategoriaOUnaQueNoExisteDa404(): void
    {
        $bolsos = $this->subcategoria($this->id('accesorios'), 'bolsos-y-carteras');
        $flores = $this->id('flores');

        $this->assertSame(404, $this->get("/admin/contenido/intros/{$flores}/{$bolsos}")[0]);
        $this->assertSame(404, $this->get('/admin/contenido/intros/9999')[0]);
        $this->assertSame(404, $this->post("/admin/contenido/intros/{$flores}/{$bolsos}", ['intro' => 'Algo'])[0]);
        $this->assertNull($this->categorias->lugar($this->id('accesorios'), $bolsos)['intro']);
    }

    public function testSinSesionNoSeEdita(): void
    {
        $id = $this->id('accesorios');
        $_SESSION = ['csrf' => self::CSRF];

        [$status, , $headers] = $this->post("/admin/contenido/intros/{$id}", ['intro' => 'Algo']);

        $this->assertSame(302, $status);
        $this->assertStringContainsString('/admin/login', $headers['Location'][0]);
        $this->assertNull($this->categorias->una($id)['intro']);
    }

    private function id(string $slug): int
    {
        return (int) array_column($this->categorias->todas(), 'id', 'slug')[$slug];
    }

    private function subcategoria(int $categoria, string $slug): int
    {
        return (int) array_column($this->categorias->una($categoria)['subcategorias'], 'id', 'slug')[$slug];
    }

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, "{$this->dir}/var/landing.php");
    }

    private function nodos(string $html, string $xpath): \DOMNodeList
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return (new \DOMXPath($dom))->query($xpath);
    }

    private function texto(string $html, string $xpath): string
    {
        return trim(preg_replace('/\s+/u', ' ', $this->nodos($html, $xpath)[0]?->textContent ?? ''));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function get(string $path): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', $path));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function post(string $path, array $datos): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody(['_csrf' => self::CSRF, ...$datos]));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request): array
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false);
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: '', migrateToken: '', takeoutToken: ''));
        $container->set(PDO::class, $this->db);
        $container->set(Twig::class, $twig);
        $container->set(Navegacion::class, new Navegacion(fn () => 0, fn () => []));
        $container->set(Contenido::class, $this->contenido());
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(ContenidoController::class, new ContenidoController(
            $twig,
            $this->contenido(),
            new ImageStore("{$this->dir}/uploads"),
            SitioTest::sitio(),
            fn () => (new Catalogo($this->db))->categorias(),
            fn () => $this->categorias->todas(),
        ));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        try {
            $response = $app->handle($request);
        } catch (\Slim\Exception\HttpNotFoundException) {
            return [404, '', []];
        }

        return [$response->getStatusCode(), (string) $response->getBody(), $response->getHeaders()];
    }
}
