<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Calendario;
use PHPUnit\Framework\TestCase;
use Tests\SitioTest;

final class CalendarioTest extends TestCase
{
    /**
     * feria-2026.ics salió de las funciones de agendar.php (dicas-landing) con los mismos datos.
     * El título largo con acentos fuerza el corte de línea justo en la «ú» de «únicas».
     */
    public function testReproduceElCalendarioDeAgendarPhp(): void
    {
        $calendario = new Calendario([
            'titulo' => 'Feria Navideña de Artesanías; Diseño, Regalitos y Creaciones únicas hechas en Malvín',
            'dias' => [
                ['fecha' => '2026-11-20', 'abre' => '17:00', 'cierra' => '20:00'],
                ['fecha' => '2026-11-21', 'abre' => '11:00', 'cierra' => '20:00'],
                ['fecha' => '2026-11-22', 'abre' => '11:00', 'cierra' => '19:30'],
            ],
            'calle' => 'Yacó 1478',
            'esquina' => 'Almería',
            'barrio' => 'Malvín',
            'mapa_url' => 'https://maps.app.goo.gl/D57WLyyS19YztY8N6',
        ], SitioTest::sitio());

        $this->assertSame(
            file_get_contents(__DIR__ . '/../fixtures/feria-2026.ics'),
            $calendario->ics(new \DateTimeImmutable('2026-12-08 12:00', new \DateTimeZone('America/Montevideo'))),
        );
    }

    public function testEscapaLaBarraYLosSaltosDeLinea(): void
    {
        $calendario = new Calendario([
            'titulo' => 'Feria',
            'dias' => [['fecha' => '2026-11-20', 'abre' => '17:00', 'cierra' => '20:00']],
            'calle' => 'Yacó 1478\\B',
            'barrio' => "Malvín\nNorte",
            'mapa_url' => 'https://maps.app.goo.gl/D57WLyyS19YztY8N6',
        ], SitioTest::sitio());

        $this->assertStringContainsString(
            "\r\nLOCATION:Yacó 1478\\\\B\\, Malvín\\nNorte\\, Montevideo\r\n",
            $calendario->ics(new \DateTimeImmutable()),
        );
        $this->assertSame('feria-dicas-2026-11-20.ics', $calendario->nombreArchivo());
    }
}
