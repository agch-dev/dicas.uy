<?php

declare(strict_types=1);

namespace Tests;

use App\Catalogo;
use App\Vistas;
use DI\Container;
use PDO;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;

/** El Catálogo público de punta a punta: el inicio de Categorías y la lista de cada Categoría. */
final class CatalogoPublicoTest extends BaseDeDatosTestCase
{
    private App $app;
    private Catalogo $catalogo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogo = new Catalogo($this->db);

        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Twig::class, Vistas::crear(SitioTest::sitio(), base: '', cache: false));

        AppFactory::setContainer($container);
        $this->app = AppFactory::create();
        $this->app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($this->app);
        $this->app->addErrorMiddleware(false, false, false);
    }

    public function testElInicioMuestraLasCategoriasEnOrdenConSusPiezasPublicadas(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas']]);
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);
        $this->crear('MESA-002', 'Mantel oculto', [['mesa', null]], ['estado' => 'oculta']);

        [$status, $html] = $this->get('/catalogo');

        $this->assertSame(200, $status);
        $this->assertSame(
            ['Accesorios', 'Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            $this->textos($html, '//*[@data-categoria]//*[@data-nombre]'),
        );
        $this->assertSame(
            ['2 piezas', '0 piezas', '0 piezas', '0 piezas', '1 pieza', '0 piezas', '0 piezas', 'Piezas para liberar · 0 piezas'],
            $this->textos($html, '//*[@data-categoria]//*[@data-bajada]'),
        );
        $this->assertSame('/catalogo/accesorios', $this->atributos($html, '//a[@data-categoria]', 'href')[0]);
    }

    public function testUnaCategoriaSinImagenMuestraElPlaceholderConSuNombre(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'a1b2c3' WHERE slug = 'accesorios'");

        [, $html] = $this->get('/catalogo');

        $this->assertSame(['/uploads/categorias/a1b2c3.webp'], $this->atributos($html, '//a[@data-categoria]//img', 'src'));
        $this->assertSame(
            ['Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            $this->textos($html, '//a[@data-categoria]//*[@data-placeholder]'),
        );
    }

    public function testLaListaDeUnaCategoriaTraeSusPublicadasEnElOrdenFijo(): void
    {
        $this->crear('ACC-010', 'Collar viejo', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('TEM-004', 'Moño navideño', [['tematicos', 'navidad'], ['accesorios', 'prendedores']], ['destacada' => true]);
        $this->crear('ACC-011', 'Collar nuevo', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('ACC-012', 'Fajín destacado', [['accesorios', 'fajines-y-cinturones']], ['destacada' => true]);
        $this->crear('ACC-013', 'Collar oculto', [['accesorios', 'collares-gargantillas-y-panuelos']], ['estado' => 'oculta']);

        [$status, $html] = $this->get('/catalogo/accesorios');

        $this->assertSame(200, $status);
        $this->assertSame(['Accesorios'], $this->textos($html, '//h1'));
        $this->assertSame(
            ['Fajín destacado', 'Collar nuevo', 'Collar viejo', 'Moño navideño'],
            $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]'),
        );
        $this->assertSame(['4 piezas'], $this->textos($html, '//*[@data-cantidad]'));
    }

    public function testUnaSecundariaMuestraSuCategoriaPrincipalYUnaPrincipalSuSubcategoria(): void
    {
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        [, $html] = $this->get('/catalogo/accesorios');

        $this->assertSame(
            ['Collares, gargantillas y pañuelos', 'Mesa'],
            $this->textos($html, '//*[@data-tarjeta]//*[@data-clasificacion]'),
        );
    }

    public function testLosChipsDeSubcategoriasEmpiezanPorTodasYNoMuestranLasVacias(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor oculto', [['accesorios', 'prendedores']], ['estado' => 'oculta']);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        [, $html] = $this->get('/catalogo/accesorios');

        $this->assertSame(
            ['Todas 3', 'Bolsos y carteras 2', 'Con corbatas 1', 'Otros 1'],
            $this->textos($html, '//a[@data-subcategoria]'),
        );
        $this->assertSame(['Todas 3'], $this->textos($html, '//a[@data-subcategoria][@aria-current="page"]'));
        $this->assertSame(
            ['/catalogo/accesorios', '/catalogo/accesorios/bolsos-y-carteras', '/catalogo/accesorios/con-corbatas', '/catalogo/accesorios/otros'],
            $this->atributos($html, '//a[@data-subcategoria]', 'href'),
        );
    }

    public function testLosChipsDeCategoriasSonLasOchoConLaActualMarcada(): void
    {
        [, $html] = $this->get('/catalogo/mesa');

        $this->assertCount(8, $this->textos($html, '//a[@data-chip]'));
        $this->assertSame(['Mesa'], $this->textos($html, '//a[@data-chip][@aria-current="page"]'));
    }

    public function testUnaCategoriaSinSubcategoriasNoTieneLaFilaDeSubcategorias(): void
    {
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);

        [, $html] = $this->get('/catalogo/mesa');

        $this->assertSame([], $this->textos($html, '//a[@data-subcategoria]'));
        $this->assertSame(['Servilletero'], $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]'));
    }

    public function testLaListaDeUnaSubcategoriaTraeSoloLasDeEsaSubcategoria(): void
    {
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor', [['accesorios', 'prendedores']]);

        [$status, $html] = $this->get('/catalogo/accesorios/bolsos-y-carteras');

        $this->assertSame(200, $status);
        $this->assertSame(['Bolsos y carteras'], $this->textos($html, '//h1'));
        $this->assertSame(
            ['Bolso de arpillera', 'Cartera de corbatas'],
            $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]'),
        );
        $this->assertSame(['Bolsos y carteras 2'], $this->textos($html, '//a[@data-subcategoria][@aria-current="page"]'));
        $this->assertSame(['2 piezas'], $this->textos($html, '//*[@data-cantidad]'));
    }

    public function testLoQueNoSeMuestraEnLosChipsDa404(): void
    {
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);

        $this->assertSame(404, $this->get('/catalogo/zapatos')[0]);
        $this->assertSame(404, $this->get('/catalogo/accesorios/no-existe')[0]);
        $this->assertSame(404, $this->get('/catalogo/accesorios/prendedores')[0], 'Subcategoría sin Creaciones Publicadas');
        $this->assertSame(404, $this->get('/catalogo/accesorios/cuellos-y-punos')[0], 'Subcategoría no visible');
    }

    public function testElDetalleDeUnaCreacionNoLoCapturaLaListaDeUnaSubcategoria(): void
    {
        $this->app->get('/catalogo/producto/{slug}', function ($request, $response, array $args) {
            $response->getBody()->write("detalle de {$args['slug']}");

            return $response;
        });

        $this->assertSame([200, 'detalle de collar-nandu'], $this->get('/catalogo/producto/collar-nandu'));
    }

    public function testLaIntroSeMuestraSoloSiTieneTexto(): void
    {
        $this->db->exec("UPDATE categorias SET intro = 'Collares, bolsos y más.' WHERE slug = 'accesorios'");
        $this->db->exec("UPDATE categorias SET intro = '  ' WHERE slug = 'flores'");

        $this->assertSame(['Collares, bolsos y más.'], $this->textos($this->get('/catalogo/accesorios')[1], '//*[@data-intro]'));
        $this->assertSame([], $this->textos($this->get('/catalogo/flores')[1], '//*[@data-intro]'));
        $this->assertSame([], $this->textos($this->get('/catalogo/mesa')[1], '//*[@data-intro]'));
    }

    public function testLaTarjetaMuestraLaDisponibilidadSoloSiNoEsDisponibleYAtenuaLaFotoSinStock(): void
    {
        foreach (['disponible' => 'MESA-001', 'por_encargo' => 'MESA-002', 'sin_stock' => 'MESA-003'] as $disponibilidad => $codigo) {
            $id = $this->crear($codigo, "Mantel {$disponibilidad}", [['mesa', null]], ['disponibilidad' => $disponibilidad, 'precio' => '$890']);
            $this->db->prepare("INSERT INTO medios (creacion_id, tipo, archivo, posicion) VALUES (?, 'foto', ?, 1)")
                ->execute([$id, "foto{$id}"]);
        }

        [, $html] = $this->get('/catalogo/mesa');
        $tarjetas = '//*[@data-tarjeta]';

        $this->assertSame(['Mantel sin_stock', 'Mantel por_encargo', 'Mantel disponible'], $this->textos($html, "{$tarjetas}//*[@data-nombre]"));
        $this->assertSame(['Sin stock', 'Por encargo'], $this->textos($html, "{$tarjetas}//*[@data-disponibilidad]"));
        $this->assertSame(['$890', '$890', '$890'], $this->textos($html, "{$tarjetas}//*[@data-precio]"));
        $imagenes = $this->nodos($html, "{$tarjetas}//img");
        $this->assertSame('/uploads/foto3-thumb.webp', $imagenes[0]->getAttribute('src'));
        $this->assertSame(['lazy', 'lazy', 'lazy'], $this->atributos($html, "{$tarjetas}//img", 'loading'));
        $this->assertStringContainsString('opacity-55', $imagenes[0]->getAttribute('class'));
        $this->assertStringNotContainsString('opacity-55', $imagenes[1]->getAttribute('class'));
        $this->assertSame('/catalogo/producto/mantel-sin-stock', $this->atributos($html, '//a[@data-tarjeta]', 'href')[0]);
    }

    /** @param list<array{0: string, 1: ?string}> $clasificacion pares de slugs Categoría, Subcategoría */
    private function crear(string $codigo, string $nombre, array $clasificacion, array $datos = []): int
    {
        return $this->catalogo->crear(
            ['codigo' => $codigo, 'nombre' => $nombre] + $datos + ['estado' => 'publicada'],
            array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion),
        );
    }

    /** @return array{int, string} */
    private function get(string $path): array
    {
        $response = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));

        return [$response->getStatusCode(), (string) $response->getBody()];
    }

    /** @return list<string> el texto de cada nodo, con los espacios colapsados */
    private function textos(string $html, string $xpath): array
    {
        $textos = [];
        foreach ($this->nodos($html, $xpath) as $nodo) {
            $textos[] = trim(preg_replace('/\s+/u', ' ', $nodo->textContent));
        }

        return $textos;
    }

    /** @return list<string> */
    private function atributos(string $html, string $xpath, string $atributo): array
    {
        $valores = [];
        foreach ($this->nodos($html, $xpath) as $nodo) {
            $valores[] = $nodo->getAttribute($atributo);
        }

        return $valores;
    }

    private function nodos(string $html, string $xpath): \DOMNodeList
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return (new \DOMXPath($dom))->query($xpath);
    }
}
