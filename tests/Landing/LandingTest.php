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

    public function testSinFeriaElAvisoDiceQueLaFeriaVuelve(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertMatchesRegularExpression('#<strong[^>]*>La Feria vuelve en noviembre.</strong>#', $html);
        $this->assertMatchesRegularExpression('#<span>Seguime en Instagram.</span>\s*<a href="https://www.instagram.com/dicas.uy/"[^>]*>@dicas.uy</a>#', $html);
    }

    public function testCadaTarjetaDeCreacionesEsUnLinkASuCategoriaConSuCantidad(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'creaciones' => ['categorias' => [
            self::tarjeta('accesorios', 'Accesorios', 'Collares y bolsos.', 'acc52', 38),
            self::tarjeta('flores', 'Flores', 'De tela y de papel.', null, 0),
            self::tarjeta('mesa', 'Mesa', 'Individuales.', null, 1),
        ]]]);
        $seccion = $this->seccionCreaciones($html);

        $this->assertMatchesRegularExpression('#<p[^>]*>Dicas y sus productos</p>\s*<h2[^>]*>Un poco de todo, hecho por mí.</h2>\s*<p[^>]*>Cada material abre una posibilidad.</p>#', $seccion);
        $this->assertSame(3, substr_count($seccion, '<article'));
        $this->assertMatchesRegularExpression('#<a href="/catalogo/accesorios"[^>]*>\s*<img src="/uploads/categorias/acc52.webp" srcset="/uploads/categorias/acc52-chica.webp 800w, /uploads/categorias/acc52.webp 1600w" sizes="[^"]+" alt="" width="1600" height="640" loading="lazy"[^>]*>\s*<h3[^>]*>Accesorios</h3>\s*<p[^>]*>Collares y bolsos.</p>\s*<span[^>]*text-acento[^>]*>Ver en el Catálogo · 38 piezas<svg.*?</svg></span>\s*</a>#s', $seccion);
        // Sin imagen, el placeholder de arpillera con el nombre, como en /catalogo; con 0 piezas, sin la cantidad
        $this->assertMatchesRegularExpression('#<a href="/catalogo/flores"[^>]*>\s*<span class="fondo-placeholder[^"]*">\s*<span data-placeholder[^>]*>Flores</span>\s*</span>\s*<h3[^>]*>Flores</h3>.*?>Ver en el Catálogo<svg.*?</svg></span>\s*</a>#s', $seccion);
        $this->assertStringContainsString('>Ver en el Catálogo · 1 pieza<svg', $seccion);
    }

    public function testUnaTarjetaSinMigrarSeVeComoAntesDe40(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'creaciones' => ['categorias' => [
            self::tarjeta('flores', 'Flores', 'De tela.', null, 3),
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => 'ban-cem'],
        ]]]);
        $seccion = $this->seccionCreaciones($html);

        $this->assertSame(2, substr_count($seccion, '<article'));
        $this->assertSame(1, substr_count($seccion, '<a href="/catalogo/'));
        $this->assertMatchesRegularExpression('#<article>\s*<img src="/uploads/landing/ban-cem.webp" alt="Cemento"[^>]*>\s*<h3[^>]*>Cemento</h3>\s*<p[^>]*>Portavelas.</p>\s*</article>#', $seccion);
    }

    public function testElCierreDeCreacionesLlevaAlCatalogoYNoAInstagram(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria']);
        $seccion = $this->seccionCreaciones($html);

        $this->assertMatchesRegularExpression('#<p[^>]*>…y hay mucho más</p>\s*<p[^>]*>Esto es solo una muestra.</p>#', $seccion);
        $this->assertMatchesRegularExpression('#<a href="/catalogo"[^>]*>\s*<svg.*?</svg>Ver catálogo completo<svg.*?</svg></a>#s', $seccion);
        $this->assertStringNotContainsString('instagram', $seccion);
        $this->assertStringNotContainsString('@dicas.uy', $seccion);
    }

    public function testElMenuLinkeaAlCatalogoYALasSeccionesDeLaLanding(): void
    {
        [, $conFeria] = $this->get('/', ['modo' => 'feria']);
        [, $sinFeria] = $this->get('/', ['modo' => 'sin feria']);

        // Computadora y celular
        $this->assertSame($this->links(['/catalogo' => 'Catálogo', '/#sobre' => 'Sobre mis creaciones', '/#feria' => 'Feria 2026', '/#contacto' => 'Contacto', '/#preguntas' => 'Preguntas frecuentes']), $this->menu($conFeria));
        $this->assertSame($this->links(['/catalogo' => 'Catálogo', '/#sobre' => 'Sobre mis creaciones', '/#contacto' => 'Contacto', '/#preguntas' => 'Preguntas frecuentes']), $this->menu($sinFeria));
        $this->assertStringNotContainsString('/#creaciones', $conFeria);
    }

    public function testElMenuNoLinkeaASeccionesQueNoSeMuestran(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'sobre' => ['texto' => " \n "], 'preguntas' => []]);

        $this->assertSame($this->links(['/catalogo' => 'Catálogo', '/#contacto' => 'Contacto']), $this->menu($html));
    }

    public function testElMenuNombraSobreMisCreacionesConSuTitulo(): void
    {
        [, $html] = $this->get('/', ['modo' => 'sin feria', 'sobre' => ['titulo' => 'Hecho por mí']]);

        $this->assertContains('/#sobre Hecho por mí', $this->menu($html));
    }

    public function testSobreMisCreaciones(): void
    {
        [, $html] = $this->get('/', ['sobre' => ['titulo' => 'Hecho por mí', 'texto' => "Una por una.\nEn Malvín.\n\n<b>Ninguna</b> es igual."]]);

        $this->assertMatchesRegularExpression('#<section id="sobre"[^>]*>\s*<div>\s*<p[^>]*>de mi taller a tus manos</p>\s*<h2[^>]*>Hecho por mí</h2>#', $html);
        $this->assertMatchesRegularExpression('#<p>Una por una.<br />\s*En Malvín.</p><p>&lt;b&gt;Ninguna&lt;/b&gt; es igual.</p>#', $html);
    }

    public function testSinTextoNoHaySobreMisCreaciones(): void
    {
        [, $html] = $this->get('/', ['sobre' => ['texto' => " \n "]]);

        $this->assertStringNotContainsString('id="sobre"', $html);
        $this->assertStringContainsString('id="creaciones"', $html);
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

    public function testLosTextosDelSitioSalenDelContenido(): void
    {
        [, $html] = $this->get('/', [
            'sitio' => ['titulo' => 'DICAS & <flores>'],
            'creaciones' => ['antetitulo' => 'lo que hago', 'titulo' => 'De todo & más.'],
            'cuadro_contacto' => ['titulo' => 'Hablemos.', 'texto' => 'Te respondo <b>hoy</b>.'],
            'encabezado_preguntas' => ['antetitulo' => '¿algo más?'],
            'pie' => ['titulo' => 'Hecho en casa.', 'lema' => 'Una por una'],
        ]);

        $this->assertStringContainsString('<title>DICAS &amp; &lt;flores&gt;</title>', $html);
        $this->assertStringContainsString('<meta property="og:title" content="DICAS &amp; &lt;flores&gt;">', $html);
        $this->assertMatchesRegularExpression('#<p[^>]*>lo que hago</p>\s*<h2[^>]*>De todo &amp; más.</h2>#', $this->seccionCreaciones($html));
        $this->assertMatchesRegularExpression('#<h2[^>]*>Hablemos.</h2>\s*<p[^>]*>Te respondo &lt;b&gt;hoy&lt;/b&gt;.</p>#', $html);
        $this->assertMatchesRegularExpression('#<p[^>]*>¿algo más\?</p>\s*<h2[^>]*>Preguntas frecuentes</h2>#', $html);
        $this->assertMatchesRegularExpression('#<footer.*<strong[^>]*>Hecho en casa.</strong>Montevideo, Uruguay.* DICAS · Una por una</p>#s', $html);
    }

    public function testUnSnapshotDeAntesDeLosTextosDelSitioSeVeIgual(): void
    {
        [$status, $html] = $this->get('/', documento: DocumentoDePrueba::sinTextosDelSitio());
        [, $completo] = $this->get('/');

        $this->assertSame(200, $status);
        $this->assertSame($completo, $html);
    }

    public function testLasSeccionesVanEnOrden(): void
    {
        [, $conFeria] = $this->get('/', ['modo' => 'feria']);
        [, $sinFeria] = $this->get('/', ['modo' => 'sin feria']);

        $this->assertMatchesRegularExpression('#</h1>.*id="sobre".*id="creaciones".*id="feria".*id="contacto".*id="preguntas"#s', $conFeria);
        $this->assertMatchesRegularExpression('#</h1>.*id="sobre".*id="creaciones".*La Feria vuelve en noviembre.*id="contacto".*id="preguntas"#s', $sinFeria);
    }

    public function testLasPreguntasFrecuentesVanEnOrdenConLaPrimeraAbierta(): void
    {
        [, $html] = $this->get('/', ['preguntas' => [
            ['pregunta' => '¿Cómo compro una creación?', 'respuesta' => "Consultá por WhatsApp.\n\nCoordinamos el pago."],
            ['pregunta' => '¿Hacen <b>envíos</b>?', 'respuesta' => 'A todo el país.'],
        ]]);

        preg_match_all('#<details[^>]*?( open)?>.*?<h3[^>]*>(.*?)</h3>.*?</summary>\s*<div[^>]*>\s*(.*?)\s*</div>#s', $html, $m);
        $this->assertSame([' open', ''], $m[1]);
        $this->assertSame(['¿Cómo compro una creación?', '¿Hacen &lt;b&gt;envíos&lt;/b&gt;?'], $m[2]);
        $this->assertSame(['<p>Consultá por WhatsApp.</p><p>Coordinamos el pago.</p>', '<p>A todo el país.</p>'], $m[3]);
    }

    public function testSinPreguntasNoHaySeccion(): void
    {
        [, $html] = $this->get('/', ['preguntas' => []]);

        $this->assertStringContainsString('id="contacto"', $html);
        $this->assertStringNotContainsString('Preguntas frecuentes', $html);
    }

    public function testSinFeriaConLaFeriaSinCompletarLaLandingSeVeSinFeria(): void
    {
        [$status, $html] = $this->get('/', self::feriaVacia());

        $this->assertSame(200, $status);
        $this->assertStringNotContainsString('id="feria"', $html);
        $this->assertStringContainsString('La Feria vuelve en noviembre.', $html);
        $this->assertSame(['@context' => 'https://schema.org', '@graph' => [self::NEGOCIO]], $this->jsonLd($html));
        $this->assertSame($this->links(['/catalogo' => 'Catálogo', '/#sobre' => 'Sobre mis creaciones', '/#contacto' => 'Contacto', '/#preguntas' => 'Preguntas frecuentes']), $this->menu($html));
    }

    public function testLaVistaPreviaConFeriaSinLaFeriaCompletaAvisaYMuestraLaLandingSinFeria(): void
    {
        [$status, $html] = $this->get('/?modo=feria', self::feriaVacia(), admin: true);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('La Feria no está completa: la vista previa se muestra sin Feria.', $html);
        $this->assertStringNotContainsString('id="feria"', $html);
        $this->assertSame(['@context' => 'https://schema.org', '@graph' => [self::NEGOCIO]], $this->jsonLd($html));
    }

    public function testLaVistaPreviaConFeriaCompletaNoAvisa(): void
    {
        [, $html] = $this->get('/?modo=feria', ['modo' => 'sin feria'], admin: true);

        $this->assertStringNotContainsString('La Feria no está completa', $html);
    }

    public function testFueraDeLaVistaPreviaLaFeriaNoSeRevisa(): void
    {
        // Un documento guardado con Feria siempre la tiene completa; aunque no lo estuviera, al público se le muestra
        $incompleta = ['modo' => 'feria', 'portada_feria' => ['bajada' => '']];

        [, $publico] = $this->get('/', $incompleta);
        [, $admin] = $this->get('/', $incompleta, admin: true);

        $this->assertStringContainsString('id="feria"', $publico);
        $this->assertStringContainsString('id="feria"', $admin);
        $this->assertStringNotContainsString('La Feria no está completa', $admin);
    }

    /** Los cambios al documento para dejar la Feria sin completar, con el modo `sin feria` */
    private static function feriaVacia(): array
    {
        $documento = DocumentoDePrueba::conFeriaVacia();

        return ['modo' => 'sin feria', 'feria' => $documento['feria'], 'portada_feria' => $documento['portada_feria']];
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

    /** Una tarjeta de Creaciones tal como queda en el snapshot (ver Contenido) */
    private static function tarjeta(string $slug, string $nombre, string $texto, ?string $imagen, int $cantidad): array
    {
        return ['categoria' => $slug, 'texto' => $texto, 'nombre' => $nombre, 'slug' => $slug, 'imagen' => $imagen, 'cantidad' => $cantidad];
    }

    private function seccionCreaciones(string $html): string
    {
        $this->assertSame(1, preg_match('#<section id="creaciones".*?</section>#s', $html, $m));

        return $m[0];
    }

    /** @return list<string> "href texto" de los links de las dos barras del menú (computadora y celular) */
    private function menu(string $html): array
    {
        preg_match_all('#<nav[^>]*aria-label="Secciones"[^>]*>(.*?)</nav>#s', $html, $navs);
        $links = [];
        foreach ($navs[1] as $nav) {
            preg_match_all('#<a href="([^"]*)"[^>]*>([^<]*)</a>#', $nav, $m, PREG_SET_ORDER);
            foreach ($m as [, $href, $texto]) {
                $links[] = "{$href} {$texto}";
            }
        }

        return $links;
    }

    /** @return list<string> los links esperados, una vez por barra */
    private function links(array $links): array
    {
        $una = array_map(fn ($href, $texto) => "{$href} {$texto}", array_keys($links), $links);

        return [...$una, ...$una];
    }

    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param ?array $documento el del snapshot, antes de los $cambios; por defecto, el válido
     * @return array{int, string, string} estado, cuerpo y Content-Type
     */
    private function get(string $path, array $cambios = [], bool $admin = false, ?array $documento = null): array
    {
        $documento ??= DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = [self::tarjeta('accesorios', 'Accesorios', 'Collares y bolsos.', null, 0)];
        foreach ($cambios as $clave => $valor) {
            $documento[$clave] = is_array($valor) && !array_is_list($valor) ? [...$documento[$clave], ...$valor] : $valor;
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
