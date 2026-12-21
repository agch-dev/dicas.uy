<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
use App\Valores;
use DomainException;

final class CambiosTest extends BaseDeDatosTestCase
{
    private Cambios $cambios;
    private int $creacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cambios = new Cambios($this->db);
        $this->creacion = (new Catalogo($this->db))->crear(
            ['codigo' => 'ACC-001', 'nombre' => 'Cartera de corbatas', 'precio' => '$ 1.200'],
            [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas']],
        );
    }

    public function testElResumenCuentaLosCambiosYDaElUltimo(): void
    {
        $this->assertSame(['cantidad' => 0, 'ultimo' => null], $this->cambios->resumen($this->creacion));

        $this->assertTrue($this->cambios->registrar($this->creacion, Cambios::ADMIN, 'Admin', ['precio' => '$ 1.200'], ['precio' => '$ 1.500']));
        $this->assertFalse($this->cambios->registrar($this->creacion, Cambios::ADMIN, 'Admin', ['precio' => '$ 1.500'], ['precio' => '$ 1.500']));
        $this->cambios->registrar($this->creacion, Cambios::AGENTE, 'Agente', ['precio' => '$ 1.500'], ['precio' => '$ 1.600']);

        $resumen = $this->cambios->resumen($this->creacion);
        $this->assertSame(2, $resumen['cantidad']);
        $this->assertSame(Cambios::AGENTE, $resumen['ultimo']['origen']);
        $this->assertSame($this->cambios->historial($this->creacion)[0]['created_at'], $resumen['ultimo']['fecha']);
    }

    public function testUnCambioDelAdminQuedaEnElHistorialConSusValoresAnterioresYNuevos(): void
    {
        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina',
            ['nombre' => 'Cartera de corbatas', 'precio' => '$ 1.200'],
            ['nombre' => 'Cartera de corbatas', 'precio' => '$ 1.500'],
        );

        $historial = $this->cambios->historial($this->creacion);

