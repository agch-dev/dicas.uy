<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Historial;
use PHPUnit\Framework\TestCase;

/** El historial de Cambios de una Creación como lo muestra su pestaña Historial: sin slugs ni JSON. */
final class HistorialTest extends TestCase
{
    private const LUGARES = [
        'accesorios' => ['texto' => 'Accesorios', 'corto' => 'Accesorios'],
        'accesorios/collares' => ['texto' => 'Accesorios › Collares', 'corto' => 'Collares'],
        'oportunidades' => ['texto' => 'Oportunidades', 'corto' => 'Oportunidades'],
    ];

    public function testUnCambioDelAdminTieneSuOrigenFechaYAutorYCadaValorConElAnteriorYElNuevo(): void
    {
        [$cambio] = $this->historial([$this->cambio('admin', [
            ['valor' => 'disponibilidad', 'anterior' => 'por_encargo', 'nuevo' => 'disponible'],
            ['valor' => 'precio', 'anterior' => '$850', 'nuevo' => '$890'],
        ])]);

        $this->assertSame('admin', $cambio['origen']);
        $this->assertSame('Admin', $cambio['pill']);
        $this->assertSame('12 dic 2026, 18:40', $cambio['fecha']);
        $this->assertSame('Admin', $cambio['autor']);
        $this->assertNull($cambio['importacion']);
        $this->assertSame([
            ['campo' => 'Disponibilidad', 'tipo' => 'texto', 'anterior' => 'Por encargo', 'nuevo' => 'Disponible'],
            ['campo' => 'Precio', 'tipo' => 'texto', 'anterior' => '$850', 'nuevo' => '$890'],
        ], $cambio['valores']);
    }

    public function testLosValoresVaciosElEstadoYDestacadaSeLeen(): void
    {
        [$cambio] = $this->historial([$this->cambio('admin', [
            ['valor' => 'codigo', 'anterior' => null, 'nuevo' => 'ACC-001'],
            ['valor' => 'estado', 'anterior' => 'oculta', 'nuevo' => 'publicada'],
            ['valor' => 'destacada', 'anterior' => false, 'nuevo' => true],
        ])]);

        $this->assertSame([
            ['campo' => 'Código', 'tipo' => 'texto', 'anterior' => '—', 'nuevo' => 'ACC-001'],
            ['campo' => 'Estado', 'tipo' => 'texto', 'anterior' => 'Oculta', 'nuevo' => 'Publicada'],
            ['campo' => 'Destacada', 'tipo' => 'texto', 'anterior' => 'No', 'nuevo' => 'Sí'],
        ], $cambio['valores']);
    }

    public function testLaClasificacionEsUnaListaDeLugaresConSusNombres(): void
    {
        [$cambio] = $this->historial([$this->cambio('admin', [
            ['valor' => 'clasificacion', 'anterior' => [['accesorios', 'collares']], 'nuevo' => [['oportunidades', null], ['accesorios', 'collares']]],
        ])]);

        $this->assertSame(
            ['campo' => 'Clasificación', 'tipo' => 'lista', 'anterior' => ['Accesorios › Collares'], 'nuevo' => ['Oportunidades', 'Accesorios › Collares']],
            $cambio['valores'][0],
        );
    }

    public function testUnLugarQueYaNoExisteSeMuestraConSuSlug(): void
    {
        [$cambio] = $this->historial([$this->cambio('admin', [
            ['valor' => 'clasificacion', 'anterior' => null, 'nuevo' => [['mesa', 'vieja']]],
        ])]);

        $this->assertNull($cambio['valores'][0]['anterior'], 'una Creación nueva no tenía Clasificación');
        $this->assertSame(['mesa › vieja'], $cambio['valores'][0]['nuevo']);
    }

