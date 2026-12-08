<?php

declare(strict_types=1);

namespace Tests;

use App\Importacion\VistaPrevia;
use PHPUnit\Framework\TestCase;

/** Lo que muestra el admin de una Importación pendiente, a partir de su `vista_previa` (ver Motor). */
final class VistaPreviaTest extends TestCase
{
    private const ESTRUCTURA = [
        ['nombre' => 'Accesorios', 'slug' => 'accesorios', 'subcategorias' => [['nombre' => 'Con corbatas', 'slug' => 'con-corbatas']]],
        ['nombre' => 'Objetos útiles', 'slug' => 'objetos-utiles', 'subcategorias' => [['nombre' => 'Cemento', 'slug' => 'cemento']]],
        ['nombre' => 'Oportunidades', 'slug' => 'oportunidades', 'subcategorias' => []],
    ];

    public function testLosContadoresSonLosFiltrosConCuantasHayDeCadaTipo(): void
    {
        $contadores = $this->vista()->contadores();

        $this->assertSame(
            ['Todas' => 7, 'Nuevas' => 1, 'Con cambios' => 1, 'En Discrepancia' => 1, 'Con errores' => 2, 'Sin cambios' => 1, 'No está en la planilla' => 1],
            array_column($contadores, 'cantidad', 'texto'),
        );
        $this->assertSame(['todas', 'nuevas', 'con-cambios', 'en-discrepancia', 'con-errores', 'sin-cambios', 'no-esta'], array_column($contadores, 'filtro'));
    }

    public function testLasFilasSeAgrupanPorClasificacionPrincipalEnElOrdenDeLasCategorias(): void
    {
        $grupos = $this->vista()->grupos(null);

        $this->assertSame(['Accesorios', 'Objetos útiles', 'Sin Clasificación'], array_column($grupos, 'categoria'));
        $this->assertSame(['ACC-001', 'ACC-002', 'ACC-003', 'ACC-004', 'ACC-020'], array_column($grupos[0]['filas'], 'codigo'));
        $this->assertSame(['OBJ-007'], array_column($grupos[1]['filas'], 'codigo'));
        $this->assertSame(['ZZZ-001'], array_column($grupos[2]['filas'], 'codigo'));
    }

    public function testUnFiltroDejaSoloLasDeEseTipo(): void
    {
        $grupos = $this->vista()->grupos('con-errores');

        $this->assertSame(['ACC-004', 'ZZZ-001'], array_merge(...array_map(fn ($g) => array_column($g['filas'], 'codigo'), $grupos)));
        $this->assertSame([], $this->vista()->grupos('nuevas')[1]['filas'] ?? []);
    }

    public function testCadaFilaExplicaQuePasa(): void
    {
        $filas = $this->filas();

        $this->assertSame('Entra como Oculta · sin fotos', $filas['ACC-002']['detalle']);
        $this->assertSame('Precio: $600 → $650 · se sobrescribe solo (el último Cambio vino de una Importación)', $filas['ACC-003']['detalle']);
        $this->assertSame('Cambiaste el precio en el admin y la planilla trae otro', $filas['ACC-001']['detalle']);
        $this->assertSame('Se saltea: la Categoría «Objeto» no existe. Corregí la planilla y volvé a subirla.', $filas['ACC-004']['detalle']);
        $this->assertSame('Está en la base y no en la planilla. Una Importación nunca borra ni oculta.', $filas['ACC-020']['detalle']);
        $this->assertSame('No hay nada para cambiar.', $filas['OBJ-007']['detalle']);
        $this->assertSame(['Sin Principal: se toma la primera fila.'], $filas['ACC-002']['avisos']);
    }

    public function testSoloSePuedenElegirLasQueAlAplicarHacenAlgo(): void
    {
        $filas = $this->filas();

        $this->assertSame(
            ['ACC-001' => true, 'ACC-002' => true, 'ACC-003' => true, 'ACC-004' => false, 'ACC-020' => false, 'OBJ-007' => false, 'ZZZ-001' => false],
            array_map(fn ($fila) => $fila['elegible'], $filas),
        );
        $this->assertTrue($filas['ACC-001']['elegida']);
        $this->assertFalse($filas['ACC-003']['elegida']);
    }

