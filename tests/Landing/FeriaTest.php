<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Feria;
use PHPUnit\Framework\TestCase;
use Tests\SitioTest;

final class FeriaTest extends TestCase
{
    public function testElAnioSaleDeLaPrimeraFecha(): void
    {
        $feria = $this->feria(['2026-11-20', '2026-11-21', '2026-11-22']);

        $this->assertSame('Feria Navideña 2026', $feria->tituloConAnio());
        $this->assertSame('Feria 2026', $feria->menu());
    }

    public function testDiasConsecutivos(): void
    {
        $feria = $this->feria(['2026-11-20', '2026-11-21', '2026-11-22']);

        $this->assertSame('Feria Navideña · 20, 21 y 22 de noviembre', $feria->etiquetaPortada());
        $this->assertSame(['principal' => 'Vie 20 a dom 22', 'secundario' => 'de noviembre'], $feria->datoFechas());
    }

    public function testLasFechasSolasSonLasDeLaEtiqueta(): void
    {
        // Las muestra el formulario del admin debajo de los días
        $this->assertSame('20, 21 y 22 de noviembre', $this->feria(['2026-11-20', '2026-11-21', '2026-11-22'])->fechasEnTexto());
        $this->assertSame('30 de noviembre y 1 de diciembre', $this->feria(['2026-11-30', '2026-12-01'])->fechasEnTexto());
    }

    public function testDiasNoConsecutivos(): void
    {
        $feria = $this->feria(['2026-11-20', '2026-11-22']);

        $this->assertSame('Feria Navideña · 20 y 22 de noviembre', $feria->etiquetaPortada());
        $this->assertSame(['principal' => 'Vie 20 y dom 22', 'secundario' => 'de noviembre'], $feria->datoFechas());
    }

    public function testTresDiasNoConsecutivos(): void
    {
        $feria = $this->feria(['2026-11-20', '2026-11-21', '2026-11-23']);

        $this->assertSame(['principal' => 'Vie 20, sáb 21 y lun 23', 'secundario' => 'de noviembre'], $feria->datoFechas());
    }

    public function testCruceDeMesNombraCadaMes(): void
    {
        $feria = $this->feria(['2025-11-30', '2025-12-01']);

        $this->assertSame('Feria Navideña · 30 de noviembre y 1 de diciembre', $feria->etiquetaPortada());
        $this->assertSame(['principal' => 'Dom 30 a lun 1', 'secundario' => 'de noviembre a diciembre'], $feria->datoFechas());
    }

    public function testUnSoloDia(): void
    {
        $feria = $this->feria(['2026-11-21']);

        $this->assertSame('Feria Navideña · 21 de noviembre', $feria->etiquetaPortada());
        $this->assertSame(['principal' => 'Sáb 21', 'secundario' => 'de noviembre'], $feria->datoFechas());
    }

    public function testSeUsaSetiembre(): void
    {
        $feria = $this->feria(['2027-09-04', '2027-09-05']);

        $this->assertSame('Feria Navideña · 4 y 5 de setiembre', $feria->etiquetaPortada());
        $this->assertSame(['principal' => 'Sáb 4 a dom 5', 'secundario' => 'de setiembre'], $feria->datoFechas());
        $this->assertSame('Feria 2027', $feria->menu());
    }

    public function testDireccion(): void
    {
        $feria = $this->feria(['2026-11-20']);

        $this->assertSame(['principal' => 'Yacó 1478', 'secundario' => 'esq. Almería, Malvín'], $feria->datoDireccion());
        $this->assertSame('Yacó 1478 esq. Almería, Malvín, Montevideo', $feria->direccionCompleta());
    }

    public function testDireccionSinEsquina(): void
    {
        $feria = $this->feria(['2026-11-20'], ['esquina' => '']);

        $this->assertSame(['principal' => 'Yacó 1478', 'secundario' => 'Malvín'], $feria->datoDireccion());
        $this->assertSame('Yacó 1478, Malvín, Montevideo', $feria->direccionCompleta());
    }

