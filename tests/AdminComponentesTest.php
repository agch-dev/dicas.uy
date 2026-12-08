<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Vistas;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

/** Lo que una pantalla nueva del admin usa del marco: layouts/admin.twig y admin/componentes.twig. */
final class AdminComponentesTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $this->twig = Vistas::crear(SitioTest::sitio(), new Navegacion(fn () => 3, fn () => false), base: '', cache: false)->getEnvironment();
        $this->twig->addGlobal('csrf', str_repeat('a', 64));
    }

    public function testUnaPantallaDeEdicionLlevaVolverYLaAccionPrincipalEnLaBarraDelCelular(): void
    {
        $html = $this->pantalla("
            {% set seccion = 'creaciones' %}
            {% set titulo = 'Collar de flores en tela' %}
            {% set volver = { href: '/admin/creaciones', texto: 'Creaciones' } %}
            {% set accion = { texto: 'Guardar', form: 'creacion' } %}
        ");

        $this->assertMatchesRegularExpression('#<header class="barra[^"]*">\s*<a href="/admin/creaciones"[^>]*><svg[^>]*>.*?</svg>Volver</a>#s', $html);
        $this->assertStringContainsString('<button form="creacion" class="barra-accion">Guardar</button>', $html);
        $this->assertStringNotContainsString('popovertarget="menu-admin"', $html);
        // En computadora, el link vuelve con el nombre de la pantalla anterior
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones"[^>]*><svg[^>]*>.*?</svg>Creaciones</a>#s', $html);
    }

    public function testLaAccionPrincipalPuedeSerUnLink(): void
    {
        $html = $this->pantalla("
            {% set titulo = 'Foto de la Categoría' %}
            {% set volver = { href: '/admin/categorias/flores', texto: 'Flores' } %}
            {% set accion = { texto: 'Listo', href: '/admin/categorias/flores' } %}
        ");

        $this->assertStringContainsString('<a href="/admin/categorias/flores" class="barra-accion">Listo</a>', $html);
    }

    public function testElEncabezadoLlevaTituloBajadaYAcciones(): void
    {
        $html = $this->pantalla("
            {% set seccion = 'creaciones' %}
            {% set titulo = 'Creaciones' %}
            {% set bajada = '156 en total' %}
            {% block acciones %}<a class=\"boton boton-primario\" href=\"#\">Nueva Creación</a>{% endblock %}
            {% block acciones_barra %}<button>⋯</button>{% endblock %}
        ");

        $this->assertMatchesRegularExpression('#<h1[^>]*>Creaciones</h1>\s*<p[^>]*>156 en total</p>\s*</div>\s*<a class="boton boton-primario"#', $html);
        $this->assertMatchesRegularExpression('#<p class="barra-titulo">Creaciones</p>\s*<span class="flex-1"></span>\s*<button>⋯</button>#', $html);
    }

    public function testElCampoMuestraSuLabelYSuError(): void
    {
        $html = $this->componente("ui.campo({ nombre: 'nombre', etiqueta: 'Nombre', valor: 'Collar \"Ñandú\"', error: 'Falta el nombre.' })");

        $this->assertStringContainsString('<div class="campo con-error">', $html);
        $this->assertStringContainsString('<label for="campo-nombre">Nombre</label>', $html);
        $this->assertStringContainsString('<input type="text" id="campo-nombre" name="nombre" aria-invalid="true" aria-describedby="campo-nombre-error" value="Collar &quot;Ñandú&quot;">', $html);
        $this->assertStringContainsString('<p id="campo-nombre-error" class="campo-error">Falta el nombre.</p>', $html);
    }

    public function testUnCampoSinErrorNoSeMarca(): void
    {
        $html = $this->componente("ui.campo({ nombre: 'descripcion_larga', etiqueta: 'Descripción larga', tipo: 'textarea', valor: 'Hecho a mano' })");

        $this->assertStringContainsString('<div class="campo">', $html);
        $this->assertStringContainsString('<textarea id="campo-descripcion_larga" name="descripcion_larga" rows="4">Hecho a mano</textarea>', $html);
        $this->assertStringNotContainsString('aria-invalid', $html);
    }

    public function testLaPillDeEstadoTomaElTonoDeCadaEstado(): void
    {
        $tonos = [
            'Publicada' => 'verde', 'Nueva' => 'verde',
            'Oculta' => 'gris',
            'Por encargo' => 'ambar',
            'Sin stock' => 'rojo', 'Discrepancia' => 'rojo', 'Error' => 'rojo',
        ];

        foreach ($tonos as $estado => $tono) {
            $this->assertSame("<span class=\"pill {$tono}\">{$estado}</span>", trim($this->componente("ui.pill('{$estado}')")));
        }
        $this->assertSame('<span class="pill neutra">Con cambios</span>', trim($this->componente("ui.pill('Con cambios')")));
    }

    public function testElChipDeFiltroLlevaSuContadorYMarcaElActivo(): void
    {
        $activo = $this->componente("ui.chip({ texto: 'Todas', cantidad: 156, href: '?', activo: true })");
        $otro = $this->componente("ui.chip({ texto: 'Ocultas', cantidad: 14, href: '?filtro=ocultas' })");

        $this->assertSame('<a href="?" class="chip" aria-current="true">Todas <span class="chip-cantidad">156</span></a>', trim($activo));
        $this->assertSame('<a href="?filtro=ocultas" class="chip">Ocultas <span class="chip-cantidad">14</span></a>', trim($otro));
    }

    public function testElControlSegmentadoEsUnGrupoDeOpcionesConUnaElegida(): void
    {
        $html = $this->componente("ui.segmentado({ nombre: 'estado', etiqueta: 'Estado', opciones: { publicada: 'Publicada', oculta: 'Oculta' }, valor: 'oculta' })");

        $this->assertMatchesRegularExpression('#<fieldset class="campo">\s*<legend>Estado</legend>\s*<div class="segmentado">#', $html);
        $this->assertStringContainsString('<label><input type="radio" name="estado" value="publicada"><span>Publicada</span></label>', $html);
        $this->assertStringContainsString('<label><input type="radio" name="estado" value="oculta" checked><span>Oculta</span></label>', $html);
    }

    public function testLasPestanasMarcanLaActiva(): void
    {
        $html = $this->componente("ui.pestanas([{ texto: 'Datos', href: '/admin/creaciones/1' }, { texto: 'Historial · 4 Cambios', href: '/admin/creaciones/1/historial' }], 'Datos')");

        $this->assertStringContainsString('<a href="/admin/creaciones/1" class="pestana" aria-current="page">Datos</a>', $html);
        $this->assertStringContainsString('<a href="/admin/creaciones/1/historial" class="pestana">Historial · 4 Cambios</a>', $html);
        $this->assertStringContainsString('<nav class="pestanas"', $html);
    }

    private function pantalla(string $definiciones): string
    {
        return $this->twig->createTemplate("{% extends 'layouts/admin.twig' %}" . $definiciones)->render();
    }

    private function componente(string $llamada): string
    {
        return $this->twig->createTemplate("{% import 'admin/componentes.twig' as ui %}{{ " . $llamada . " }}")->render();
    }
}