    public function testUnaDiscrepanciaMuestraLosTresValoresYCualQueda(): void
    {
        $discrepancia = $this->filas()['ACC-001']['discrepancia'];

        $this->assertFalse($discrepancia['tomar_la_fuente']);
        $this->assertSame([[
            'campo' => 'Precio',
            'ultimo_importado' => '$850',
            'actual' => '$890',
            'origen' => 'admin, 12 dic',
            'fuente' => '$900',
            'en_conflicto' => true,
        ]], $discrepancia['valores']);
    }

    public function testLaClasificacionYLosMediosSeMuestranConPalabras(): void
    {
        $vista = new VistaPrevia($this->importacion([
            'OBJ-007' => ['tipo' => 'actualiza', 'id' => 7, 'nombre' => 'Portavelas', 'clasificacion_principal' => ['objetos-utiles', 'cemento'], 'valores' => [
                'clasificacion' => $this->valor([['objetos-utiles', 'cemento']], [['objetos-utiles', 'cemento'], ['oportunidades', null]]),
                'medios' => $this->valor([['tipo' => 'foto', 'hash' => 'a']], [['tipo' => 'foto', 'hash' => 'a'], ['tipo' => 'foto', 'hash' => 'b'], ['tipo' => 'reel', 'hash' => 'c']]),
                'destacada' => $this->valor(false, true),
            ]],
        ]), self::ESTRUCTURA);

        $this->assertSame(
            'Clasificación: Objetos útiles › Cemento → Objetos útiles › Cemento, Oportunidades · Fotos y Reels: 1 foto → 2 fotos y 1 Reel · Destacada: No → Sí · se sobrescribe solo (el último Cambio vino de una Importación)',
            $vista->grupos(null)[0]['filas'][0]['detalle'],
        );
    }

    public function testElTakeoutMuestraElConjuntoDeFotosQueTrae(): void
    {
        $importacion = $this->importacion([
            'ACC-001' => ['tipo' => 'actualiza', 'id' => 1, 'nombre' => 'Cartera', 'clasificacion_principal' => ['accesorios', null], 'valores' => [
                'medios' => $this->valor([], [['tipo' => 'foto', 'hash' => 'a'], ['tipo' => 'reel', 'hash' => 'b']]),
            ]],
        ], fuente: 'takeout');
        $importacion['vista_previa']['fuente'] = ['ACC-001' => ['medios' => [
            ['tipo' => 'foto', 'hash' => 'a', 'archivo' => 'x1'], ['tipo' => 'reel', 'hash' => 'b', 'archivo' => 'x2'],
        ]]];

        $fila = (new VistaPrevia($importacion, self::ESTRUCTURA))->grupos(null)[0]['filas'][0];

        $this->assertSame([['tipo' => 'foto', 'posicion' => 0], ['tipo' => 'reel', 'posicion' => 1]], $fila['medios']);
        $this->assertSame('Fotos y Reels: sin fotos → 1 foto y 1 Reel · se sobrescribe solo (el último Cambio vino de una Importación)', $fila['detalle']);
        $this->assertSame('No está en el Takeout', (new VistaPrevia($importacion))->contadores()[6]['texto']);
    }

    public function testElResumenCuentaLasSeleccionadasYLasDiscrepanciasPorElegir(): void
    {
        $importacion = $this->importacion($this->plan(), minutos: 125);
        $importacion['vista_previa']['seleccion'] = ['elegidas' => ['ACC-001', 'ACC-002', 'ACC-020'], 'tomar_la_fuente' => [], 'decididas' => []];

        $resumen = (new VistaPrevia($importacion))->resumen();

        $this->assertSame(2, $resumen['seleccionadas']);
        $this->assertSame(3, $resumen['elegibles']);
        $this->assertSame(1, $resumen['por_elegir']);
        $this->assertSame('hace 2 horas', $resumen['hace']);
        $this->assertSame('en 21 horas', $resumen['vence']);
        $this->assertTrue($resumen['cerrada']);

        $importacion['vista_previa']['seleccion']['decididas'] = ['ACC-001'];
        $this->assertSame(0, (new VistaPrevia($importacion))->resumen()['por_elegir']);
    }

    public function testElAvisoDeUnaPendienteLaIdentificaYLaResume(): void
    {
        $aviso = $this->vista()->aviso();

        $this->assertSame(['id' => 9, 'fuente' => 'planilla', 'archivo' => 'catalogo.ods'], array_slice($aviso, 0, 3));
        $this->assertSame(1, $aviso['seleccionadas']);
        $this->assertSame('hace 5 minutos', $aviso['hace']);
    }

