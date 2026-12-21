<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
use App\Database;
use App\Importacion\Gancho;
use App\Importacion\ImportacionNoPendiente;
use App\Importacion\Motor;
use App\Landing\Contenido;
use DomainException;
use PDOException;
use Tests\Landing\DocumentoDePrueba;
use TypeError;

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
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);
        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame(0, $resumen['actualizadas']);
        $this->assertCount(1, $this->cambios->historial($id));
    }

    public function testSiLaFuenteCambioYElValorActualVinoDeUnaImportacionSeSobrescribe(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500', clasificacion: [
                ['categoria' => 'oportunidades', 'subcategoria' => null],
            ]),
        ]));
        $plan = $this->plan($importacion)['ACC-001'];
        $this->assertSame('actualiza', $plan['tipo']);
        $this->assertSame(
            [
                'decision' => 'sobrescribe', 'ultimo_importado' => '$ 1.200',
                'actual' => '$ 1.200', 'origen_actual' => 'importacion', 'fuente' => '$ 1.500',
            ],
            self::sinFecha($plan['valores']['precio']),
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', nombre: 'Cartera roja', precio: '$ 1.500'),
        ]));
        $plan = $this->plan($importacion)['ACC-001'];

        $this->assertSame('discrepancia', $plan['tipo']);
        $this->assertSame(
            [
                'decision' => 'conflicto', 'ultimo_importado' => '$ 1.200',
                'actual' => '$ 1.300', 'origen_actual' => 'admin', 'fuente' => '$ 1.500',
            ],
            self::sinFecha($plan['valores']['precio']),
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);

        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
        $this->assertSame('$ 1.300', $this->catalogo->porCodigo('ACC-001')['precio']);
    }

    public function testSiLaFuenteVuelveACambiarDespuesDeMantenerLoActualVuelveAPreguntar(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500')]));

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.600'),
        ]));

        $this->assertSame(
            [
                'decision' => 'conflicto', 'ultimo_importado' => '$ 1.200',
                'actual' => '$ 1.300', 'origen_actual' => 'admin', 'fuente' => '$ 1.600',
            ],
            self::sinFecha($this->plan($importacion)['ACC-001']['valores']['precio']),
        );
    }

    public function testUnaDiscrepanciaQueNoSeEligioVuelveAPreguntarEnLaProximaImportacion(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);
        $lectura = $this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500')]);
        $this->motor->aplicar($this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura), []);

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);

        $this->assertSame('discrepancia', $this->plan($importacion)['ACC-001']['tipo']);
    }

    public function testUnaCreacionQueCambioEntreLaVistaPreviaYAplicarSeSaltea(): void
    {
        $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200'),
            'ACC-002' => $this->creacion('ACC-002', precio: '$ 800'),
        ]));
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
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
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));
        $this->catalogo->crear(['codigo' => 'ACC-001', 'nombre' => 'Otra'], [['categoria' => 'mesa', 'subcategoria' => null]]);

        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame(0, $resumen['creadas']);
        $this->assertSame(['ACC-001' => 'Cambió desde la vista previa.'], $resumen['salteadas']);
    }

    public function testUnaCreacionConErrorNoImpideAplicarElResto(): void
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura(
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));
        $this->assertSame('no_esta', $this->plan($importacion)['ACC-002']['tipo']);
        $this->motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame('publicada', $this->catalogo->porCodigo('ACC-002')['estado']);
    }

    public function testUnaImportacionNoCambiaElEstadoDeUnaCreacionQueYaExiste(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', estado: 'publicada')]));

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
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

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));

        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-001']['tipo']);
    }

    public function testFotosConIaSeImportaAunqueLaPlanillaAnteriorNoLaTrajera(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001'), 'ACC-002' => $this->creacion('ACC-002')]));
        $this->assertSame(0, $this->catalogo->porCodigo('ACC-001')['fotos_con_ia']);

        $lectura = $this->lectura([
            'ACC-001' => ['fotos_con_ia' => true] + $this->creacion('ACC-001'),
            'ACC-002' => ['fotos_con_ia' => false] + $this->creacion('ACC-002'),
        ]);
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);
        $this->assertSame('actualiza', $this->plan($importacion)['ACC-001']['tipo']);
        $this->assertSame('sin_cambios', $this->plan($importacion)['ACC-002']['tipo']);
        $this->motor->aplicar($importacion);

        $this->assertSame(1, $this->catalogo->porCodigo('ACC-001')['fotos_con_ia']);
    }

    public function testUnValorQueNuncaSeImportoYQueCambioElAdminEstaEnDiscrepancia(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: null)]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
        ]));

        $this->assertSame(
            [
                'decision' => 'conflicto', 'ultimo_importado' => null,
                'actual' => '$ 1.300', 'origen_actual' => 'admin', 'fuente' => '$ 1.500',
            ],
            self::sinFecha($this->plan($importacion)['ACC-001']['valores']['precio']),
        );
    }

    public function testUnValorSinNingunCambioSeSobrescribe(): void
    {
        $this->catalogo->crear(
            ['codigo' => 'ACC-001', 'nombre' => 'Cartera de corbatas', 'precio' => '$ 1.000', 'estado' => 'publicada'],
            [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas']],
        );

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200'),
        ]));

        $this->assertSame('sobrescribe', $this->plan($importacion)['ACC-001']['valores']['precio']['decision']);
    }

    public function testHayUnaSolaImportacionPendientePorFuente(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $primera = $motor->abrir('planilla', 'catalogo.ods', 'Agustina');
        $takeout = $motor->abrir('takeout', null, 'Agustina');
        $otroTakeout = $motor->abrir('takeout', null, 'Agustina');

        $this->assertSame('pendiente', $motor->importacion($primera)['estado']);
        $this->assertSame('descartada', $motor->importacion($takeout)['estado']);
        $this->assertSame($otroTakeout, $motor->pendiente('takeout')['id']);
        $this->assertSame([['alDescartar', $takeout]], $gancho->llamadas);
    }

    public function testUnaImportacionPendienteVenceALas24HorasYAlVencerSeDescarta(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $importacion = $motor->abrir('takeout', null, 'Agustina');
        $this->hace25Horas($importacion);

        $this->assertNull($motor->pendiente('takeout'));
        $this->assertSame([], $gancho->llamadas, 'Leer la pendiente no corre el gancho.');

        $motor->vencer();

        $this->assertSame('vencida', $motor->importacion($importacion)['estado']);
        $this->assertSame([['alDescartar', $importacion]], $gancho->llamadas);
    }

    public function testUnaImportacionVencidaNoSePuedeAplicar(): void
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));
        $this->hace25Horas($importacion);

        try {
            $this->motor->aplicar($importacion, ['ACC-001']);
            $this->fail('Una Importación vencida no se aplica.');
        } catch (DomainException) {
        }
        $this->assertNull($this->catalogo->porCodigo('ACC-001'));
        $this->assertSame('vencida', $this->motor->importacion($importacion)['estado']);
    }

    public function testUnaImportacionQueSeEstaAplicandoNoSePuedeAplicarOtraVezNiVence(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['planilla' => $gancho]);
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        // Como si otro aplicar la hubiera tomado y siguiera escribiendo
        $this->db->exec("UPDATE importaciones SET estado = 'aplicando' WHERE id = {$importacion}");
        $this->hace25Horas($importacion);

        $motor->vencer();
        $this->assertSame('aplicando', $motor->importacion($importacion)['estado']);
        $this->assertSame([], $gancho->llamadas);
        $this->expectException(DomainException::class);
        $motor->aplicar($importacion, []);
    }

    public function testLaBaseNoAdmiteDosImportacionesPendientesDeLaMismaFuente(): void
    {
        $this->motor->abrir('takeout', null, 'Agustina');

        $this->expectException(PDOException::class);
        $this->db->exec("INSERT INTO importaciones (fuente, autor) VALUES ('takeout', 'Agustina')");
    }

    public function testSiElPlanFallaLaImportacionPendienteAnteriorSigueEnPie(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['planilla' => $gancho]);
        $anterior = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));

        try {
            $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
                'ACC-001' => $this->creacion('ACC-001', clasificacion: ['Accesorios']),
            ]));
            $this->fail('Una lectura rota no se planea.');
        } catch (TypeError) {
        }

        $this->assertSame($anterior, $motor->pendiente('planilla')['id']);
        $this->assertSame([], $gancho->llamadas);
    }

    public function testElGanchoVeLaImportacionYaAplicadaConSusCreacionesAplicadas(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['planilla' => $gancho]);
        $visto = null;
        $gancho->alAplicarHace = function (int $importacion) use ($motor, &$visto) {
            $visto = $motor->importacion($importacion);
        };
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));

        $motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame('aplicada', $visto['estado']);
        $this->assertSame(['ACC-001'], $visto['vista_previa']['aplicadas']);
    }

    public function testUnErrorInesperadoAlAplicarDeshaceEsaCreacionYDejaRegistradoLoQueYaSeEscribio(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['planilla' => $gancho]);
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            // Una Categoría que no es texto pasa el plan, pero Catalogo::crear la rechaza con un TypeError
            'ACC-002' => $this->creacion('ACC-002', clasificacion: [['categoria' => 123, 'subcategoria' => null]]),
        ]));

        try {
            $motor->aplicar($importacion, ['ACC-001', 'ACC-002']);
            $this->fail('Un error inesperado no se convierte en una Creación salteada.');
        } catch (TypeError) {
        }

        $this->assertFalse($this->db->inTransaction());
        $this->assertNotNull($this->catalogo->porCodigo('ACC-001'));
        $this->assertNull($this->catalogo->porCodigo('ACC-002'));
        $this->assertSame('aplicada', $motor->importacion($importacion)['estado']);
        $this->assertSame(['ACC-001'], $motor->importacion($importacion)['vista_previa']['aplicadas']);
        $this->assertSame([['alAplicar', $importacion, ['ACC-001']]], $gancho->llamadas);
    }

    public function testUnaImportacionYaAplicadaNoSePuedeAplicarDeNuevo(): void
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $this->motor->aplicar($importacion, []);

        $this->expectException(DomainException::class);
        $this->motor->aplicar($importacion, []);
    }

    public function testElTakeoutAbreLaImportacionPlaneaSobreElMismoIdYReemplazaLosMedios(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001')]));
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['takeout' => $gancho]);
        $medios = [
            ['tipo' => 'foto', 'hash' => 'aaaa', 'archivo' => 'f1'],
            ['tipo' => 'reel', 'hash' => 'bbbb', 'archivo' => 'r1'],
        ];

        $importacion = $motor->abrir('takeout', null, 'Agustina');
        $motor->planear($importacion, $this->lectura([
            'ACC-001' => ['medios' => $medios],
            'ACC-999' => ['medios' => $medios],
        ]));
        $this->assertSame($importacion, $motor->pendiente('takeout')['id']);
        $this->assertSame([], $gancho->llamadas, 'Planear no descarta la Importación recién abierta.');
        $plan = $this->plan($importacion);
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

    public function testLaPlanillaNaceCerradaYElTakeoutSeCierraAlPlanear(): void
    {
        $planilla = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $takeout = $this->motor->abrir('takeout', null, 'Agustina');

        $this->assertTrue($this->motor->importacion($planilla)['vista_previa']['cerrada']);
        $this->assertFalse($this->motor->importacion($takeout)['vista_previa']['cerrada']);
        $this->motor->planear($takeout, $this->lectura([]));
        $this->assertTrue($this->motor->importacion($takeout)['vista_previa']['cerrada']);
    }

    public function testElGanchoPreparaCadaCreacionAntesDeEscribirlaYSiFallaSeSaltea(): void
    {
        $gancho = $this->gancho();
        $motor = new Motor($this->db, ['planilla' => $gancho]);
        $vistoAlEscribir = [];
        $gancho->alEscribirHace = function (string $codigo) use (&$vistoAlEscribir) {
            $vistoAlEscribir[$codigo] = [$this->db->inTransaction(), $this->catalogo->porCodigo($codigo)];
            if ($codigo === 'ACC-002') {
                throw new DomainException('No se pudo mover un archivo.');
            }
        };
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002'),
        ]));

        $resumen = $motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame([[$importacion, 'ACC-001'], [$importacion, 'ACC-002']], $gancho->escrituras);
        $this->assertSame([true, null], $vistoAlEscribir['ACC-001'], 'Corre dentro de la transacción y antes de escribir.');
        $this->assertSame(['ACC-002' => 'No se pudo mover un archivo.'], $resumen['salteadas']);
        $this->assertNull($this->catalogo->porCodigo('ACC-002'));
        $this->assertNotNull($this->catalogo->porCodigo('ACC-001'));
    }

    public function testConPendienteBloqueaLaImportacionYFallaSiYaNoEstaPendiente(): void
    {
        $importacion = $this->motor->abrir('takeout', null, 'Agustina');

        $otra = Database::connect([
            'host' => getenv('TEST_DB_HOST') ?: 'db',
            'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
            'name' => getenv('TEST_DB_NAME') ?: 'galeria_test',
            'user' => getenv('TEST_DB_USER') ?: 'galeria',
            'password' => getenv('TEST_DB_PASSWORD') ?: 'galeria',
        ]);
        $otra->exec('SET innodb_lock_wait_timeout = 1');

        $visto = $this->motor->conPendiente($importacion, function (array $pendiente) use ($otra) {
            try {
                // Lo que haría descartar, abrir o vencer desde otro pedido
                $otra->exec("UPDATE importaciones SET estado = 'descartada' WHERE id = {$pendiente['id']}");
                $this->fail('Otra conexión no puede cambiar la Importación bloqueada.');
            } catch (PDOException) {
            }

            return [$this->db->inTransaction(), $pendiente['id']];
        });

        $this->assertSame([true, $importacion], $visto);
        $this->assertSame('pendiente', $this->motor->importacion($importacion)['estado']);
        $this->assertFalse($this->db->inTransaction());
        $this->motor->descartar($importacion);
        $this->expectException(ImportacionNoPendiente::class);
        $this->motor->conPendiente($importacion, fn () => null);
    }

    public function testSoloSePlaneaUnaImportacionPendiente(): void
    {
        $importacion = $this->motor->abrir('takeout', null, 'Agustina');
        $this->motor->descartar($importacion);

        $this->expectException(DomainException::class);
        $this->motor->planear($importacion, $this->lectura([]));
    }

    public function testUnValorEnConflictoMuestraElOrigenYLaFechaDelValorActual(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $id = $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
        ]));

        $precio = $this->plan($importacion)['ACC-001']['valores']['precio'];
        $this->assertSame('admin', $precio['origen_actual']);
        $this->assertSame($this->cambios->historial($id)[0]['created_at'], $precio['fecha_actual']);
    }

    public function testCadaCreacionDelPlanTraeSuNombreYSuClasificacionPrincipal(): void
    {
        $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'MES-001' => $this->creacion('MES-001', nombre: 'Individuales', clasificacion: [
                ['categoria' => 'mesa', 'subcategoria' => null],
                ['categoria' => 'oportunidades', 'subcategoria' => null],
            ]),
        ]));

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002', nombre: 'Bolso'),
        ]));
        $plan = $this->plan($importacion);

        $this->assertSame('no_esta', $plan['MES-001']['tipo']);
        $this->assertSame('Individuales', $plan['MES-001']['nombre']);
        $this->assertSame(['mesa', null], $plan['MES-001']['clasificacion_principal']);
        $this->assertSame(['Cartera de corbatas', ['accesorios', 'con-corbatas']], [$plan['ACC-001']['nombre'], $plan['ACC-001']['clasificacion_principal']]);
        $this->assertSame(['Bolso', ['accesorios', 'con-corbatas']], [$plan['ACC-002']['nombre'], $plan['ACC-002']['clasificacion_principal']]);
    }

    public function testLaSeleccionEmpiezaConTodoLoQueSePuedeAplicarYManteniendoLoActual(): void
    {
        $this->importar($this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002'),
            'ACC-003' => $this->creacion('ACC-003'),
            'ACC-004' => $this->creacion('ACC-004'),
        ]));
        $this->editarEnElAdmin('ACC-002', ['precio' => '$ 1.300']);

        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.400'),
            'ACC-002' => $this->creacion('ACC-002', precio: '$ 1.500'),
            'ACC-003' => $this->creacion('ACC-003'),
            'ACC-009' => $this->creacion('ACC-009'),
        ], ['ACC-010' => ['No tiene nombre.']]));

        $this->assertSame(
            ['elegidas' => ['ACC-001', 'ACC-002', 'ACC-009'], 'tomar_la_fuente' => [], 'decididas' => []],
            $this->motor->importacion($importacion)['vista_previa']['seleccion'],
        );
    }

    public function testLaSeleccionSeGuardaEnLaImportacionPendiente(): void
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
        ]));

        $this->motor->guardarSeleccion($importacion, ['ACC-001', 'ACC-002'], ['ACC-002'], ['ACC-002', 'ACC-003']);

        $this->assertSame(
            ['elegidas' => ['ACC-001', 'ACC-002'], 'tomar_la_fuente' => ['ACC-002'], 'decididas' => ['ACC-002', 'ACC-003']],
            $this->motor->importacion($importacion)['vista_previa']['seleccion'],
        );
        $this->motor->descartar($importacion);
        $this->expectException(DomainException::class);
        $this->motor->guardarSeleccion($importacion, [], []);
    }

    public function testCambiarLaSeleccionSoloTocaLasQueCorresponde(): void
    {
        $importacion = $this->conUnaDiscrepancia();

        $resumen = $this->motor->cambiarSeleccion($importacion, ['ACC-002', 'ACC-020', 'NO-EXISTE'], [], ['ACC-001', 'ACC-002'], []);

        $this->assertSame(
            ['elegidas' => ['ACC-001', 'ACC-002'], 'tomar_la_fuente' => ['ACC-001'], 'decididas' => ['ACC-001']],
            $this->motor->importacion($importacion)['vista_previa']['seleccion'],
        );
        $this->assertSame(['elegibles' => 2, 'seleccionadas' => 2, 'por_elegir' => 0, 'cerrada' => true], $resumen);

        $resumen = $this->motor->cambiarSeleccion($importacion, [], ['ACC-001'], [], ['ACC-001']);
        $this->assertSame(
            ['elegidas' => ['ACC-002'], 'tomar_la_fuente' => [], 'decididas' => ['ACC-001']],
            $this->motor->importacion($importacion)['vista_previa']['seleccion'],
        );
        $this->assertSame(1, $resumen['seleccionadas']);
    }

    public function testAplicarSinPasarLaSeleccionAplicaLaGuardada(): void
    {
        $importacion = $this->conUnaDiscrepancia();
        $this->motor->cambiarSeleccion($importacion, [], ['ACC-002'], ['ACC-001'], []);

        $resumen = $this->motor->aplicar($importacion);

        $this->assertSame('$ 1.500', $this->catalogo->porCodigo('ACC-001')['precio'], 'Se tomó la fuente, como se guardó.');
        $this->assertNull($this->catalogo->porCodigo('ACC-002'), 'Se desmarcó: no se crea.');
        $this->assertSame(0, $resumen['creadas']);
    }

    public function testLosAvisosResumenLasPendientesSinLeerLaVistaPrevia(): void
    {
        $importacion = $this->conUnaDiscrepancia();
        $this->motor->abrir('takeout', null, 'Agustina');

        $avisos = array_column($this->motor->avisos(), null, 'fuente');

        $this->assertSame(['planilla', 'takeout'], array_keys($avisos));
        $this->assertArrayNotHasKey('vista_previa', $avisos['planilla']);
        $this->assertSame([$importacion, 'catalogo.ods', 2, 2, 1, true], [
            $avisos['planilla']['id'], $avisos['planilla']['archivo'], $avisos['planilla']['elegibles'],
            $avisos['planilla']['seleccionadas'], $avisos['planilla']['por_elegir'], $avisos['planilla']['cerrada'],
        ]);
        $this->assertFalse($avisos['takeout']['cerrada']);
        $this->assertContains($avisos['takeout']['vence_en'], [24 * 60 - 1, 24 * 60], 'Recién abierta: vence en 24 horas.');

        $this->hace25Horas($importacion);
        $this->assertSame(['takeout'], array_column($this->motor->avisos(), 'fuente'));
        $this->assertTrue($this->motor->importacion($importacion)['vencio']);
    }

    public function testCuantasAnterioresCuentaLasQueYaNoEstanPendientes(): void
    {
        $vieja = $this->motor->abrir('planilla', 'uno.ods', 'Agustina', $this->lectura([]));
        $this->motor->descartar($vieja);
        $vencida = $this->motor->abrir('planilla', 'dos.ods', 'Agustina', $this->lectura([]));
        $this->hace25Horas($vencida);
        $this->motor->abrir('takeout', null, 'Agustina');

        $this->assertSame(2, $this->motor->cuantasAnteriores());
        $this->assertCount(2, $this->motor->anteriores());
    }

    public function testUnTakeoutQueTodaviaSeEstaSubiendoNoSePuedeAplicar(): void
    {
        $importacion = $this->motor->abrir('takeout', null, 'Agustina');

        try {
            $this->motor->aplicar($importacion, []);
            $this->fail('Un Takeout sin cerrar no se aplica.');
        } catch (ImportacionNoPendiente $e) {
            $this->assertStringContainsString('todavía se están subiendo', $e->getMessage());
        }
        $this->assertSame('pendiente', $this->motor->importacion($importacion)['estado']);
    }

    public function testLasPendientesSonLasDeCadaFuenteQueNoVencieron(): void
    {
        $planilla = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $takeout = $this->motor->abrir('takeout', null, 'Agustina');
        $this->assertSame([$planilla, $takeout], array_column($this->motor->pendientes(), 'id'));

        $this->hace25Horas($planilla);
        $this->assertSame([$takeout], array_column($this->motor->pendientes(), 'id'));
    }

    public function testUnaImportacionSabeHaceCuantosMinutosSeSubio(): void
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([]));
        $this->db->exec("UPDATE importaciones SET created_at = NOW() - INTERVAL 90 MINUTE WHERE id = {$importacion}");

        $this->assertSame(90, $this->motor->importacion($importacion)['minutos']);
    }

    public function testLasAnterioresSonLasQueYaNoEstanPendientesDeLaMasNuevaALaMasVieja(): void
    {
        $aplicada = $this->motor->abrir('planilla', 'uno.ods', 'Agustina', $this->lectura(['ACC-001' => $this->creacion('ACC-001')]));
        $this->motor->aplicar($aplicada, ['ACC-001']);
        $descartada = $this->motor->abrir('planilla', 'dos.ods', 'Agustina', $this->lectura([]));
        $this->motor->descartar($descartada);
        $this->motor->abrir('planilla', 'tres.ods', 'Agustina', $this->lectura([]));

        $anteriores = $this->motor->anteriores();

        $this->assertSame([$descartada, $aplicada], array_column($anteriores, 'id'));
        $this->assertSame(['descartada', 'aplicada'], array_column($anteriores, 'estado'));
        $this->assertSame(1, $anteriores[1]['creadas']);
        $this->assertSame('uno.ods', $anteriores[1]['archivo']);
        $this->assertArrayNotHasKey('vista_previa', $anteriores[1]);
    }

    public function testUnCambioEnUnValorQueLaFuenteNoTraeNoSalteaLaCreacionAlAplicar(): void
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
        ]));
        $this->editarEnElAdmin('ACC-001', ['destacada' => true]);
        // Un Takeout aplicado durante la vista previa de la planilla
        $takeout = $this->motor->abrir('takeout', null, 'Agustina');
        $this->motor->planear($takeout, $this->lectura([
            'ACC-001' => ['medios' => [['tipo' => 'foto', 'hash' => 'aaaa', 'archivo' => 'f1']]],
        ]));
        $this->motor->aplicar($takeout, ['ACC-001']);

        $resumen = $this->motor->aplicar($importacion, ['ACC-001']);

        $this->assertSame([], $resumen['salteadas']);
        $this->assertSame('$ 1.500', $this->catalogo->porCodigo('ACC-001')['precio']);
    }

    /** Una Importación pendiente con ACC-001 en Discrepancia (precio) y ACC-002 nueva. */
    private function conUnaDiscrepancia(): int
    {
        $this->importar($this->lectura(['ACC-001' => $this->creacion('ACC-001', precio: '$ 1.200')]));
        $this->editarEnElAdmin('ACC-001', ['precio' => '$ 1.300']);

        return $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001', precio: '$ 1.500'),
            'ACC-002' => $this->creacion('ACC-002'),
        ]));
    }

    /** Planea y aplica una Importación de la planilla con todas sus Creaciones elegidas. */
    private function importar(array $lectura, array $tomarLaFuente = []): array
    {
        $importacion = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $lectura);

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
            /** Las de alEscribir van aparte: hay una por Creación escrita */
            public array $escrituras = [];
            public ?\Closure $alAplicarHace = null;
            public ?\Closure $alEscribirHace = null;

            public function alEscribir(int $importacion, string $codigo): void
            {
                $this->escrituras[] = [$importacion, $codigo];
                if ($this->alEscribirHace !== null) {
                    ($this->alEscribirHace)($codigo);
                }
            }

            public function alAplicar(int $importacion, array $aplicadas): void
            {
                $this->llamadas[] = ['alAplicar', $importacion, $aplicadas];
                if ($this->alAplicarHace !== null) {
                    ($this->alAplicarHace)($importacion);
                }
            }

            public function alDescartar(int $importacion): void
            {
                $this->llamadas[] = ['alDescartar', $importacion];
            }
        };
    }

    private function hace25Horas(int $importacion): void
    {
        $this->db->exec("UPDATE importaciones SET created_at = NOW() - INTERVAL 25 HOUR WHERE id = {$importacion}");
    }

    /** Un valor del plan sin su `fecha_actual`, que depende del reloj. */
    private static function sinFecha(array $valor): array
    {
        unset($valor['fecha_actual']);

        return $valor;
    }

    private function plan(int $importacion): array
    {
        return $this->motor->importacion($importacion)['vista_previa']['creaciones'];
    }

    /** Una lectura como la que da Planilla::leer. */
    public function testUnaImportacionAplicadaRegeneraLaLandingUnaSolaVez(): void
    {
        $veces = 0;
        $motor = new Motor($this->db, alCambiarElCatalogo: function () use (&$veces) {
            $veces++;
        });
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002'),
        ]));

        $motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

        $this->assertSame(1, $veces);
    }

    public function testUnaImportacionQueNoEscribeNadaNoRegeneraLaLanding(): void
    {
        $veces = 0;
        $motor = new Motor($this->db, alCambiarElCatalogo: function () use (&$veces) {
            $veces++;
        });
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura(['ACC-001' => $this->creacion('ACC-001')]));

        $motor->aplicar($importacion, []);

        $this->assertSame(0, $veces);
    }

    public function testUnaImportacionQueAplicaCreacionesSinCambiosNoRegeneraLaLanding(): void
    {
        $primera = $this->motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura(['ACC-001' => $this->creacion('ACC-001')]));
        $this->motor->aplicar($primera, ['ACC-001']);
        $veces = 0;
        $motor = new Motor($this->db, alCambiarElCatalogo: function () use (&$veces) {
            $veces++;
        });
        $otra = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura(['ACC-001' => $this->creacion('ACC-001')]));

        $motor->aplicar($otra, ['ACC-001']);

        $this->assertSame(0, $veces);
    }

    public function testSiNoSePuedeRegenerarLaLandingLaImportacionQuedaAplicadaYSeAnota(): void
    {
        $log = sys_get_temp_dir() . '/motor-error-' . bin2hex(random_bytes(4)) . '.log';
        ini_set('error_log', $log);
        $motor = new Motor($this->db, alCambiarElCatalogo: fn () => throw new \RuntimeException('var/ no se puede escribir'));
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura(['ACC-001' => $this->creacion('ACC-001')]));

        try {
            $resumen = $motor->aplicar($importacion, ['ACC-001']);

            $this->assertSame(1, $resumen['creadas']);
            $this->assertSame('aplicada', $motor->importacion($importacion)['estado']);
            $this->assertStringContainsString('var/ no se puede escribir', file_get_contents($log));
        } finally {
            ini_restore('error_log');
            @unlink($log);
        }
    }

    public function testSiAplicarFallaElErrorNoLoTapaLaRegeneracion(): void
    {
        $veces = 0;
        $gancho = new class implements Gancho {
            public function alEscribir(int $importacion, string $codigo): void
            {
                if ($codigo === 'ACC-002') {
                    throw new \LogicException('Falló el gancho');
                }
            }

            public function alAplicar(int $importacion, array $aplicadas): void
            {
            }

            public function alDescartar(int $importacion): void
            {
            }
        };
        $motor = new Motor($this->db, ['planilla' => $gancho], function () use (&$veces) {
            $veces++;
            throw new \RuntimeException('Tampoco se pudo regenerar');
        });
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002'),
        ]));

        try {
            $motor->aplicar($importacion, ['ACC-001', 'ACC-002']);
            $this->fail('Tendría que haber fallado');
        } catch (\LogicException $e) {
            $this->assertSame('Falló el gancho', $e->getMessage());
        }
        $this->assertSame(0, $veces, 'Si aplicar falla no se regenera.');
    }

    public function testPublicarUnaCreacionConUnaImportacionSubeLaCantidadEnLaLandingSinGuardarElContenido(): void
    {
        $snapshot = sys_get_temp_dir() . '/motor-landing-' . bin2hex(random_bytes(4)) . '/landing.php';
        $contenido = new Contenido(fn () => $this->db, $snapshot);
        $contenido->guardar(DocumentoDePrueba::valido());
        $motor = new Motor($this->db, alCambiarElCatalogo: $contenido->regenerar(...));
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Agustina', $this->lectura([
            'ACC-001' => $this->creacion('ACC-001'),
            'ACC-002' => $this->creacion('ACC-002', estado: 'oculta'),
        ]));

        try {
            $motor->aplicar($importacion, ['ACC-001', 'ACC-002']);

            $this->assertSame(1, (require $snapshot)['creaciones']['categorias'][0]['cantidad']);
        } finally {
            exec('rm -rf ' . escapeshellarg(dirname($snapshot)));
        }
    }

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