        $this->assertCount(1, $historial);
        $this->assertSame('admin', $historial[0]['origen']);
        $this->assertSame('Agustina', $historial[0]['autor']);
        $this->assertNull($historial[0]['importacion_id']);
        $this->assertSame(
            [['valor' => 'precio', 'anterior' => '$ 1.200', 'nuevo' => '$ 1.500']],
            $historial[0]['valores'],
        );
    }

    public function testGuardarUnaCreacionSinCambiosNoRegistraUnCambio(): void
    {
        $valores = ['nombre' => 'Cartera de corbatas', 'precio' => '$ 1.200'];

        $this->cambios->registrar($this->creacion, Cambios::ADMIN, 'Agustina', $valores, $valores);

        $this->assertSame([], $this->cambios->historial($this->creacion));
    }

    public function testLosValoresSeComparanEnSuFormaCanonica(): void
    {
        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina',
            ['medidas' => null, 'destacada' => 1, 'clasificacion' => [['accesorios', 'con-corbatas']]],
            ['medidas' => '', 'destacada' => '1', 'clasificacion' => [1 => ['accesorios', 'con-corbatas']]],
        );

        $this->assertSame([], $this->cambios->historial($this->creacion));
    }

    public function testCambiarElOrdenDeLaClasificacionEsUnCambioDeLaClasificacionEntera(): void
    {
        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina',
            ['clasificacion' => [['accesorios', 'con-corbatas'], ['oportunidades', null]]],
            ['clasificacion' => [['oportunidades', null], ['accesorios', 'con-corbatas']]],
        );

        $this->assertSame(
            [[
                'valor' => 'clasificacion',
                'anterior' => [['accesorios', 'con-corbatas'], ['oportunidades', null]],
                'nuevo' => [['oportunidades', null], ['accesorios', 'con-corbatas']],
            ]],
            $this->cambios->historial($this->creacion)[0]['valores'],
        );
    }

    public function testUnCambioDelAdminSobreUnValorImportadoNoCambiaElUltimoImportado(): void
    {
        $importacion = $this->importacion();
        $this->cambios->registrar(
            $this->creacion, Cambios::IMPORTACION, 'Agustina',
            ['precio' => '$ 1.200'], ['precio' => '$ 1.300'], $importacion,
        );
        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina',
            ['precio' => '$ 1.300'], ['precio' => '$ 1.500'],
        );

        $this->assertSame('admin', $this->cambios->origenDelUltimoCambio($this->creacion, 'precio'));
        $this->assertSame('$ 1.300', $this->cambios->ultimoImportado($this->creacion, 'precio'));
        $this->assertSame($importacion, $this->cambios->historial($this->creacion)[1]['importacion_id']);
    }

    public function testElHistorialTraeDeCadaCambioSuImportacionParaNombrarla(): void
    {
        $importacion = $this->importacion('takeout', null);
        $this->cambios->registrar($this->creacion, Cambios::IMPORTACION, 'Agustina', ['precio' => null], ['precio' => '$ 900'], $importacion);
        $this->cambios->registrar($this->creacion, Cambios::ADMIN, 'Admin', ['precio' => '$ 900'], ['precio' => '$ 950']);

        [$admin, $importado] = $this->cambios->historial($this->creacion);

        $this->assertSame('takeout', $importado['importacion_fuente']);
        $this->assertNull($importado['importacion_archivo']);
        $this->assertNotNull($importado['importacion_fecha']);
        $this->assertNull($admin['importacion_fuente']);
    }

    public function testUnCambioDeUnaImportacionTieneQueDecirDeQueImportacionViene(): void
    {
        $this->expectException(DomainException::class);

        $this->cambios->registrar($this->creacion, Cambios::IMPORTACION, 'Agustina', ['precio' => null], ['precio' => '$ 900']);
    }

    public function testUnCambioDeUnAgenteNoPerteneceAUnaImportacion(): void
    {
        $this->expectException(DomainException::class);

        $this->cambios->registrar(
            $this->creacion, Cambios::AGENTE, 'agente', ['precio' => null], ['precio' => '$ 900'], $this->importacion(),
        );
    }

    public function testCambiarElCodigoDeUnaCreacionQuedaEnElHistorial(): void
    {
        $catalogo = new Catalogo($this->db);
        $antes = Valores::de($catalogo->porCodigo('ACC-001'));
        $this->db->exec("UPDATE creaciones SET codigo = 'OPO-001' WHERE codigo = 'ACC-001'");

        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina', $antes, Valores::de($catalogo->porCodigo('OPO-001')),
        );

        $this->assertSame(
            [['valor' => 'codigo', 'anterior' => 'ACC-001', 'nuevo' => 'OPO-001']],
            $this->cambios->historial($this->creacion)[0]['valores'],
        );
    }

    public function testUnaSubcategoriaVaciaEnLaClasificacionEsNull(): void
    {
        $this->cambios->registrar(
            $this->creacion, Cambios::ADMIN, 'Agustina',
            ['clasificacion' => [['oportunidades', null]]],
            ['clasificacion' => [['oportunidades', '']]],
        );

        $this->assertSame([], $this->cambios->historial($this->creacion));
    }

    public function testUnOrigenDesconocidoSeRechaza(): void
    {
        $this->expectException(DomainException::class);

        $this->cambios->registrar($this->creacion, 'planilla', 'Agustina', ['precio' => null], ['precio' => '$ 900']);
    }

    public function testUnaImportacionDelTakeoutNoTieneArchivo(): void
    {
        $importacion = $this->importacion('takeout', null);

        $this->cambios->registrar(
            $this->creacion, Cambios::IMPORTACION, 'Agustina',
            ['medios' => []], ['medios' => [['tipo' => 'foto', 'hash' => 'aaaa']]], $importacion,
        );

        $this->assertSame([['tipo' => 'foto', 'hash' => 'aaaa']], $this->cambios->ultimoImportado($this->creacion, 'medios'));
    }

    public function testUnValorQueLaImportacionDejoVacioFueImportadoAunqueSuUltimoImportadoSeaNull(): void
    {
        $this->assertFalse($this->cambios->fueImportado($this->creacion, 'precio'));

        $this->cambios->registrar(
            $this->creacion, Cambios::IMPORTACION, 'Agustina',
            ['precio' => '$ 1.200'], ['precio' => ''], $this->importacion(),
        );

        $this->assertTrue($this->cambios->fueImportado($this->creacion, 'precio'));
        $this->assertNull($this->cambios->ultimoImportado($this->creacion, 'precio'));
        $this->assertFalse($this->cambios->fueImportado($this->creacion, 'nombre'));
    }

    public function testElUltimoImportadoSaleDeLaUltimaImportacionQueTocoEseValor(): void
    {
        $this->cambios->registrar(
            $this->creacion, Cambios::IMPORTACION, 'Agustina',
            ['precio' => '$ 1.200', 'nombre' => 'Cartera'], ['precio' => '$ 1.300', 'nombre' => 'Cartera'], $this->importacion(),
        );
        $this->cambios->registrar(
            $this->creacion, Cambios::IMPORTACION, 'Agustina',
            ['nombre' => 'Cartera'], ['nombre' => 'Cartera de corbatas'], $this->importacion(),
        );
        $this->cambios->registrar(
            $this->creacion, Cambios::AGENTE, 'agente', ['nombre' => 'Cartera de corbatas'], ['nombre' => 'Cartera roja'],
        );

        $this->assertSame('$ 1.300', $this->cambios->ultimoImportado($this->creacion, 'precio'));
        $this->assertSame('Cartera de corbatas', $this->cambios->ultimoImportado($this->creacion, 'nombre'));
        $this->assertSame('importacion', $this->cambios->origenDelUltimoCambio($this->creacion, 'precio'));
        $this->assertSame('agente', $this->cambios->origenDelUltimoCambio($this->creacion, 'nombre'));
        $this->assertNull($this->cambios->origenDelUltimoCambio($this->creacion, 'medidas'));
    }

    private function importacion(string $fuente = 'planilla', ?string $archivo = 'catalogo.ods'): int
    {
        $this->db->prepare("INSERT INTO importaciones (fuente, archivo, estado, autor) VALUES (?, ?, 'aplicada', ?)")
            ->execute([$fuente, $archivo, 'Agustina']);

        return (int) $this->db->lastInsertId();
    }
}
