<?php

declare(strict_types=1);

namespace Tests;

use App\Catalogo;

final class CatalogoTest extends BaseDeDatosTestCase
{
    private Catalogo $catalogo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogo = new Catalogo($this->db);
    }

    public function testLasMigracionesSobreUnaBaseVaciaDejanLasOchoCategoriasEnOrden(): void
    {
        $this->assertSame(
            ['Accesorios', 'Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            array_column($this->catalogo->categorias(), 'nombre'),
        );
    }

    public function testEncuentraElArchivoDeCadaMedioPorElHashDeSuOriginal(): void
    {
        $id = $this->catalogo->crear(['codigo' => 'ACC-001', 'nombre' => 'Collar'], [['categoria' => 'accesorios']]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'collar-1', 'hash' => str_repeat('a', 64)],
            ['tipo' => 'foto', 'archivo' => 'collar-2', 'hash' => null],
        ]);

        $this->assertSame(
            [str_repeat('a', 64) => 'collar-1'],
            $this->catalogo->archivosDeMedios([str_repeat('a', 64), str_repeat('b', 64)]),
        );
        $this->assertSame([], $this->catalogo->archivosDeMedios([]));
    }

    public function testLaEstructuraTieneTodasLasCategoriasConTodasSusSubcategoriasEnOrden(): void
    {
        $estructura = array_column($this->catalogo->estructura(), null, 'slug');

        $this->assertCount(8, $estructura);
        $this->assertSame('Accesorios', $estructura['accesorios']['nombre']);
        $this->assertSame(
            ['bolsos-y-carteras', 'fajines-y-cinturones', 'con-corbatas', 'collares-gargantillas-y-panuelos', 'prendedores',
                'cuellos-y-punos', 'brazaletes-y-pulseras', 'caravanas', 'para-la-cabeza', 'sujetalentes', 'mascotas', 'otros'],
            array_column($estructura['accesorios']['subcategorias'], 'slug'),
        );
        $this->assertSame(['nombre' => 'Cuellos y puños', 'slug' => 'cuellos-y-punos'], $estructura['accesorios']['subcategorias'][5]);
        $this->assertSame([], $estructura['mesa']['subcategorias']);
    }

    public function testCadaCategoriaCuentaSusCreacionesPublicadasUnaSolaVez(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('MESA-006', 'Servilleteros', [['mesa', null], ['oportunidades', null]]);
        $this->crear('OPO-030', 'Portavelas oculto', [['oportunidades', null]], ['estado' => 'oculta']);

        $cantidades = array_column($this->catalogo->categorias(), 'cantidad', 'slug');

        $this->assertSame(1, $cantidades['accesorios']);
        $this->assertSame(1, $cantidades['mesa']);
        $this->assertSame(1, $cantidades['oportunidades']);
        $this->assertSame(0, $cantidades['flores']);
    }

    public function testElTotalCuentaTodasLasCreacionesTambienLasOcultas(): void
    {
        $this->assertSame(0, $this->catalogo->total());

        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('OPO-030', 'Portavelas oculto', [['oportunidades', null]], ['estado' => 'oculta']);

        $this->assertSame(2, $this->catalogo->total());
    }

    public function testUnaCategoriaSinImagenNoTieneImagen(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'a1b2c3' WHERE slug = 'flores'");

        $imagenes = array_column($this->catalogo->categorias(), 'imagen', 'slug');

        $this->assertSame('a1b2c3', $imagenes['flores']);
        $this->assertNull($imagenes['mesa']);
    }

    public function testUnaCategoriaMuestraSoloSusSubcategoriasConCreacionesPublicadas(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor flor', [['accesorios', 'prendedores']], ['estado' => 'oculta']);

        $accesorios = $this->catalogo->categoria('accesorios');

        $this->assertSame('Accesorios', $accesorios['nombre']);
        $this->assertSame(
            ['Bolsos y carteras' => 2, 'Con corbatas' => 1],
            array_column($accesorios['subcategorias'], 'cantidad', 'nombre'),
        );
    }

    public function testUnaSubcategoriaNoVisibleNoApareceAunqueTengaCreaciones(): void
    {
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);

        $this->assertSame([], $this->catalogo->categoria('accesorios')['subcategorias']);
    }

    public function testUnaCreacionDeUnaSubcategoriaOcultaSigueEnLaCategoriaConLaCategoriaComoClasificacion(): void
    {
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);

        $lista = $this->catalogo->creaciones('accesorios');

        $this->assertSame(['ACC-040'], array_column($lista, 'codigo'));
        $this->assertSame(['Accesorios', null], [$lista[0]['categoria_principal'], $lista[0]['subcategoria_principal']]);
    }

    public function testLaPortadaDeUnaSubcategoriaEsLaDeLaPrimeraDeSuListaConFoto(): void
    {
        $destacada = $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']], ['destacada' => true]);
        $this->medio($destacada, 'foto', 'cartera2', 2);
        $this->medio($destacada, 'foto', 'cartera1', 1);
        $nueva = $this->crear('ACC-002', 'Bolso', [['accesorios', 'bolsos-y-carteras']]);
        $this->medio($nueva, 'foto', 'bolso', 1);
        $this->crear('ACC-003', 'Bolso sin foto', [['accesorios', 'bolsos-y-carteras']], ['destacada' => true]);
        $oculta = $this->crear('ACC-004', 'Fajín oculto', [['accesorios', 'fajines-y-cinturones']], ['estado' => 'oculta']);
        $this->medio($oculta, 'foto', 'oculta', 1);
        $soloReel = $this->crear('ACC-005', 'Fajín', [['accesorios', 'fajines-y-cinturones']]);
        $this->medio($soloReel, 'reel', 'reel', 1);

        $this->assertSame(
            ['bolsos-y-carteras' => 'cartera1', 'fajines-y-cinturones' => null],
            array_column($this->catalogo->categoria('accesorios')['subcategorias'], 'portada', 'slug'),
        );
    }

    public function testOportunidadesVaSiempreUltimaAunqueSeReordene(): void
    {
        $this->db->exec("UPDATE categorias SET orden = 0 WHERE slug = 'oportunidades'");
        $this->db->exec("UPDATE categorias SET orden = 9 WHERE slug = 'accesorios'");

        $this->assertSame(
            ['decoracion', 'flores', 'infantiles', 'mesa', 'objetos-utiles', 'tematicos', 'accesorios', 'oportunidades'],
            array_column($this->catalogo->categorias(), 'slug'),
        );
    }

    public function testUnaCategoriaQueNoExisteEsNull(): void
    {
        $this->assertNull($this->catalogo->categoria('zapatos'));
    }

    public function testLaListaDeUnaCategoriaVaEnElOrdenFijo(): void
    {
        $this->crear('ACC-010', 'Collar viejo', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('OPO-004', 'Moño navideño', [['tematicos', 'navidad'], ['accesorios', 'prendedores']], ['destacada' => true]);
        $this->crear('ACC-011', 'Collar nuevo', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('ACC-012', 'Fajín destacado', [['accesorios', 'fajines-y-cinturones']], ['destacada' => true]);
        $this->crear('ACC-013', 'Collar oculto', [['accesorios', 'collares-gargantillas-y-panuelos']], ['estado' => 'oculta']);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        $this->assertSame(
            ['ACC-012', 'ACC-011', 'ACC-010', 'MESA-001', 'OPO-004'],
            array_column($this->catalogo->creaciones('accesorios'), 'codigo'),
        );
    }

    public function testCadaCreacionDeLaListaTraeSuClasificacionPrincipal(): void
    {
        $this->crear('OPO-004', 'Moño navideño', [['tematicos', 'navidad'], ['accesorios', 'prendedores']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        $lista = array_column($this->catalogo->creaciones('accesorios'), null, 'codigo');

        $this->assertSame(['Temáticos', 'Navidad'], [$lista['OPO-004']['categoria_principal'], $lista['OPO-004']['subcategoria_principal']]);
        $this->assertSame(['Mesa', null], [$lista['MESA-001']['categoria_principal'], $lista['MESA-001']['subcategoria_principal']]);
    }

    public function testLaListaDeUnaSubcategoriaSoloTraeLasDeEsaSubcategoria(): void
    {
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor', [['accesorios', 'prendedores']]);

        $this->assertSame(
            ['ACC-002', 'ACC-001'],
            array_column($this->catalogo->creaciones('accesorios', 'bolsos-y-carteras'), 'codigo'),
        );
    }

    public function testLaPortadaEsLaFotoDeMenorPosicionYNuncaUnReel(): void
    {
        $conFotos = $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']]);
        $this->medio($conFotos, 'reel', 'reel1', 0);
        $this->medio($conFotos, 'foto', 'foto2', 2);
        $this->medio($conFotos, 'foto', 'foto1', 1);
        $this->crear('ACC-002', 'Bolso sin fotos', [['accesorios', 'bolsos-y-carteras']]);

        $portadas = array_column($this->catalogo->creaciones('accesorios'), 'portada', 'codigo');

        $this->assertSame(['ACC-002' => null, 'ACC-001' => 'foto1'], $portadas);
        // La misma Portada en una Creación sola
        $this->assertSame('foto1', $this->catalogo->porId($conFotos)['portada']);
        $this->assertNull($this->catalogo->porCodigo('ACC-002')['portada']);
    }

    public function testLosLugaresDeUnaClasificacionSonLasCategoriasYSusSubcategoriasEnOrden(): void
    {
        $lugares = $this->catalogo->lugares();

        $this->assertSame(['accesorios', 'accesorios/bolsos-y-carteras'], array_slice(array_keys($lugares), 0, 2));
        $this->assertSame(['texto' => 'Accesorios › Bolsos y carteras', 'corto' => 'Bolsos y carteras'], $lugares['accesorios/bolsos-y-carteras']);
        $this->assertSame(['texto' => 'Mesa', 'corto' => 'Mesa'], $lugares['mesa']);
        $this->assertCount(8 + 22, $lugares, 'también las Subcategorías ocultas');
    }

    public function testUnaCreacionPorSlugTraeSuClasificacionYSusMediosFotosPrimero(): void
    {
        $id = $this->crear('OPO-004', 'Moño navideño', [['tematicos', 'navidad'], ['oportunidades', null]]);
        $this->medio($id, 'reel', 'reel1', 0);
        $this->medio($id, 'foto', 'foto2', 2);
        $this->medio($id, 'foto', 'foto1', 1);

        $creacion = $this->catalogo->porSlug('mono-navideno');

        $this->assertSame('OPO-004', $creacion['codigo']);
        $this->assertSame(
            [['Temáticos', 'Navidad'], ['Oportunidades', null]],
            array_map(fn (array $lugar) => [$lugar['categoria'], $lugar['subcategoria']], $creacion['clasificacion']),
        );
        $this->assertSame(
            [['foto', 'foto1'], ['foto', 'foto2'], ['reel', 'reel1']],
            array_map(fn (array $medio) => [$medio['tipo'], $medio['archivo']], $creacion['medios']),
        );
    }

    public function testUnaCreacionPorCodigoIncluyeLasOcultas(): void
    {
        $this->crear('OPO-030', 'Portavelas oculto', [['oportunidades', null]], ['estado' => 'oculta']);

        $this->assertSame('portavelas-oculto', $this->catalogo->porCodigo('OPO-030')['slug']);
        $this->assertNull($this->catalogo->porCodigo('OPO-999'));
    }

    public function testDosCreacionesConElMismoNombreTienenSlugsDistintos(): void
    {
        $this->crear('FLOR-001', 'Flor de tela', [['flores', 'tela']]);
        $this->crear('FLOR-002', 'Flor de tela', [['flores', 'tela']]);

        $this->assertSame('flor-de-tela-2', $this->catalogo->porCodigo('FLOR-002')['slug']);
    }

    public function testAlAzarTraeHastaNPublicadasDeLaClasificacionSinLaExcluida(): void
    {
        $actual = $this->crear('FLOR-001', 'Flor 1', [['flores', 'tela']]);
        foreach (range(2, 7) as $n) {
            $this->crear("FLOR-00{$n}", "Flor {$n}", [['flores', 'tela']]);
        }
        $this->crear('FLOR-008', 'Flor oculta', [['flores', 'tela']], ['estado' => 'oculta']);
        $this->crear('FLOR-009', 'Flor de papel', [['flores', 'papel']]);

        $vistas = [];
        foreach (range(1, 20) as $_) {
            $codigos = array_column($this->catalogo->alAzar('flores', 'tela', 4, [$actual]), 'codigo');
            $this->assertCount(4, $codigos);
            $this->assertEmpty(array_intersect($codigos, ['FLOR-001', 'FLOR-008', 'FLOR-009']));
            $vistas[implode(',', $codigos)] = true;
        }
        $this->assertGreaterThan(1, count($vistas), 'Veinte pedidos dieron siempre las mismas Creaciones.');
    }

    public function testAlAzarTraeMenosSiNoAlcanzan(): void
    {
        $actual = $this->crear('MESA-001', 'Individual', [['mesa', null]]);
        $this->crear('MESA-002', 'Servilletero', [['mesa', null]]);

        $this->assertSame(['MESA-002'], array_column($this->catalogo->alAzar('mesa', null, 4, [$actual]), 'codigo'));
    }

    public function testAlAzarExcluyeVariasCreaciones(): void
    {
        $actual = $this->crear('MESA-001', 'Individual', [['mesa', null]]);
        $yaSalio = $this->crear('MESA-002', 'Servilletero', [['mesa', null]]);
        $this->crear('MESA-003', 'Posavasos', [['mesa', null]]);

        $this->assertSame(['MESA-003'], array_column($this->catalogo->alAzar('mesa', null, 4, [$actual, $yaSalio]), 'codigo'));
    }

    public function testAlAzarSinExcluirNiPedirNada(): void
    {
        $this->crear('MESA-001', 'Individual', [['mesa', null]]);

        $this->assertSame(['MESA-001'], array_column($this->catalogo->alAzar('mesa', null, 4, []), 'codigo'));
        $this->assertSame([], $this->catalogo->alAzar('mesa', null, 0, []));
    }

    public function testLasParecidasSonDeLaClasificacionPrincipalSinLaActual(): void
    {
        $this->crear('FLOR-001', 'Rosa', [['flores', 'tela'], ['accesorios', 'prendedores']]);
        foreach (range(2, 7) as $n) {
            $this->crear("FLOR-00{$n}", "Flor {$n}", [['flores', 'tela']]);
        }
        $this->crear('FLOR-008', 'Flor de papel', [['flores', 'papel']]);
        $this->crear('ACC-001', 'Prendedor', [['accesorios', 'prendedores']]);

        $parecidas = $this->catalogo->parecidas($this->catalogo->porCodigo('FLOR-001'));

        $this->assertCount(4, $parecidas);
        $this->assertEmpty(array_diff(array_column($parecidas, 'codigo'), ['FLOR-002', 'FLOR-003', 'FLOR-004', 'FLOR-005', 'FLOR-006', 'FLOR-007']));
    }

    public function testSiNoAlcanzanLasParecidasSeCompletanConLasSecundariasEnOrden(): void
    {
        $this->crear('TEM-001', 'Moño navideño', [['tematicos', 'navidad'], ['accesorios', 'prendedores'], ['mesa', null]]);
        $this->crear('TEM-002', 'Estrella', [['tematicos', 'navidad']]);
        $this->crear('TEM-003', 'Estrella oculta', [['tematicos', 'navidad']], ['estado' => 'oculta']);
        $this->crear('ACC-001', 'Prendedor flor', [['accesorios', 'prendedores'], ['tematicos', 'navidad']]);
        $this->crear('ACC-002', 'Prendedor hoja', [['accesorios', 'prendedores']]);
        $this->crear('ACC-003', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);
        $this->crear('MESA-002', 'Mantel', [['mesa', null]]);

        $parecidas = array_column($this->catalogo->parecidas($this->catalogo->porCodigo('TEM-001')), 'codigo');

        $this->assertCount(4, $parecidas);
        $this->assertSame(['ACC-001', 'TEM-002'], self::ordenados(array_slice($parecidas, 0, 2)), 'Primero las de la principal');
        $this->assertSame('ACC-002', $parecidas[2], 'Después la primera secundaria, sin repetir');
        $this->assertContains($parecidas[3], ['MESA-001', 'MESA-002']);
    }

    public function testUnaCreacionSolaNoTieneParecidas(): void
    {
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);

        $this->assertSame([], $this->catalogo->parecidas($this->catalogo->porCodigo('MESA-001')));
    }

    public function testUnaClasificacionQueNoEsListaIgualTieneSuPrincipal(): void
    {
        $this->catalogo->crear(
            ['codigo' => 'MESA-006', 'nombre' => 'Servilletero', 'estado' => 'publicada'],
            [2 => ['categoria' => 'mesa', 'subcategoria' => null], 5 => ['categoria' => 'oportunidades', 'subcategoria' => null]],
        );

        $this->assertSame(['MESA-006'], array_column($this->catalogo->creaciones('mesa'), 'codigo'));
        $this->assertSame(['Mesa', 'Oportunidades'], array_column($this->catalogo->porCodigo('MESA-006')['clasificacion'], 'categoria'));
    }

    public function testUnaCreacionSinClasificacionNoSeCrea(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Clasificación');

        $this->catalogo->crear(['codigo' => 'MESA-007', 'nombre' => 'Mantel'], []);
    }

    public function testUnaCreacionSinNombreNoSeCrea(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('nombre');

        $this->catalogo->crear(['codigo' => 'MESA-008'], [['categoria' => 'mesa', 'subcategoria' => null]]);
    }

    /** @param list<array{0: string, 1: ?string}> $clasificacion pares de slugs Categoría, Subcategoría */
    private function crear(string $codigo, string $nombre, array $clasificacion, array $datos = []): int
    {
        return $this->catalogo->crear(
            ['codigo' => $codigo, 'nombre' => $nombre] + $datos + ['estado' => 'publicada'],
            array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion),
        );
    }

    private function medio(int $creacion, string $tipo, string $archivo, int $posicion): void
    {
        $this->db->prepare('INSERT INTO medios (creacion_id, tipo, archivo, posicion) VALUES (?, ?, ?, ?)')
            ->execute([$creacion, $tipo, $archivo, $posicion]);
    }

    private static function ordenados(array $codigos): array
    {
        sort($codigos);

        return $codigos;
    }
}
