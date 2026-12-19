<?php

declare(strict_types=1);

namespace Tests;

use App\Catalogo;
use App\Landing\Contenido;
use App\Landing\TextosDelCatalogo;
use App\Sitio;
use App\Vistas;
use DI\Container;
use PDO;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;
use Tests\Landing\DocumentoDePrueba;

/** El Catálogo público de punta a punta: el inicio de Categorías, la lista de cada Categoría y el detalle de una Creación. */
final class CatalogoPublicoTest extends BaseDeDatosTestCase
{
    private App $app;
    private Catalogo $catalogo;
    private string $dir;
    private Contenido $contenido;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogo = new Catalogo($this->db);
        // Los textos del Catálogo salen del documento de contenido
        $this->dir = sys_get_temp_dir() . '/catalogo-' . bin2hex(random_bytes(4));
        $this->contenido = new Contenido(fn () => $this->db, "{$this->dir}/var/landing.php");
        $this->contenido->guardar(DocumentoDePrueba::valido());

        $this->app = $this->app();
    }

    /** @param string $base la subcarpeta donde vive el sitio ('/dicas' en staging) */
    private function app(string $base = ''): App
    {
        $container = new Container();
        $container->set(PDO::class, $this->db);
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(Contenido::class, $this->contenido);
        $container->set(Twig::class, Vistas::crear(SitioTest::sitio(), base: $base, cache: false));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $app->setBasePath($base);
        $app->addRoutingMiddleware();
        (require __DIR__ . '/../app/routes.php')($app);
        $app->addErrorMiddleware(false, false, false);

        return $app;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testConLaFeriaSinCompletarElCatalogoNoTieneLinkALaFeria(): void
    {
        $this->contenido->guardar(DocumentoDePrueba::conFeriaVacia());

        [$status, $html] = $this->get('/catalogo');

        $this->assertSame(200, $status);
        $this->assertStringNotContainsString('/#feria', $html);
    }

    public function testElInicioMuestraLasCategoriasEnOrdenConSusPiezasPublicadas(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas']]);
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);
        $this->crear('MESA-002', 'Mantel oculto', [['mesa', null]], ['estado' => 'oculta']);

        [$status, $html] = $this->get('/catalogo');

        $this->assertSame(200, $status);
        $this->assertSame(
            ['Accesorios', 'Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            $this->textos($html, '//*[@data-categoria]//*[@data-nombre]'),
        );
        $this->assertSame(
            ['2 piezas', '0 piezas', '0 piezas', '0 piezas', '1 pieza', '0 piezas', '0 piezas', 'Piezas para liberar · 0 piezas'],
            $this->textos($html, '//*[@data-categoria]//*[@data-bajada]'),
        );
        $this->assertSame('/catalogo/accesorios', $this->atributos($html, '//a[@data-categoria]', 'href')[0]);
    }

    public function testUnaCategoriaSinImagenMuestraElPlaceholderConSuNombre(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'a1b2c3' WHERE slug = 'accesorios'");

        [, $html] = $this->get('/catalogo');

        $this->assertSame(['/uploads/categorias/a1b2c3.webp'], $this->atributos($html, '//a[@data-categoria]//img', 'src'));
        $this->assertSame(
            ['Decoración', 'Flores', 'Infantiles', 'Mesa', 'Objetos útiles', 'Temáticos', 'Oportunidades'],
            $this->textos($html, '//a[@data-categoria]//*[@data-placeholder]'),
        );
    }

    public function testEnElCelularLaImagenDeLaCategoriaEsLaChica(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'a1b2c3' WHERE slug = 'accesorios'");

        [, $html] = $this->get('/catalogo');

        $this->assertSame(
            ['/uploads/categorias/a1b2c3-chica.webp 800w, /uploads/categorias/a1b2c3.webp 1600w'],
            $this->atributos($html, '//a[@data-categoria]//img', 'srcset'),
        );
        $this->assertSame(['(min-width: 992px) 50vw, 100vw'], $this->atributos($html, '//a[@data-categoria]//img', 'sizes'));
    }

    public function testUnaCategoriaConSubcategoriasLasListaEnVezDeSusCreaciones(): void
    {
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor oculto', [['accesorios', 'prendedores']], ['estado' => 'oculta']);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        [$status, $html] = $this->get('/catalogo/accesorios');

        $this->assertSame(200, $status);
        $this->assertSame(['Accesorios'], $this->textos($html, '//h1'));
        $this->assertSame(['3 subcategorías · 3 piezas'], $this->textos($html, '//*[@data-cantidad]'));
        $this->assertSame(['Bolsos y carteras', 'Con corbatas', 'Otros'], $this->textos($html, '//a[@data-subcategoria]//*[@data-nombre]'));
        $this->assertSame(['2 piezas', '1 pieza', '1 pieza'], $this->textos($html, '//a[@data-subcategoria]//*[@data-bajada]'));
        $this->assertSame(
            ['/catalogo/accesorios/bolsos-y-carteras', '/catalogo/accesorios/con-corbatas', '/catalogo/accesorios/otros'],
            $this->atributos($html, '//a[@data-subcategoria]', 'href'),
        );
        $this->assertSame([], $this->textos($html, '//*[@data-tarjeta]'));
    }

    public function testCadaSubcategoriaMuestraLaPortadaDeSuPrimeraCreacionConFoto(): void
    {
        $id = $this->crear('ACC-001', 'Bolso', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-002', 'Collar sin foto', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->db->exec("INSERT INTO medios (creacion_id, tipo, archivo, posicion) VALUES ({$id}, 'foto', 'bolso', 1)");

        [, $html] = $this->get('/catalogo/accesorios');

        $this->assertSame(['/uploads/bolso-thumb.webp'], $this->atributos($html, '//a[@data-subcategoria]//img', 'src'));
        $this->assertCount(1, $this->nodos($html, '//a[@data-subcategoria]//*[contains(@class, "fondo-placeholder")]'));
    }

    public function testUnaSecundariaMuestraSuCategoriaPrincipalYUnaPrincipalSuSubcategoria(): void
    {
        $this->crear('ACC-010', 'Llavero', [['accesorios', 'otros']]);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null], ['accesorios', 'otros']]);

        [, $html] = $this->get('/catalogo/accesorios/otros');

        $this->assertSame(['Otros', 'Mesa'], $this->textos($html, '//*[@data-tarjeta]//*[@data-clasificacion]'));
    }

    public function testUnaCategoriaSinSubcategoriasListaSusCreaciones(): void
    {
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);
        $this->crear('MESA-002', 'Mantel destacado', [['mesa', null]], ['destacada' => true]);
        $this->crear('MESA-003', 'Camino', [['mesa', null]]);
        $this->crear('MESA-004', 'Mantel oculto', [['mesa', null]], ['estado' => 'oculta']);

        [, $html] = $this->get('/catalogo/mesa');

        $this->assertSame([], $this->textos($html, '//a[@data-subcategoria]'));
        $this->assertSame([], $this->textos($html, '//a[@data-volver]'));
        $this->assertSame(['Mantel destacado', 'Camino', 'Servilletero'], $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]'));
        $this->assertSame(['3 piezas'], $this->textos($html, '//*[@data-cantidad]'));
    }

    public function testLaListaDeUnaSubcategoriaTraeSoloLasDeEsaSubcategoria(): void
    {
        $this->crear('ACC-002', 'Bolso de arpillera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-001', 'Cartera de corbatas', [['accesorios', 'con-corbatas'], ['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-003', 'Prendedor', [['accesorios', 'prendedores']]);

        [$status, $html] = $this->get('/catalogo/accesorios/bolsos-y-carteras');

        $this->assertSame(200, $status);
        $this->assertSame(['Bolsos y carteras'], $this->textos($html, '//h1'));
        $this->assertSame(
            ['Bolso de arpillera', 'Cartera de corbatas'],
            $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]'),
        );
        $this->assertSame(['Inicio', 'Catálogo', 'Accesorios', 'Bolsos y carteras'], array_map(fn (string $miga) => ltrim($miga, '› '), $this->textos($html, '//nav[@aria-label="Migas"]//li')));
        $this->assertSame(['Todas las subcategorías de Accesorios'], $this->textos($html, '//a[@data-volver]'));
        $this->assertSame(['/catalogo/accesorios'], $this->atributos($html, '//a[@data-volver]', 'href'));
        $this->assertSame(['2 piezas'], $this->textos($html, '//*[@data-cantidad]'));
    }

    public function testLaSubcategoriaQueNoSeListaEnSuCategoriaDa404(): void
    {
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);

        $this->assertSame(404, $this->get('/catalogo/zapatos')[0]);
        $this->assertSame(404, $this->get('/catalogo/accesorios/no-existe')[0]);
        $this->assertSame(404, $this->get('/catalogo/accesorios/prendedores')[0], 'Subcategoría sin Creaciones Publicadas');
        $this->assertSame(404, $this->get('/catalogo/accesorios/cuellos-y-punos')[0], 'Subcategoría no visible');
    }

    public function testElDetalleDeUnaCreacionNoLoCapturaLaListaDeUnaSubcategoria(): void
    {
        $this->crear('ACC-010', 'Collar Ñandú', [['accesorios', 'collares-gargantillas-y-panuelos']]);

        [$status, $html] = $this->get('/catalogo/producto/collar-nandu');

        $this->assertSame(200, $status);
        $this->assertSame(['Collar Ñandú'], $this->textos($html, '//h1'));
    }

    public function testUnaCreacionOcultaOInexistenteDa404(): void
    {
        $this->crear('ACC-010', 'Collar oculto', [['accesorios', 'collares-gargantillas-y-panuelos']], ['estado' => 'oculta']);

        $this->assertSame(404, $this->get('/catalogo/producto/collar-oculto')[0]);
        $this->assertSame(404, $this->get('/catalogo/producto/no-existe')[0]);
    }

    public function testElDetalleMuestraLosCamposEnOrdenConSusSaltosDeLinea(): void
    {
        $this->crear('ACC-010', 'Collar de flores', [['accesorios', 'collares-gargantillas-y-panuelos']], [
            'descripcion_corta' => 'Collar liviano con flores de tela.',
            'precio' => "$890\n$1.500 los dos",
            'descripcion_larga' => "Cada flor se arma a mano.\r\nNo hay dos iguales.\r\n\r\nSe puede encargar en otros colores.",
            'medidas' => "Flor de 9 cm\nLargo de 40 a 48 cm",
        ]);

        [, $html] = $this->get('/catalogo/producto/collar-de-flores');

        $this->assertSame(
            ['disponibilidad', 'nombre', 'codigo', 'descripcion-corta', 'descripcion-larga', 'precio', 'whatsapp', 'medidas', 'entrega'],
            $this->atributos($html, '//*[@data-campo]', 'data-campo'),
        );
        $this->assertSame(['Disponible'], $this->textos($html, '//*[@data-campo="disponibilidad"]'));
        $this->assertSame(['Código ACC-010'], $this->textos($html, '//*[@data-campo="codigo"]'));
        $this->assertSame(['Collar liviano con flores de tela.'], $this->textos($html, '//*[@data-campo="descripcion-corta"]'));
        $this->assertSame("$890\n$1.500 los dos", $this->nodos($html, '//*[@data-campo="precio"]//*[@data-texto]')[0]->textContent);
        $this->assertSame(
            ['Cada flor se arma a mano. No hay dos iguales.', 'Se puede encargar en otros colores.'],
            $this->textos($html, '//*[@data-campo="descripcion-larga"]/p'),
        );
        $this->assertCount(1, $this->nodos($html, '//*[@data-campo="descripcion-larga"]/p[1]/br'));
        $this->assertSame("Flor de 9 cm\nLargo de 40 a 48 cm", $this->nodos($html, '//*[@data-campo="medidas"]//*[@data-texto]')[0]->textContent);
        $this->assertSame(['/#preguntas'], $this->atributos($html, '//*[@data-campo="entrega"]//a', 'href'));
    }

    public function testLaDescripcionLargaQuedaDetrasDeLeerMasSoloSiHayCorta(): void
    {
        $clasificacion = [['accesorios', 'collares-gargantillas-y-panuelos']];
        $this->crear('ACC-010', 'Con las dos', $clasificacion, ['descripcion_corta' => 'Corta.', 'descripcion_larga' => 'Larga.']);
        $this->crear('ACC-011', 'Solo corta', $clasificacion, ['descripcion_corta' => 'Corta.', 'descripcion_larga' => '  ']);
        $this->crear('ACC-012', 'Solo larga', $clasificacion, ['descripcion_larga' => 'Larga.']);
        $this->crear('ACC-013', 'Sin larga', $clasificacion, ['descripcion_corta' => 'Corta.', 'descripcion_larga' => null]);

        [, $conLasDos] = $this->get('/catalogo/producto/con-las-dos');
        [, $soloCorta] = $this->get('/catalogo/producto/solo-corta');
        [, $soloLarga] = $this->get('/catalogo/producto/solo-larga');

        $this->assertCount(1, $this->nodos($conLasDos, '//details[@data-leer-mas and not(@open)]//*[@data-campo="descripcion-larga"]'));
        $this->assertCount(0, $this->nodos($soloCorta, '//details[@data-leer-mas]'));
        $this->assertSame(['Corta.'], $this->textos($this->get('/catalogo/producto/sin-larga')[1], '//*[@data-campo="descripcion-corta"]'));
        $this->assertCount(0, $this->nodos($soloLarga, '//details[@data-leer-mas]'));
        $this->assertSame(['Larga.'], $this->textos($soloLarga, '//*[@data-campo="descripcion-larga"]'));
    }

    public function testElAvisoDeFotosConIaSaleSoloSiEstaPrendidoYHayFotos(): void
    {
        $clasificacion = [['accesorios', 'collares-gargantillas-y-panuelos']];
        $foto = [['tipo' => 'foto', 'archivo' => 'collar-1', 'hash' => null]];
        $this->catalogo->actualizar($this->crear('ACC-010', 'Con aviso', $clasificacion, ['fotos_con_ia' => true]), [], medios: $foto);
        $this->catalogo->actualizar($this->crear('ACC-011', 'Sin aviso', $clasificacion), [], medios: $foto);
        $this->crear('ACC-012', 'Sin fotos', $clasificacion, ['fotos_con_ia' => true]);

        $avisos = fn (string $slug) => count($this->nodos($this->get("/catalogo/producto/{$slug}")[1], '//*[@data-fotos-con-ia]'));

        $this->assertSame([1, 0, 0], array_map($avisos, ['con-aviso', 'sin-aviso', 'sin-fotos']));

        // El texto es el del documento de contenido
        $documento = DocumentoDePrueba::valido();
        $documento['catalogo']['fotos_con_ia'] = 'La modelo <b>es</b> de IA.';
        $this->contenido->guardar($documento);
        $this->assertSame(['La modelo <b>es</b> de IA.'], $this->textos($this->get('/catalogo/producto/con-aviso')[1], '//*[@data-fotos-con-ia]'));
    }

    public function testLosCamposVaciosNoSeMuestran(): void
    {
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']], ['medidas' => '  ', 'precio' => '']);

        [, $html] = $this->get('/catalogo/producto/collar');

        $this->assertSame(
            ['disponibilidad', 'nombre', 'codigo', 'whatsapp', 'entrega'],
            $this->atributos($html, '//*[@data-campo]', 'data-campo'),
        );
    }

    public function testElBotonDeWhatsappUsaLaPlantillaConElNombreElCodigoYElLink(): void
    {
        $this->crear('ACC-010', 'Collar de flores', [['accesorios', 'collares-gargantillas-y-panuelos']]);

        [, $html] = $this->get('/catalogo/producto/collar-de-flores');

        $this->assertSame(
            [$this->whatsapp('¡Hola! Me interesa *Collar de flores* (ACC-010): https://dicas.uy/catalogo/producto/collar-de-flores')],
            $this->atributos($html, '//a[@data-campo="whatsapp"]', 'href'),
        );
        $this->assertSame(['Consultar por WhatsApp'], $this->textos($html, '//a[@data-campo="whatsapp"]'));
    }

    public function testSinStockUsaLaPlantillaDeSinStockYPorEncargoLaGeneral(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['catalogo']['whatsapp_creacion'] = 'Quiero {nombre} ({codigo}) {link}';
        $documento['catalogo']['whatsapp_sin_stock'] = '¿Vuelve {nombre} ({codigo})? {link}';
        $this->contenido->guardar($documento);
        $this->crear('MESA-001', 'Mantel', [['mesa', null]], ['disponibilidad' => 'sin_stock']);
        $this->crear('MESA-002', 'Camino', [['mesa', null]], ['disponibilidad' => 'por_encargo']);

        [, $sinStock] = $this->get('/catalogo/producto/mantel');
        [, $porEncargo] = $this->get('/catalogo/producto/camino');

        $this->assertSame(
            [$this->whatsapp('¿Vuelve Mantel (MESA-001)? https://dicas.uy/catalogo/producto/mantel')],
            $this->atributos($sinStock, '//a[@data-campo="whatsapp"]', 'href'),
        );
        // El texto debajo del botón también cambia
        $this->assertStringStartsWith('Ahora no hay', $this->textos($sinStock, '//*[@data-ayuda-whatsapp]')[0]);
        $this->assertStringStartsWith('Escribime', $this->textos($porEncargo, '//*[@data-ayuda-whatsapp]')[0]);
        $this->assertSame(
            [$this->whatsapp('Quiero Camino (MESA-002) https://dicas.uy/catalogo/producto/camino')],
            $this->atributos($porEncargo, '//a[@data-campo="whatsapp"]', 'href'),
        );
    }

    public function testElMenuYElPieSiguenConElMensajeGeneral(): void
    {
        $this->crear('ACC-010', 'Collar de flores', [['accesorios', 'collares-gargantillas-y-panuelos']]);

        [, $html] = $this->get('/catalogo/producto/collar-de-flores');

        $general = $this->atributos($html, '//a[starts-with(@href, "https://wa.me/") and not(@data-campo)]', 'href');
        $this->assertNotEmpty($general);
        $this->assertSame([SitioTest::sitio()->whatsappUrl()], array_values(array_unique($general)));
    }

    public function testDesdeUnaCategoriaFeria2026LlevaALaSeccionFeriaDeLaLanding(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['modo'] = 'feria';
        $this->contenido->guardar($documento);

        [, $html] = $this->get('/catalogo/accesorios');

        $hrefs = ['/catalogo', '/#sobre', '/#feria', '/#contacto', '/#preguntas'];
        $textos = ['Catálogo', 'Sobre mis creaciones', 'Feria 2026', 'Contacto', 'Preguntas frecuentes'];
        // Computadora y celular
        $this->assertSame([...$hrefs, ...$hrefs], $this->atributos($html, '//nav[@aria-label="Secciones"]//a', 'href'));
        $this->assertSame([...$textos, ...$textos], $this->textos($html, '//nav[@aria-label="Secciones"]//a'));
    }

    public function testSinFeriaElMenuDelCatalogoNoTieneLinkALaFeria(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['modo'] = 'sin feria';
        $this->contenido->guardar($documento);

        [, $html] = $this->get('/catalogo');

        $textos = ['Catálogo', 'Sobre mis creaciones', 'Contacto', 'Preguntas frecuentes'];
        $this->assertSame([...$textos, ...$textos], $this->textos($html, '//nav[@aria-label="Secciones"]//a'));
    }

    public function testElDetalleLlevaElTextoDeEntregaYLosLinksALaLanding(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['catalogo']['entrega'] = 'Retiro en Malvín <b>o</b> envío';
        $this->contenido->guardar($documento);
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']], ['medidas' => 'Flor de 9 cm']);

        [, $html] = $this->get('/catalogo/producto/collar');

        $this->assertSame(['Retiro en Malvín <b>o</b> envío · Preguntas frecuentes →'], $this->textos($html, '//*[@data-campo="entrega"]//*[@data-texto]'));
        $this->assertSame(['/#preguntas'], $this->atributos($html, '//*[@data-campo="entrega"]//a', 'href'));
        $this->assertSame(['Cada pieza es artesanal y puede variar · Sobre mis creaciones →'], $this->textos($html, '//*[@data-artesanal]'));
        $this->assertSame(['/#sobre'], $this->atributos($html, '//*[@data-artesanal]//a', 'href'));
    }

    public function testSinNingunDocumentoElCatalogoAndaConLosTextosPorDefecto(): void
    {
        // Staging antes de la carga inicial de la landing: ni fila ni snapshot
        $this->db->exec('DELETE FROM landing_contenido');
        unlink("{$this->dir}/var/landing.php");
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);

        [$statusInicio] = $this->get('/catalogo');
        [$statusDetalle, $detalle] = $this->get('/catalogo/producto/collar');

        $this->assertSame(200, $statusInicio);
        $this->assertSame(200, $statusDetalle);
        $this->assertSame(['Retiro en Malvín o envío a todo el país'], $this->textos($detalle, '//*[@data-campo="entrega"]//*[@data-texto]'));
        $this->assertSame(
            [$this->whatsapp('¡Hola! Me interesa *Collar* (ACC-010): https://dicas.uy/catalogo/producto/collar')],
            $this->atributos($detalle, '//a[@data-campo="whatsapp"]', 'href'),
        );
        // No lo regenera: la base sigue sin documento
        $this->assertFileDoesNotExist("{$this->dir}/var/landing.php");
    }

    public function testLosTextosDelCatalogoSalenDelContenido(): void
    {
        $documento = DocumentoDePrueba::valido();
        $textos = [
            'antetitulo' => 'Hecho <b>acá</b>.',
            'intro' => 'Mirá & elegí.',
            'oportunidades' => 'Últimas',
            'ayuda_whatsapp' => 'Escribime & coordinamos.',
            'ayuda_sin_stock' => 'Se terminó & vuelve.',
            'artesanal' => 'No hay dos iguales',
            'sin_resultados_titulo' => '¿No está?',
            'sin_resultados_texto' => 'Lo hago & te aviso.',
        ];
        $documento['catalogo'] = [...$documento['catalogo'], ...$textos];
        $documento['pie'] = ['titulo' => 'Hecho en casa.', 'lema' => 'Una por una'];
        $this->contenido->guardar($documento);
        $this->crear('MESA-001', 'Mantel', [['mesa', null]]);
        $this->crear('MESA-002', 'Camino', [['mesa', null]], ['disponibilidad' => 'sin_stock']);

        $this->assertTextosDelCatalogo($textos);
        foreach (['/catalogo', '/catalogo/mesa', '/catalogo/producto/mantel', '/catalogo/buscar?q=mochila'] as $pagina) {
            $this->assertPie('Hecho en casa.', 'Una por una', $pagina);
        }
    }

    public function testSinContenidoNiCamposNuevosElCatalogoYElPieTienenLosTextosPorDefecto(): void
    {
        $this->crear('MESA-001', 'Mantel', [['mesa', null]]);
        $this->crear('MESA-002', 'Camino', [['mesa', null]], ['disponibilidad' => 'sin_stock']);
        $this->crear('ACC-001', 'Collar', [['accesorios', 'con-corbatas']]);
        $snapshot = "{$this->dir}/var/landing.php";
        $casos = [
            'snapshot viejo' => fn () => file_put_contents($snapshot, '<?php return ' . var_export(DocumentoDePrueba::sinTextosDelSitio(), true) . ';'),
            'sin documento' => function () use ($snapshot): void {
                $this->db->exec('DELETE FROM landing_contenido');
                unlink($snapshot);
            },
        ];

        foreach ($casos as $preparar) {
            $preparar();
            $this->assertTextosDelCatalogo(TextosDelCatalogo::POR_DEFECTO);
            // Todas las páginas del Catálogo, cada una con su plantilla
            foreach (['/catalogo', '/catalogo/mesa', '/catalogo/accesorios', '/catalogo/accesorios/con-corbatas', '/catalogo/producto/mantel', '/catalogo/buscar?q=mochila'] as $pagina) {
                $this->assertPie('Accesorios, flores y más.', 'Creaciones artesanales con identidad propia', $pagina);
            }
        }
    }

    public function testElEncabezadoDelCatalogoPorDefectoNoRepiteLaFrase(): void
    {
        $this->db->exec('DELETE FROM landing_contenido');
        unlink("{$this->dir}/var/landing.php");

        [, $html] = $this->get('/catalogo');

        $this->assertSame(1, substr_count($html, 'Piezas hechas a mano, una por una'));
        $this->assertSame(['Aclaración: No hay carrito de compras: elegí lo que te guste y escribime por WhatsApp.'], $this->textos($html, '//*[@data-intro]'));
        $this->assertStringNotContainsString('Hecho a mano en Malvín', $html);
    }

    /** Cada texto en su página; hace falta una Creación Disponible (mantel) y una Sin stock (camino) */
    private function assertTextosDelCatalogo(array $textos): void
    {
        [, $inicio] = $this->get('/catalogo');
        [, $disponible] = $this->get('/catalogo/producto/mantel');
        [, $sinStock] = $this->get('/catalogo/producto/camino');
        [, $sinResultados] = $this->get('/catalogo/buscar?q=mochila');

        $this->assertSame([$textos['antetitulo'], $textos['intro']], $this->textos($inicio, '//main//header//p'));
        $this->assertContains("{$textos['oportunidades']} · 0 piezas", $this->textos($inicio, '//*[@data-bajada]'));
        $this->assertSame([$textos['ayuda_whatsapp']], $this->textos($disponible, '//*[@data-ayuda-whatsapp]'));
        $this->assertSame([$textos['ayuda_sin_stock']], $this->textos($sinStock, '//*[@data-ayuda-whatsapp]'));
        $this->assertStringStartsWith($textos['artesanal'], $this->textos($disponible, '//*[@data-artesanal]')[0]);
        $this->assertSame($textos['sin_resultados_titulo'], $this->textos($sinResultados, '//main//section[1]/h2')[0]);
        $this->assertSame([$textos['sin_resultados_texto']], $this->textos($sinResultados, '//main//section[1]/p'));
    }

    private function assertPie(string $titulo, string $lema, string $pagina): void
    {
        [$status, $html] = $this->get($pagina);

        $this->assertSame(200, $status, $pagina);
        $this->assertSame([$titulo], $this->textos($html, '//footer//strong'), $pagina);
        $this->assertStringEndsWith(" · {$lema}", $this->textos($html, '//footer')[0], $pagina);
    }

    public function testElLinkDelMensajeEsElDelSitioDondeSeAbre(): void
    {
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $app = $this->app('/dicas');

        $html = (string) $app->handle((new ServerRequestFactory())->createServerRequest('GET', 'http://staging.example:8080/dicas/catalogo/producto/collar'))->getBody();

        $this->assertSame(
            [$this->whatsapp('¡Hola! Me interesa *Collar* (ACC-010): http://staging.example:8080/dicas/catalogo/producto/collar')],
            $this->atributos($html, '//a[@data-campo="whatsapp"]', 'href'),
        );
        $this->assertSame(['/dicas/#preguntas'], $this->atributos($html, '//*[@data-campo="entrega"]//a', 'href'));
    }

    public function testSinSobreNiPreguntasNoHayLinksDesdeElDetalle(): void
    {
        // Un documento de antes de los textos del Catálogo: hasta que se carguen, toma los valores por defecto
        $documento = DocumentoDePrueba::valido();
        unset($documento['sobre'], $documento['catalogo'], $documento['preguntas']);
        file_put_contents("{$this->dir}/var/landing.php", '<?php return ' . var_export($documento, true) . ';');
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']], ['medidas' => 'Flor de 9 cm', 'disponibilidad' => 'sin_stock']);

        [, $detalle] = $this->get('/catalogo/producto/collar');

        $this->assertSame(['Retiro en Malvín o envío a todo el país'], $this->textos($detalle, '//*[@data-campo="entrega"]//*[@data-texto]'));
        $this->assertSame(['Cada pieza es artesanal y puede variar'], $this->textos($detalle, '//*[@data-artesanal]'));
        $this->assertCount(0, $this->nodos($detalle, '//a[contains(@href, "#sobre") or contains(@href, "#preguntas")]'));
        $this->assertSame(
            [$this->whatsapp('¡Hola! ¿Va a volver a haber *Collar* (ACC-010)? https://dicas.uy/catalogo/producto/collar')],
            $this->atributos($detalle, '//a[@data-campo="whatsapp"]', 'href'),
        );
    }

    public function testSinStockAtenuaLaGaleriaYElBotonInvitaAConsultarSiVuelve(): void
    {
        $this->crear('MESA-001', 'Mantel', [['mesa', null]], ['disponibilidad' => 'sin_stock']);
        $this->crear('MESA-002', 'Camino', [['mesa', null]], ['disponibilidad' => 'por_encargo']);

        [, $sinStock] = $this->get('/catalogo/producto/mantel');
        [, $porEncargo] = $this->get('/catalogo/producto/camino');

        $this->assertSame(['Sin stock'], $this->textos($sinStock, '//*[@data-campo="disponibilidad"]'));
        $this->assertSame(['Consultar si vuelve a haber'], $this->textos($sinStock, '//a[@data-campo="whatsapp"]'));
        $this->assertStringContainsString('opacity-55', $this->atributos($sinStock, '//*[@data-galeria]', 'class')[0]);

        $this->assertSame(['Por encargo'], $this->textos($porEncargo, '//*[@data-campo="disponibilidad"]'));
        $this->assertSame(['Consultar por WhatsApp'], $this->textos($porEncargo, '//a[@data-campo="whatsapp"]'));
        $this->assertStringNotContainsString('opacity-55', $this->atributos($porEncargo, '//*[@data-galeria]', 'class')[0]);
    }

    public function testLaGaleriaMuestraLasFotosYDespuesLosReelsConSuIconoDePlay(): void
    {
        $id = $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'reel', 'archivo' => 'r1'],
            ['tipo' => 'foto', 'archivo' => 'f1'],
            ['tipo' => 'foto', 'archivo' => 'f2'],
        ]);

        [, $html] = $this->get('/catalogo/producto/collar');
        $miniaturas = '//*[@data-galeria]//*[@data-miniatura]';

        $this->assertSame(['foto', 'foto', 'reel'], $this->atributos($html, $miniaturas, 'data-miniatura'));
        $this->assertCount(1, $this->nodos($html, "{$miniaturas}[@data-miniatura='reel']//*[@data-play]"));
        $this->assertCount(0, $this->nodos($html, "{$miniaturas}[@data-miniatura='foto']//*[@data-play]"));
        $this->assertSame(['/uploads/f1.webp', '/uploads/f2.webp'], array_values(array_unique($this->atributos($html, '//*[@data-galeria]//img[@data-grande]', 'src'))));
        $this->assertSame(['/uploads/r1.mp4'], array_values(array_unique($this->atributos($html, '//*[@data-galeria]//video[@data-grande]', 'src'))));
        $this->assertSame(['/uploads/r1-poster.webp'], array_values(array_unique($this->atributos($html, '//*[@data-galeria]//video[@data-grande]', 'poster'))));
        $this->assertSame(['none'], array_values(array_unique($this->atributos($html, '//*[@data-galeria]//video', 'preload'))));
        $this->assertSame([], $this->atributos($html, '//*[@data-galeria]//video[@autoplay]', 'src'));
        $this->assertSame(
            ['/uploads/f1-thumb.webp', '/uploads/f2-thumb.webp', '/uploads/r1-poster.webp'],
            $this->atributos($html, "{$miniaturas}//img", 'src'),
            'La miniatura del Reel es su poster, no el video',
        );
        $this->assertCount(0, $this->nodos($html, "{$miniaturas}//video"));
    }

    public function testCadaMedioDeLaGaleriaTieneSuPropioTextoAlternativo(): void
    {
        $id = $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($id, [], medios: [
            ['tipo' => 'foto', 'archivo' => 'f1'],
            ['tipo' => 'foto', 'archivo' => 'f2'],
            ['tipo' => 'reel', 'archivo' => 'r1'],
        ]);

        [, $html] = $this->get('/catalogo/producto/collar');

        $this->assertSame(
            ['Collar, foto 1 de 3', 'Collar, foto 2 de 3'],
            array_values(array_unique($this->atributos($html, '//*[@data-galeria]//img[@data-grande]', 'alt'))),
        );
        $this->assertSame(['Collar, Reel 3 de 3'], array_values(array_unique($this->atributos($html, '//*[@data-galeria]//video[@data-grande]', 'aria-label'))));
    }

    public function testLaTiraDelCelularSeUsaConElTecladoYAnunciaElContador(): void
    {
        $id = $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'f1'], ['tipo' => 'foto', 'archivo' => 'f2']]);

        [, $html] = $this->get('/catalogo/producto/collar');
        $tira = $this->nodos($html, '//*[@data-galeria]//*[@data-tira]')[0];

        $this->assertSame('0', $tira->getAttribute('tabindex'));
        $this->assertSame('Fotos de Collar', $tira->getAttribute('aria-label'));
        // DOMDocument no lee los atributos de Alpine con @: se miran en la etiqueta de la tira
        preg_match('/<ul data-tira[^>]*>/', $html, $etiqueta);
        $this->assertStringContainsString('@keydown.arrow-right.prevent=', $etiqueta[0]);
        $this->assertStringContainsString('@keydown.arrow-left.prevent=', $etiqueta[0]);
        $this->assertSame(['1 / 2'], $this->textos($html, '//*[@data-galeria]//*[@aria-live="polite"]'));
    }

    public function testElMarcoDeLaGaleriaSeExpandeConUnReelYElVideoVaEntero(): void
    {
        $conFotos = $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($conFotos, [], medios: [['tipo' => 'foto', 'archivo' => 'f1'], ['tipo' => 'reel', 'archivo' => 'r1']]);
        $soloReel = $this->crear('ACC-011', 'Aro', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($soloReel, [], medios: [['tipo' => 'reel', 'archivo' => 'r2']]);

        [, $collar] = $this->get('/catalogo/producto/collar');
        [, $aro] = $this->get('/catalogo/producto/aro');

        foreach (['//*[@data-tira]', '//*[@data-marco]'] as $marco) {
            $this->assertCount(0, $this->nodos($collar, "{$marco}[@data-reel]"), 'Empieza con una foto');
            $this->assertCount(1, $this->nodos($aro, "{$marco}[@data-reel]"), 'Empieza con un Reel');
        }
        $this->assertStringContainsString('reels: [false,true]', $this->atributos($collar, '//*[@data-galeria]', 'x-data')[0]);
        foreach ($this->atributos($collar, '//*[@data-galeria]//video', 'class') as $clases) {
            $this->assertStringContainsString('object-contain', $clases);
        }
    }

    public function testUnaCreacionSinReelsNoMuestraElIconoDePlay(): void
    {
        $id = $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'f1'], ['tipo' => 'foto', 'archivo' => 'f2']]);

        [, $html] = $this->get('/catalogo/producto/collar');

        $this->assertSame(['foto', 'foto'], $this->atributos($html, '//*[@data-galeria]//*[@data-miniatura]', 'data-miniatura'));
        $this->assertCount(0, $this->nodos($html, '//*[@data-galeria]//*[@data-play]'));
        $this->assertCount(0, $this->nodos($html, '//*[@data-galeria]//video'));
    }

    public function testTambienTePuedeGustarCambiaEntreRecargasYNuncaMuestraLaActual(): void
    {
        $this->crear('FLOR-001', 'Rosa', [['flores', 'tela']]);
        foreach (range(2, 9) as $n) {
            $this->crear("FLOR-00{$n}", "Flor {$n}", [['flores', 'tela']]);
        }

        $vistas = [];
        foreach (range(1, 20) as $_) {
            [, $html] = $this->get('/catalogo/producto/rosa');
            $nombres = $this->textos($html, '//*[@data-parecidas]//*[@data-tarjeta]//*[@data-nombre]');
            $this->assertCount(4, $nombres);
            $this->assertNotContains('Rosa', $nombres);
            $vistas[implode(',', $nombres)] = true;
        }
        $this->assertGreaterThan(1, count($vistas), 'Veinte recargas mostraron siempre las mismas Creaciones.');
    }

    public function testVerMasLlevaALaClasificacionPrincipal(): void
    {
        $collares = ['accesorios', 'collares-gargantillas-y-panuelos'];
        $this->crear('ACC-010', 'Collar', [$collares, ['mesa', null]]);
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);
        foreach (range(1, 3) as $n) {
            $this->crear("ACC-01{$n}", "Gargantilla {$n}", [$collares]);
            $this->crear("ACC-04{$n}", "Puños {$n}", [['accesorios', 'cuellos-y-punos']]);
        }

        [, $collar] = $this->get('/catalogo/producto/collar');
        [, $cuello] = $this->get('/catalogo/producto/cuello-bordado');
        $verMas = '//*[@data-parecidas]//a[@data-ver-mas]';

        $this->assertSame(['Ver más en Collares, gargantillas y pañuelos'], $this->textos($collar, $verMas));
        $this->assertSame(['/catalogo/accesorios/collares-gargantillas-y-panuelos'], $this->atributos($collar, $verMas, 'href'));
        $this->assertSame(
            array_fill(0, 3, 'Collares, gargantillas y pañuelos'),
            $this->textos($collar, '//*[@data-parecidas]//*[@data-tarjeta]//*[@data-clasificacion]'),
        );
        $this->assertSame(['/catalogo/accesorios'], $this->atributos($cuello, $verMas, 'href'), 'Subcategoría no visible');
        $this->assertSame(['Ver más en Accesorios'], $this->textos($cuello, $verMas));
    }

    public function testElTituloDeLasParecidasCambiaSiLaPrincipalEsOportunidades(): void
    {
        $this->crear('OPO-001', 'Saldo', [['oportunidades', null], ['mesa', null]]);
        $this->crear('MESA-001', 'Mantel', [['mesa', null], ['oportunidades', null]]);
        foreach (range(2, 4) as $n) {
            $this->crear("OPO-00{$n}", "Saldo {$n}", [['oportunidades', null]]);
            $this->crear("MESA-00{$n}", "Mantel {$n}", [['mesa', null]]);
        }

        $titulo = '//*[@data-parecidas]//h2';
        $this->assertSame(['Otras oportunidades'], $this->textos($this->get('/catalogo/producto/saldo')[1], $titulo));
        $this->assertSame(['También te puede gustar'], $this->textos($this->get('/catalogo/producto/mantel')[1], $titulo));
    }

    public function testConMenosDeTresParecidasNoHaySeccion(): void
    {
        foreach (range(1, 3) as $n) {
            $this->crear("MESA-00{$n}", "Mantel {$n}", [['mesa', null]]);
        }

        $this->assertCount(0, $this->nodos($this->get('/catalogo/producto/mantel-1')[1], '//*[@data-parecidas]'));
    }

    public function testLasMigasDelDetalleNoMuestranUnaSubcategoriaOculta(): void
    {
        $this->crear('ACC-040', 'Cuello bordado', [['accesorios', 'cuellos-y-punos']]);

        [, $html] = $this->get('/catalogo/producto/cuello-bordado');

        $this->assertSame(['Inicio', 'Catálogo', 'Accesorios', 'Cuello bordado'], $this->textos($html, '//nav[@aria-label="Migas"]//li'));
        $this->assertStringNotContainsString('Cuellos y puños', $html);
    }

    public function testLasMigasDelDetalleVanALaClasificacionPrincipal(): void
    {
        $this->crear('ACC-010', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos'], ['mesa', null]]);

        [, $html] = $this->get('/catalogo/producto/collar');

        $this->assertSame(
            ['Inicio', 'Catálogo', 'Accesorios', 'Collares, gargantillas y pañuelos', 'Collar'],
            $this->textos($html, '//nav[@aria-label="Migas"]//li'),
        );
        $this->assertSame(
            ['/', '/catalogo', '/catalogo/accesorios', '/catalogo/accesorios/collares-gargantillas-y-panuelos'],
            $this->atributos($html, '//nav[@aria-label="Migas"]//a', 'href'),
        );
        // La Subcategoría se ve también en escritorio
        $this->assertSame(['flex items-center gap-2'], $this->atributos($html, '//nav[@aria-label="Migas"]//li[4]', 'class'));
    }

    public function testLaIntroSeMuestraSoloSiTieneTexto(): void
    {
        $this->db->exec("UPDATE categorias SET intro = 'Collares, bolsos y más.' WHERE slug = 'accesorios'");
        $this->db->exec("UPDATE categorias SET intro = '  ' WHERE slug = 'flores'");

        $this->assertSame(['Collares, bolsos y más.'], $this->textos($this->get('/catalogo/accesorios')[1], '//*[@data-intro]'));
        $this->assertSame([], $this->textos($this->get('/catalogo/flores')[1], '//*[@data-intro]'));
        $this->assertSame([], $this->textos($this->get('/catalogo/mesa')[1], '//*[@data-intro]'));
    }

    public function testLaIntroDeUnaSubcategoriaVaDebajoDelTituloEnParrafos(): void
    {
        $this->crear('ACC-001', 'Cartera', [['accesorios', 'bolsos-y-carteras']]);
        $this->crear('ACC-002', 'Collar', [['accesorios', 'collares-gargantillas-y-panuelos']]);
        $this->db->exec("UPDATE subcategorias SET intro = 'De tela & cuero.\n\nCada una distinta.\nA mano.' WHERE slug = 'bolsos-y-carteras'");

        [, $html] = $this->get('/catalogo/accesorios/bolsos-y-carteras');

        $this->assertSame(['De tela & cuero.', 'Cada una distinta. A mano.'], $this->textos($html, '//header//*[@data-intro]/p'));
        $this->assertCount(1, $this->nodos($html, '//header//h1/following-sibling::*[1][@data-intro]'), 'justo debajo del título');
        $this->assertCount(1, $this->nodos($html, '//*[@data-intro]//br'));
        $this->assertSame([], $this->textos($this->get('/catalogo/accesorios/collares-gargantillas-y-panuelos')[1], '//*[@data-intro]'), 'vacía no deja contenedor');
        $this->assertSame([], $this->textos($this->get('/catalogo/accesorios')[1], '//*[@data-intro]'), 'la de la Categoría es otra');
    }

    public function testLaTarjetaMuestraLaDisponibilidadSoloSiNoEsDisponibleYAtenuaLaFotoSinStock(): void
    {
        foreach (['disponible' => 'MESA-001', 'por_encargo' => 'MESA-002', 'sin_stock' => 'MESA-003'] as $disponibilidad => $codigo) {
            $id = $this->crear($codigo, "Mantel {$disponibilidad}", [['mesa', null]], ['disponibilidad' => $disponibilidad, 'precio' => '$890']);
            $this->db->prepare("INSERT INTO medios (creacion_id, tipo, archivo, posicion) VALUES (?, 'foto', ?, 1)")
                ->execute([$id, "foto{$id}"]);
        }

        [, $html] = $this->get('/catalogo/mesa');
        $tarjetas = '//*[@data-tarjeta]';

        $this->assertSame(['Mantel sin_stock', 'Mantel por_encargo', 'Mantel disponible'], $this->textos($html, "{$tarjetas}//*[@data-nombre]"));
        $this->assertSame(['Sin stock', 'Por encargo'], $this->textos($html, "{$tarjetas}//*[@data-disponibilidad]"));
        $this->assertSame(['$890', '$890', '$890'], $this->textos($html, "{$tarjetas}//*[@data-precio]"));
        $imagenes = $this->nodos($html, "{$tarjetas}//img");
        $this->assertSame('/uploads/foto3-thumb.webp', $imagenes[0]->getAttribute('src'));
        $this->assertSame(['lazy', 'lazy', 'lazy'], $this->atributos($html, "{$tarjetas}//img", 'loading'));
        $this->assertStringContainsString('opacity-55', $imagenes[0]->getAttribute('class'));
        $this->assertStringNotContainsString('opacity-55', $imagenes[1]->getAttribute('class'));
        $this->assertSame('/catalogo/producto/mantel-sin-stock', $this->atributos($html, '//a[@data-tarjeta]', 'href')[0]);
    }

    public function testLasFotosDelListadoYDelDetalleSeVenEnterasSobreElFondo(): void
    {
        $id = $this->crear('MESA-001', 'Mantel', [['mesa', null]]);
        $this->catalogo->actualizar($id, [], medios: [['tipo' => 'foto', 'archivo' => 'f1'], ['tipo' => 'foto', 'archivo' => 'f2']]);

        $clases = [
            ...$this->atributos($this->get('/catalogo/mesa')[1], '//*[@data-tarjeta]//img', 'class'),
            ...$this->atributos($this->get('/catalogo/producto/mantel')[1], '//img[@data-grande]', 'class'),
        ];

        $this->assertCount(5, $clases);
        foreach ($clases as $clase) {
            $this->assertStringContainsString('bg-papel object-contain', $clase);
        }
    }

    public function testLaMiniaturaLlevaLaFechaDelArchivoParaQueElNavegadorPidaLaRehecha(): void
    {
        mkdir("{$this->dir}/uploads", recursive: true);
        touch("{$this->dir}/uploads/f1-thumb.webp", 1700000000);
        $miniatura = Vistas::crear(SitioTest::sitio(), base: '/dicas', cache: false, uploads: "{$this->dir}/uploads")
            ->getEnvironment()->getFunction('miniatura')->getCallable();

        $this->assertSame('/dicas/uploads/f1-thumb.webp?v=1700000000', $miniatura(['tipo' => 'foto', 'archivo' => 'f1']));
        $this->assertSame('/dicas/uploads/f2-thumb.webp', $miniatura(['tipo' => 'foto', 'archivo' => 'f2']), 'Sin archivo, sin versión');
    }

    public function testLaTarjetaMuestraElPrecioDeVariasLineasEnUnaSeparadasConBarras(): void
    {
        $this->crear('MESA-001', 'Fajín bordado', [['mesa', null]], ['precio' => "1: \$450 \n2: \$850"]);

        $this->assertSame(['1: $450 / 2: $850'], $this->textos($this->get('/catalogo/mesa')[1], '//*[@data-tarjeta]//*[@data-precio]'));
    }

    public function testLaTarjetaEsUnSoloLinkConMasInfoAunqueNoTengaPrecio(): void
    {
        $this->crear('MESA-001', 'Con precio', [['mesa', null]], ['precio' => '$890']);
        $this->crear('MESA-002', 'Sin precio', [['mesa', null]]);

        [, $html] = $this->get('/catalogo/mesa');

        $this->assertSame(['Más info', 'Más info'], $this->textos($html, '//a[@data-tarjeta]//span[@data-mas-info]'));
        $this->assertCount(0, $this->nodos($html, '//a[@data-tarjeta]//a'));
        $this->assertCount(0, $this->nodos($html, '//a[@data-tarjeta]//*[contains(@class, "boton-flecha")]'));
    }

    /** @param list<array{0: string, 1: ?string}> $clasificacion pares de slugs Categoría, Subcategoría */
    public function testBuscarEncuentraPorCadaDatoSinImportarTildesMayusculasNiPlurales(): void
    {
        $this->crear('ACC-001', 'Pañuelo pintado', [['accesorios', 'con-corbatas']], ['descripcion_corta' => 'De algodón', 'descripcion_larga' => 'Teñido con lavanda']);
        $this->crear('MESA-001', 'Servilletero', [['mesa', null]]);

        foreach (['PANUELOS', 'pañuelo', 'acc-001', 'algodon', 'Lavanda', 'corbata', 'accesorio', 'pañuelo de corbatas', '¡pañuelo!'] as $texto) {
            $this->assertSame(['Pañuelo pintado'], $this->buscar($texto), $texto);
        }
        $this->assertSame([], $this->buscar('pañuelo mesa'));
        $this->assertSame([], $this->buscar('%'));
    }

    public function testBuscarNoMuestraLasOcultasNiEncuentraPorUnaSubcategoriaOculta(): void
    {
        $this->crear('ACC-001', 'Bolso', [['accesorios', 'con-corbatas']]);
        $this->crear('ACC-002', 'Bolso oculto', [['accesorios', 'con-corbatas']], ['estado' => 'oculta']);
        $this->db->exec("UPDATE subcategorias SET visible = 0 WHERE slug = 'con-corbatas'");

        $this->assertSame(['Bolso'], $this->buscar('bolso'));
        [, $html] = $this->get('/catalogo/buscar?q=corbata');
        $this->assertSame([], $this->textos($html, '//*[@data-tarjeta]'));
        $this->assertSame([], $this->textos($html, '//a[@data-lugar]'));
    }

    public function testBuscarMuestraPrimeroLasQueCoincidenEnElNombreYUnaVezCadaUna(): void
    {
        $this->crear('ACC-001', 'Collar de corbata', [['accesorios', 'con-corbatas'], ['accesorios', 'otros']]);
        $this->crear('ACC-002', 'Bolso', [['accesorios', 'con-corbatas']], ['destacada' => true]);

        $this->assertSame(['Collar de corbata', 'Bolso'], $this->buscar('corbatas'));
    }

    public function testLosResultadosMuestranLaCantidadYLosLugaresQueCoinciden(): void
    {
        $this->crear('ACC-001', 'Collar', [['accesorios', 'con-corbatas']]);

        [$status, $html] = $this->get('/catalogo/buscar?q=corbatas');

        $this->assertSame(200, $status);
        $this->assertSame(['«corbatas»'], $this->textos($html, '//h1'));
        $this->assertStringContainsString('Encontré 1 pieza con', $html);
        $this->assertSame(['corbatas'], $this->atributos($html, '//form[@data-buscador]//input', 'value'));
        $this->assertSame(['Accesorios › Con corbatas 1 pieza'], $this->textos($html, '//a[@data-lugar]'));
        $this->assertSame(['/catalogo/accesorios/con-corbatas'], $this->atributos($html, '//a[@data-lugar]', 'href'));
        $this->assertSame([], $this->textos($html, '//a[@data-encargo]'));

        [, $html] = $this->get('/catalogo/buscar?q=accesorios');
        $this->assertSame(['/catalogo/accesorios'], $this->atributos($html, '//a[@data-lugar]', 'href'));
    }

    public function testSinResultadosInvitaAUnEncargoYAMirarPorCategoria(): void
    {
        [$status, $html] = $this->get('/catalogo/buscar?q=mochila');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('No encontré nada con', $html);
        $this->assertSame(
            [$this->whatsapp('¡Hola! Busqué «mochila» en el Catálogo de DICAS y no lo encontré. ¿Se podría hacer por encargo?')],
            $this->atributos($html, '//a[@data-encargo]', 'href'),
        );
        $this->assertCount(8, $this->nodos($html, '//a[@data-categoria]'));
    }

    public function testBuscarNadaLlevaAlCatalogo(): void
    {
        $this->app = $this->app('/dicas');
        foreach (['', '?q=', '?q=%20%20', '?q[]=collar'] as $query) {
            $response = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', 'https://dicas.uy/dicas/catalogo/buscar' . $query));
            $this->assertSame(302, $response->getStatusCode(), $query);
            $this->assertSame('/dicas/catalogo', $response->getHeaderLine('Location'));
        }
    }

    public function testLoBuscadoSeEscapaYUnTextoInvalidoNoRompe(): void
    {
        [, $html] = $this->get('/catalogo/buscar?q=' . rawurlencode('<b>"hola"</b>'));
        $this->assertStringNotContainsString('<b>', $html);

        $this->assertSame(200, $this->get('/catalogo/buscar?q=%FFabc')[0]);
        $this->assertSame(200, $this->get('/catalogo/buscar?q=' . str_repeat('a%20', 500))[0]);
    }

    public function testElMenuTieneElBuscadorSalvoEnLosResultados(): void
    {
        [, $html] = $this->get('/catalogo/mesa');
        // Uno para computadora y otro para celular
        $this->assertSame(['/catalogo/buscar', '/catalogo/buscar'], $this->atributos($html, '//form[@data-buscador-menu]', 'action'));

        [, $html] = $this->get('/catalogo/buscar?q=collar');
        $this->assertCount(0, $this->nodos($html, '//form[@data-buscador-menu]'));
    }

    /** @return list<string> los nombres de los resultados */
    private function buscar(string $texto): array
    {
        [, $html] = $this->get('/catalogo/buscar?q=' . rawurlencode($texto));

        return $this->textos($html, '//*[@data-tarjeta]//*[@data-nombre]');
    }

    private function crear(string $codigo, string $nombre, array $clasificacion, array $datos = []): int
    {
        return $this->catalogo->crear(
            ['codigo' => $codigo, 'nombre' => $nombre] + $datos + ['estado' => 'publicada'],
            array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion),
        );
    }

    private function whatsapp(string $mensaje): string
    {
        return 'https://wa.me/59898796918?text=' . rawurlencode($mensaje);
    }

    /** @return array{int, string} */
    private function get(string $path): array
    {
        // Con host: el {link} de WhatsApp sale del pedido
        $response = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', 'https://dicas.uy' . $path));

        return [$response->getStatusCode(), (string) $response->getBody()];
    }

    /** @return list<string> el texto de cada nodo, con los espacios colapsados */
    private function textos(string $html, string $xpath): array
    {
        $textos = [];
        foreach ($this->nodos($html, $xpath) as $nodo) {
            $textos[] = trim(preg_replace('/\s+/u', ' ', $nodo->textContent));
        }

        return $textos;
    }

    /** @return list<string> */
    private function atributos(string $html, string $xpath, string $atributo): array
    {
        $valores = [];
        foreach ($this->nodos($html, $xpath) as $nodo) {
            $valores[] = $nodo->getAttribute($atributo);
        }

        return $valores;
    }

    private function nodos(string $html, string $xpath): \DOMNodeList
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return (new \DOMXPath($dom))->query($xpath);
    }
}
