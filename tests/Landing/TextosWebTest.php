<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Categorias;
use App\Landing\CargaInicial;
use App\Landing\Contenido;
use App\Landing\SobreMisCreaciones;
use App\Landing\TextosDelCatalogo;
use App\Landing\TextosWeb;
use Tests\BaseDeDatosTestCase;

/** La carga inicial de la hoja «Textos web»: intros de Categorías y Subcategorías y los textos generales. */
final class TextosWebTest extends BaseDeDatosTestCase
{
    private string $dir;
    private Contenido $contenido;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/textos-web-' . bin2hex(random_bytes(4));
        $this->contenido = new Contenido(fn () => $this->db, "{$this->dir}/var/landing.php");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testElSeedSobreUnaBaseNuevaCompletaLasIntrosYLosTextosGenerales(): void
    {
        $this->guardarContenidoDeLaCargaInicial();

        $informe = $this->cargar(self::seed());

        $this->assertSame([], $informe['no_encontrados']);
        $this->assertSame([], $informe['ya_tenian']);
        $this->assertSame([], $informe['sin_contenido']);
        $this->assertStringStartsWith('En DICAS creamos accesorios', $this->introDeCategoria('Accesorios'));
        $this->assertStringStartsWith('En esta sección vas a encontrar', $this->introDeCategoria('Oportunidades'));
        // WEB-009 es una nota interna: Flores queda sin intro hasta que la escriba la artesana
        $this->assertNull($this->introDeCategoria('Flores'));
        $this->assertStringStartsWith('Una forma de crear', $this->contenido->sobre()['texto']);
        $this->assertSame([[
            'pregunta' => '¿Cómo compro una creación?',
            'respuesta' => "Los precios son en pesos uruguayos.\nNo se realizan envíos al exterior del Uruguay.",
        ]], $this->contenido->preguntas());
    }

    public function testElSeedCargaWeb012YWeb013AlReves(): void
    {
        $this->cargar(self::seed());

        $this->assertStringStartsWith('Algunos de nuestros prendedores', $this->introDeSubcategoria('Accesorios', 'Prendedores'));
        $this->assertStringStartsWith('Entre nuestros collares', $this->introDeSubcategoria('Accesorios', 'Collares, gargantillas y pañuelos'));
    }

    public function testElSeedNoTraeLasNotasInternas(): void
    {
        $this->cargar(self::seed());

        $this->assertStringNotContainsString('Tema de disponibilidad', $this->introDeCategoria('Accesorios'));
        $this->assertSame('Todos los portavelas vienen con una vela incluida.', $this->introDeSubcategoria('Decoración', 'Cemento'));
        $this->assertSame('Todos los portavelas vienen con una vela incluida.', $this->introDeSubcategoria('Decoración', 'Otros materiales'));
    }

    public function testCorrerloDosVecesNoCambiaNada(): void
    {
        $this->guardarContenidoDeLaCargaInicial();
        $this->cargar(self::seed());
        $intros = $this->intros();
        $documento = $this->contenido->documento();

        $informe = $this->cargar(self::seed());

        $this->assertSame($intros, $this->intros());
        $this->assertSame($documento, $this->contenido->documento());
        $this->assertSame([], $informe['cargados']);
        $this->assertCount(count(self::seed()['intros']) + 2, $informe['ya_tenian']);
    }

    public function testCargaLasIntrosDeCategoriasYSubcategoriasPorNombre(): void
    {
        $this->cargar(['intros' => [
            ['categoria' => 'Accesorios', 'subcategoria' => null, 'intro' => 'Accesorios con historia.'],
            ['categoria' => 'Flores', 'subcategoria' => 'Otros materiales', 'intro' => 'Flores de otros materiales.'],
        ]]);

        $this->assertSame('Accesorios con historia.', $this->introDeCategoria('Accesorios'));
        $this->assertSame('Flores de otros materiales.', $this->introDeSubcategoria('Flores', 'Otros materiales'));
        $this->assertNull($this->introDeSubcategoria('Decoración', 'Otros materiales'));
    }