    public function testLasFechasSeEscribenEnCastellano(): void
    {
        $this->assertSame('14 dic 2026, 11:20', VistaPrevia::fechaYHora('2026-12-14 11:20:00'));
        $this->assertSame('2 set', VistaPrevia::fechaCorta('2026-09-02 08:00:00'));
    }

    public function testElegirCambiaLaSeleccionSoloEnLasQueCorresponde(): void
    {
        $vista = $this->vista();

        $this->assertSame(
            ['elegidas' => ['ACC-001', 'ACC-002'], 'tomar_la_fuente' => ['ACC-001'], 'decididas' => ['ACC-001']],
            $vista->elegir(marcar: ['ACC-002', 'ACC-020', 'NO-EXISTE'], desmarcar: [], tomar: ['ACC-001', 'ACC-003'], mantener: []),
        );
        $this->assertSame(
            ['elegidas' => [], 'tomar_la_fuente' => [], 'decididas' => ['ACC-001']],
            $vista->elegir(marcar: [], desmarcar: ['ACC-001'], tomar: [], mantener: ['ACC-001']),
        );
    }

    /** @return array<string, array> las filas por Código */
    private function filas(): array
    {
        $filas = [];
        foreach ($this->vista()->grupos(null) as $grupo) {
            foreach ($grupo['filas'] as $fila) {
                $filas[$fila['codigo']] = $fila;
            }
        }
        ksort($filas);

        return $filas;
    }

    private function vista(): VistaPrevia
    {
        return new VistaPrevia($this->importacion($this->plan()), self::ESTRUCTURA);
    }

    private function plan(): array
    {
        return [
            'ACC-001' => ['tipo' => 'discrepancia', 'id' => 1, 'nombre' => 'Collar de flores', 'clasificacion_principal' => ['accesorios', null], 'valores' => [
                'precio' => ['decision' => 'conflicto', 'ultimo_importado' => '$850', 'actual' => '$890', 'origen_actual' => 'admin', 'fecha_actual' => '2026-12-12 10:30:00', 'fuente' => '$900'],
            ]],
            'ACC-002' => ['tipo' => 'nueva', 'nombre' => 'Pulsera', 'clasificacion_principal' => ['accesorios', 'con-corbatas'], 'valores' => ['nombre' => 'Pulsera', 'estado' => 'oculta']],
            'ACC-003' => ['tipo' => 'actualiza', 'id' => 3, 'nombre' => 'Vincha', 'clasificacion_principal' => ['accesorios', null], 'valores' => [
                'precio' => $this->valor('$600', '$650'),
            ]],
            'ACC-004' => ['tipo' => 'error', 'id' => 4, 'nombre' => 'Aros', 'clasificacion_principal' => ['accesorios', null], 'errores' => ['La Categoría «Objeto» no existe.']],
            'ZZZ-001' => ['tipo' => 'error', 'errores' => ['No tiene nombre.']],
            'ACC-020' => ['tipo' => 'no_esta', 'id' => 20, 'nombre' => 'Aros de tela', 'clasificacion_principal' => ['accesorios', null]],
            'OBJ-007' => ['tipo' => 'sin_cambios', 'id' => 7, 'nombre' => 'Portavelas', 'clasificacion_principal' => ['objetos-utiles', 'cemento'], 'valores' => []],
        ];
    }

    private function valor(mixed $actual, mixed $fuente): array
    {
        return ['decision' => 'sobrescribe', 'ultimo_importado' => $actual, 'actual' => $actual, 'origen_actual' => 'importacion', 'fecha_actual' => '2026-12-01 10:00:00', 'fuente' => $fuente];
    }

    private function importacion(array $creaciones, string $fuente = 'planilla', int $minutos = 5): array
    {
        return [
            'id' => 9,
            'fuente' => $fuente,
            'archivo' => $fuente === 'planilla' ? 'catalogo.ods' : null,
            'created_at' => '2026-12-14 11:20:00',
            'minutos' => $minutos,
            'vista_previa' => [
                'creaciones' => $creaciones,
                'avisos' => ['ACC-002' => ['Sin Principal: se toma la primera fila.']],
                'fuente' => [],
                'seleccion' => ['elegidas' => ['ACC-001'], 'tomar_la_fuente' => [], 'decididas' => []],
                'cerrada' => true,
            ],
        ];
    }
}
