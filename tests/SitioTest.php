<?php

declare(strict_types=1);

namespace Tests;

use App\Sitio;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Routing\RouteContext;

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

    public function testElLinkDeWhatsappPuedeLlevarOtroMensaje(): void
    {
        $this->assertSame(
            'https://wa.me/59898796918?text=%C2%A1Hola%21%20Me%20interesa%20%2ACollar%2A%20%28ACC-010%29%3A%20https%3A%2F%2Fdicas.uy%2Fcatalogo%2Fproducto%2Fcollar',
            self::sitio()->whatsappUrl('¡Hola! Me interesa *Collar* (ACC-010): https://dicas.uy/catalogo/producto/collar'),
        );
    }

    public function testLaUrlDeUnaCreacionEsLaDelSitioDondeSeAbre(): void
    {
        $pedido = (new ServerRequestFactory())->createServerRequest('GET', 'http://staging.example:8080/dicas/catalogo?x=1');

        $this->assertSame(
            'http://staging.example:8080/dicas/catalogo/producto/collar',
            self::sitio()->urlDeCreacion($pedido->withAttribute(RouteContext::BASE_PATH, '/dicas'), 'collar'),
        );
        $this->assertSame(
            'http://staging.example:8080/catalogo/producto/collar',
            self::sitio()->urlDeCreacion($pedido, 'collar'),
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
