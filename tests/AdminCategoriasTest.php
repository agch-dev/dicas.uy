<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Catalogo;
use App\Categorias;
use App\Http\Controllers\CategoriasController;
use App\Images\ImageStore;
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

/** Categorías del admin de punta a punta: listado, orden, edición, Subcategorías e imagen 5:2. */
final class AdminCategoriasTest extends BaseDeDatosTestCase
{
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private string $dir;
    private string $snapshot;
    private string $uploads;
    private Categorias $categorias;

    protected function setUp(): void
    {
        parent::setUp();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true, 'csrf' => self::CSRF];

        $this->dir = sys_get_temp_dir() . '/categorias-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
        $this->uploads = "{$this->dir}/uploads/categorias";
        mkdir($this->uploads, 0755, true);
        $this->categorias = new Categorias($this->db);

        $this->contenido()->guardar(DocumentoDePrueba::valido());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        ini_restore('error_log');
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testElListadoMuestraLasCategoriasEnOrdenConSuResumen(): void
    {
        $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']]);
        $this->db->exec("UPDATE categorias SET imagen = 'acc52' WHERE slug = 'accesorios'");

        [$status, $html] = $this->get('/admin/categorias');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Categorías · Admin · DICAS</title>', $html);
        $this->assertStringContainsString('8 Categorías · 22 Subcategorías · 7 sin imagen · Arrastrá para cambiar el orden en el Catálogo', $html);
        preg_match_all('#<a href="/admin/categorias/(\d+)" data-nombre[^>]*>([^<]+)</a>#', $html, $m);
        $this->assertSame(['Accesorios', 'Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'], $m[2]);
        $this->assertStringContainsString('/catalogo/accesorios', $html);
        $this->assertStringContainsString('Bolsos y carteras · Fajines y cinturones · Con corbatas · Collares, gargantillas y pañuelos · +8', $html);
        $this->assertStringContainsString('1 Creación · 12 Subcategorías', $html);
        $this->assertStringContainsString('<img src="/uploads/categorias/acc52-chica.webp"', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/categorias/nueva" class="boton boton-secundario[^"]*">.*Nueva Categoría#s', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Categorías</span>#s', $html);
    }

    public function testSinImagenSeMarcaEnElListado(): void
    {
        [, $html] = $this->get('/admin/categorias');

        $this->assertSame(8, substr_count($html, 'data-sin-imagen'));
        $this->assertStringContainsString('Mesa', $html);
    }

    public function testOrdenarGuardaElNuevoOrdenYRegeneraElSnapshot(): void
    {
        $ids = array_column($this->categorias->todas(), 'id', 'slug');
        $this->ensuciarSnapshot();

        [$status] = $this->post('/admin/categorias/orden', ['orden' => array_reverse(array_values($ids))]);

        $this->assertSame(204, $status);
        $this->assertSame('oportunidades', $this->categorias->todas()[0]['slug']);
        $this->assertSame(DocumentoDePrueba::valido()['feria'], (require $this->snapshot)['feria']);
    }

    public function testUnOrdenIncompletoNoSeGuarda(): void
    {
        $ids = array_column($this->categorias->todas(), 'id');

        [$status] = $this->post('/admin/categorias/orden', ['orden' => [$ids[1], $ids[0]]]);

        $this->assertSame(422, $status);
        $this->assertSame($ids, array_column($this->categorias->todas(), 'id'));
    }

    public function testLaEdicionMuestraDatosSubcategoriasEImagen(): void
    {
        $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']]);
        $id = $this->id('accesorios');

        [$status, $html] = $this->get("/admin/categorias/{$id}");

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Accesorios · Admin · DICAS</title>', $html);
        $this->assertMatchesRegularExpression('#<form id="categoria" method="post" action="/admin/categorias/' . $id . '" enctype="multipart/form-data"#', $html);
        $this->assertMatchesRegularExpression('#<button form="categoria" class="boton boton-primario[^"]*">Guardar</button>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/catalogo/accesorios" target="_blank"[^>]*>.*Ver en el sitio#s', $html);
        $this->assertMatchesRegularExpression('#name="nombre"[^>]*value="Accesorios"#', $html);
        $this->assertStringContainsString('El link /catalogo/accesorios no cambia aunque la renombres.', $html);
        $this->assertStringContainsString('/catalogo/accesorios · 1 Creación Publicada · 12 Subcategorías', $html);
        $this->assertStringContainsString('<a href="/admin/categorias" class="hidden w-fit', $html);
        preg_match_all('#name="subcategorias\[(\d+)\]\[nombre\]" value="([^"]+)"#', $html, $m);
        $this->assertCount(12, $m[2]);
        $this->assertSame('Bolsos y carteras', $m[2][0]);
        // Visible: Cuellos y puños está oculta
        $this->assertMatchesRegularExpression('#name="subcategorias\[0\]\[visible\]" value="1" checked#', $html);
        $this->assertMatchesRegularExpression('#name="subcategorias\[5\]\[visible\]" value="1"(?! checked)#', $html);
        // Solo las vacías se pueden borrar
        $this->assertStringNotContainsString('name="subcategorias[0][borrar]"', $html);
        $this->assertStringContainsString('name="subcategorias[1][borrar]"', $html);
        $this->assertStringContainsString('1 Creación', $html);
        $this->assertStringContainsString('Sin Creaciones', $html);
        $this->assertStringContainsString('+ Agregar Subcategoría', $html);
        $this->assertStringContainsString('Recomendado: 1600 px de ancho o más.', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Categorías</span>#s', $html);
    }

    public function testUnaCategoriaQueNoExisteDa404(): void
    {
        $this->assertSame(404, $this->get('/admin/categorias/9999')[0]);
    }

    public function testRenombrarNoCambiaLaUrlYRegeneraElSnapshot(): void
    {
        $id = $this->id('accesorios');
        $this->ensuciarSnapshot();

        [$status, , $headers] = $this->post("/admin/categorias/{$id}", $this->formulario($id, ['nombre' => 'Bijou']));

        $this->assertSame(302, $status);
        $this->assertSame("/admin/categorias/{$id}", $headers['Location'][0]);
        $this->assertSame(['Bijou', 'accesorios'], [$this->categorias->una($id)['nombre'], $this->categorias->una($id)['slug']]);
        // La tarjeta de la landing toma el nombre nuevo (#40)
        $tarjeta = (require $this->snapshot)['creaciones']['categorias'][0];
        $this->assertSame(['Bijou', 'accesorios'], [$tarjeta['nombre'], $tarjeta['slug']]);
        [, $html] = $this->get("/admin/categorias/{$id}");
        $this->assertStringContainsString('Se guardó «Bijou».', $html);
        $this->assertSame(200, $this->get('/catalogo/accesorios')[0]);
    }

    public function testUnNombreVacioNoSeGuardaYSeMarcaEnSuCampo(): void
    {
        $id = $this->id('accesorios');
        $antes = file_get_contents($this->snapshot);

        [$status, $html] = $this->post("/admin/categorias/{$id}", $this->formulario($id, ['nombre' => ' ', 'intro' => 'Nueva intro']));

        $this->assertSame(422, $status);
        $this->assertSame('Accesorios', $this->categorias->una($id)['nombre']);
        $this->assertSame($antes, file_get_contents($this->snapshot));
        $this->assertStringContainsString('<div class="mensaje error" role="alert">', $html);
        $this->assertMatchesRegularExpression('#id="campo-nombre-error" class="campo-error">Obligatorio\.#', $html);
        $this->assertStringContainsString('Nueva intro</textarea>', $html, 'lo que se escribió no se pierde');
    }

    public function testOcultarUnaSubcategoriaLaSacaDelCatalogoPeroSusCreacionesSiguenEnLaCategoria(): void
    {
        $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']]);
        $id = $this->id('accesorios');
        $form = $this->formulario($id);
        $form['subcategorias'][0]['visible'] = '0';

        $this->post("/admin/categorias/{$id}", $form);

        [, $html] = $this->get('/catalogo/accesorios');
        $this->assertStringNotContainsString('/catalogo/accesorios/bolsos-y-carteras', $html);
        $this->assertStringContainsString('Cartera', $html);
        $this->assertSame(404, $this->get('/catalogo/accesorios/bolsos-y-carteras')[0]);
    }

    public function testSeAgreganReordenanYBorranSubcategorias(): void
    {
        $id = $this->id('flores');
        $form = $this->formulario($id);
        $form['subcategorias'][3]['borrar'] = '1';
        $form['subcategorias'] = ['n1' => ['id' => '', 'nombre' => 'Secas', 'intro' => 'Duran.', 'visible' => '1'], ...$form['subcategorias']];

        [$status] = $this->post("/admin/categorias/{$id}", $form);

        $this->assertSame(302, $status);
        $this->assertSame(['secas', 'tela', 'papel', 'otros-materiales'], array_column($this->categorias->una($id)['subcategorias'], 'slug'));
    }

    public function testNoSeBorraUnaSubcategoriaConCreaciones(): void
    {
        $this->crear('FLO-001', 'Difusora', [['flores', 'difusoras']]);
        $id = $this->id('flores');
        $form = $this->formulario($id);
        $form['subcategorias'][3]['borrar'] = '1';

        [$status, $html] = $this->post("/admin/categorias/{$id}", $form);

        $this->assertSame(422, $status);
        $this->assertCount(4, $this->categorias->una($id)['subcategorias']);
        $this->assertStringContainsString('Tiene Creaciones: no se puede borrar. Ocultala o mové sus Creaciones.', $html);
    }

    public function testSubirLaImagenGuardaElRecorteYBorraLaAnterior(): void
    {
        $id = $this->id('mesa');
        touch("{$this->uploads}/vieja.webp");
        touch("{$this->uploads}/vieja-chica.webp");
        $this->categorias->cambiarImagen($id, 'vieja');
        $form = $this->formulario($id) + ['recorte' => ['x' => '0', 'y' => '0.1', 'ancho' => '1']];

        [$status] = $this->post("/admin/categorias/{$id}", $form, ['imagen' => $this->imagen(2000, 1000)]);

        $this->assertSame(302, $status);
        $imagen = $this->categorias->una($id)['imagen'];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $imagen);
        $this->assertSame([1600, 640], array_slice(getimagesize("{$this->uploads}/{$imagen}.webp"), 0, 2));
        $this->assertFileExists("{$this->uploads}/{$imagen}-chica.webp");
        $this->assertFileDoesNotExist("{$this->uploads}/vieja.webp");
        $this->assertFileDoesNotExist("{$this->uploads}/vieja-chica.webp");
        [, $html] = $this->get("/admin/categorias/{$id}");
        $this->assertStringContainsString('Se guardó «Mesa».', $html);
        $this->assertStringNotContainsString('La imagen tiene', $html);
    }

    public function testUnaImagenAngostaSeGuardaConUnAviso(): void
    {
        $id = $this->id('mesa');

        $this->post("/admin/categorias/{$id}", $this->formulario($id), ['imagen' => $this->imagen(1000, 600)]);

        $this->assertNotNull($this->categorias->una($id)['imagen']);
        [, $html] = $this->get("/admin/categorias/{$id}");
        $this->assertStringContainsString('Se guardó «Mesa». La imagen tiene 1000 px de ancho: se va a ver mejor con 1600 o más.', $html);
    }

    public function testQuitarLaImagenLaBorra(): void
    {
        $id = $this->id('mesa');
        touch("{$this->uploads}/vieja.webp");
        $this->categorias->cambiarImagen($id, 'vieja');

        $this->post("/admin/categorias/{$id}", $this->formulario($id) + ['quitar_imagen' => '1']);

        $this->assertNull($this->categorias->una($id)['imagen']);
        $this->assertFileDoesNotExist("{$this->uploads}/vieja.webp");
    }

    public function testUnArchivoQueNoEsImagenNoSeGuarda(): void
    {
        $id = $this->id('mesa');

        [$status, $html] = $this->post("/admin/categorias/{$id}", $this->formulario($id, ['nombre' => 'Mesa linda']), ['imagen' => $this->archivo('no soy una imagen')]);

        $this->assertSame(422, $status);
        $this->assertSame('Mesa', $this->categorias->una($id)['nombre']);
        $this->assertMatchesRegularExpression('#id="campo-imagen-error" class="campo-error">No es una imagen\.#', $html);
    }

    public function testUnaImagenDeDemasiadosPixelesSeRechaza(): void
    {
        $id = $this->id('mesa');

        [$status, $html] = $this->post("/admin/categorias/{$id}", $this->formulario($id), ['imagen' => $this->archivo(CabeceraPng::de(8000, 6000))]);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('La imagen es demasiado grande (más de 40 megapíxeles).', $html);
        $this->assertSame([], $this->archivosSubidos());
    }

    public function testUnaImagenSubidaSeConservaSiElRestoTieneErrores(): void
    {
        $id = $this->id('mesa');

        [, $html] = $this->post("/admin/categorias/{$id}", $this->formulario($id, ['nombre' => '']), ['imagen' => $this->imagen(2000, 800)]);

        preg_match('#name="imagen_nueva" value="([0-9a-f]{16})"#', $html, $m);
        $this->assertNotEmpty($m, 'la imagen nueva vuelve en el formulario');
        $this->assertStringContainsString("/uploads/categorias/{$m[1]}.webp", $html);

        [$status] = $this->post("/admin/categorias/{$id}", $this->formulario($id) + ['imagen_nueva' => $m[1]]);

        $this->assertSame(302, $status);
        $this->assertSame($m[1], $this->categorias->una($id)['imagen']);
    }

    public function testNoSeAceptaComoImagenNuevaLaDeOtraCategoria(): void
    {
        touch("{$this->uploads}/decor52.webp");
        $this->categorias->cambiarImagen($this->id('decoracion'), 'decor52');
        $id = $this->id('mesa');

        [$status] = $this->post("/admin/categorias/{$id}", $this->formulario($id) + ['imagen_nueva' => 'decor52']);

        $this->assertSame(302, $status);
        $this->assertNull($this->categorias->una($id)['imagen']);
        $this->assertFileExists("{$this->uploads}/decor52.webp");
    }

    public function testUnaImagenNuevaYaGuardadaNoSeVuelveAAceptar(): void
    {
        $mesa = $this->id('mesa');
        [, $html] = $this->post("/admin/categorias/{$mesa}", $this->formulario($mesa, ['nombre' => '']), ['imagen' => $this->imagen(2000, 800)]);
        preg_match('#name="imagen_nueva" value="([0-9a-f]{16})"#', $html, $m);
        $this->post("/admin/categorias/{$mesa}", $this->formulario($mesa) + ['imagen_nueva' => $m[1]]);

        $flores = $this->id('flores');
        $this->post("/admin/categorias/{$flores}", $this->formulario($flores) + ['imagen_nueva' => $m[1]]);

        $this->assertSame($m[1], $this->categorias->una($mesa)['imagen']);
        $this->assertNull($this->categorias->una($flores)['imagen']);
    }

    public function testUnaImagenNuevaQueNoExisteSeIgnora(): void
    {
        $id = $this->id('mesa');

        $this->post("/admin/categorias/{$id}", $this->formulario($id) + ['imagen_nueva' => '../../app/config']);

        $this->assertNull($this->categorias->una($id)['imagen']);
    }

    public function testSiFallaAlGuardarNoQuedaLaImagenSubida(): void
    {
        $id = $this->id('mesa');
        // La base rechaza el cambio de nombre: falla después de procesar la imagen
        $this->db->exec("CREATE TRIGGER falla BEFORE UPDATE ON categorias FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'falla'");

        [$status] = $this->post("/admin/categorias/{$id}", $this->formulario($id), ['imagen' => $this->imagen(2000, 800)]);

        $this->assertSame(500, $status);
        $this->assertSame([], $this->archivosSubidos());
    }

    public function testSiUnaSubcategoriaRecibeCreacionesMientrasSeGuardaNoSeBorra(): void
    {
        $id = $this->id('flores');
        $creacion = $this->crear('FLO-001', 'Rosa', [['flores', 'tela']]);
        $form = $this->formulario($id);
        $form['subcategorias'][3]['borrar'] = '1';
        $difusoras = $form['subcategorias'][3]['id'];
        $this->db->exec("CREATE TRIGGER importacion BEFORE UPDATE ON categorias FOR EACH ROW
            INSERT INTO clasificaciones (creacion_id, categoria_id, subcategoria_id, posicion) VALUES ({$creacion}, {$id}, {$difusoras}, 1)");

        [$status, $html] = $this->post("/admin/categorias/{$id}", $form);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('Tiene Creaciones: no se puede borrar. Ocultala o mové sus Creaciones.', $html);
        $this->assertCount(4, $this->categorias->una($id)['subcategorias']);
    }

    public function testSiNoSePuedeActualizarElSitioLoGuardadoQuedaYSeAvisa(): void
    {
        $id = $this->id('mesa');
        $this->romperElSnapshot();

        [$status] = $this->post("/admin/categorias/{$id}", $this->formulario($id, ['nombre' => 'Mesa linda']));

        $this->assertSame(302, $status);
        $this->assertSame('Mesa linda', $this->categorias->una($id)['nombre']);
        [, $html] = $this->get("/admin/categorias/{$id}");
        $this->assertStringContainsString('<div class="mensaje error" role="alert">', $html);
        $this->assertStringContainsString('Se guardó «Mesa linda», pero no se pudo actualizar el sitio', $html);
        $this->assertStringContainsString('No se pudo regenerar el snapshot', file_get_contents("{$this->dir}/error.log"));
    }

    public function testSiNoSePuedeActualizarElSitioElOrdenQuedaYSeAvisa(): void
    {
        $ids = array_column($this->categorias->todas(), 'id');
        $this->romperElSnapshot();

        [$status, $texto] = $this->post('/admin/categorias/orden', ['orden' => array_reverse($ids)]);

        $this->assertSame(202, $status);
        $this->assertSame('Se guardó el orden, pero no se pudo actualizar el sitio: avisá si sigue mostrando lo anterior.', $texto);
        $this->assertSame(array_reverse($ids), array_column($this->categorias->todas(), 'id'));
    }

    public function testNuevaCategoria(): void
    {
        [$status, $html] = $this->get('/admin/categorias/nueva');

        $this->assertSame(200, $status);
        $this->assertMatchesRegularExpression('#<form id="categoria" method="post" action="/admin/categorias/nueva"#', $html);
        $this->assertStringContainsString('<title>Nueva Categoría · Admin · DICAS</title>', $html);

        [$status, , $headers] = $this->post('/admin/categorias/nueva', [
            'nombre' => 'Cocina',
            'intro' => '',
            'subcategorias' => ['n1' => ['id' => '', 'nombre' => 'Repasadores', 'intro' => '', 'visible' => '1']],
        ]);

        $this->assertSame(302, $status);
        $nueva = $this->categorias->todas()[8];
        $this->assertSame(['Cocina', 'cocina'], [$nueva['nombre'], $nueva['slug']]);
        $this->assertSame("/admin/categorias/{$nueva['id']}", $headers['Location'][0]);
        $this->assertSame(['repasadores'], array_column($nueva['subcategorias'], 'slug'));
    }

    public function testUnaCategoriaNuevaSinNombreNoSeCrea(): void
    {
        [$status, $html] = $this->post('/admin/categorias/nueva', ['nombre' => '', 'intro' => 'Algo']);

        $this->assertSame(422, $status);
        $this->assertCount(8, $this->categorias->todas());
        $this->assertMatchesRegularExpression('#id="campo-nombre-error" class="campo-error">Obligatorio\.#', $html);
    }

    private function id(string $slug): int
    {
        return (int) array_column($this->categorias->todas(), 'id', 'slug')[$slug];
    }

    /** Lo que manda el formulario de la Categoría tal como está, con `$cambios` encima */
    private function formulario(int $id, array $cambios = []): array
    {
        $categoria = $this->categorias->una($id);
        $subcategorias = [];
        foreach ($categoria['subcategorias'] as $i => $sub) {
            $subcategorias[$i] = ['id' => (string) $sub['id'], 'nombre' => $sub['nombre'], 'intro' => (string) $sub['intro'], 'visible' => $sub['visible'] ? '1' : '0'];
        }

        return $cambios + ['nombre' => $categoria['nombre'], 'intro' => (string) $categoria['intro'], 'subcategorias' => $subcategorias];
    }

    /** El lock de var/ pasa a ser un directorio: Contenido::regenerar no puede tomarlo. Los errores van a error.log. */
    private function romperElSnapshot(): void
    {
        $lock = dirname($this->snapshot) . '/landing.lock';
        unlink($lock);
        mkdir($lock);
        ini_set('error_log', "{$this->dir}/error.log");
    }

    private function ensuciarSnapshot(): void
    {
        file_put_contents($this->snapshot, "<?php\n\nreturn ['viejo' => true];\n");
    }

    private function crear(string $codigo, string $nombre, array $clasificacion): int
    {
        return (new Catalogo($this->db))->crear(
            ['codigo' => $codigo, 'nombre' => $nombre, 'estado' => 'publicada'],
            array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion),
        );
    }

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, $this->snapshot);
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

    private function archivosSubidos(): array
    {
        return array_values(array_diff(scandir($this->uploads), ['.', '..']));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function get(string $path): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', $path));
    }

    /**
     * @param array<string, UploadedFile> $archivos
     * @return array{int, string, array<string, list<string>>}
     */
    private function post(string $path, array $datos, array $archivos = []): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', $path)
            ->withParsedBody(['_csrf' => self::CSRF, ...$datos])
            ->withUploadedFiles($archivos);

        return $this->pedir($request);
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request): array
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false);
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: '', migrateToken: '', takeoutToken: ''));
        $container->set(PDO::class, $this->db);
        $container->set(Twig::class, $twig);
        $container->set(Navegacion::class, new Navegacion(fn () => 0, fn () => false));
        $container->set(Contenido::class, $this->contenido());
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(CategoriasController::class, new CategoriasController(
            $twig,
            $this->categorias,
            new ImageStore($this->uploads),
            $this->contenido(),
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
