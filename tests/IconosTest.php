<?php

declare(strict_types=1);

namespace Tests;

use App\Twig\Iconos;
use PHPUnit\Framework\TestCase;

final class IconosTest extends TestCase
{
    private Iconos $iconos;

    protected function setUp(): void
    {
        $this->iconos = new Iconos(__DIR__ . '/../app/templates/iconos');
    }

    public function testDevuelveElSvgInlineListoParaEstilarConCss(): void
    {
        $svg = $this->iconos->svg('map-pin');

        $this->assertStringStartsWith('<svg class="icono" aria-hidden="true" focusable="false"', $svg);
        $this->assertStringEndsWith('</svg>', $svg);
        $this->assertStringContainsString('viewBox="0 0 24 24"', $svg);
        $this->assertStringContainsString('stroke="currentColor"', $svg);
        $this->assertStringNotContainsString('width="24"', $svg);
        $this->assertStringNotContainsString('height="24"', $svg);
        $this->assertStringNotContainsString('icon-tabler', $svg);
    }

    public function testSacaLaDeclaracionXmlYLosComentarios(): void
    {
        $dir = sys_get_temp_dir() . '/iconos-' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/prueba.svg', "<?xml version=\"1.0\"?>\n<!-- de Tabler -->\n<svg width=\"24\" height=\"24\" viewBox=\"0 0 24 24\"><!-- trazo --><path d=\"M0 0\"/></svg>\n");

        $svg = (new Iconos($dir))->svg('prueba');

        $this->assertSame('<svg class="icono" aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M0 0"/></svg>', $svg);
    }

    public function testUnIconoQueNoExisteDevuelveUnComentario(): void
    {
        $this->assertSame('<!-- falta el ícono "no-existe" en app/templates/iconos -->', $this->iconos->svg('no-existe'));
    }

    public function testNoSaleDeLaCarpetaDeIconos(): void
    {
        $this->assertStringStartsWith('<!-- falta el ícono', $this->iconos->svg('../iconos/map-pin'));
        $this->assertStringNotContainsString('<svg', $this->iconos->svg('../../../composer'));
    }

    public function testEscapaElNombreEnElComentario(): void
    {
        $this->assertSame('<!-- falta el ícono "--&gt;&lt;script&gt;" en app/templates/iconos -->', $this->iconos->svg('--><script>'));
    }
}
