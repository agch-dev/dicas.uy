<?php

declare(strict_types=1);

namespace Tests;

use App\Catalogo;
use App\Categorias;
use App\CategoriaInvalida;

/** La edición de las Categorías y sus Subcategorías desde el admin. */
final class CategoriasTest extends BaseDeDatosTestCase
{
    private Categorias $categorias;
    private Catalogo $catalogo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->categorias = new Categorias($this->db);
        $this->catalogo = new Catalogo($this->db);
    }

    public function testListaLasCategoriasEnSuOrdenConSusSubcategoriasYCantidades(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas']]);
        $this->crear('ACC-002', 'Bolso oculto', [['accesorios', 'bolsos-y-carteras']], ['estado' => 'oculta']);

        $todas = $this->categorias->todas();

        $this->assertSame(
            ['Accesorios', 'Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            array_column($todas, 'nombre'),
        );
        $accesorios = $todas[0];
        $this->assertSame(1, $accesorios['cantidad'], 'solo las Publicadas');
        $this->assertCount(12, $accesorios['subcategorias']);
        $this->assertSame('Bolsos y carteras', $accesorios['subcategorias'][0]['nombre']);
        $this->assertSame([], $todas[4]['subcategorias']);
    }

    public function testUnaCategoriaTraeTodasSusSubcategoriasConCuantasCreacionesTienen(): void
    {
        $id = $this->id('accesorios');
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas']]);
        $this->crear('ACC-002', 'Corbatero oculto', [['accesorios', 'con-corbatas']], ['estado' => 'oculta']);

        $categoria = $this->categorias->una($id);

        $this->assertSame('accesorios', $categoria['slug']);
        $porSlug = array_column($categoria['subcategorias'], null, 'slug');
        $this->assertSame(2, $porSlug['con-corbatas']['creaciones'], 'también las Ocultas: no se puede borrar');
        $this->assertSame(0, $porSlug['bolsos-y-carteras']['creaciones']);
        $this->assertFalse((bool) $porSlug['cuellos-y-punos']['visible']);
        $this->assertNull($this->categorias->una(9999));
    }

    public function testRenombrarNoCambiaElSlug(): void
    {
        $id = $this->id('accesorios');

        $this->categorias->guardar($id, ['nombre' => 'Accesorios y bijou', 'intro' => 'Hechos a mano.'], $this->subcategoriasDe($id));

        $categoria = $this->categorias->una($id);
        $this->assertSame('Accesorios y bijou', $categoria['nombre']);
        $this->assertSame('accesorios', $categoria['slug']);
        $this->assertSame('Hechos a mano.', $categoria['intro']);
        $this->assertNotNull($this->catalogo->categoria('accesorios'));
    }

    public function testUnaIntroVaciaQuedaEnNull(): void
    {
        $id = $this->id('flores');

        $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => "  \n "], $this->subcategoriasDe($id));

        $this->assertNull($this->categorias->una($id)['intro']);
    }

    public function testElNombreEsObligatorio(): void
    {
        $id = $this->id('flores');

        try {
            $this->categorias->guardar($id, ['nombre' => '  ', 'intro' => ''], $this->subcategoriasDe($id));
            $this->fail('tenía que rechazarlo');
        } catch (CategoriaInvalida $e) {
            $this->assertSame(['nombre' => 'Obligatorio.'], $e->errores);
        }
        $this->assertSame('Flores', $this->categorias->una($id)['nombre']);
    }

    public function testLasSubcategoriasSeRenombranReordenanOcultanYEditanSuIntro(): void
    {
        $id = $this->id('flores');
        [$tela, $papel, $otros, $difusoras] = $this->subcategoriasDe($id);
        $papel['nombre'] = 'Papel y cartón';
        $papel['visible'] = false;
        $tela['intro'] = 'De jean y lino.';

        $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => ''], [$difusoras, $papel, $tela, $otros]);

        $subcategorias = $this->categorias->una($id)['subcategorias'];
        $this->assertSame(['Difusoras', 'Papel y cartón', 'Tela', 'Otros materiales'], array_column($subcategorias, 'nombre'));
        $this->assertSame('papel', $subcategorias[1]['slug'], 'el slug no cambia');
        $this->assertFalse((bool) $subcategorias[1]['visible']);
        $this->assertSame('De jean y lino.', $subcategorias[2]['intro']);
    }

    public function testUnaSubcategoriaNuevaGeneraSuSlugUnicoDentroDeLaCategoria(): void
    {
        $id = $this->id('flores');
        $subcategorias = [
            ...$this->subcategoriasDe($id),
            ['id' => null, 'nombre' => 'Tela', 'intro' => '', 'visible' => true],
            ['id' => null, 'nombre' => 'Ñandutí', 'intro' => 'Bordadas.', 'visible' => false],
        ];

        $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => ''], $subcategorias);

        $nuevas = array_slice($this->categorias->una($id)['subcategorias'], 4);
        $this->assertSame(['tela-2', 'nanduti'], array_column($nuevas, 'slug'));
        $this->assertSame('Bordadas.', $nuevas[1]['intro']);
        $this->assertFalse((bool) $nuevas[1]['visible']);
    }

    public function testSeBorraUnaSubcategoriaSinCreaciones(): void
    {
        $id = $this->id('flores');
        $subcategorias = $this->subcategoriasDe($id);
        $subcategorias[3]['borrar'] = true;

        $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => ''], $subcategorias);

        $this->assertSame(['tela', 'papel', 'otros-materiales'], array_column($this->categorias->una($id)['subcategorias'], 'slug'));
    }

    public function testNoSeBorraUnaSubcategoriaConCreacionesYNoSeGuardaNada(): void
    {
        $id = $this->id('flores');
        $this->crear('FLO-001', 'Difusora oculta', [['flores', 'difusoras']], ['estado' => 'oculta']);
        $subcategorias = $this->subcategoriasDe($id);
        $subcategorias[3]['borrar'] = true;

        try {
            $this->categorias->guardar($id, ['nombre' => 'Flores nuevas', 'intro' => ''], $subcategorias);
            $this->fail('tenía que rechazarlo');
        } catch (CategoriaInvalida $e) {
            $this->assertSame(['subcategorias.3' => 'Tiene Creaciones: no se puede borrar. Ocultala o mové sus Creaciones.'], $e->errores);
        }
        $this->assertSame('Flores', $this->categorias->una($id)['nombre']);
        $this->assertCount(4, $this->categorias->una($id)['subcategorias']);
    }

    public function testSiUnaSubcategoriaRecibeCreacionesAlGuardarNoSeBorraYNoSeGuardaNada(): void
    {
        $id = $this->id('flores');
        $creacion = $this->crear('FLO-001', 'Rosa', [['flores', 'tela']]);
        $difusoras = $this->subcategoriasDe($id)[3]['id'];
        // Como una Importación que clasifica una Creación en Difusoras mientras se guarda
        $this->db->exec("CREATE TRIGGER importacion BEFORE UPDATE ON categorias FOR EACH ROW
            INSERT INTO clasificaciones (creacion_id, categoria_id, subcategoria_id, posicion) VALUES ({$creacion}, {$id}, {$difusoras}, 1)");
        $subcategorias = $this->subcategoriasDe($id);
        $subcategorias[3]['borrar'] = true;

        try {
            $this->categorias->guardar($id, ['nombre' => 'Flores nuevas', 'intro' => ''], $subcategorias);
            $this->fail('tenía que rechazarlo');
        } catch (CategoriaInvalida $e) {
            $this->assertSame(['subcategorias.3' => 'Tiene Creaciones: no se puede borrar. Ocultala o mové sus Creaciones.'], $e->errores);
        }
        $this->assertSame('Flores', $this->categorias->una($id)['nombre']);
        $this->assertCount(4, $this->categorias->una($id)['subcategorias']);
    }

    public function testUnaSubcategoriaNecesitaNombre(): void
    {
        $id = $this->id('flores');
        $subcategorias = $this->subcategoriasDe($id);
        $subcategorias[1]['nombre'] = '';
        $subcategorias[] = ['id' => null, 'nombre' => ' ', 'intro' => '', 'visible' => true];

        try {
            $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => ''], $subcategorias);
            $this->fail('tenía que rechazarlo');
        } catch (CategoriaInvalida $e) {
            $this->assertSame(['subcategorias.1.nombre' => 'Obligatorio.', 'subcategorias.4.nombre' => 'Obligatorio.'], $e->errores);
        }
    }

    public function testUnaSubcategoriaDeOtraCategoriaNoSeToca(): void
    {
        $id = $this->id('flores');
        $ajena = $this->subcategoriasDe($this->id('tematicos'))[0];
        $ajena['nombre'] = 'Robada';

        $this->expectException(CategoriaInvalida::class);
        try {
            $this->categorias->guardar($id, ['nombre' => 'Flores', 'intro' => ''], [...$this->subcategoriasDe($id), $ajena]);
        } finally {
            $this->assertSame('Navidad', $this->subcategoriasDe($this->id('tematicos'))[0]['nombre']);
        }
    }

    public function testCrearUnaCategoriaLaPoneAlFinalConUnSlugQueNoCambia(): void
    {
        $id = $this->categorias->crear(['nombre' => 'Cocina', 'intro' => 'Para la cocina.']);

        $categoria = $this->categorias->una($id);
        $this->assertSame('cocina', $categoria['slug']);
        $this->assertSame('Para la cocina.', $categoria['intro']);
        $this->assertSame('Cocina', array_column($this->categorias->todas(), 'nombre')[8]);
        $this->assertNull($categoria['imagen']);
    }

    public function testElSlugDeUnaCategoriaNuevaEsUnicoYNoEsUnaRutaReservada(): void
    {
        $this->assertSame('flores-2', $this->categorias->una($this->categorias->crear(['nombre' => 'Flores', 'intro' => '']))['slug']);
        $this->assertSame('buscar-2', $this->categorias->una($this->categorias->crear(['nombre' => 'Buscar', 'intro' => '']))['slug']);
        $this->assertSame('producto-2', $this->categorias->una($this->categorias->crear(['nombre' => 'Producto', 'intro' => '']))['slug']);
        $this->assertSame('categoria', $this->categorias->una($this->categorias->crear(['nombre' => '¡!', 'intro' => '']))['slug']);
    }

    public function testCrearSinNombreNoSeHace(): void
    {
        $this->expectException(CategoriaInvalida::class);
        try {
            $this->categorias->crear(['nombre' => '', 'intro' => '']);
        } finally {
            $this->assertCount(8, $this->categorias->todas());
        }
    }

    public function testOrdenarCambiaElOrdenDeLasCategorias(): void
    {
        $ids = array_column($this->categorias->todas(), 'id', 'slug');

        $this->categorias->ordenar([$ids['mesa'], $ids['oportunidades'], $ids['accesorios'], $ids['decoracion'], $ids['flores'], $ids['infantiles'], $ids['objetos-utiles'], $ids['tematicos']]);

        $this->assertSame(
            ['mesa', 'oportunidades', 'accesorios', 'decoracion', 'flores', 'infantiles', 'objetos-utiles', 'tematicos'],
            array_column($this->categorias->todas(), 'slug'),
        );
    }

    public function testOrdenarConIdsQueNoSonLasCategoriasNoHaceNada(): void
    {
        $ids = array_column($this->categorias->todas(), 'id');

        $this->expectException(CategoriaInvalida::class);
        try {
            $this->categorias->ordenar([...array_reverse(array_slice($ids, 1)), 9999]);
        } finally {
            $this->assertSame($ids, array_column($this->categorias->todas(), 'id'));
        }
    }

    public function testGuardarConImagenLaCambiaYDevuelveLaAnterior(): void
    {
        $id = $this->id('mesa');
        $this->categorias->cambiarImagen($id, 'vieja');
        $datos = ['nombre' => 'Mesa', 'intro' => ''];

        $this->assertNull($this->categorias->guardar($id, $datos, []), 'sin imagen en los datos no se toca');
        $this->assertSame('vieja', $this->categorias->una($id)['imagen']);
        $this->assertNull($this->categorias->guardar($id, $datos + ['imagen' => 'vieja'], []), 'la misma no se devuelve');
        $this->assertSame('vieja', $this->categorias->guardar($id, $datos + ['imagen' => 'nueva'], []));
        $this->assertSame('nueva', $this->categorias->guardar($id, $datos + ['imagen' => null], []));
        $this->assertNull($this->categorias->una($id)['imagen']);
    }

    public function testCrearConImagen(): void
    {
        $id = $this->categorias->crear(['nombre' => 'Cocina', 'intro' => '', 'imagen' => 'coc52']);

        $this->assertSame('coc52', $this->categorias->una($id)['imagen']);
    }

    public function testCambiarLaImagenDevuelveLaAnterior(): void
    {
        $id = $this->id('mesa');

        $this->assertNull($this->categorias->cambiarImagen($id, 'aaa111'));
        $this->assertSame('aaa111', $this->categorias->cambiarImagen($id, null));
        $this->assertNull($this->categorias->una($id)['imagen']);
    }

    public function testCambiarLaIntroDeUnaCategoriaNoTocaNadaMas(): void
    {
        $id = $this->id('accesorios');
        $antes = $this->categorias->una($id);

        $this->assertTrue($this->categorias->cambiarIntro($id, null, "  Collares, bolsos y más.\r\n\r\nTodo a mano.  "));

        $despues = $this->categorias->una($id);
        $this->assertSame("Collares, bolsos y más.\n\nTodo a mano.", $despues['intro']);
        $despues['intro'] = $antes['intro'];
        $this->assertSame($antes, $despues, 'solo cambia la intro');
    }

    public function testCambiarLaIntroDeUnaSubcategoriaYQuitarla(): void
    {
        $id = $this->id('accesorios');
        $bolsos = $this->subcategoria($id, 'bolsos-y-carteras');

        $this->assertTrue($this->categorias->cambiarIntro($id, $bolsos, 'De tela y cuero.'));
        $this->assertSame('De tela y cuero.', $this->categorias->lugar($id, $bolsos)['intro']);
        $this->assertNull($this->categorias->una($id)['intro'], 'la de la Categoría no cambia');

        $this->assertTrue($this->categorias->cambiarIntro($id, $bolsos, " \n "));
        $this->assertNull($this->categorias->lugar($id, $bolsos)['intro'], 'vacía es sin intro');
    }

    public function testNoCambiaLaIntroDeLoQueNoExisteNiDeUnaSubcategoriaDeOtraCategoria(): void
    {
        $flores = $this->id('flores');
        $bolsos = $this->subcategoria($this->id('accesorios'), 'bolsos-y-carteras');

        $this->assertFalse($this->categorias->cambiarIntro(9999, null, 'Algo'));
        $this->assertFalse($this->categorias->cambiarIntro($flores, $bolsos, 'Algo'));
        $this->assertNull($this->categorias->lugar($flores, $bolsos));
        $this->assertNull($this->categorias->lugar($this->id('accesorios'), $bolsos)['intro']);
    }

    public function testElLugarDeUnaIntroTraeLaCategoriaYLaSubcategoria(): void
    {
        $id = $this->id('accesorios');
        $bolsos = $this->subcategoria($id, 'bolsos-y-carteras');

        $lugar = $this->categorias->lugar($id, $bolsos);

        $this->assertSame(['Accesorios', 'accesorios'], [$lugar['categoria']['nombre'], $lugar['categoria']['slug']]);
        $this->assertSame(['Bolsos y carteras', 'bolsos-y-carteras'], [$lugar['subcategoria']['nombre'], $lugar['subcategoria']['slug']]);
        $this->assertNull($this->categorias->lugar($id, null)['subcategoria']);
    }

    private function subcategoria(int $categoria, string $slug): int
    {
        return (int) array_column($this->categorias->una($categoria)['subcategorias'], 'id', 'slug')[$slug];
    }

    private function id(string $slug): int
    {
        return (int) array_column($this->categorias->todas(), 'id', 'slug')[$slug];
    }

    /** Las Subcategorías como las manda el formulario, en su orden */
    private function subcategoriasDe(int $id): array
    {
        return array_map(
            fn (array $sub) => ['id' => $sub['id'], 'nombre' => $sub['nombre'], 'intro' => $sub['intro'] ?? '', 'visible' => (bool) $sub['visible']],
            $this->categorias->una($id)['subcategorias'],
        );
    }

    private function crear(string $codigo, string $nombre, array $clasificacion, array $datos = []): int
    {
        return $this->catalogo->crear(
            ['codigo' => $codigo, 'nombre' => $nombre] + $datos + ['estado' => 'publicada'],
            array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion),
        );
    }
}
