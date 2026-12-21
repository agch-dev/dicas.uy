<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Cambios;
use App\Catalogo;
use App\Creaciones;
use App\Http\Controllers\CreacionesController;
use App\Http\Controllers\ImportacionController;
use App\Images\ImageStore;
use App\Importacion\Motor;
use App\Importacion\Takeout;
use App\Importacion\VistaPrevia;
use App\Landing\Contenido;
use App\Settings;
use App\Vistas;
use DI\Container;
use PDO;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Slim\Views\Twig;

/** Las pantallas de la Importación en el admin de punta a punta: subir, vista previa, Discrepancias, aplicar y el aviso. */
final class AdminImportacionTest extends BaseDeDatosTestCase
{
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const PRODUCTOS = [
        'prioridad', 'pronto', 'CÓDIGO', 'Nombre del producto', 'Descripción corta', 'Descripción larga',
        'Medidas', 'Precio (UYU)', 'Disponibilidad', 'Estado en el catálogo', 'Destacado', 'Notas',
    ];
    private const CLASIFICACION = ['CÓDIGO', 'Nombre del producto', 'Sección', 'Subsección', 'Principal'];
    private const IMPORTACION = '/admin/creaciones/importacion';

    private string $dir;
    private Motor $motor;
    private Takeout $takeout;
    private Catalogo $catalogo;

    protected function setUp(): void
    {
        parent::setUp();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true, 'csrf' => self::CSRF];

