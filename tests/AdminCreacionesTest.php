<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Cambios;
use App\Catalogo;
use App\Creaciones;
use App\Http\Controllers\CreacionesController;
use App\Images\ImageStore;
use App\Importacion\Motor;
use App\Landing\Contenido;
use App\Settings;
use App\Sitio;
use App\Vistas;
use DI\Container;
use PDO;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Slim\Views\Twig;
use Tests\Images\CabeceraPng;
use Tests\Landing\DocumentoDePrueba;

/** Creaciones del admin de punta a punta: listado con filtros, alta y edición. */
final class AdminCreacionesTest extends BaseDeDatosTestCase
{
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private string $dir;
    private string $snapshot;
    private Catalogo $catalogo;
    private Cambios $cambios;
    private Creaciones $creaciones;

    protected function setUp(): void
    {
        parent::setUp();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true, 'csrf' => self::CSRF];

        $this->dir = sys_get_temp_dir() . '/creaciones-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
        mkdir(dirname($this->snapshot), 0755, true);
        $this->catalogo = new Catalogo($this->db);
        $this->cambios = new Cambios($this->db);
        $this->creaciones = new Creaciones($this->db, $this->catalogo, $this->cambios);

        $this->contenido()->guardar(DocumentoDePrueba::valido());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        ini_restore('error_log');
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testElListadoMuestraCadaCreacionConSusDatos(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', 'collares-gargantillas-y-panuelos']], ['destacada' => true, 'precio' => '$890']);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'collar-1', 'hash' => null]]);
        $this->crear('MES-002', 'Mantel', [['mesa', null]], ['estado' => 'oculta', 'disponibilidad' => 'por_encargo']);

        [$status, $html] = $this->get('/admin/creaciones');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Creaciones · Admin · DICAS</title>', $html);
        $this->assertStringContainsString('2 en total · 1 Publicada · 1 Oculta', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/' . $id . '"[^>]*>Collar de flores en tela</a>#', $html);
        $this->assertStringContainsString('<img src="/uploads/collar-1-thumb.webp"', $html);
        $this->assertStringContainsString('Accesorios · Collares, gargantillas y pañuelos', $html);
        $this->assertStringContainsString('title="Destacada"', $html);
        $this->assertStringContainsString('<span class="pill gris">Oculta</span>', $html);
        $this->assertStringContainsString('<span class="pill ambar">Por encargo</span>', $html);
        $this->assertStringContainsString('ACC-001 · $890', $html, 'la fila del celular');
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/nueva" class="boton boton-primario[^"]*">.*Nueva Creación</a>#s', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/nueva" class="boton-flotante[^"]*">#', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Creaciones</span>#s', $html);
    }

    public function testUnaCreacionSinFotosLoMarcaEnRojo(): void
    {
        $this->crear('ACC-001', 'Collar', [['accesorios', null]]);

        [, $html] = $this->get('/admin/creaciones');

        $this->assertMatchesRegularExpression('#<span class="sin-fotos[^"]*"[^>]*>.*?0</span>#s', $html);
    }

    public function testLosFiltrosSonLinksConSuContadorQueConservanLaBusqueda(): void
    {
        $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $this->crear('ACC-002', 'Collar oculto', [['accesorios', null]], ['estado' => 'oculta']);
        $this->crear('MES-003', 'Mantel', [['mesa', null]]);

        [, $html] = $this->get('/admin/creaciones?buscar=collar&filtro=ocultas');

        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones\?buscar=collar" class="chip">Todas <span class="chip-cantidad">2</span></a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones\?buscar=collar&amp;filtro=ocultas" class="chip" aria-current="true">Ocultas <span class="chip-cantidad">1</span></a>#', $html);
        $this->assertStringContainsString('Publicadas sin fotos</span> <span class="chip-cantidad">1</span>', $html);
        $this->assertStringContainsString('Collar oculto', $html);
        $this->assertStringNotContainsString('>Collar</a>', $html);
        $this->assertStringNotContainsString('Mantel', $html);
        $this->assertMatchesRegularExpression('#<input type="search" name="buscar" value="collar"#', $html);
        $this->assertMatchesRegularExpression('#<input type="hidden" name="filtro" value="ocultas">#', $html);
    }

    public function testSeFiltraPorCategoriaYDisponibilidad(): void
    {
        $this->crear('ACC-001', 'Collar', [['accesorios', null]], ['disponibilidad' => 'sin_stock']);
        $this->crear('ACC-002', 'Pulsera', [['accesorios', null]]);
        $this->crear('MES-003', 'Mantel', [['mesa', null]], ['disponibilidad' => 'sin_stock']);

        [, $html] = $this->get('/admin/creaciones?categoria=accesorios&disponibilidad=sin_stock');

        $this->assertStringContainsString('>Collar</a>', $html);
        $this->assertStringNotContainsString('Pulsera', $html);
        $this->assertStringNotContainsString('Mantel', $html);
        $this->assertMatchesRegularExpression('#<option value="accesorios" selected>Accesorios</option>#', $html);
        $this->assertMatchesRegularExpression('#<option value="sin_stock" selected>Sin stock</option>#', $html);
    }

    public function testSinResultadosLoDice(): void
    {
        [, $html] = $this->get('/admin/creaciones?buscar=nada');

        $this->assertStringContainsString('Ninguna Creación con estos filtros.', $html);
    }

    public function testElListadoConservaElAvisoDeImportacionPendienteYLaEntradaALaImportacion(): void
    {
        [, $html] = $this->get('/admin/creaciones', [[
            'id' => 1, 'fuente' => 'planilla', 'nombre' => 'catalogo.ods', 'seleccionadas' => 3, 'elegibles' => 3,
            'por_elegir' => 0, 'hace' => 'hace 2 horas', 'vence' => 'en 22 horas', 'cerrada' => true,
        ]]);

        $this->assertStringContainsString('Hay una Importación pendiente de catalogo.ods', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/importacion" class="boton boton-secundario[^"]*">.*Importar…</a>#s', $html);
        $this->assertStringContainsString('popovertarget="mas-creaciones"', $html);
        // «Importar…» a la izquierda de «Nueva Creación»
        $this->assertLessThan(strpos($html, 'Nueva Creación</a>'), strpos($html, 'Importar…</a>'));
    }

    public function testNuevaCreacionAbreLaMismaPaginaVacia(): void
    {
        [$status, $html] = $this->get('/admin/creaciones/nueva');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Nueva Creación · Admin · DICAS</title>', $html);
        $this->assertMatchesRegularExpression('#<form id="creacion" method="post" action="/admin/creaciones/nueva"#', $html);
        $this->assertMatchesRegularExpression('#name="codigo"[^>]*value=""#', $html);
        $this->assertMatchesRegularExpression('#<input type="radio" name="estado" value="oculta" checked#', $html, 'empieza Oculta');
        $this->assertMatchesRegularExpression('#<input type="radio" name="disponibilidad" value="disponible" checked#', $html);
        $this->assertStringContainsString('+ Agregar Clasificación', $html);
        $this->assertStringNotContainsString('Historial', $html, 'sin Cambios todavía');
        $this->assertStringNotContainsString('Ver en el sitio', $html);
        $this->assertStringContainsString('Guardá la Creación para subirle fotos.', $html);
        $this->assertStringNotContainsString('name="medios_antes"', $html);
    }

    public function testCrearGuardaRegistraElCambioYActualizaLaLanding(): void
    {
        $this->assertSame(0, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);

        [$status, , $headers] = $this->post('/admin/creaciones/nueva', $this->formulario([
            'destacada' => '1',
            'clasificacion' => ['accesorios/con-corbatas', 'oportunidades', ''],
        ]));

        $creacion = $this->catalogo->porCodigo('ACC-001');
        $this->assertSame(302, $status);
        $this->assertSame("/admin/creaciones/{$creacion['id']}", $headers['Location'][0]);
        $this->assertSame([['accesorios', 'con-corbatas'], ['oportunidades', null]], array_map(fn ($l) => [$l['categoria_slug'], $l['subcategoria_slug']], $creacion['clasificacion']));
        $this->assertSame(1, $creacion['destacada']);
        $this->assertSame(Cambios::ADMIN, $this->cambios->historial($creacion['id'])[0]['origen']);
        // La landing cuenta las Publicadas por Categoría (#40)
        $this->assertSame(1, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);
        [, $html] = $this->get("/admin/creaciones/{$creacion['id']}");
        $this->assertStringContainsString('Se guardó «Collar de flores en tela».', $html);
    }

    public function testLaEdicionMuestraCabeceraPestanasYTarjetas(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', 'collares-gargantillas-y-panuelos'], ['oportunidades', null]], [
            'destacada' => true, 'precio' => '$890', 'medidas' => "Flor: 9 cm\nCordón: 45 cm",
        ]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'collar-1', 'hash' => null]]);

        [$status, $html] = $this->get("/admin/creaciones/{$id}");

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Collar de flores en tela · Admin · DICAS</title>', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones" class="[^"]*">.*Creaciones</a>#s', $html);
        $this->assertStringContainsString('<img src="/uploads/collar-1-thumb.webp" alt="" class="portada', $html);
        $this->assertMatchesRegularExpression('#<h1[^>]*>Collar de flores en tela</h1>#', $html);
        $this->assertMatchesRegularExpression('#Último Cambio: \d+ \w+ · admin#', $html);
        $this->assertStringContainsString('ACC-001 · Accesorios › Collares, gargantillas y pañuelos', $html);
        $this->assertMatchesRegularExpression('#<a href="/catalogo/producto/collar-de-flores-en-tela" target="_blank"[^>]*>.*Ver en el sitio#s', $html);
        $this->assertMatchesRegularExpression('#<button form="creacion" class="boton boton-primario[^"]*">Guardar</button>#', $html);
        // Pestañas: Datos e Historial (#35)
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/' . $id . '" class="pestana" aria-current="page">Datos</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/' . $id . '/historial" class="pestana">Historial · 1 Cambio</a>#', $html);
        // Textos
        $this->assertMatchesRegularExpression('#name="codigo"[^>]*value="ACC-001"#', $html);
        $this->assertStringContainsString('Las Importaciones encuentran la Creación por su Código', $html);
        $this->assertMatchesRegularExpression('#<textarea[^>]*name="precio"[^>]*>\$890</textarea>#', $html);
        $this->assertStringContainsString("Flor: 9 cm\nCordón: 45 cm</textarea>", $html);
        // Fotos y Reels: en la computadora se ordenan y se editan en la tarjeta; en el celular, una tira con su link
        $this->assertMatchesRegularExpression('#<section class="tarjeta[^"]*" id="fotos-y-reels"#', $html);
        $this->assertMatchesRegularExpression('#<input type="hidden" name="medios\[\]" value="collar-1">#', $html);
        $this->assertStringContainsString('<input type="hidden" name="medios_antes" value="collar-1">', $html);
        $this->assertStringContainsString('Arrastrá para ordenar. La primera es la Portada; primero las fotos y después los Reels.', $html);
        $this->assertMatchesRegularExpression('#<span>Subir</span>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/' . $id . '/fotos" class="[^"]*">Ordenar y editar ›</a>#', $html);
        $this->assertMatchesRegularExpression('#<div class="tira-medios[^"]*">\s*<img src="/uploads/collar-1-thumb.webp"#', $html);
        // Publicación
        $this->assertMatchesRegularExpression('#<input type="radio" name="estado" value="publicada" checked#', $html);
        $this->assertMatchesRegularExpression('#<input type="checkbox" name="destacada" value="1"[^>]* checked#', $html);
        $this->assertStringContainsString('Destacada en <span data-principal>Collares, gargantillas y pañuelos</span>', $html);
        // Clasificación, en orden
        preg_match_all('#<input type="hidden" name="clasificacion\[\]" value="([^"]+)">#', $html, $m);
        $this->assertSame(['accesorios/collares-gargantillas-y-panuelos', 'oportunidades'], $m[1]);
        $this->assertStringContainsString('Accesorios › Collares, gargantillas y pañuelos', $html);
        $this->assertMatchesRegularExpression('#<option value="accesorios/con-corbatas">Accesorios › Con corbatas</option>#', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Creaciones</span>#s', $html);
    }

