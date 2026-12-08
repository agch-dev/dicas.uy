<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Http\SesionAdmin;
use App\Landing\Contenido;
use App\Sitio;
use App\Twig\Iconos;
use App\Vistas;
use DI\Container;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;
use Tests\SitioTest;

/** La landing en GET /, leída del snapshot. */
final class LandingTest extends TestCase
{
    private string $snapshot;

    protected function setUp(): void
    {
        $this->snapshot = sys_get_temp_dir() . '/landing-test-' . bin2hex(random_bytes(4)) . '.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->snapshot);
    }

    public function testSinFeriaMuestraLaPortadaSinFeria(): void
    {
        [$status, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<body class="sitio ', $html);
        $this->assertStringContainsString('Accesorios, flores y más.</h1>', $html);
    }

    public function testConFeriaElMenuSumaElLinkALaFeria(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria']);

        $this->assertSame(2, preg_match_all('#<a href="/\#feria"[^>]*>Feria 2026</a>#', $html));
    }

    public function testSinFeriaElMenuNoTieneLinkALaFeria(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertStringNotContainsString('Feria 2026', $html);
        $this->assertSame(2, substr_count($html, '<a href="/#contacto"'));
    }

    public function testConSesionDeAdminLaVistaPreviaFuerzaElModo(): void
    {
        [, $conFeria] = $this->get('/?modo=feria', ['modo' => 'sin feria'], admin: true);
        [, $sinFeria] = $this->get('/?modo=sin-feria', ['modo' => 'feria'], admin: true);

        $this->assertStringContainsString('id="feria"', $conFeria);
        $this->assertStringNotContainsString('id="feria"', $sinFeria);
    }

    public function testSinSesionDeAdminLaVistaPreviaSeIgnora(): void
    {
        [, $html] = $this->get('/?modo=feria', ['modo' => 'sin feria'], admin: false);

        $this->assertStringNotContainsString('id="feria"', $html);
    }

    public function testElModoAutoSeResuelveConLaFecha(): void
    {
        $futuro = [['fecha' => '2999-11-20', 'abre' => '17:00', 'cierra' => '20:00']];
        $pasado = [['fecha' => '2000-11-20', 'abre' => '17:00', 'cierra' => '20:00']];

        $this->assertStringContainsString('id="feria"', $this->get('/', ['modo' => 'auto', 'feria' => ['dias' => $futuro]])[1]);
        $this->assertStringNotContainsString('id="feria"', $this->get('/', ['modo' => 'auto', 'feria' => ['dias' => $pasado]])[1]);
    }

    public function testElHeadSinFeriaComparteLaFotoParaCompartir(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertStringContainsString('<title>DICAS · Creaciones artesanales hechas a mano en Montevideo</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Accesorios, flores y más.">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://dicas.uy/">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="es_UY">', $html);
        $this->assertStringContainsString('<meta property="og:site_name" content="DICAS">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="DICAS · Creaciones artesanales hechas a mano en Montevideo">', $html);
        $this->assertStringContainsString('<meta property="og:description" content="Accesorios, flores y más.">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="https://dicas.uy/">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://dicas.uy/uploads/landing/ban-flor.jpg">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
    }

    public function testElHeadConFeriaComparteElFolleto(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria']);

        $this->assertStringContainsString('<meta property="og:image" content="https://dicas.uy/uploads/landing/folleto.jpg">', $html);
    }

    public function testSinFeriaElSchemaEsSoloElNegocio(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertSame([
            '@context' => 'https://schema.org',
            '@graph' => [self::NEGOCIO],
        ], $this->jsonLd($html));
    }

    public function testConFeriaElSchemaSumaElEvento(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria']);

        $this->assertSame([self::NEGOCIO, [
            '@type' => 'Event',
            'name' => 'Feria Navideña 2026',
            'description' => 'Vení a la Feria.',
            'startDate' => '2026-11-20T17:00:00-03:00',
            'endDate' => '2026-11-21T20:00:00-03:00',
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'image' => ['https://dicas.uy/uploads/landing/folleto.jpg'],
            'isAccessibleForFree' => true,
            'location' => [
                '@type' => 'Place',
                'name' => 'Yacó 1478 esq. Almería',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => 'Yacó 1478 esq. Almería',
                    'addressLocality' => 'Malvín, Montevideo',
                    'addressCountry' => 'UY',
                ],
            ],
            'organizer' => ['@id' => 'https://dicas.uy/#dicas'],
        ]], $this->jsonLd($html)['@graph']);
    }

    public function testElSchemaNoSePuedeCerrarConUnTextoDelContenido(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'sitio' => ['descripcion' => 'Hola </script><script>alert(1)</script>']]);

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertSame('Hola </script><script>alert(1)</script>', $this->jsonLd($html)['@graph'][0]['description']);
    }

    public function testLaPortadaConFeriaDerivaLaEtiquetaYLosDatos(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria']);

        $this->assertStringContainsString('Feria Navideña · 20 y 21 de noviembre</p>', $html);
        $this->assertStringContainsString('Creaciones hechas a mano.</h1>', $html);
        $this->assertStringContainsString('Vení a la Feria.</p>', $html);
        $this->assertMatchesRegularExpression('#<strong[^>]*>Vie 20 a sáb 21</strong>de noviembre#', $html);
        $this->assertMatchesRegularExpression('#<strong[^>]*>Yacó 1478</strong>esq. Almería, Malvín#', $html);
        $this->assertMatchesRegularExpression('#<a href="\#feria"[^>]*>Saber más de la feria</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="\#creaciones"[^>]*>Ver creaciones</a>#', $html);
    }

    public function testLaPortadaConFeriaMuestraElFolletoYLaNota(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria', 'feria' => ['nota_a_mano' => '¡hay sorteo! ★']]);
        [, $sinNota] = $this->get('/', ['modo' => 'feria']);

        $this->assertStringContainsString('<img class="folleto" src="/uploads/landing/folleto.webp" alt="Folleto de la Feria" width="1092" height="1440">', $html);
        $this->assertStringContainsString('<p class="nota-a-mano">¡hay sorteo! ★</p>', $html);
        $this->assertStringNotContainsString('nota-a-mano', $sinNota);
        $this->assertStringNotContainsString('polaroid', $html);
        $this->assertStringNotContainsString('La Feria vuelve en noviembre.', $html);
    }

    public function testLaPortadaSinFeria(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        // Sin etiqueta no hay estrellita
        $this->assertStringNotContainsString((new Iconos(__DIR__ . '/../../app/templates/iconos'))->svg('star'), $html);
        $this->assertStringContainsString('Encargá tu pedido.</p>', $html);
        $this->assertMatchesRegularExpression('#<strong[^>]*>Encargos a medida</strong>colores a elección#', $html);
        $this->assertMatchesRegularExpression('#<a href="\#creaciones"[^>]*>Ver creaciones</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="https://wa.me/59898796918\?text=[^"]*"[^>]*>\s*<svg[^>]*>.*?</svg>Comunicate por WhatsApp</a>#s', $html);
        $this->assertSame(3, substr_count($html, '<figure class="polaroid">'));
        $this->assertStringContainsString('<img src="/uploads/landing/ban-acc.webp" alt="" width="632" height="250"><figcaption>Accesorios</figcaption>', $html);
        $this->assertStringNotContainsString('class="folleto"', $html);
    }

    public function testLaEtiquetaSinFeriaSeMuestraSiSeCargo(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'portada_sin_feria' => ['etiqueta' => 'Nuevas flores']]);

        $this->assertStringContainsString('Nuevas flores</p>', $html);
    }

    public function testSinFeriaLaFranjaAvisaQueLaFeriaVuelve(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertMatchesRegularExpression('#<strong[^>]*>La Feria vuelve en noviembre.</strong>#', $html);
        $this->assertStringContainsString('<span>Seguime en Instagram.</span>', $html);
    }

    public function testCreacionesMuestraLasCategoriasYElCierreAInstagram(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'creaciones' => ['categorias' => [
            ['nombre' => 'Accesorios', 'texto' => 'Collares y bolsos.', 'foto' => 'ban-acc'],
            ['nombre' => 'Flores', 'texto' => 'De tela y de papel.', 'foto' => 'ban-flor'],
        ]]]);

        $this->assertMatchesRegularExpression('#<p[^>]*>Dicas y sus productos</p>\s*<h2[^>]*>Un poco de todo, hecho por mí.</h2>\s*<p[^>]*>Cada material abre una posibilidad.</p>#', $html);
        $this->assertSame(2, substr_count($html, '<article'));
        $this->assertMatchesRegularExpression('#<img src="/uploads/landing/ban-flor.webp" alt="Flores" width="632" height="250" loading="lazy"[^>]*>\s*<h3[^>]*>Flores</h3>\s*<p[^>]*>De tela y de papel.</p>#', $html);
        $this->assertMatchesRegularExpression('#<p[^>]*>…y hay mucho más</p>\s*<p[^>]*>Esto es solo una muestra.</p>#', $html);
        $this->assertMatchesRegularExpression('#<a href="https://www.instagram.com/dicas.uy/"[^>]*>\s*<svg.*?</svg>Ver catálogo completo<svg.*?</svg></a>\s*<p[^>]*>en @dicas.uy</p>#s', $html);
    }

    public function testLaSeccionFeriaMuestraHorariosDondeYExtras(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria', 'feria' => ['extras' => [
            ['icono' => 'sparkles', 'titulo' => 'Artesana invitada: @decomar.uy', 'texto' => 'Más propuestas.'],
        ]]]);

        $this->assertMatchesRegularExpression('#<section id="feria"[^>]*>\s*<p[^>]*>Próximo encuentro</p>\s*<h2[^>]*>Feria Navideña 2026</h2>#', $html);
        $this->assertMatchesRegularExpression('#<span[^>]*>20</span>\s*<span[^>]*><strong[^>]*>Viernes</strong>de noviembre</span>\s*<span[^>]*><svg.*?</svg>17 a 20 hs</span>#s', $html);
        $this->assertMatchesRegularExpression('#<span[^>]*>21</span>\s*<span[^>]*><strong[^>]*>Sábado</strong>de noviembre</span>\s*<span[^>]*><svg.*?</svg>11 a 20 hs</span>#s', $html);
        $this->assertMatchesRegularExpression('#</svg>Dónde</p>\s*<p[^>]*>Yacó 1478 esq. Almería</p>\s*<p[^>]*>Malvín, Montevideo</p>#', $html);
        $this->assertMatchesRegularExpression('#<a href="https://www.google.com/maps/search/\?api=1&amp;query=Yac%C3%B3[^"]*"[^>]*target="_blank"[^>]*>\s*<svg.*?</svg>Abrir en Google Maps</a>#s', $html);
        $this->assertMatchesRegularExpression('#<a href="/feria.ics"[^>]* download>\s*<svg.*?</svg>Agendar</a>#s', $html);
        $this->assertStringContainsString('Artesana invitada: <a href="https://www.instagram.com/decomar.uy/" target="_blank" rel="noopener">@decomar.uy</a></strong>Más propuestas.', $html);
    }

    public function testElBotonAgendarBajaElCalendarioDeLaFeria(): void
    {
        [, $html] = $this->get('/', ['modo' => 'feria']);
        $this->assertSame(1, preg_match('#<a href="([^"]*)"[^>]* download>\s*<svg.*?</svg>Agendar</a>#s', $html, $m));

        [$status, $ics, $tipo] = $this->get($m[1]);

        $this->assertSame(200, $status);
        $this->assertSame('text/calendar; charset=utf-8', $tipo);
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
    }

    public function testElCuadroDeContactoCambiaElAntetituloSegunLaFeria(): void
    {
        [, $conFeria] = $this->get('/', ['modo' => 'feria']);
        [, $sinFeria] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertMatchesRegularExpression('#<section id="contacto"[^>]*>\s*<div>\s*<p[^>]*>¿No podés venir a la feria\?</p>\s*<h2[^>]*>Escribime y lo coordinamos.</h2>\s*<p[^>]*>Encargos y colores personalizados: respondo por WhatsApp e Instagram.</p>#', $conFeria);
        $this->assertStringContainsString('¿No pudiste venir a la feria?</p>', $sinFeria);
        $this->assertMatchesRegularExpression('#<a href="https://wa.me/[^"]*"[^>]*>\s*<svg.*?</svg>WhatsApp 098 796918</a>\s*<a href="https://www.instagram.com/dicas.uy/"[^>]*>\s*<svg.*?</svg>@dicas.uy</a>#s', $sinFeria);
    }

    public function testLasSeccionesVanEnOrden(): void
    {
        [, $conFeria] = $this->get('/', ['modo' => 'feria']);
        [, $sinFeria] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertMatchesRegularExpression('#</h1>.*id="creaciones".*id="feria".*id="contacto"#s', $conFeria);
        $this->assertMatchesRegularExpression('#</h1>.*La Feria vuelve en noviembre.*id="creaciones".*id="contacto"#s', $sinFeria);
    }

    private const NEGOCIO = [
        '@type' => 'LocalBusiness',
        '@id' => 'https://dicas.uy/#dicas',
        'name' => 'DICAS',
        'description' => 'Accesorios, flores y más.',
        'url' => 'https://dicas.uy',
        'logo' => 'https://dicas.uy/LogoDicas_blanco.png',
        'image' => 'https://dicas.uy/uploads/landing/ban-flor.jpg',
        'telephone' => '+59898796918',
        'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Montevideo', 'addressCountry' => 'UY'],
        'areaServed' => 'Montevideo',
        'sameAs' => ['https://www.instagram.com/dicas.uy/'],
    ];

    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{int, string, string} estado, cuerpo y Content-Type */
    private function get(string $path, array $cambios = [], bool $admin = false): array
    {
        $documento = DocumentoDePrueba::valido();
        foreach ($cambios as $clave => $valor) {
            $documento[$clave] = is_array($valor) ? [...$documento[$clave], ...$valor] : $valor;
        }
        file_put_contents($this->snapshot, '<?php return ' . var_export($documento, true) . ';');

        $container = new Container();
        $container->set(Twig::class, Vistas::crear(SitioTest::sitio(), base: '', cache: false));
        $container->set(Sitio::class, SitioTest::sitio());
        // La sesión del admin se lee de la cookie: la del test tiene sesión de admin solo si $admin
        $container->set(SesionAdmin::class, new SesionAdmin(fn () => ['admin' => $admin]));
        // Si la landing consultara la base, el test falla
        $container->set(Contenido::class, new Contenido(fn () => throw new \LogicException('La landing consultó la base'), $this->snapshot));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        $request = (new ServerRequestFactory())->createServerRequest('GET', $path);
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        $response = $app->handle($request->withQueryParams($query)->withCookieParams([session_name() => 'sesion-de-prueba']));

        return [$response->getStatusCode(), (string) $response->getBody(), $response->getHeaderLine('Content-Type')];
    }
}
