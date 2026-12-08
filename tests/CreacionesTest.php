<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
use App\CreacionInvalida;
use App\Creaciones;
use App\Importacion\Motor;

/** El listado, el alta y la edición de Creaciones desde el admin, cada guardado con su Cambio. */
final class CreacionesTest extends BaseDeDatosTestCase
{
    private Creaciones $creaciones;
    private Catalogo $catalogo;
    private Cambios $cambios;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogo = new Catalogo($this->db);
        $this->cambios = new Cambios($this->db);
        $this->creaciones = new Creaciones($this->db, $this->catalogo, $this->cambios);
    }

    public function testEditarElPrecioYLaClasificacionDejaUnCambioConLosDosValores(): void
    {
        [$id] = $this->creaciones->guardar(null, $this->datos(['precio' => '$890']), [['accesorios', 'collares-gargantillas-y-panuelos']], 'Admin');

        $this->creaciones->guardar($id, $this->datos(['precio' => '$950']), [['oportunidades', null], ['accesorios', 'collares-gargantillas-y-panuelos']], 'Admin');

        $ultimo = $this->cambios->historial($id)[0];
        $this->assertSame(Cambios::ADMIN, $ultimo['origen']);
        $this->assertSame('Admin', $ultimo['autor']);
        $this->assertSame([
            ['valor' => 'precio', 'anterior' => '$890', 'nuevo' => '$950'],
            ['valor' => 'clasificacion',
                'anterior' => [['accesorios', 'collares-gargantillas-y-panuelos']],
                'nuevo' => [['oportunidades', null], ['accesorios', 'collares-gargantillas-y-panuelos']]],
        ], $ultimo['valores']);
        $this->assertSame('oportunidades', $this->catalogo->porId($id)['clasificacion'][0]['categoria_slug']);
    }

    public function testCrearRegistraUnCambioConLosValoresNuevos(): void
    {
        [$id] = $this->creaciones->guardar(null, $this->datos(), [['flores', null]], 'Admin');

        $creacion = $this->catalogo->porId($id);
        $this->assertSame(['ACC-001', 'Collar de flores en tela', 'collar-de-flores-en-tela'], [$creacion['codigo'], $creacion['nombre'], $creacion['slug']]);
        $historial = $this->cambios->historial($id);
        $this->assertCount(1, $historial);
        $valores = array_column($historial[0]['valores'], 'nuevo', 'valor');
        $this->assertSame('ACC-001', $valores['codigo']);
        $this->assertSame([['flores', null]], $valores['clasificacion']);
        $this->assertArrayNotHasKey('medios', $valores);
    }

    public function testGuardarSinCambiosNoRegistraUnCambio(): void
    {
        [$id] = $this->creaciones->guardar(null, $this->datos(['descripcion_larga' => "Uno.\n\nDos.", 'medidas' => null]), [['flores', null]], 'Admin');

        // El navegador manda los saltos de línea como \r\n y los campos vacíos como ''
        $this->creaciones->guardar($id, $this->datos(['descripcion_larga' => "Uno.\r\n\r\nDos.  ", 'medidas' => '']), [['flores', null]], 'Admin');

        $this->assertCount(1, $this->cambios->historial($id));
        $this->assertSame("Uno.\n\nDos.", $this->catalogo->porId($id)['descripcion_larga']);
        $this->assertNull($this->catalogo->porId($id)['medidas']);
    }

    public function testGuardarDiceSiCambioAlgo(): void
    {
        [$id, $creada] = $this->creaciones->guardar(null, $this->datos(), [['flores', null]], 'Admin');
        [, $sinCambios] = $this->creaciones->guardar($id, $this->datos(), [['flores', null]], 'Admin');
        [, $conCambios] = $this->creaciones->guardar($id, $this->datos(['precio' => '$1']), [['flores', null]], 'Admin');

        $this->assertSame([true, false, true], [$creada, $sinCambios, $conCambios]);
    }

    public function testElCodigoSePuedeCambiarYQuedaEnElHistorial(): void
    {
        [$id] = $this->creaciones->guardar(null, $this->datos(), [['flores', null]], 'Admin');

        $this->creaciones->guardar($id, $this->datos(['codigo' => ' FLO-001 ']), [['flores', null]], 'Admin');

        $this->assertSame('FLO-001', $this->catalogo->porId($id)['codigo']);
        $this->assertSame([['valor' => 'codigo', 'anterior' => 'ACC-001', 'nuevo' => 'FLO-001']], $this->cambios->historial($id)[0]['valores']);
    }

    public function testElCodigoEsUnico(): void
    {
        $this->creaciones->guardar(null, $this->datos(['nombre' => 'Primera']), [['flores', null]], 'Admin');
        [$id] = $this->creaciones->guardar(null, $this->datos(['codigo' => 'ACC-002']), [['flores', null]], 'Admin');

        $errores = $this->errores(fn () => $this->creaciones->guardar($id, $this->datos(['codigo' => 'ACC-001']), [['flores', null]], 'Admin'));

        $this->assertSame(['codigo' => 'Ya lo usa «Primera».'], $errores);
        $this->assertSame('ACC-002', $this->catalogo->porId($id)['codigo']);
    }

    public function testLoQueImpideGuardarSeDevuelvePorCampoSinGuardarNada(): void
    {
        $errores = $this->errores(fn () => $this->creaciones->guardar(null, $this->datos([
            'codigo' => ' ', 'nombre' => '', 'estado' => 'borrador', 'disponibilidad' => 'agotada',
        ]), [], 'Admin'));

        $this->assertSame([
            'codigo' => 'Obligatorio.',
            'nombre' => 'Obligatorio.',
            'estado' => 'Elegí Publicada u Oculta.',
            'disponibilidad' => 'Elegí Disponible, Por encargo o Sin stock.',
            'clasificacion' => 'Necesita al menos una Clasificación.',
        ], $errores);
        $this->assertSame(0, $this->catalogo->total());
    }

    public function testUnaClasificacionQueNoExisteOSeRepiteNoSeGuarda(): void
    {
        $this->assertSame(
            ['clasificacion' => 'No existe «accesorios › no-existe».'],
            $this->errores(fn () => $this->creaciones->guardar(null, $this->datos(), [['accesorios', 'no-existe']], 'Admin')),
        );
        $this->assertSame(
            ['clasificacion' => 'Flores está dos veces.'],
            $this->errores(fn () => $this->creaciones->guardar(null, $this->datos(), [['flores', null], ['flores', null]], 'Admin')),
        );
        // Una Subcategoría es de su Categoría
        $this->assertSame(
            ['clasificacion' => 'No existe «flores › con-corbatas».'],
            $this->errores(fn () => $this->creaciones->guardar(null, $this->datos(), [['flores', 'con-corbatas']], 'Admin')),
        );
    }

    public function testUnaCreacionQueNoExisteNoSeGuarda(): void
    {
        $this->expectException(\DomainException::class);

        $this->creaciones->guardar(9999, $this->datos(), [['flores', null]], 'Admin');
    }

    public function testElListadoTraeLoQueMuestraCadaFilaDeLaMasNuevaALaMasVieja(): void
    {
        [$vieja] = $this->creaciones->guardar(null, $this->datos(['codigo' => 'FLO-001', 'nombre' => 'Flor']), [['flores', 'tela'], ['oportunidades', null]], 'Admin');
        [$nueva] = $this->creaciones->guardar(null, $this->datos(['destacada' => true]), [['accesorios', 'collares-gargantillas-y-panuelos']], 'Admin');
        $this->catalogo->actualizar($vieja, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'flor-1', 'hash' => null],
            ['tipo' => 'foto', 'archivo' => 'flor-2', 'hash' => null],
            ['tipo' => 'reel', 'archivo' => 'flor-reel', 'hash' => null],
        ]);
        $this->db->exec("UPDATE creaciones SET created_at = '2026-01-01' WHERE id = {$vieja}");

        $listado = $this->creaciones->listado([]);

        $this->assertSame([$nueva, $vieja], array_column($listado, 'id'));
        $flor = $listado[1];
        $this->assertSame(['FLO-001', 'Flor', 'flor-1', 2], [$flor['codigo'], $flor['nombre'], $flor['portada'], $flor['fotos']]);
        $this->assertSame(['Flores', 'Tela'], [$flor['categoria_principal'], $flor['subcategoria_principal']]);
        $this->assertSame([null, 0, true], [$listado[0]['portada'], $listado[0]['fotos'], $listado[0]['destacada']]);
    }

    public function testElListadoSeBuscaPorNombreOCodigoYSeFiltraPorCategoriaYDisponibilidad(): void
    {
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'ACC-001', 'nombre' => 'Collar de flores']), [['accesorios', null]], 'Admin');
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'FLO-002', 'nombre' => 'Ramo', 'disponibilidad' => 'por_encargo']), [['flores', null], ['accesorios', null]], 'Admin');
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'MES-003', 'nombre' => 'Mantel']), [['mesa', null]], 'Admin');

        $codigos = fn (array $filtros) => array_column($this->creaciones->listado($filtros), 'codigo');

        $this->assertSame(['FLO-002', 'ACC-001'], $codigos(['buscar' => 'flo']), 'nombre o Código, sin importar mayúsculas');
        $this->assertSame(['MES-003'], $codigos(['buscar' => 'mes-0']));
        $this->assertSame(['FLO-002', 'ACC-001'], $codigos(['categoria' => 'accesorios']), 'en cualquier lugar de la Clasificación');
        $this->assertSame(['FLO-002'], $codigos(['disponibilidad' => 'por_encargo']));
        $this->assertSame([], $codigos(['buscar' => '%']));
    }

    public function testLosFiltrosDelListadoConSusContadores(): void
    {
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'A', 'destacada' => true]), [['flores', null]], 'Admin');
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'B', 'disponibilidad' => 'sin_stock']), [['flores', null]], 'Admin');
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'C', 'estado' => 'oculta', 'disponibilidad' => 'sin_stock']), [['mesa', null]], 'Admin');
        [$conFoto] = $this->creaciones->guardar(null, $this->datos(['codigo' => 'D']), [['mesa', null]], 'Admin');
        $this->catalogo->actualizar($conFoto, [], medios: [['tipo' => 'foto', 'archivo' => 'd-1', 'hash' => null]]);

        $codigos = fn (string $filtro) => array_column($this->creaciones->listado(['filtro' => $filtro]), 'codigo');

        $this->assertSame(['D', 'C', 'B', 'A'], $codigos('todas'));
        $this->assertSame(['D', 'B', 'A'], $codigos('publicadas'));
        $this->assertSame(['C'], $codigos('ocultas'));
        $this->assertSame(['A'], $codigos('destacadas'));
        $this->assertSame(['B'], $codigos('sin-stock'), 'Sin stock y Publicadas');
        $this->assertSame(['B', 'A'], $codigos('sin-fotos'), 'Publicadas sin fotos');
        $this->assertSame(
            ['todas' => 4, 'publicadas' => 3, 'ocultas' => 1, 'destacadas' => 1, 'sin-stock' => 1, 'sin-fotos' => 2],
            $this->creaciones->contadores([]),
        );
        // Los contadores respetan la búsqueda, la Categoría y la Disponibilidad, no el filtro elegido
        $this->assertSame(
            ['todas' => 2, 'publicadas' => 1, 'ocultas' => 1, 'destacadas' => 0, 'sin-stock' => 0, 'sin-fotos' => 0],
            $this->creaciones->contadores(['categoria' => 'mesa', 'filtro' => 'ocultas']),
        );
    }

    public function testPublicadasSinFotosEncuentraUnaCreacionRecienImportadaSinAlbum(): void
    {
        $motor = new Motor($this->db);
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Admin', ['creaciones' => ['ACC-001' => [
            'codigo' => 'ACC-001', 'nombre' => 'Cartera de corbatas', 'descripcion_corta' => null, 'descripcion_larga' => null,
            'medidas' => null, 'precio' => '$1.200', 'estado' => 'publicada', 'disponibilidad' => 'disponible',
            'clasificacion' => [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas']],
        ]], 'errores' => [], 'avisos' => []]);
        $motor->aplicar($importacion);

        $this->assertSame(['ACC-001'], array_column($this->creaciones->listado(['filtro' => 'sin-fotos']), 'codigo'));
        $this->assertSame(1, $this->creaciones->contadores([])['sin-fotos']);
    }

    public function testUnFiltroDesconocidoMuestraTodas(): void
    {
        $this->creaciones->guardar(null, $this->datos(), [['flores', null]], 'Admin');

        $this->assertCount(1, $this->creaciones->listado(['filtro' => 'cualquiera', 'disponibilidad' => '', 'categoria' => '']));
    }

    public function testElResumenCuentaPublicadasYOcultas(): void
    {
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'A']), [['flores', null]], 'Admin');
        $this->creaciones->guardar(null, $this->datos(['codigo' => 'B', 'estado' => 'oculta']), [['flores', null]], 'Admin');

        $this->assertSame(['total' => 2, 'publicadas' => 1, 'ocultas' => 1], $this->creaciones->resumen());
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'codigo' => 'ACC-001',
            'nombre' => 'Collar de flores en tela',
            'descripcion_corta' => 'Flor de jean reciclado.',
            'descripcion_larga' => '',
            'medidas' => '45 cm',
            'precio' => '$890',
            'estado' => 'publicada',
            'disponibilidad' => 'disponible',
            'destacada' => false,
        ];
    }

    /** @return array<string, string> */
    private function errores(callable $guardar): array
    {
        try {
            $guardar();
        } catch (CreacionInvalida $e) {
            return $e->errores;
        }
        $this->fail('Se guardó.');
    }
}
