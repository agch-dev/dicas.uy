<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Http\Middleware\MarcoAdmin;
use App\Vistas;
use Slim\Factory\AppFactory;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

/** Lo que una pantalla nueva del admin usa del marco: layouts/admin.twig y admin/componentes.twig. */
final class AdminComponentesTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $app = AppFactory::create();
        (require __DIR__ . '/../app/routes.php')($app);
        $rutas = $app->getRouteCollector()->getRouteParser();

        $this->twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false)->getEnvironment();
        MarcoAdmin::preparar($this->twig, (new Navegacion(fn () => 3, fn () => false))->enRuta($rutas, 'admin.creaciones'));
        $this->twig->addGlobal('csrf', str_repeat('a', 64));
    }

    public function testUnaPantallaDeEdicionLlevaVolverYLaAccionPrincipalEnLaBarraDelCelular(): void
    {
        $html = $this->pantalla("
            {% set titulo = 'Collar de flores en tela' %}
            {% set volver = { href: '/admin/creaciones', texto: 'Creaciones' } %}
            {% set accion = { texto: 'Guardar', form: 'creacion' } %}
        ");

        $this->assertMatchesRegularExpression('#<header class="barra[^"]*">\s*<a href="/admin/creaciones"[^>]*><svg[^>]*>.*?</svg>Volver</a>#s', $html);
        $this->assertStringContainsString('<button form="creacion" class="barra-accion">Guardar</button>', $html);
        $this->assertStringNotContainsString('popovertarget="menu-admin"', $html);
        // En computadora, el link vuelve con el nombre de la pantalla anterior
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones"[^>]*><svg[^>]*>.*?</svg>Creaciones</a>#s', $html);
        // Sin título en la barra, el h1 del encabezado se ve en todos los anchos
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertMatchesRegularExpression('#<header class="encabezado flex[^"]*">#', $html);
        $this->assertMatchesRegularExpression('#<h1 class="font-titulos[^"]*">Collar de flores en tela</h1>#', $html);
    }

    public function testElEncabezadoDeEdicionAceptaPortadaYDatosJuntoAlTitulo(): void
    {
        $html = $this->pantalla("
            {% set titulo = 'Collar de flores en tela' %}
            {% set volver = { href: '/admin/creaciones', texto: 'Creaciones' } %}
            {% block encabezado_inicio %}<img class=\"portada\" src=\"p.webp\" alt=\"\">{% endblock %}
            {% block encabezado_extra %}<p class=\"meta\">ACC-001 · Publicada · Último Cambio: 12 dic</p>{% endblock %}
        ");

        $this->assertMatchesRegularExpression('#<img class="portada"[^>]*>\s*<div[^>]*>\s*<h1[^>]*>Collar de flores en tela</h1>\s*<p class="meta">ACC-001 · Publicada · Último Cambio: 12 dic</p>#', $html);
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
            {% set titulo = 'Creaciones' %}
            {% set bajada = '156 en total' %}
            {% block acciones %}<a class=\"boton boton-primario\" href=\"#\">Nueva Creación</a>{% endblock %}
            {% block acciones_barra %}<button>⋯</button>{% endblock %}
        ");

        $this->assertMatchesRegularExpression('#<h1[^>]*>Creaciones</h1>\s*<p[^>]*>156 en total</p>\s*</div>\s*</div>\s*<div class="acciones[^"]*">\s*<a class="boton boton-primario"#', $html);
        $this->assertMatchesRegularExpression('#<h1 class="barra-titulo">Creaciones</h1>\s*<span class="flex-1"></span>\s*<button>⋯</button>#', $html);
    }

    public function testConAccionesElEncabezadoTambienSeVeEnElCelular(): void
    {
        $conAcciones = $this->pantalla("
            {% set titulo = 'Contenido del sitio' %}
            {% block acciones %}<button class=\"boton boton-primario\">Guardar y publicar</button>{% endblock %}
        ");
        $sinNada = $this->pantalla("{% set titulo = 'Categorías' %}");

        $this->assertMatchesRegularExpression('#<header class="encabezado flex[^"]*">#', $conAcciones);
        $this->assertMatchesRegularExpression('#<div class="acciones flex[^"]*">\s*<button class="boton boton-primario">Guardar y publicar</button>#', $conAcciones);
        $this->assertMatchesRegularExpression('#<header class="encabezado hidden lg:flex[^"]*">#', $sinNada);
    }

    public function testElCampoMuestraSuLabelYSuError(): void
    {
        $html = $this->componente("ui.campo({ nombre: 'nombre', etiqueta: 'Nombre', valor: 'Collar \"Ñandú\"', error: 'Falta el nombre.' })");

        $this->assertStringContainsString('<div class="campo con-error">', $html);
        $this->assertStringContainsString('<label for="campo-nombre">Nombre</label>', $html);
        $this->assertStringContainsString('<input type="text" id="campo-nombre" name="nombre" aria-invalid="true" aria-describedby="campo-nombre-error" value="Collar &quot;Ñandú&quot;">', $html);
        $this->assertStringContainsString('<p id="campo-nombre-error" class="campo-error">Falta el nombre.</p>', $html);
    }

    public function testUnCampoPuedeTenerSuPropioId(): void
    {
        $html = $this->componente("ui.campo({ nombre: 'feria[titulo]', id: 'feria-titulo', etiqueta: 'Título', error: 'Obligatorio.' })");

        $this->assertStringContainsString('<label for="feria-titulo">Título</label>', $html);
        $this->assertStringContainsString('<input type="text" id="feria-titulo" name="feria[titulo]" aria-invalid="true" aria-describedby="feria-titulo-error"', $html);
    }

    public function testUnCampoConErrorNullNoSeMarca(): void
    {
        $html = $this->componente("ui.campo({ nombre: 'nombre', etiqueta: 'Nombre', error: null })");

        $this->assertStringContainsString('<div class="campo">', $html);
        $this->assertStringNotContainsString('aria-invalid', $html);
        $this->assertStringNotContainsString('campo-error', $html);
    }

    public function testLosContadoresSonFiltrosConSuCantidadYSuTono(): void
    {
        $html = $this->componente("ui.contadores([
            { texto: 'Todas', cantidad: 156, href: '?', activo: true },
            { texto: 'Nuevas', cantidad: 3, href: '?filtro=nuevas', tono: 'verde' },
            { texto: 'En Discrepancia', cantidad: 2, href: '?filtro=discrepancia', tono: 'rojo' },
            { texto: 'Sin cambios', cantidad: 141, href: '?filtro=sin-cambios', tono: 'suave' },
        ])");

        $this->assertMatchesRegularExpression('#<nav class="contadores" aria-label="Filtros">#', $html);
        $this->assertStringContainsString('<a href="?" class="contador" aria-current="true"><span class="contador-cantidad">156</span><span class="contador-texto">Todas</span></a>', $html);
        $this->assertStringContainsString('<a href="?filtro=nuevas" class="contador verde"><span class="contador-cantidad">3</span><span class="contador-texto">Nuevas</span></a>', $html);
        $this->assertStringContainsString('<a href="?filtro=discrepancia" class="contador rojo">', $html);
        $this->assertStringContainsString('<a href="?filtro=sin-cambios" class="contador suave">', $html);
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
