<?php

declare(strict_types=1);

namespace Tests;

use App\Sitio;
use PHPUnit\Framework\TestCase;

final class SitioTest extends TestCase
{
    public function testArmaElLinkDeInstagram(): void
    {
        $this->assertSame('https://www.instagram.com/dicas.uy/', self::sitio()->instagramUrl());
    }

    public function testArmaElLinkDeWhatsappConElMensajePrecargado(): void
    {
        $this->assertSame(
            'https://wa.me/59898796918?text=%C2%A1Hola%21%20Quer%C3%ADa%20consultarte%20por%20',
            self::sitio()->whatsappUrl(),
        );
    }

    public function testElMensajeDeWhatsappPuedeTerminarConLoQueSeConsulta(): void
    {
        $this->assertSame(
            'https://wa.me/59898796918?text=%C2%A1Hola%21%20Quer%C3%ADa%20consultarte%20por%20Collar%20%28ACC-010%29',
            self::sitio()->whatsappUrl('Collar (ACC-010)'),
        );
    }

    public function testLaConfiguracionDelRepoTieneTodosLosDatos(): void
    {
        $sitio = Sitio::load(__DIR__ . '/../app/sitio.php');

        $this->assertSame('https://dicas.uy', $sitio->url);
        $this->assertSame('dicas.uy', $sitio->instagram);
        $this->assertSame('098 796918', $sitio->telefonoVisible);
        $this->assertSame('Malvín, Montevideo', $sitio->zona);
        $this->assertSame('America/Montevideo', $sitio->zonaHoraria);
    }

    public function testLaCiudadEsLaUltimaParteDeLaZona(): void
    {
        $this->assertSame('Montevideo', self::sitio()->ciudad());
        $this->assertSame('Montevideo', self::sitio(zona: 'Montevideo')->ciudad());
    }

    public static function sitio(string $nombre = 'DICAS', string $zona = 'Malvín, Montevideo'): Sitio
    {
        return new Sitio(
            url: 'https://dicas.uy',
            nombre: $nombre,
            titulo: 'DICAS · Creaciones artesanales hechas a mano en Montevideo',
            instagram: 'dicas.uy',
            whatsappNumero: '59898796918',
            telefonoVisible: '098 796918',
            whatsappMensaje: '¡Hola! Quería consultarte por ',
            zona: $zona,
            zonaHoraria: 'America/Montevideo',
        );
    }
}