    public function testNoPisaLasIntrosEditadasEnElAdminYLasInforma(): void
    {
        $this->editarEnElAdmin('Accesorios', 'Escrita en el admin.', ['Prendedores' => 'Prendedores del admin.']);

        $informe = $this->cargar(['intros' => [
            ['categoria' => 'Accesorios', 'subcategoria' => null, 'intro' => 'De la planilla.'],
            ['categoria' => 'Accesorios', 'subcategoria' => 'Prendedores', 'intro' => 'De la planilla.'],
            ['categoria' => 'Accesorios', 'subcategoria' => 'Caravanas', 'intro' => 'Caravanas de la planilla.'],
        ]]);

        $this->assertSame('Escrita en el admin.', $this->introDeCategoria('Accesorios'));
        $this->assertSame('Prendedores del admin.', $this->introDeSubcategoria('Accesorios', 'Prendedores'));
        $this->assertSame('Caravanas de la planilla.', $this->introDeSubcategoria('Accesorios', 'Caravanas'));
        $this->assertSame(['Accesorios › Caravanas'], $informe['cargados']);
        $this->assertSame(['Accesorios', 'Accesorios › Prendedores'], $informe['ya_tenian']);
    }

    public function testAvisaLosNombresQueNoEncuentra(): void
    {
        $informe = $this->cargar(['intros' => [
            ['categoria' => 'Bijou', 'subcategoria' => null, 'intro' => 'No existe.'],
            ['categoria' => 'Decoración', 'subcategoria' => 'Papel', 'intro' => 'Papel está en Flores.'],
        ]]);

        $this->assertSame(['Bijou', 'Decoración › Papel'], $informe['no_encontrados']);
        $this->assertSame([], $informe['cargados']);
        $this->assertNull($this->introDeSubcategoria('Flores', 'Papel'));
    }

    public function testCompletaLosTextosGeneralesSinPisarElRestoDelDocumento(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre'] = ['antetitulo' => 'del taller', 'titulo' => 'Mis piezas', 'texto' => ''];
        $documento['preguntas'] = [];
        $this->contenido->guardar($documento, vacios: CargaInicial::VACIOS);

        $informe = $this->cargar(['generales' => ['sobre' => 'Hecho a mano.', 'como_comprar' => 'Precios en pesos.']]);

        $esperado = $documento;
        $esperado['sobre']['texto'] = 'Hecho a mano.';
        $esperado['preguntas'] = [['pregunta' => '¿Cómo compro una creación?', 'respuesta' => 'Precios en pesos.']];
        // Lo guardado, sin los datos que el snapshot toma de las Categorías; y publicado
        $this->assertSame($esperado, $this->contenido->deLaBase());
        $this->assertSame('Hecho a mano.', $this->contenido->documento()['sobre']['texto']);
        $this->assertSame(['Sobre mis creaciones', 'Cómo comprar'], $informe['cargados']);
    }

    public function testUnDocumentoDeAntesDeEsasSeccionesQuedaConLosValoresPorDefectoYLosTextosGenerales(): void
    {
        // El contenido se cargó antes de que existieran `sobre`, `preguntas` y `catalogo`
        $viejo = DocumentoDePrueba::valido();
        unset($viejo['sobre'], $viejo['preguntas'], $viejo['catalogo']);
        $this->db->prepare('INSERT INTO landing_contenido (id, documento) VALUES (1, ?)')->execute([json_encode($viejo)]);

        $this->cargar(['generales' => ['sobre' => 'Hecho a mano.', 'como_comprar' => 'Precios en pesos.']]);

        $documento = $this->contenido->documento();
        $this->assertEquals(['texto' => 'Hecho a mano.'] + SobreMisCreaciones::POR_DEFECTO, $documento['sobre']);
        $this->assertSame(['Precios en pesos.'], array_column($documento['preguntas'], 'respuesta'));
        $this->assertSame(TextosDelCatalogo::POR_DEFECTO, $documento['catalogo']);
    }