        $this->dir = sys_get_temp_dir() . '/importacion-' . bin2hex(random_bytes(4));
        mkdir("{$this->dir}/uploads", 0755, true);
        $this->catalogo = new Catalogo($this->db);
        $this->takeout = new Takeout($this->db, "{$this->dir}/uploads", "{$this->dir}/temporal");
        $this->motor = new Motor($this->db, [Motor::TAKEOUT => $this->takeout]);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testSinPendienteMuestraElFormularioParaSubirLaPlanilla(): void
    {
        [$status, $html] = $this->get(self::IMPORTACION);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Importación · Admin · DICAS</title>', $html);
        $this->assertMatchesRegularExpression('#<form[^>]*method="post" action="/admin/creaciones/importacion/subir" enctype="multipart/form-data"#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones"[^>]*>.*Creaciones</a>#s', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>Pendiente</a>#', $html);
        $this->assertStringContainsString('Anteriores 0', $html);
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Creaciones</span>#s', $html);
    }

    public function testSubirLaPlanillaCreaLaImportacionPendienteYMuestraLaVistaPrevia(): void
    {
        [$status, , $headers] = $this->subir($this->planilla([$this->producto('ACC-001'), $this->producto('ACC-002', estado: 'borrador')]));

        $this->assertSame(302, $status);
        $this->assertSame([self::IMPORTACION . '?fuente=planilla'], $headers['Location']);
        $pendiente = $this->motor->pendiente('planilla');
        $this->assertSame('catalogo.ods', $pendiente['archivo']);

        [, $html] = $this->get(self::IMPORTACION);
        $this->assertStringContainsString('Importación de catalogo.ods', $html);
        $this->assertStringContainsString('Pendiente · sin aplicar', $html);
        $this->assertStringContainsString('Nada se escribe hasta tocar «Aplicar». Tus elecciones se guardan solas: podés salir y seguir después. Vence en 24 horas.', $html);
        $this->assertMatchesRegularExpression('#<span class="contador-cantidad">2</span><span class="contador-texto">Nuevas</span>#', $html);
        $this->assertStringContainsString('<span class="contador-texto">No está en la planilla</span>', $html);
        $this->assertStringContainsString('Accesorios</h2>', $html);
        $this->assertStringContainsString('Entra como Oculta · sin fotos', $html);
        $this->assertMatchesRegularExpression('#<button[^>]*form="aplicar"[^>]*>.*Aplicar <span data-seleccionadas>2</span> <span data-creaciones>Creaciones</span>#s', $html);
        $this->assertStringContainsString('<span data-seleccionadas>2</span> de 2 seleccionadas', $html);
        $this->assertSame(2, preg_match_all('#<input type="checkbox" name="elegidas\[\]" value="ACC-00\d" checked#', $html));
    }

    public function testUnArchivoQueNoEsUnaPlanillaVuelveConElErrorJuntoAlCampo(): void
    {
        $archivo = "{$this->dir}/no.ods";
        file_put_contents($archivo, 'hola');

        [$status, $html] = $this->subir($archivo);

        $this->assertSame(422, $status);
        $this->assertMatchesRegularExpression('#id="campo-planilla-error" class="campo-error">El archivo no es una planilla \.ods\.</p>#', $html);
        $this->assertNull($this->motor->pendiente('planilla'));
    }

    public function testSoloSeAceptaUnOdsPorSuExtensionYSuTipo(): void
    {
        $planilla = $this->planilla([$this->producto('ACC-001')]);

        foreach ([['catalogo.xlsx', 'application/vnd.oasis.opendocument.spreadsheet'], ['catalogo.ods', 'image/png']] as [$nombre, $tipo]) {
            [$status, $html] = $this->subir($planilla, $nombre, $tipo);
            $this->assertSame(422, $status, $nombre);
            $this->assertStringContainsString('El archivo no es una planilla .ods.', $html);
        }
        $this->assertNull($this->motor->pendiente('planilla'));
    }

    public function testUnaPlanillaDemasiadoPesadaNoSeLee(): void
    {
        $copia = tempnam($this->dir, 'subida');
        copy($this->planilla([$this->producto('ACC-001')]), $copia);
        $subida = new UploadedFile($copia, 'catalogo.ods', 'application/vnd.oasis.opendocument.spreadsheet', 11 * 1024 * 1024);

        [$status, $html] = $this->post(self::IMPORTACION . '/subir', [], ['planilla' => $subida]);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('La planilla pesa demasiado: tiene que pesar menos de 10 MB.', $html);
    }

    public function testUnErrorInesperadoAlLeerLaPlanillaVuelveAlFormulario(): void
    {
        $subida = new class (tempnam($this->dir, 'subida'), 'catalogo.ods', 'application/vnd.oasis.opendocument.spreadsheet', 10) extends UploadedFile {
            public function moveTo($targetPath): void
            {
                throw new \RuntimeException('disco lleno');
            }
        };
        ini_set('error_log', "{$this->dir}/error.log");

        [$status, $html] = $this->post(self::IMPORTACION . '/subir', [], ['planilla' => $subida]);
        ini_restore('error_log');

        $this->assertSame(422, $status);
        $this->assertStringContainsString('No se pudo leer la planilla. Revisá que se abra bien y probá de nuevo.', $html);
    }

    public function testAplicarEscribeLasElegidasYMuestraElResumenConLasSalteadas(): void
    {
        $this->subir($this->planilla(
            [$this->producto('ACC-001'), $this->producto('ACC-002'), $this->producto('ACC-003', estado: 'raro')],
        ));
        $id = $this->motor->pendiente('planilla')['id'];

        [$status, $json] = $this->post(self::IMPORTACION . "/{$id}/seleccion", ['desmarcar' => ['ACC-002']]);
        $this->assertSame(200, $status);
        $this->assertSame(['elegibles' => 2, 'seleccionadas' => 1, 'por_elegir' => 0], json_decode($json, true));

        [$status, , $headers] = $this->post(self::IMPORTACION . "/{$id}/aplicar");
        $this->assertSame(302, $status);
        $this->assertSame([self::IMPORTACION . "/{$id}"], $headers['Location']);
        $this->assertNotNull($this->catalogo->porCodigo('ACC-001'));
        $this->assertNull($this->catalogo->porCodigo('ACC-002'));

        [, $html] = $this->get(self::IMPORTACION . "/{$id}");
        $this->assertStringContainsString('Se aplicó la Importación: 1 Creación nueva.', $html);
        $this->assertStringContainsString('Importación de catalogo.ods', $html);
        $this->assertMatchesRegularExpression('#<span class="contador-cantidad">1</span><span class="contador-texto">Creadas</span>#', $html);
        $this->assertMatchesRegularExpression('#ACC-003.*No se reconoce el Estado «raro»#s', $html);
    }

    public function testVolverASubirLaMismaPlanillaNoCambiaNada(): void
    {
        $planilla = $this->planilla([$this->producto('ACC-001')]);
        $this->subir($planilla);
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/aplicar');

        $this->subir($planilla);
        [, $html] = $this->get(self::IMPORTACION);

        $this->assertMatchesRegularExpression('#<span class="contador-cantidad">1</span><span class="contador-texto">Sin cambios</span>#', $html);
        $this->assertStringContainsString('No hay nada para cambiar.', $html);
        $this->assertMatchesRegularExpression('#<button[^>]*form="aplicar"[^>]*disabled#', $html);
    }

    public function testUnaDiscrepanciaMuestraElUltimoImportadoElActualYElDeLaPlanilla(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$850')]));
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/aplicar');
        $this->editarEnElAdmin('ACC-001', ['precio' => '$890']);

        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$900')]));
        [, $html] = $this->get(self::IMPORTACION . '?filtro=en-discrepancia');

        $this->assertStringContainsString('Cambiaste el precio en el admin y la planilla trae otro', $html);
        $this->assertMatchesRegularExpression('#<th[^>]*>Último importado</th>\s*<th[^>]*>Actual</th>\s*<th[^>]*>En la planilla</th>#', $html);
        $this->assertMatchesRegularExpression('#<td[^>]*>Precio</td>\s*<td[^>]*>\$850</td>\s*<td class="valor-actual[^"]*">\$890 <span[^>]*>admin, \d+ \w+</span>.*</td>\s*<td class="valor-fuente[^"]*">\$900#s', $html);
        $this->assertMatchesRegularExpression('#<input type="radio" name="eleccion\[ACC-001\]" value="mantener" checked#', $html);
        $this->assertStringContainsString('Tomar la planilla', $html);
        $this->assertStringContainsString('Tomar todo de la planilla', $html);
        $this->assertStringNotContainsString('Entra como', $html, 'El filtro deja solo las Discrepancias.');
    }

    public function testUnaImportacionDejadaAMediasSeEncuentraIgualDesdeElAvisoDeCreaciones(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$850'), $this->producto('ACC-002')]));
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/aplicar');
        $this->editarEnElAdmin('ACC-001', ['precio' => '$890']);
        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$900'), $this->producto('ACC-002', precio: '$1'), $this->producto('ACC-003')]));
        $id = $this->motor->pendiente('planilla')['id'];

        $this->post(self::IMPORTACION . "/{$id}/seleccion", ['desmarcar' => ['ACC-003']]);
        [, $json] = $this->post(self::IMPORTACION . "/{$id}/seleccion", ['tomar' => ['ACC-001']]);
        $this->assertSame(['elegibles' => 3, 'seleccionadas' => 2, 'por_elegir' => 0], json_decode($json, true));

        [, $creaciones] = $this->get('/admin/creaciones');
        $this->assertStringContainsString('Hay una Importación pendiente de catalogo.ods', $creaciones);
        $this->assertStringContainsString('Subida recién · 2 Creaciones seleccionadas, ninguna Discrepancia por elegir · vence en 24 horas', $creaciones);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/importacion\?fuente=planilla" class="boton boton-primario[^"]*">Continuar#', $creaciones);
        $this->assertSame(2, substr_count($creaciones, '<span class="nota-nav aviso">1 pendiente</span>'));

        [, $html] = $this->get(self::IMPORTACION . '?fuente=planilla');
        $this->assertMatchesRegularExpression('#name="elegidas\[\]" value="ACC-001" checked#', $html);
        $this->assertMatchesRegularExpression('#name="elegidas\[\]" value="ACC-003"(?! checked)#', $html);
        $this->assertMatchesRegularExpression('#name="eleccion\[ACC-001\]" value="fuente" checked#', $html);
    }

    public function testLasDiscrepanciasSinElegirSeCuentanEnElAviso(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$850')]));
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/aplicar');
        $this->editarEnElAdmin('ACC-001', ['precio' => '$890']);
        $this->subir($this->planilla([$this->producto('ACC-001', precio: '$900')]));

        [, $creaciones] = $this->get('/admin/creaciones');

        $this->assertStringContainsString('1 Creación seleccionada, 1 Discrepancia por elegir', $creaciones);
    }

    public function testDescartarDesdeElAvisoVuelveACreaciones(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001')]));
        $id = $this->motor->pendiente('planilla')['id'];

        [$status, , $headers] = $this->post(self::IMPORTACION . "/{$id}/descartar", ['volver' => 'creaciones']);

        $this->assertSame(302, $status);
        $this->assertSame(['/admin/creaciones'], $headers['Location']);
        $this->assertSame('descartada', $this->motor->importacion($id)['estado']);
        [, $creaciones] = $this->get('/admin/creaciones');
        $this->assertStringContainsString('Se descartó la Importación de catalogo.ods.', $creaciones);
        $this->assertStringNotContainsString('Hay una Importación pendiente', $creaciones);
    }

    public function testCreacionesTieneElBotonImportarYLaHojaDelCelular(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001')]));
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/aplicar');

        [, $html] = $this->get('/admin/creaciones');

        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/importacion" class="boton boton-secundario[^"]*">.*Importar…</a>#s', $html);
        $this->assertStringContainsString('popovertarget="mas-creaciones"', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/importacion/anteriores"[^>]*>.*Importaciones anteriores.*1 aplicada · la última el \d+ \w+#s', $html);
    }

    public function testUnTakeoutQueSeEstaSubiendoSeVePeroNoSeAplica(): void
    {
        $id = $this->motor->abrir('takeout', null, Takeout::AUTOR);

        [, $html] = $this->get(self::IMPORTACION . '?fuente=takeout');
        $this->assertStringContainsString('Importación de fotos (Takeout)', $html);
        $this->assertStringContainsString('Subiendo fotos', $html);
        $this->assertMatchesRegularExpression('#<button[^>]*form="aplicar"[^>]*disabled#', $html);

        [, $creaciones] = $this->get('/admin/creaciones');
        $this->assertStringContainsString('Se están subiendo las fotos del Takeout', $creaciones);

        [$status] = $this->post(self::IMPORTACION . "/{$id}/aplicar");
        $this->assertSame(302, $status);
        $this->assertSame('pendiente', $this->motor->importacion($id)['estado']);
        [, $html] = $this->get(self::IMPORTACION . '?fuente=takeout');
        $this->assertStringContainsString('todavía se están subiendo', $html);
    }

    public function testElTakeoutMuestraLasMiniaturasQueSirveElAdmin(): void
    {
        $this->catalogo->crear(['codigo' => 'ACC-001', 'nombre' => 'Cartera'], [['categoria' => 'accesorios', 'subcategoria' => null]]);
        $id = $this->motor->abrir('takeout', null, Takeout::AUTOR);
        $this->motor->conPendiente($id, fn () => $this->takeout->subir($id, 'ACC-001', [['tipo' => 'foto', 'hash' => str_repeat('a', 64)]], [
            ['grande' => $this->webp(), 'miniatura' => $this->webp()],
        ]));
        $this->motor->planear($id, $this->takeout->lectura($id));

        [, $html] = $this->get(self::IMPORTACION . '?fuente=takeout');
        $this->assertStringContainsString('<img src="/admin/creaciones/importacion/' . $id . '/medios/ACC-001/0"', $html);
        $this->assertStringContainsString('Fotos y Reels: sin fotos → 1 foto', $html);

        [$status, $imagen, $headers] = $this->get(self::IMPORTACION . "/{$id}/medios/ACC-001/0");
        $this->assertSame(200, $status);
        $this->assertSame(['image/webp'], $headers['Content-Type']);
        $this->assertStringStartsWith('RIFF', $imagen);

        $this->assertSame(404, $this->get(self::IMPORTACION . "/{$id}/medios/ACC-001/1")[0]);
        $this->assertSame(404, $this->get(self::IMPORTACION . "/{$id}/medios/ACC-002/0")[0]);
        $this->subir($this->planilla([$this->producto('ACC-001')]));
        $this->assertSame(404, $this->get(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/medios/ACC-001/0')[0]);
    }

    public function testLasMiniaturasSonSoloParaElAdmin(): void
    {
        $_SESSION = ['csrf' => self::CSRF];

        [$status, , $headers] = $this->get(self::IMPORTACION . '/1/medios/ACC-001/0');

        $this->assertSame(302, $status);
        $this->assertSame(['/admin/login'], $headers['Location']);
    }

    public function testAnterioresListaLasImportacionesConSuResumen(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001'), $this->producto('ACC-002')]));
        $id = $this->motor->pendiente('planilla')['id'];
        $this->post(self::IMPORTACION . "/{$id}/aplicar");
        $this->subir($this->planilla([$this->producto('ACC-003')]));
        $this->post(self::IMPORTACION . '/' . $this->motor->pendiente('planilla')['id'] . '/descartar');

        [, $html] = $this->get(self::IMPORTACION . '/anteriores');

        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>Anteriores 2</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="/admin/creaciones/importacion/' . $id . '">catalogo\.ods</a>.*Aplicada.*<td>2</td>#s', $html);
        $this->assertStringContainsString('Descartada', $html);
    }

    public function testNoSePuedeElegirEnUnaImportacionQueYaNoEstaPendiente(): void
    {
        $this->subir($this->planilla([$this->producto('ACC-001')]));
        $id = $this->motor->pendiente('planilla')['id'];
        $this->motor->descartar($id);

        [$status] = $this->post(self::IMPORTACION . "/{$id}/seleccion", ['desmarcar' => ['ACC-001']]);

        $this->assertSame(409, $status);
    }

    /** Edita una Creación como lo haría el admin, con su Cambio. */
    private function editarEnElAdmin(string $codigo, array $datos): void
    {
        $creacion = $this->catalogo->porCodigo($codigo);
        $this->catalogo->actualizar($creacion['id'], $datos);
        (new Cambios($this->db))->registrar($creacion['id'], Cambios::ADMIN, 'Admin', $creacion, $datos);
    }

    private function producto(string $codigo, string $precio = '$1500', string $estado = 'visible'): array
    {
        return [1, null, $codigo, "Creación {$codigo}", 'Corta.', 'Larga.', '10 cm', $precio, 'Disponible', $estado, 'no', null];
    }

    /** Una planilla con esas filas de Productos, todas en Accesorios › Con corbatas. */
    private function planilla(array $productos): string
    {
        $libro = new Spreadsheet();
        $libro->getActiveSheet()->setTitle('Productos')->fromArray([self::PRODUCTOS, ...$productos]);
        $libro->createSheet()->setTitle('Clasificación')->fromArray([
            self::CLASIFICACION,
            ...array_map(fn (array $producto) => [$producto[2], $producto[3], 'Accesorios', 'Con corbatas', 'si'], $productos),
        ]);
        $archivo = "{$this->dir}/" . bin2hex(random_bytes(4)) . '.ods';
        (new Ods($libro))->save($archivo);

        return $archivo;
    }

    private function webp(): UploadedFile
    {
        $gd = imagecreatetruecolor(4, 4);
        ob_start();
        imagewebp($gd);
        $ruta = tempnam($this->dir, 'webp');
        file_put_contents($ruta, ob_get_clean());

        return new UploadedFile($ruta, 'foto.webp', 'image/webp', filesize($ruta));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function subir(string $archivo, string $nombre = 'catalogo.ods', string $tipo = 'application/vnd.oasis.opendocument.spreadsheet'): array
    {
        $copia = tempnam($this->dir, 'subida');
        copy($archivo, $copia);

        return $this->post(self::IMPORTACION . '/subir', [], ['planilla' => new UploadedFile($copia, $nombre, $tipo, filesize($copia))]);
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function get(string $path): array
    {
        parse_str(parse_url($path, PHP_URL_QUERY) ?? '', $parametros);

        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', $path)->withQueryParams($parametros));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function post(string $path, array $datos = [], array $archivos = []): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('POST', $path)
            ->withParsedBody(['_csrf' => self::CSRF, ...$datos])
            ->withUploadedFiles($archivos));
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request): array
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false);
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: '', migrateToken: '', takeoutToken: ''));
        $container->set(PDO::class, $this->db);
        $container->set(Twig::class, $twig);
        $container->set(Navegacion::class, new Navegacion(fn () => 0, fn () => VistaPrevia::avisos($this->motor)));
        $container->set(Motor::class, $this->motor);
        $container->set(Takeout::class, $this->takeout);
        $cambios = new Cambios($this->db);
        $container->set(CreacionesController::class, new CreacionesController(
            $twig,
            new Creaciones($this->db, $this->catalogo, $cambios),
            $this->catalogo,
            $cambios,
            new Contenido(fn () => $this->db, sys_get_temp_dir() . '/no-existe.php'),
            fn () => $this->motor->anteriores(),
            sys_get_temp_dir() . '/no-existe',
            new ImageStore(sys_get_temp_dir() . '/uploads-de-prueba'),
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
