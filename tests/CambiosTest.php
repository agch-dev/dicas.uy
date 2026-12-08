<?php

declare(strict_types=1);

namespace Tests;

use App\Cambios;
use App\Catalogo;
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

    private function importacion(): int
    {
        $this->db->exec("INSERT INTO importaciones (fuente, archivo, autor) VALUES ('planilla', 'catalogo.ods', 'Agustina')");

        return (int) $this->db->lastInsertId();
    }
}