    public function testUnaCreacionQueNoExisteDa404(): void
    {
        $this->assertSame(404, $this->get('/admin/creaciones/9999')[0]);
        $this->assertSame(404, $this->post('/admin/creaciones/9999', $this->formulario())[0]);
    }

    public function testEditarElPrecioYLaClasificacionDejaUnCambioConLosDosValores(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]], ['precio' => '$890']);

        [$status] = $this->post("/admin/creaciones/{$id}", $this->formulario(['precio' => '$950', 'clasificacion' => ['oportunidades', 'accesorios']]));

        $this->assertSame(302, $status);
        $cambio = $this->cambios->historial($id)[0];
        $this->assertSame(Cambios::ADMIN, $cambio['origen']);
        $this->assertSame([
            ['valor' => 'precio', 'anterior' => '$890', 'nuevo' => '$950'],
            ['valor' => 'clasificacion', 'anterior' => [['accesorios', null]], 'nuevo' => [['oportunidades', null], ['accesorios', null]]],
        ], $cambio['valores']);
    }

    public function testElPrecioDeVariasLineasSeEditaSinPerderlasYEnElListadoVaEnUna(): void
    {
        $id = $this->crear('ACC-001', 'Fajín bordado', [['accesorios', null]]);

        $this->post("/admin/creaciones/{$id}", $this->formulario(['precio' => "1 x \$300\r\n5 x \$250 c/u\r\n"]));

        $this->assertSame("1 x \$300\n5 x \$250 c/u", $this->catalogo->porId($id)['precio']);
        $this->assertStringContainsString(">1 x \$300\n5 x \$250 c/u</textarea>", $this->get("/admin/creaciones/{$id}")[1]);
        $listado = $this->get('/admin/creaciones')[1];
        $this->assertStringContainsString('<td>1 x $300 / 5 x $250 c/u</td>', $listado);
        $this->assertStringContainsString('ACC-001 · 1 x $300 / 5 x $250 c/u', $listado);
    }

    public function testOcultarUnaCreacionLaDescuentaEnLaLanding(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->contenido()->regenerar();
        $this->assertSame(1, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);

        $this->post("/admin/creaciones/{$id}", $this->formulario(['estado' => 'oculta', 'clasificacion' => ['accesorios']]));

        $this->assertSame('oculta', $this->catalogo->porId($id)['estado']);
        $this->assertSame(0, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);
    }

    public function testGuardarSinCambiosNoActualizaLaLandingYLoDice(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $sucio = "<?php\n\nreturn ['viejo' => true];\n";
        file_put_contents($this->snapshot, $sucio);

        [$status] = $this->post("/admin/creaciones/{$id}", $this->formulario());

        $this->assertSame(302, $status);
        $this->assertSame($sucio, file_get_contents($this->snapshot));
        $this->assertCount(1, $this->cambios->historial($id));
        [, $html] = $this->get("/admin/creaciones/{$id}");
        $this->assertStringContainsString('No había cambios.', $html);
        $this->assertStringNotContainsString('Se guardó', $html);
    }

    public function testUnaOcultaNoLlevaAlSitio(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]], ['estado' => 'oculta']);

        [, $html] = $this->get("/admin/creaciones/{$id}");

        $this->assertStringNotContainsString('Ver en el sitio', $html);
        $this->assertStringNotContainsString('/catalogo/producto/', $html);
        $this->assertStringContainsString('Oculta: no se ve en el sitio', $html);
        $this->assertStringContainsString('<span class="pill gris">Oculta</span>', $html);
    }

    public function testElAvisoDeFotosConIaEstaApagadoPorDefectoYSePrendeYSeApaga(): void
    {
        $tilde = '#<input type="checkbox" name="fotos_con_ia" value="1"[^>]* checked#';
        $this->assertStringContainsString('name="fotos_con_ia"', $this->get('/admin/creaciones/nueva')[1]);
        $this->assertDoesNotMatchRegularExpression($tilde, $this->get('/admin/creaciones/nueva')[1]);

        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->assertSame(0, $this->catalogo->porId($id)['fotos_con_ia']);

        $this->post("/admin/creaciones/{$id}", $this->formulario(['fotos_con_ia' => '1']));
        $this->assertSame(1, $this->catalogo->porId($id)['fotos_con_ia']);
        $this->assertMatchesRegularExpression($tilde, $this->get("/admin/creaciones/{$id}")[1]);
        $this->assertStringContainsString('Fotos con IA', $this->get("/admin/creaciones/{$id}/historial")[1]);

        $this->post("/admin/creaciones/{$id}", $this->formulario());
        $this->assertSame(0, $this->catalogo->porId($id)['fotos_con_ia']);
    }

    public function testSinTildarDestacadaDejaDeSerlo(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]], ['destacada' => true]);
        $this->post("/admin/creaciones/{$id}", $this->formulario());

        $this->assertSame(0, $this->catalogo->porId($id)['destacada']);
    }

    public function testConErroresNoSeGuardaYSeMarcaCadaCampoSinPerderLoEscrito(): void
    {
        $this->crear('ACC-002', 'Otra', [['flores', null]]);
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $antes = file_get_contents($this->snapshot);

        [$status, $html] = $this->post("/admin/creaciones/{$id}", $this->formulario([
            'codigo' => 'ACC-002', 'nombre' => '', 'descripcion_corta' => 'Nueva corta', 'clasificacion' => ['flores', 'mesa'],
        ]));

        $this->assertSame(422, $status);
        $this->assertSame('ACC-001', $this->catalogo->porId($id)['codigo']);
        $this->assertSame($antes, file_get_contents($this->snapshot));
        $this->assertStringContainsString('<div class="mensaje error" role="alert">', $html);
        $this->assertMatchesRegularExpression('#id="campo-codigo-error" class="campo-error">Ya lo usa «Otra»\.#', $html);
        // El aviso del Código compara con el guardado, no con el que volvió
        $this->assertStringContainsString('data-aviso-codigo="ACC-001"', $html);
        $this->assertMatchesRegularExpression('#name="codigo"[^>]*value="ACC-002"#', $html);
        $this->assertMatchesRegularExpression('#id="campo-nombre-error" class="campo-error">Obligatorio\.#', $html);
        $this->assertMatchesRegularExpression('#name="descripcion_corta"[^>]*value="Nueva corta"#', $html);
        preg_match_all('#<input type="hidden" name="clasificacion\[\]" value="([^"]+)">#', $html, $m);
        $this->assertSame(['flores', 'mesa'], $m[1], 'la Clasificación que se eligió');
        // El encabezado sigue mostrando lo guardado
        $this->assertMatchesRegularExpression('#<h1[^>]*>Collar de flores en tela</h1>#', $html);
    }

    public function testSinClasificacionSeMarcaEnSuTarjeta(): void
    {
        [$status, $html] = $this->post('/admin/creaciones/nueva', $this->formulario(['clasificacion' => ['']]));

        $this->assertSame(422, $status);
        $this->assertStringContainsString('Necesita al menos una Clasificación.', $html);
        $this->assertSame(0, $this->catalogo->total());
    }

    public function testSiNoSePuedeActualizarElSitioLoGuardadoQuedaYSeAvisa(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->romperElSnapshot();

        [$status] = $this->post("/admin/creaciones/{$id}", $this->formulario(['precio' => '$1.000', 'clasificacion' => ['accesorios']]));

        $this->assertSame(302, $status);
        $this->assertSame('$1.000', $this->catalogo->porId($id)['precio']);
        $this->assertStringContainsString('No se pudo regenerar el snapshot de la landing después de guardar una Creación', file_get_contents("{$this->dir}/error.log"));
        [, $html] = $this->get("/admin/creaciones/{$id}");
        $this->assertStringContainsString('Se guardó «Collar de flores en tela», pero no se pudo actualizar el sitio', $html);
    }

    public function testUnaCreacionImportadaYDespuesEditadaMuestraLosDosCambiosConSuOrigen(): void
    {
        $motor = new Motor($this->db);
        $importacion = $motor->abrir('planilla', 'catalogo.ods', 'Admin', ['creaciones' => ['ACC-001' => [
            'codigo' => 'ACC-001', 'nombre' => 'Collar de flores en tela', 'descripcion_corta' => null, 'descripcion_larga' => null,
            'medidas' => null, 'precio' => '$850', 'estado' => 'publicada', 'disponibilidad' => 'por_encargo',
            'clasificacion' => [['categoria' => 'accesorios', 'subcategoria' => 'collares-gargantillas-y-panuelos']],
        ]], 'errores' => [], 'avisos' => []]);
        $motor->aplicar($importacion, ['ACC-001']);
        $id = $this->catalogo->porCodigo('ACC-001')['id'];
        $this->post("/admin/creaciones/{$id}", $this->formulario([
            'precio' => '$890', 'disponibilidad' => 'disponible', 'clasificacion' => ['oportunidades', 'accesorios/collares-gargantillas-y-panuelos'],
        ]));

        [$status, $html] = $this->get("/admin/creaciones/{$id}/historial");

        $this->assertSame(200, $status);
        $this->assertMatchesRegularExpression('#class="pestana" aria-current="page">Historial · 2 Cambios</a>#', $html);
        $this->assertStringContainsString('Cada Cambio guarda los valores anteriores y nuevos. Por ahora no se puede deshacer.', $html);
        $this->assertStringNotContainsString('>Guardar</button>', $html, 'el Historial es solo lectura');

        // Del más nuevo al más viejo: primero el del admin, después el de la Importación, cada uno con su pill
        preg_match_all('#<li class="cambio" data-origen="(\w+)">#', $html, $origenes);
        $this->assertSame(['admin', 'importacion'], $origenes[1]);
        $this->assertStringContainsString('<span class="pill verde">Admin</span>', $html);
        $this->assertStringContainsString('<span class="pill ambar">Importación</span>', $html);
        $this->assertMatchesRegularExpression(
            '#<a href="/admin/creaciones/importacion/' . $importacion . '" class="link-importacion">Planilla catalogo.ods · \d+ \w+ ' . '#u',
            $html,
        );

        // Los valores, legibles: la Disponibilidad con su etiqueta y la Clasificación como lista con nombres
        $this->assertMatchesRegularExpression('#<del>\s*<span class="valor-texto">Por encargo</span>\s*</del>.*?<ins>\s*<span class="valor-texto">Disponible</span>\s*</ins>#s', $html);
        $this->assertMatchesRegularExpression('#<del>\s*<span class="valor-texto">\$850</span>\s*</del>.*?<ins>\s*<span class="valor-texto">\$890</span>\s*</ins>#s', $html);
        $this->assertMatchesRegularExpression('#<li>Oportunidades</li>\s*<li>Accesorios › Collares, gargantillas y pañuelos</li>#', $html);
        $this->assertStringNotContainsString('por_encargo', $html);
        $this->assertStringNotContainsString('collares-gargantillas', $html);
    }

    public function testLosMediosDelHistorialSonMiniaturasDeLosArchivosQueSiguenEnDisco(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'collar-1', 'hash' => str_repeat('a', 64)]]);
        $this->enUploads('collar-1-thumb.webp', 'subida-thumb.webp');
        $this->cambios->registrar($id, Cambios::IMPORTACION, 'Admin', ['medios' => []], [
            'medios' => [['tipo' => 'foto', 'hash' => str_repeat('a', 64)], ['tipo' => 'reel', 'hash' => str_repeat('b', 64)]],
        ], $this->importacion('takeout', null));
        $this->cambios->registrar($id, Cambios::ADMIN, 'Admin', ['medios' => []], [
            'medios' => [['tipo' => 'foto', 'archivo' => 'subida'], ['tipo' => 'foto', 'archivo' => 'subida-y-borrada']],
        ]);

        [, $html] = $this->get("/admin/creaciones/{$id}/historial");

        $this->assertStringContainsString('<img src="/uploads/collar-1-thumb.webp"', $html);
        $this->assertStringContainsString('<img src="/uploads/subida-thumb.webp"', $html);
        $this->assertStringContainsString('aria-label="Reel que ya no está"', $html, 'del Takeout, sin medio con ese hash');
        $this->assertStringContainsString('aria-label="Foto que ya no está"', $html, 'subida desde el admin, sin su archivo');
        $this->assertStringNotContainsString('subida-y-borrada', $html);
        $this->assertMatchesRegularExpression('#class="link-importacion">Fotos \(Takeout\) · #', $html);
    }

    public function testUnCambioDeUnAgenteLlevaSuPillNeutra(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $this->cambios->registrar($id, Cambios::AGENTE, 'Agente', ['precio' => null], ['precio' => '$900']);

        [, $html] = $this->get("/admin/creaciones/{$id}/historial");

        $this->assertStringContainsString('<span class="pill neutra">Agente</span>', $html);
    }

    public function testElHistorialDeUnaCreacionQueNoExisteDa404(): void
    {
        $this->assertSame(404, $this->get('/admin/creaciones/9999/historial')[0]);
    }

    public function testSubirUnaFotoLaProcesaYDevuelveSuMiniaturaSinTocarLaCreacion(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);

        [$status, $json, $headers] = $this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(2400, 1200)]);

        $this->assertSame(201, $status);
        $this->assertSame('application/json', $headers['Content-Type'][0]);
        $subida = json_decode($json, true);
        $this->assertSame("/uploads/{$subida['archivo']}-thumb.webp", $subida['miniatura']);
        $this->assertSame([600, 300], array_slice(getimagesize("{$this->dir}/uploads/{$subida['archivo']}-thumb.webp"), 0, 2));
        $this->assertFileExists("{$this->dir}/uploads/{$subida['archivo']}.webp");
        $this->assertSame([], $this->catalogo->porId($id)['medios'], 'Se guarda con el conjunto.');
    }

    public function testUnArchivoQueNoEsImagenNoSeSube(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);

        [$status, $json] = $this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->archivo('no soy una foto')]);

        $this->assertSame(422, $status);
        $this->assertSame(['error' => 'No es una imagen.'], json_decode($json, true));
        $this->assertSame([], glob("{$this->dir}/uploads/*") ?: []);
    }

    public function testUnaFotoDeDemasiadosPixelesSeRechaza(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);

        [$status, $json] = $this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->archivo(CabeceraPng::de(8000, 6000))]);

        $this->assertSame(422, $status);
        $this->assertSame(['error' => 'La foto es demasiado grande (más de 40 megapíxeles).'], json_decode($json, true));
    }

    public function testLaPantallaDeFotosMuestraElConjuntoEnOrdenConLaPortadaYLosReels(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'a', 'hash' => str_repeat('a', 64)],
            ['tipo' => 'foto', 'archivo' => 'b', 'hash' => null],
            ['tipo' => 'reel', 'archivo' => 'r', 'hash' => str_repeat('c', 64)],
        ]);

        [$status, $html] = $this->get("/admin/creaciones/{$id}/fotos");

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Fotos y Reels · Admin · DICAS</title>', $html);
        $this->assertMatchesRegularExpression('#<form id="fotos" method="post" action="/admin/creaciones/' . $id . '/fotos"#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/' . $id . '"[^>]*>.*Collar de flores en tela#s', $html, '«‹ Volver» a la Creación');
        $this->assertMatchesRegularExpression('#<button form="fotos"[^>]*>Listo</button>#', $html);
        preg_match_all('#<input type="hidden" name="medios\[\]" value="([^"]+)">#', $html, $m);
        $this->assertSame(['a', 'b', 'r'], $m[1]);
        $this->assertStringContainsString('<input type="hidden" name="medios_antes" value="a b r">', $html);
        $this->assertStringContainsString('<img src="/uploads/a-thumb.webp"', $html);
        $this->assertStringContainsString('<img src="/uploads/r-poster.webp"', $html, 'de un Reel, su póster');
        $this->assertMatchesRegularExpression('#class="etiqueta-medio portada">Portada</span>#', $html);
        $this->assertMatchesRegularExpression('#class="etiqueta-medio">.*Reel</span>#s', $html);
        $this->assertMatchesRegularExpression('#<input type="file" accept="image/\*" multiple#', $html);
        $this->assertStringContainsString('Sacar o subir', $html);
        $this->assertStringContainsString('Las fotos se achican solas (1600 px y una miniatura), sin recortarlas. Cambiar las fotos queda en el historial como un solo Cambio.', $html);
    }

    public function testListoGuardaElConjuntoBorraLoQueDejaDeUsarseYActualizaElSitio(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'a', 'hash' => str_repeat('a', 64)],
            ['tipo' => 'foto', 'archivo' => 'b', 'hash' => null],
        ]);
        $this->enUploads('a.webp', 'a-thumb.webp', 'b.webp', 'b-thumb.webp');
        $nueva = json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        $descartada = json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        $sucio = "<?php\n\nreturn ['viejo' => true];\n";
        file_put_contents($this->snapshot, $sucio);

        [$status, , $headers] = $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => 'a b', 'medios' => [$nueva, 'a'], 'subidas' => [$nueva, $descartada]]);

        $this->assertSame(302, $status);
        $this->assertSame("/admin/creaciones/{$id}", $headers['Location'][0]);
        $this->assertSame([$nueva, 'a'], array_column($this->catalogo->porId($id)['medios'], 'archivo'));
        $this->assertSame('medios', $this->cambios->historial($id)[0]['valores'][0]['valor']);
        $this->assertFileDoesNotExist("{$this->dir}/uploads/b.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/b-thumb.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$descartada}.webp");
        $this->assertFileExists("{$this->dir}/uploads/{$nueva}-thumb.webp");
        $this->assertNotSame($sucio, file_get_contents($this->snapshot));
        [, $html] = $this->get("/admin/creaciones/{$id}");
        $this->assertStringContainsString('Se guardaron las fotos.', $html);
        // Las subidas ya se usaron: no se vuelven a aceptar
        [$status] = $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => "{$nueva} a", 'medios' => [$nueva, 'a', $descartada], 'subidas' => [$nueva, $descartada]]);
        $this->assertSame(422, $status);
    }

    public function testGuardarLosDatosConLasFotosDejaUnSoloCambioYBorraLoQueDejaDeUsarse(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'a', 'hash' => null], ['tipo' => 'foto', 'archivo' => 'b', 'hash' => null]]);
        $this->enUploads('a.webp', 'a-thumb.webp', 'b.webp', 'b-thumb.webp');
        $nueva = json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        $cambios = count($this->cambios->historial($id));

        [$status] = $this->post("/admin/creaciones/{$id}", $this->formulario(['precio' => '$950', 'medios_antes' => 'a b', 'medios' => ['b', $nueva], 'subidas' => [$nueva]]));

        $this->assertSame(302, $status);
        $this->assertSame(['b', $nueva], array_column($this->catalogo->porId($id)['medios'], 'archivo'));
        $historial = $this->cambios->historial($id);
        $this->assertCount($cambios + 1, $historial);
        $this->assertSame(['precio', 'medios'], array_column($historial[0]['valores'], 'valor'));
        $this->assertFileDoesNotExist("{$this->dir}/uploads/a.webp");
        $this->assertFileExists("{$this->dir}/uploads/b.webp");
    }

    public function testGuardarSinTocarLasFotosNoLasMiraAunqueUnaImportacionLasHayaCambiado(): void
    {
        // En el celular la grilla está escondida dentro del formulario: Guardar la manda tal como se abrió
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'a', 'hash' => null]]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'b', 'hash' => str_repeat('b', 64)], ['tipo' => 'foto', 'archivo' => 'a', 'hash' => null]]);

        [$status] = $this->post("/admin/creaciones/{$id}", $this->formulario(['precio' => '$950', 'medios_antes' => 'a', 'medios' => ['a']]));

        $this->assertSame(302, $status);
        $this->assertSame('$950', $this->catalogo->porId($id)['precio']);
        $this->assertSame(['b', 'a'], array_column($this->catalogo->porId($id)['medios'], 'archivo'), 'las de la Importación siguen');
        $this->assertSame(['precio'], array_column($this->cambios->historial($id)[0]['valores'], 'valor'));
    }

    public function testSiLosDatosTienenErroresLasFotosVuelvenComoSeOrdenaronSinGuardarse(): void
    {
        $id = $this->crear('ACC-001', 'Collar de flores en tela', [['accesorios', null]]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'a', 'hash' => null], ['tipo' => 'foto', 'archivo' => 'b', 'hash' => null], ['tipo' => 'reel', 'archivo' => 'r', 'hash' => null],
        ]);
        $this->enUploads('a.webp', 'a-thumb.webp');
        $nueva = json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];

        [$status, $html] = $this->post("/admin/creaciones/{$id}", $this->formulario(['nombre' => '', 'medios_antes' => 'a b r', 'medios' => [$nueva, 'r', 'a', 'ajena'], 'subidas' => [$nueva]]));

        $this->assertSame(422, $status);
        preg_match_all('#<input type="hidden" name="medios\[\]" value="([^"]+)">#', $html, $m);
        $this->assertSame([$nueva, 'a', 'r'], $m[1], 'las fotos antes que los Reels; lo ajeno no se muestra');
        $this->assertStringContainsString('<input type="hidden" name="medios_antes" value="a b r">', $html);
        $this->assertStringContainsString('Hay una foto que no es de esta Creación', $html);
        $this->assertStringContainsString('<input type="hidden" name="subidas[]" value="' . $nueva . '">', $html, 'para volver a guardarla');
        $this->assertSame(['a', 'b', 'r'], array_column($this->catalogo->porId($id)['medios'], 'archivo'));
        $this->assertFileExists("{$this->dir}/uploads/a.webp");
        $this->assertFileExists("{$this->dir}/uploads/{$nueva}.webp", 'La subida sigue esperando.');
    }

    public function testConDosPestanasCadaGuardadoSoloUsaYDescartaSusPropiasSubidas(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $subir = fn () => json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        $deLaOtra = $subir();
        [$usada, $borrada] = [$subir(), $subir()];

        [$status] = $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => '', 'medios' => [$usada], 'subidas' => [$usada, $borrada]]);

        $this->assertSame(302, $status);
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$borrada}.webp");
        $this->assertFileExists("{$this->dir}/uploads/{$deLaOtra}.webp", 'La subida de la otra pestaña sigue.');
        [$status] = $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => $usada, 'medios' => [$usada, $deLaOtra], 'subidas' => [$deLaOtra]]);
        $this->assertSame(302, $status);
        $this->assertSame([$usada, $deLaOtra], array_column($this->catalogo->porId($id)['medios'], 'archivo'));
    }

    public function testAlSubirUnaFotoSeBorranLasSubidasDeMasDe24HorasQueNoSeGuardaron(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $otra = $this->crear('ACC-002', 'Pulsera', [['accesorios', null]]);
        $subir = fn (int $creacion) => json_decode($this->post("/admin/creaciones/{$creacion}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        [$vieja, $reciente] = [$subir($otra), $subir($otra)];
        $_SESSION['creaciones_subidas'][$otra][$vieja] = time() - 25 * 3600;

        $subir($id);

        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$vieja}.webp");
        $this->assertFileDoesNotExist("{$this->dir}/uploads/{$vieja}-thumb.webp");
        $this->assertFileExists("{$this->dir}/uploads/{$reciente}.webp");
        [$status] = $this->post("/admin/creaciones/{$otra}/fotos", ['medios_antes' => '', 'medios' => [$vieja], 'subidas' => [$vieja]]);
        $this->assertSame(422, $status, 'Ya no se acepta.');
    }

    public function testNoSeAceptaUnaFotoSubidaParaOtraCreacion(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $otra = $this->crear('ACC-002', 'Pulsera', [['accesorios', null]]);
        $ajena = json_decode($this->post("/admin/creaciones/{$otra}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];

        [$status, $html] = $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => '', 'medios' => [$ajena], 'subidas' => [$ajena]]);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('Hay una foto que no es de esta Creación o que está dos veces', $html);
        $this->assertSame([], $this->catalogo->porId($id)['medios']);
        $this->assertFileExists("{$this->dir}/uploads/{$ajena}.webp", 'Sigue esperando a su Creación.');
    }

    public function testSinCambiosEnLasFotosLoDice(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);

        $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => '']);

        [, $html] = $this->get("/admin/creaciones/{$id}");
        $this->assertStringContainsString('No había cambios.', $html);
    }

    public function testSiNoSePuedeActualizarElSitioLasFotosQuedanYSeAvisa(): void
    {
        $id = $this->crear('ACC-001', 'Collar', [['accesorios', null]]);
        $nueva = json_decode($this->post("/admin/creaciones/{$id}/fotos/subir", [], ['foto' => $this->imagen(300, 400)])[1], true)['archivo'];
        $this->romperElSnapshot();

        $this->post("/admin/creaciones/{$id}/fotos", ['medios_antes' => '', 'medios' => [$nueva], 'subidas' => [$nueva]]);

        $this->assertSame($nueva, $this->catalogo->porId($id)['portada']);
        $this->assertStringContainsString('No se pudo regenerar el snapshot de la landing', file_get_contents("{$this->dir}/error.log"));
        [, $html] = $this->get("/admin/creaciones/{$id}");
        $this->assertStringContainsString('Se guardaron las fotos, pero no se pudo actualizar el sitio', $html);
    }

    private function importacion(string $fuente = 'planilla', ?string $archivo = 'catalogo.ods'): int
    {
        $this->db->prepare("INSERT INTO importaciones (fuente, archivo, estado, autor) VALUES (?, ?, 'aplicada', 'Admin')")
            ->execute([$fuente, $archivo]);

        return (int) $this->db->lastInsertId();
    }

    private function enUploads(string ...$archivos): void
    {
        @mkdir("{$this->dir}/uploads");
        foreach ($archivos as $archivo) {
            touch("{$this->dir}/uploads/{$archivo}");
        }
    }

    /** @param list<array{0: string, 1: ?string}> $clasificacion */
    private function crear(string $codigo, string $nombre, array $clasificacion, array $datos = []): int
    {
        return $this->creaciones->guardar(null, $datos + [
            'codigo' => $codigo, 'nombre' => $nombre, 'estado' => 'publicada', 'disponibilidad' => 'disponible',
        ], $clasificacion, 'Admin')[0];
    }

    private function formulario(array $cambios = []): array
    {
        return $cambios + [
            'codigo' => 'ACC-001',
            'nombre' => 'Collar de flores en tela',
            'descripcion_corta' => '',
            'descripcion_larga' => '',
            'medidas' => '',
            'precio' => '',
            'estado' => 'publicada',
            'disponibilidad' => 'disponible',
            'clasificacion' => ['accesorios'],
        ];
    }

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, $this->snapshot);
    }

    /** El lock de var/ pasa a ser un directorio: Contenido::regenerar no puede tomarlo. Los errores van a error.log. */
    private function romperElSnapshot(): void
    {
        $lock = dirname($this->snapshot) . '/landing.lock';
        @unlink($lock);
        mkdir($lock);
        ini_set('error_log', "{$this->dir}/error.log");
    }

    /**
     * @param list<array> $pendientes los avisos de las Importaciones pendientes (ver VistaPrevia::avisos)
     * @return array{int, string, array<string, list<string>>}
     */
    private function get(string $path, array $pendientes = []): array
    {
        parse_str(parse_url($path, PHP_URL_QUERY) ?? '', $parametros);

        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', $path)->withQueryParams($parametros), $pendientes);
    }

    /**
     * @param array<string, UploadedFile> $archivos
     * @return array{int, string, array<string, list<string>>}
     */
    private function post(string $path, array $datos, array $archivos = []): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('POST', $path)
            ->withParsedBody(['_csrf' => self::CSRF, ...$datos])
            ->withUploadedFiles($archivos));
    }

    private function imagen(int $ancho, int $alto): UploadedFile
    {
        $gd = imagecreatetruecolor($ancho, $alto);
        ob_start();
        imagepng($gd);

        return $this->archivo(ob_get_clean());
    }

    private function archivo(string $bytes): UploadedFile
    {
        $ruta = tempnam($this->dir, 'subida-');
        file_put_contents($ruta, $bytes);

        return new UploadedFile($ruta, 'foto.png', 'image/png', strlen($bytes), UPLOAD_ERR_OK);
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request, array $pendientes = []): array
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false);
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: '', migrateToken: '', takeoutToken: ''));
        $container->set(PDO::class, $this->db);
        $container->set(Twig::class, $twig);
        $container->set(Navegacion::class, new Navegacion(fn () => 0, fn () => $pendientes));
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(CreacionesController::class, new CreacionesController(
            $twig,
            $this->creaciones,
            $this->catalogo,
            $this->cambios,
            $this->contenido(),
            fn () => [],
            "{$this->dir}/uploads",
            new ImageStore("{$this->dir}/uploads"),
        ));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        $response = $app->handle($request);

        return [$response->getStatusCode(), (string) $response->getBody(), $response->getHeaders()];
    }
}
