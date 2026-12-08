<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
use App\Importacion\Gancho;
use App\Importacion\Motor;
use DomainException;

final class MotorTest extends BaseDeDatosTestCase
{
    private Motor $motor;
    private Catalogo $catalogo;
    private Cambios $cambios;

    protected function setUp(): void
    {
        parent::setUp();
        $this->motor = new Motor($this->db);
        $this->catalogo = new Catalogo($this->db);
        $this->cambios = new Cambios($this->db);
    }

    public function testLaPrimeraImportacionCreaLasCreacionesElegidasYRegistraSusCambios(): void
    {
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200'),
            'ACC-002' => $this->creacion('ACC-002', estado: 'oculta'),
        ]));

        $plan = $this->motor->importacion($importacion)['vista_previa']['creaciones'];
        $this->assertSame('nueva', $plan['ACC-001']['tipo']);
        $this->assertSame('nueva', $plan['ACC-002']['tipo']);
        $this->assertNull($this->catalogo->porCodigo('ACC-001'), 'Nada se escribe antes de aplicar.');

        $resumen = $this->motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame(2, $resumen['creadas']);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame('Cartera de corbatas', $creacion['nombre']);
        $this->assertSame('$ 1.200', $creacion['precio']);
        $this->assertSame('publicada', $creacion['estado']);
        $this->assertSame('con-corbatas', $creacion['clasificacion'][0]['subcategoria_slug']);
        $this->assertSame('oculta', $this->catalogo->porCodigo('ACC-002')['estado']);
        $this->assertSame('$ 1.200', $this->cambios->ultimoImportado($creacion['id'], 'precio'));
        $this->assertSame(
            [['accesorios', 'con-corbatas']],
            $this->cambios->ultimoImportado($creacion['id'], 'clasificacion'),
        );
        $this->assertSame('aplicada', $this->motor->importacion($importacion)['estado']);
    }

    public function testReimportarSinCambiosNoRegistraNingunCambio(): void
    {
        $lectura = $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', clasificacion: [
                ['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas'],
                ['categoria' => 'oportunidades', 'subcategoria' => null],
            ]),
        ]);
        $this->importar($lectura);
        $id = $this->catalogo->porCodigo('ACC-001')['id'];

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura);
        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame(0, $resumen['actualizadas']);
        $this->assertCount(1, $this->cambios->historial($id));
    }

    public function testSiLaFuenteCambioYElValorActualVinoDeUnaImportacionSeSobrescribe(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500', clasificacion: [
                ['categoria' => 'oportunidades', 'subcategoria' => null],
            ]),
        ]));
        $plan = $this->plan($importacion)['ACC-001'];
        $this->assertSame('actualiza', $plan['tipo']);
        $this->assertSame(
            ['decision' => 'sobrescribe', 'ultimo_importado' => '$ 1.200', 'actual' => '$ 1.200', 'fuente' => '$ 1.500'],
            $plan['valores']['precio'],
        );
        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame(1, $resumen['actualizadas']);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame('$ 1.500', $creacion['precio']);
        $this->assertSame(['oportunidades'], array_column($creacion['clasificacion'], 'categoria_slug'));
        $this->assertSame(
            [
                ['valor' => 'precio', 'anterior' => '$ 1.200', 'nuevo' => '$ 1.500'],
                ['valor' => 'clasificacion', 'anterior' => [['accesorios', 'con-corbatas']], 'nuevo' => [['oportunidades', null]]],
            ],
            $this->cambios->historial($creacion['id'])[0]['valores'],
        );
        $this->assertSame('importacion', $this->cambios->historial($creacion['id'])[0]['origen']);
    }

    public function testSiLaFuenteCambioYElValorActualVinoDelAdminHayDiscrepanciaConSusTresValores(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', nombre: 'Cartera roja', precio: '$ 1.500'),
        ]));
        $plan = $this->plan($importacion)['ACC-001'];

        $this->assertSame('discrepancia', $plan['tipo']);
        $this->assertSame(
            ['decision' => 'discrepancia', 'ultimo_importado' => '$ 1.200', 'actual' => '$ 1.300', 'fuente' => '$ 1.500'],
            $plan['valores']['precio'],
        );
        $this->assertSame('sobrescribe', $plan['valores']['nombre']['decision']);
    }

    public function testMantenerLoActualEnUnaDiscrepanciaNoRegistraNadaPorEsosValores(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $id = $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $resumen = $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001', nombre: 'Cartera roja', precio: '$ 1.500'),
        ]));

        $this->assertSame(1, $resumen['en_discrepancia']);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame('$ 1.300', $creacion['precio']);
        $this->assertSame('Cartera roja', $creacion['nombre'], 'Lo que no está en conflicto se sobrescribe igual.');
        $this->assertSame(
            [['valor' => 'nombre', 'anterior' => 'Cartera de corbatas', 'nuevo' => 'Cartera roja']],
            $this->cambios->historial($id)[0]['valores'],
        );
    }

    public function testTomarLaFuenteEnUnaDiscrepanciaValeParaTodosSusValoresEnConflicto(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $id = $this->editarEnElAdmin('ACC-001', ['nombre' => 'Cartera', 'precio' => '$ 1.300']);

        $resumen = $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001', nombre: 'Cartera roja', precio: '$ 1.500'),
        ]), tomarLaFuente: ['ACC-001']);

        $this->assertSame(1, $resumen['actualizadas']);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame(['Cartera roja', '$ 1.500'], [$creacion['nombre'], $creacion['precio']]);
        $this->assertSame('importacion', $this->cambios->origenDelUltimoCambio($id, 'precio'));
    }

    public function testSiLaFuenteNoCambioYElAdminSiGanaElAdminSinPreguntar(): void
    {
        $lectura = $this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]);
        $this->importar($lectura);
        $id = $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura);
        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame('$ 1.300', $this->catalogo->porCodigo('ACC-001')['precio']);
        $this->assertSame('admin', $this->cambios->origenDelUltimoCambio($id, 'precio'));
    }

    /**
     * El último valor importado sigue siendo $ 1.200, porque al mantener lo actual no se registra nada: para saber
     * si la fuente cambió se compara con lo que trajo la Importación anterior ($ 1.500), no con el último importado.
     */
    public function testDespuesDeMantenerLoActualReimportarLaMismaFuenteNoVuelveAPreguntar(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);
        $lectura = $this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500')]);
        $this->importar($lectura);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura);

        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $this->assertSame('$ 1.300', $this->catalogo->porCodigo('ACC-001')['precio']);
    }

    public function testSiLaFuenteVuelveACambiarDespuesDeMantenerLoActualVuelveAPreguntar(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500')]));

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.600'),
        ]));

        $this->assertSame(
            ['decision' => 'discrepancia', 'ultimo_importado' => '$ 1.200', 'actual' => '$ 1.300', 'fuente' => '$ 1.600'],
            $this->plan($importacion)['ACC-001']['valores']['precio'],
        );
    }

    public function testUnaDiscrepanciaQueNoSeEligioVuelveAPreguntarEnLaProximaImportacion(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);
        $lectura = $this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500')]);
        $this->motor->aplicar($this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura), []);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura);

        $this->assertSame('discrepancia', $this->plan($importacion)['ACC-001']['tipo']);
    }

    public function testUnaCreacionQueCambioEntreLaVistaPreviaYAplicarSeSaltea(): void
    {
        $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200'),
            'ACC-002' => $this->creacion('ACC-002', precio: '$ 800'),
        ]));
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
            'ACC-002' => $this->creacion('ACC-002', precio: '$ 900'),
        ]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $resumen = $this->motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame(['ACC-001' => 'Cambió desde la vista previa.'], $resumen['salteadas']);
        $this->assertSame('$ 1.300', $this->catalogo->porCodigo('ACC-001')['precio']);
        $this->assertSame('$ 900', $this->catalogo->porCodigo('ACC-002')['precio']);
        $this->assertSame(
            ['ACC-001' => 'Cambió desde la vista previa.'],
            $this->motor->importacion($importacion)['vista_previa']['salteadas'],
        );
    }

    public function testUnaCreacionNuevaQueAparecioEntreLaVistaPreviaYAplicarSeSaltea(): void
    {
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));
        $this->catalogo->crear(['codigo' => 'ACC-001', 'nombre' => 'Otra'], [['categoria' => 'mesa', 'subcategoria' => null]]);

        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame(0, $resumen['creadas']);
        $this->assertSame(['ACC-001' => 'Cambió desde la vista previa.'], $resumen['salteadas']);
    }

    public function testUnaCreacionConErrorNoImpideAplicarElResto(): void
    {
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura(
            [
                'ACC-001' => $this->creacion('ACC-001'),
                'ACC-003' => $this->creacion('ACC-003', clasificacion: [['categoria' => 'no-existe', 'subcategoria' => null]]),
            ],
            errores: ['ACC-002' => ['No tiene nombre.']],
        ));
        $this->assertSame('error', $this->plan($importacion)['ACC-002']['tipo']);
        $this->assertSame(['No tiene nombre.'], $this->plan($importacion)['ACC-002']['errores']);

        $resumen = $this->motor->aplicar($importacion, ['ACC-001', 'ACC-002', 'ACC-003']);

        $this->assertSame(1, $resumen['creadas']);
        $this->assertSame(2, $resumen['con_errores']);
        $this->assertSame(['ACC-002', 'ACC-003'], array_keys($resumen['salteadas']));
        $this->assertSame('No tiene nombre.', $resumen['salteadas']['ACC-002']);
        $this->assertNotNull($this->catalogo->porCodigo('ACC-001'));
        $this->assertNull($this->catalogo->porCodigo('ACC-003'));
    }

    public function testLasCreacionesQueNoEstanEnLaFuenteSeMarcanYNoSeTocan(): void
    {
        $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002'),
        ]));

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));
        $this->assertSame('no_esta', $this->plan($importacion)['ACC-002']['tipo']);
        $this->motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame('publicada', $this->catalogo->porCodigo('ACC-002')['estado']);
    }

    public function testUnaImportacionNoCambiaElEstadoDeUnaCreacionQueYaExiste(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', estado: 'publicada')]));

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', estado: 'oculta'),
        ]));
        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame('publicada', $this->catalogo->porCodigo('ACC-001')['estado']);
    }

    public function testUnValorQueLaFuenteNoTraeSeIgnora(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001')]));
        $this->editarEnElAdmin('ACC-001', ['destacada' => true]);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));

        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
    }

    public function testUnValorQueNuncaSeImportoYQueCambioElAdminEstaEnDiscrepancia(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: null)]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
        ]));

        $this->assertSame(
            ['decision' => 'discrepancia', 'ultimo_importado' => null, 'actual' => '$ 1.300', 'fuente' => '$ 1.500'],
            $this->plan($importacion)['ACC-001']['valores']['precio'],
        );
    }

    public function testUnValorSinNingunCambioSeSobrescribe(): void
    {
        $this->catalogo->crear(
            ['codigo' => 'ACC-001', 'nombre' => 'Cartera de corbatas', 'precio' => '$ 1.000', 'estado' => 'publicada'],
            [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas']],
        );

        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200'),
        ]));

        $this->assertSame('sobrescribe', $this->plan($importacion)['ACC-001']['valores']['precio']['decision']);
    }

    public function testHayUnaSolaImportacionPendientePorFuente(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $primera = $motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $takeout = $motor->planear('takeout', null, 'Agustina', $this->lectura([]));
        $otroTakeout = $motor->planear('takeout', null, 'Agustina', $this->lectura([]));

        $this->assertSame('pendiente', $motor->importacion($primera)['estado']);
        $this->assertSame('descartada', $motor->importacion($takeout)['estado']);
        $this->assertSame($otroTakeout, $motor->pendiente('takeout')['id']);
        $this->assertSame([['alDescartar', $takeout]], $gancho->llamadas);
    }

    public function testUnaImportacionPendienteVenceALas24Horas(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $importacion = $motor->planear('takeout', null, 'Agustina', $this->lectura([]));
        $this->db->exec("UPDATE importaciones SET created_at = NOW() - INTERVAL 25 HOUR WHERE id = {$importacion}");

        $this->assertNull($motor->pendiente('takeout'));
        $this->assertSame('vencida', $motor->importacion($importacion)['estado']);
        $this->assertSame([['alDescartar', $importacion]], $gancho->llamadas);
        $this->expectException(DomainException::class);
        $motor->aplicar($importacion, []);
    }

    public function testUnaImportacionYaAplicadaNoSePuedeAplicarDeNuevo(): void
    {
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $this->motor->aplicar($importacion, []);

        $this->expectException(DomainException::class);
        $this->motor->aplicar($importacion, []);
    }

    public function testElTakeoutReemplazaLosMediosYAvisaASuGanchoConLasCreacionesAplicadas(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001')]));
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $medios = [
            ['tipo' => 'foto', 'hash' => 'aaaa', 'archivo' => 'f1'],
            ['tipo' => 'reel', 'hash' => 'bbbb', 'archivo' => 'r1'],
        ];

        $importacion = $motor->planear('takeout', null, 'Agustina', $this->lectura([
            'ACC-001' => ['medios' => $medios],
            'ACC-999' => ['medios' => $medios],
        ]));
        $plan = $motor->importacion($importacion)['vista_previa']['creaciones'];
        $this->assertSame('actualiza', $plan['ACC-001']['tipo']);
        $this->assertSame('error', $plan['ACC-999']['tipo'], 'El Takeout no crea Creaciones.');
        $resumen = $motor->aplicar($importacion, ['ACC-001', 'ACC-999']);

        $this->assertSame(1, $resumen['actualizadas']);
        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame(['f1', 'r1'], array_column($creacion['medios'], 'archivo'));
        $this->assertSame(
            [['tipo' => 'foto', 'hash' => 'aaaa'], ['tipo' => 'reel', 'hash' => 'bbbb']],
            $this->cambios->ultimoImportado($creacion['id'], 'medios'),
        );
        $this->assertSame('Cartera de corbatas', $creacion['nombre'], 'El Takeout solo trae los medios.');
        $this->assertSame([['alAplicar', $importacion, ['ACC-001']]], $gancho->llamadas);
    }

    /** Planea y aplica una Importación de la planilla con todas sus Creaciones elegidas. */
    private function importar(array $lectura, array $tomarLaFuente = []): array
    {
        $importacion = $this->motor->planear('planilla', 'catalogo.ods', 'Agustina', $lectura);

        return $this->motor->aplicar($importacion, array_keys($lectura['creaciones']), $tomarLaFuente);
    }

    /** Edita una Creación como lo haría el admin, con su Cambio. Devuelve su id. */
    private function editarEnElAdmin(string $codigo, array $datos): int
    {
        $creacion = $this->catalogo->porCodigo($codigo);
        $this->catalogo->actualizar($creacion['id'], $datos);
        $this->cambios->registrar($creacion['id'], Cambios::ADMIN, 'Agustina', $creacion, $datos);

        return $creacion['id'];
    }

    /** Un Gancho que anota sus llamadas. */
    private function gancho(): Gancho
    {
        return new class implements Gancho {
            public array $llamadas = [];

            public function alAplicar(int $importacion, array $aplicadas): void
            {
                $this->llamadas[] = ['alAplicar', $importacion, $aplicadas];
            }

            public function alDescartar(int $importacion): void
            {
                $this->llamadas[] = ['alDescartar', $importacion];
            }
        };
    }

    private function plan(int $importacion): array
    {
        return $this->motor->importacion($importacion)['vista_previa']['creaciones'];
    }

    /** Una lectura como la que da Planilla::leer. */
    private function lectura(array $creaciones, array $errores = [], array $avisos = []): array
    {
        return ['creaciones' => $creaciones, 'errores' => $errores, 'avisos' => $avisos];
    }

    /** Los valores de una Creación como los trae la planilla. */
    private function creacion(
        string $codigo,
        string $nombre = 'Cartera de corbatas',
        ?string $precio = '$ 1.200',
        string $estado = 'publicada',
        array $clasificacion = [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas']],
    ): array {
        return [
            'codigo' => $codigo,
            'nombre' => $nombre,
            'descripcion_corta' => null,
            'descripcion_larga' => null,
            'medidas' => null,
            'precio' => $precio,
            'estado' => $estado,
            'disponibilidad' => 'disponible',
            'clasificacion' => $clasificacion,
        ];
    }
}
