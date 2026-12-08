<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Mensajes;
use App\Admin\Navegacion;
use App\Settings;
use App\Vistas;
use DI\Container;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;

/** El marco del admin de punta a punta: login, sidebar, barra de celular y mensajes. */
final class AdminTest extends TestCase
{
    private int $totalCreaciones = 156;

    private bool $importacionPendiente = false;

    protected function setUp(): void
    {
        // Sesión sin cookies: PHPUnit ya escribió en la salida y no se pueden mandar headers
        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testAdminLlevaALasCreacionesDentroDelMarco(): void
    {
        [$status, , $headers] = $this->get('/admin');
        $this->assertSame(302, $status);
        $this->assertSame('/admin/creaciones', $headers['Location'][0]);

        [$status, $html] = $this->get('/admin/creaciones');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<body class="admin ', $html);
        $this->assertStringContainsString('<title>Creaciones · Admin · DICAS</title>', $html);
        $this->assertStringNotContainsString('tira-arpillera', $html);
        $this->assertStringNotContainsString('todavía no está listo', $html);
    }

    public function testLaSidebarResaltaLaSeccionQueSeEstaViendo(): void
    {
        $creaciones = $this->sidebar($this->get('/admin/creaciones')[1]);
        $categorias = $this->sidebar($this->get('/admin/categorias')[1]);
        $contenido = $this->sidebar($this->get('/admin/contenido')[1]);

        $this->assertSame(['Creaciones', 'Categorías', 'Contenido del sitio'], $this->textos($creaciones));
        $this->assertSame(['Creaciones'], $this->activos($creaciones));
        $this->assertSame(['Categorías'], $this->activos($categorias));
        $this->assertSame(['Contenido del sitio'], $this->activos($contenido));
        $this->assertStringNotContainsString('Importación', $creaciones);
    }

    public function testSinImportacionPendienteCreacionesMuestraElTotal(): void
    {
        [, $html] = $this->get('/admin/categorias');

        $this->assertStringContainsString('<span class="nota-nav">156</span>', $html);
        $this->assertStringNotContainsString('pendiente', $html);
    }

    public function testConUnaImportacionPendienteCreacionesLoAvisaYElMenuLlevaUnPunto(): void
    {
        $this->importacionPendiente = true;

        [, $html] = $this->get('/admin/categorias');

        // Una vez en la sidebar y otra en el panel del celular
        $this->assertSame(2, substr_count($html, '<span class="nota-nav aviso">1 pendiente</span>'));
        $this->assertStringNotContainsString('>156<', $html);
        $this->assertStringContainsString('<span class="punto-pendiente"></span>', $html);
    }

    public function testElPieDeLaSidebarLlevaAlSitioYPermiteSalir(): void
    {
        [, $html] = $this->get('/admin/creaciones');

        $this->assertStringContainsString('Ver dicas.uy', $html);
        $this->assertMatchesRegularExpression('#<form method="post" action="/admin/logout">\s*<input type="hidden" name="_csrf" value="[0-9a-f]{64}">\s*<button[^>]*>Salir</button>#', $html);
    }

    public function testLaBarraDelCelularLlevaElTituloDeLaPantallaYElMenu(): void
    {
        [, $html] = $this->get('/admin/categorias');

        $this->assertStringContainsString('<p class="barra-titulo">Categorías</p>', $html);
        $this->assertStringContainsString('popovertarget="menu-admin"', $html);
        $this->assertStringContainsString('<nav id="menu-admin" popover', $html);
        $this->assertStringNotContainsString('<span class="punto-pendiente"></span>', $html);
    }

    public function testLosComponentesEstanALaVistaParaLasPantallasNuevas(): void
    {
        [$status, $html] = $this->get('/admin/componentes');

        $this->assertSame(200, $status);
        $this->assertSame([], $this->activos($this->sidebar($html)));
        foreach (['boton boton-primario', 'boton boton-secundario', 'class="chip"', 'class="pill verde"', 'class="segmentado"', 'class="campo con-error"', 'class="tarjeta"', 'class="tabla"', 'class="pestanas"', 'class="mensaje exito"', 'class="mensaje error"'] as $componente) {
            $this->assertStringContainsString($componente, $html);
        }
        $this->assertStringContainsString('popovertarget="menu-admin"', $html);
    }

    public function testLosComponentesTambienMuestranLaBarraDeEdicion(): void
    {
        [, $html] = $this->get('/admin/componentes?edicion');

        $this->assertStringContainsString('class="barra-accion">Guardar</button>', $html);
        $this->assertStringNotContainsString('popovertarget="menu-admin"', $html);
    }

    public function testElLoginUsaElMarcoSinNavegacion(): void
    {
        $_SESSION = [];

        [$status, $html] = $this->get('/admin/login');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<body class="admin ', $html);
        $this->assertStringContainsString('<title>Entrar · Admin · DICAS</title>', $html);
        $this->assertStringContainsString('<span class="etiqueta-admin">ADMIN</span>', $html);
        $this->assertStringContainsString('class="tarjeta', $html);
        $this->assertStringNotContainsString('class="sidebar', $html);
        $this->assertStringNotContainsString('menu-admin', $html);
    }

    public function testUnaClaveIncorrectaSeAvisaComoError(): void
    {
        $_SESSION = ['csrf' => str_repeat('a', 64)];

        [$status, $html] = $this->post('/admin/login', ['_csrf' => str_repeat('a', 64), 'password' => 'otra']);

        $this->assertSame(401, $status);
        $this->assertMatchesRegularExpression('#<div class="mensaje error" role="alert">.*La clave no es correcta\.#s', $html);
    }

    public function testUnMensajeGuardadoSeMuestraUnaSolaVezArribaDeLaPantalla(): void
    {
        Mensajes::exito('Se guardó «Collar de flores en tela».');

        [, $html] = $this->get('/admin/creaciones');
        [, $despues] = $this->get('/admin/creaciones');

        $this->assertMatchesRegularExpression('#<main[^>]*>\s*<div class="mensajes"[^>]*>\s*<div class="mensaje exito" role="status">.*Se guardó «Collar de flores en tela»\.#s', $html);
        $this->assertStringNotContainsString('Se guardó', $despues);
    }

    public function testLosErroresTambienSePuedenGuardarParaDespuesDeRedirigir(): void
    {
        Mensajes::error('No se pudo guardar.');

        [, $html] = $this->get('/admin/categorias');

        $this->assertStringContainsString('<div class="mensaje error" role="alert">', $html);
        $this->assertStringContainsString('No se pudo guardar.', $html);
    }

    /** La sidebar de computadora, sin el panel del celular. */
    private function sidebar(string $html): string
    {
        preg_match('#<aside class="sidebar.*?</aside>#s', $html, $m);

        return $m[0] ?? '';
    }

    /** @return list<string> */
    private function textos(string $nav): array
    {
        preg_match_all('#<span class="texto-nav">(.*?)</span>#', $nav, $m);

        return $m[1];
    }

    /** @return list<string> */
    private function activos(string $nav): array
    {
        preg_match_all('#aria-current="page".*?<span class="texto-nav">(.*?)</span>#s', $nav, $m);

        return $m[1];
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function get(string $path): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', $path));
    }

    /**
     * @param array<string, string> $datos
     * @return array{int, string, array<string, list<string>>}
     */
    private function post(string $path, array $datos): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody($datos));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request): array
    {
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: password_hash('admin', PASSWORD_DEFAULT), migrateToken: ''));
        $container->set(Twig::class, Vistas::crear(
            SitioTest::sitio(),
            new Navegacion(fn () => $this->totalCreaciones, fn () => $this->importacionPendiente),
            base: '',
            cache: false,
        ));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        $response = $app->handle($request);

        return [$response->getStatusCode(), (string) $response->getBody(), $response->getHeaders()];
    }
}