    public function testNoPisaElTextoDeSobreMisCreacionesEditadoEnElAdmin(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['preguntas'] = [];
        $this->contenido->guardar($documento);

        $informe = $this->cargar(['generales' => ['sobre' => 'De la planilla.', 'como_comprar' => 'Precios en pesos.']]);

        $this->assertSame($documento['sobre'], $this->contenido->sobre());
        $this->assertSame(['Precios en pesos.'], array_column($this->contenido->preguntas(), 'respuesta'));
        $this->assertSame(['Cómo comprar'], $informe['cargados']);
        $this->assertSame(['Sobre mis creaciones'], $informe['ya_tenian']);
    }

    public function testConAlgunaPreguntaFrecuenteCargadaNoAgregaComoComprar(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre']['texto'] = '';
        $documento['preguntas'] = [['pregunta' => '¿Hacen envíos?', 'respuesta' => 'A todo el país.']];
        $this->contenido->guardar($documento, vacios: CargaInicial::VACIOS);

        $informe = $this->cargar(['generales' => ['sobre' => 'De la planilla.', 'como_comprar' => 'Precios en pesos.']]);

        $this->assertSame($documento['preguntas'], $this->contenido->preguntas());
        $this->assertSame(['Sobre mis creaciones'], $informe['cargados']);
        $this->assertSame(['Cómo comprar'], $informe['ya_tenian']);
    }

    public function testSinContenidoDeLaLandingCargaLasIntrosYDejaPendientesLosTextosGenerales(): void
    {
        $informe = $this->cargar([
            'generales' => ['sobre' => 'Hecho a mano.', 'como_comprar' => 'Precios en pesos.'],
            'intros' => [['categoria' => 'Mesa', 'subcategoria' => null, 'intro' => 'Para la mesa.']],
        ]);

        $this->assertSame('Para la mesa.', $this->introDeCategoria('Mesa'));
        $this->assertSame(['Mesa'], $informe['cargados']);
        $this->assertSame(['Sobre mis creaciones', 'Cómo comprar'], $informe['sin_contenido']);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM landing_contenido')->fetchColumn());
    }

    private static function seed(): array
    {
        return require dirname(__DIR__, 2) . '/app/seeds/textos_web.php';
    }

    /** Como queda el documento después de cargar-contenido-landing.php: sin el texto de «Sobre mis creaciones» ni preguntas */
    private function guardarContenidoDeLaCargaInicial(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre']['texto'] = '';
        $documento['preguntas'] = [];
        $this->contenido->guardar($documento, vacios: CargaInicial::VACIOS);
    }

    private function cargar(array $textos): array
    {
        return (new TextosWeb($this->db, $this->contenido))->cargar($textos + ['generales' => [], 'intros' => []]);
    }

    /** @param array<string, string> $subcategorias intro por nombre de Subcategoría */
    private function editarEnElAdmin(string $nombre, string $intro, array $subcategorias): void
    {
        $categorias = new Categorias($this->db);
        $id = (int) $this->db->query('SELECT id FROM categorias WHERE nombre = ' . $this->db->quote($nombre))->fetchColumn();
        $categorias->guardar($id, ['nombre' => $nombre, 'intro' => $intro], array_map(fn (array $sub) => [
            'id' => (int) $sub['id'],
            'nombre' => $sub['nombre'],
            'intro' => $subcategorias[$sub['nombre']] ?? $sub['intro'],
            'visible' => (bool) $sub['visible'],
        ], $categorias->una($id)['subcategorias']));
    }

    /** Las intros como las ve el admin, por nombre: «Accesorios» y «Accesorios › Bolsos y carteras» */
    private function intros(): array
    {
        $intros = [];
        foreach ((new Categorias($this->db))->todas() as $categoria) {
            $intros[$categoria['nombre']] = $categoria['intro'];
            foreach ($categoria['subcategorias'] as $sub) {
                $intros["{$categoria['nombre']} › {$sub['nombre']}"] = $sub['intro'];
            }
        }

        return $intros;
    }

    private function introDeCategoria(string $nombre): ?string
    {
        return $this->intros()[$nombre];
    }

    private function introDeSubcategoria(string $categoria, string $nombre): ?string
    {
        return $this->intros()["{$categoria} › {$nombre}"];
    }
}