    public function testSinLinkDeMapsSeBuscaLaDireccionCompleta(): void
    {
        $this->assertSame(
            'https://www.google.com/maps/search/?api=1&query=Yac%C3%B3%201478%20esq.%20Almer%C3%ADa%2C%20Malv%C3%ADn%2C%20Montevideo',
            $this->feria(['2026-11-20'], ['mapa_url' => ''])->mapaUrl(),
        );
        $this->assertSame(
            'https://maps.app.goo.gl/D57WLyyS19YztY8N6',
            $this->feria(['2026-11-20'], ['mapa_url' => 'https://maps.app.goo.gl/D57WLyyS19YztY8N6'])->mapaUrl(),
        );
    }

    public function testLosHorariosDeCadaDia(): void
    {
        $feria = $this->feria([], ['dias' => [
            ['fecha' => '2026-11-20', 'abre' => '17:00', 'cierra' => '20:00'],
            ['fecha' => '2026-12-01', 'abre' => '10:30', 'cierra' => '19:45'],
        ]]);

        $dias = $feria->dias();

        $this->assertSame(['numero' => '20', 'nombre' => 'Viernes', 'mes' => 'de noviembre', 'horario' => '17 a 20 hs'], array_diff_key($dias[0], ['abre' => 0, 'cierra' => 0]));
        $this->assertSame(['numero' => '1', 'nombre' => 'Martes', 'mes' => 'de diciembre', 'horario' => '10:30 a 19:45 hs'], array_diff_key($dias[1], ['abre' => 0, 'cierra' => 0]));
        $this->assertSame('2026-11-20T17:00:00-03:00', $dias[0]['abre']->format('c'));
        $this->assertSame('2026-12-01T19:45:00-03:00', $dias[1]['cierra']->format('c'));
    }

    public function testEnModoAutoHayFeriaHastaElUltimoDiaInclusive(): void
    {
        $feria = $this->feria(['2026-11-20', '2026-11-21', '2026-11-22']);

        $this->assertTrue($feria->hayFeria('auto', $this->montevideo('2026-11-22 23:59')));
        $this->assertFalse($feria->hayFeria('auto', $this->montevideo('2026-11-23 00:00')));
    }

    public function testElModoAutoUsaLaHoraDeMontevideo(): void
    {
        $feria = $this->feria(['2026-11-22']);

        // 02:00 UTC del 23 son las 23:00 del 22 en Montevideo
        $this->assertTrue($feria->hayFeria('auto', new \DateTimeImmutable('2026-11-23 02:00', new \DateTimeZone('UTC'))));
    }

    public function testLosModosFijosIgnoranLaFecha(): void
    {
        $feria = $this->feria(['2026-11-22']);

        $this->assertTrue($feria->hayFeria('feria', $this->montevideo('2027-03-01 12:00')));
        $this->assertFalse($feria->hayFeria('sin feria', $this->montevideo('2026-11-21 12:00')));
    }

    public function testUnModoDesconocidoEsUnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('siempre');

        $this->feria(['2026-11-22'])->hayFeria('siempre', $this->montevideo('2026-11-21 12:00'));
    }

    public function testElLinkDelMenuSoloEstaSiHayFeria(): void
    {
        $feria = $this->feria(['2026-11-22']);

        $this->assertSame('Feria 2026', $feria->menuHoy('auto', $this->montevideo('2026-11-22 12:00')));
        $this->assertNull($feria->menuHoy('auto', $this->montevideo('2026-11-23 00:00')));
        $this->assertNull($feria->menuHoy('sin feria', $this->montevideo('2026-11-21 12:00')));
    }

    private function montevideo(string $momento): \DateTimeImmutable
    {
        return new \DateTimeImmutable($momento, new \DateTimeZone('America/Montevideo'));
    }

    /** @param list<string> $fechas */
    private function feria(array $fechas, array $cambios = []): Feria
    {
        return new Feria([
            'titulo' => 'Feria Navideña',
            'dias' => array_map(fn (string $fecha) => ['fecha' => $fecha, 'abre' => '11:00', 'cierra' => '20:00'], $fechas),
            'calle' => 'Yacó 1478',
            'esquina' => 'Almería',
            'barrio' => 'Malvín',
            ...$cambios,
        ], SitioTest::sitio());
    }
}
