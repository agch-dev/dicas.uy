<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use PHPUnit\Framework\TestCase;
use Slim\Factory\AppFactory;
use Slim\Interfaces\RouteParserInterface;

/** La navegación del admin sale de los nombres de las rutas de routes.php. */
final class NavegacionTest extends TestCase
{
    private RouteParserInterface $rutas;

    protected function setUp(): void
    {
        $app = AppFactory::create();
        $app->setBasePath('/galeria');
        (require __DIR__ . '/../app/routes.php')($app);
        $this->rutas = $app->getRouteCollector()->getRouteParser();
    }

    public function testLosLinksSalenDeLasRutasConLaSubcarpeta(): void
    {
        $items = $this->navegacion()->enRuta($this->rutas, 'admin.creaciones')->items();

        $this->assertSame(
            ['Creaciones' => '/galeria/admin/creaciones', 'Categorías' => '/galeria/admin/categorias', 'Contenido del sitio' => '/galeria/admin/contenido'],
            array_column($items, 'href', 'texto'),
        );
    }

    public function testUnaRutaQueCuelgaDeUnItemLoMarcaActivo(): void
    {
        $activos = fn (?string $ruta) => array_column(
            array_filter($this->navegacion()->enRuta($this->rutas, $ruta)->items(), fn ($item) => $item['activo']),
            'texto',
        );

        $this->assertSame(['Categorías'], $activos('admin.categorias'));
        $this->assertSame(['Creaciones'], $activos('admin.creaciones.editar'));
        $this->assertSame([], $activos('admin.creacionesx'));
        $this->assertSame([], $activos('admin.muestrario'));
        $this->assertSame([], $activos(null));
    }

    public function testElTotalSePideUnaSolaVez(): void
    {
        $pedidos = 0;
        $navegacion = (new Navegacion(function () use (&$pedidos) { $pedidos++; return 7; }, fn () => false))->enRuta($this->rutas, null);

        $navegacion->items();
        $navegacion->items();

        $this->assertSame('7', $navegacion->items()[0]['nota']);
        $this->assertSame(1, $pedidos);
    }

    private function navegacion(): Navegacion
    {
        return new Navegacion(fn () => 0, fn () => false);
    }
}