    public function testUnaCreacionNuevaNoTeniaMediosYUnaSinFotosTieneLaListaVacia(): void
    {
        [$cambio] = $this->historial([$this->cambio('importacion', [
            ['valor' => 'medios', 'anterior' => null, 'nuevo' => []],
        ], importacion: ['id' => 1, 'fuente' => 'planilla', 'archivo' => 'catalogo.ods', 'fecha' => '2026-11-20 09:30:00'])]);

        $this->assertNull($cambio['valores'][0]['anterior']);
        $this->assertSame([], $cambio['valores'][0]['nuevo']);
    }

    public function testLosMediosSonMiniaturasConElArchivoQueTienenHoy(): void
    {
        $hash = str_repeat('a', 64);
        $historial = [$this->cambio('importacion', [
            ['valor' => 'medios', 'anterior' => [], 'nuevo' => [
                ['tipo' => 'foto', 'hash' => $hash],
                ['tipo' => 'reel', 'hash' => str_repeat('b', 64)],
                ['tipo' => 'foto', 'archivo' => 'subida-en-el-admin'],
            ]],
        ], importacion: ['id' => 7, 'fuente' => 'takeout', 'archivo' => null, 'fecha' => '2026-11-28 21:05:00'])];

        $this->assertSame([str_repeat('a', 64), str_repeat('b', 64)], Historial::hashes($historial));

        [$cambio] = (new Historial(self::LUGARES, [$hash => 'collar-1']))->cambios($historial);

        $this->assertSame(['campo' => 'Fotos y Reels', 'tipo' => 'medios', 'anterior' => [], 'nuevo' => [
            ['tipo' => 'foto', 'archivo' => 'collar-1'],
            ['tipo' => 'reel', 'archivo' => null],
            ['tipo' => 'foto', 'archivo' => 'subida-en-el-admin'],
        ]], $cambio['valores'][0]);
    }

    public function testUnCambioDeUnaImportacionLlevaASuImportacion(): void
    {
        [$planilla, $takeout] = $this->historial([
            $this->cambio('importacion', [], importacion: ['id' => 3, 'fuente' => 'planilla', 'archivo' => 'catalogo.ods', 'fecha' => '2026-12-03 10:12:00']),
            $this->cambio('importacion', [], importacion: ['id' => 2, 'fuente' => 'takeout', 'archivo' => null, 'fecha' => '2026-11-28 21:05:00']),
        ]);

        $this->assertSame('Importación', $planilla['pill']);
        $this->assertSame('file-spreadsheet', $planilla['icono']);
        $this->assertSame(['id' => 3, 'texto' => 'Planilla catalogo.ods · 3 dic'], $planilla['importacion']);
        $this->assertSame('library-photo', $takeout['icono']);
        $this->assertSame(['id' => 2, 'texto' => 'Fotos (Takeout) · 28 nov'], $takeout['importacion']);
    }

    public function testUnCambioDeUnAgenteTieneSuPill(): void
    {
        [$cambio] = $this->historial([$this->cambio('agente', [])]);

        $this->assertSame('Agente', $cambio['pill']);
        $this->assertNull($cambio['importacion']);
    }

    private function historial(array $historial): array
    {
        return (new Historial(self::LUGARES, []))->cambios($historial);
    }

    /**
     * Un Cambio como lo da Cambios::historial.
     *
     * @param ?array{id: int, fuente: string, archivo: ?string, fecha: string} $importacion
     */
    private function cambio(string $origen, array $valores, ?array $importacion = null): array
    {
        return [
            'id' => 1,
            'creacion_id' => 1,
            'origen' => $origen,
            'importacion_id' => $importacion['id'] ?? null,
            'autor' => $origen === 'agente' ? 'Agente' : 'Admin',
            'created_at' => '2026-12-12 18:40:00',
            'valores' => $valores,
            'importacion_fuente' => $importacion['fuente'] ?? null,
            'importacion_archivo' => $importacion['archivo'] ?? null,
            'importacion_fecha' => $importacion['fecha'] ?? null,
        ];
    }
}
