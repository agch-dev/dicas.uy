<?php

declare(strict_types=1);

namespace Tests;

use App\Admin\Navegacion;
use App\Catalogo;
use App\Categorias;
use App\Http\Controllers\ContenidoController;
use App\Images\ImageStore;
use App\Landing\Contenido;
use App\Landing\Formulario;
use App\Landing\SobreMisCreaciones;
use App\Landing\TextosDelCatalogo;
use App\Settings;
use App\Sitio;
use App\Vistas;
use DI\Container;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Slim\Views\Twig;
use Tests\Images\CabeceraPng;
use Tests\Landing\DocumentoDePrueba;

/** El formulario de contenido de la landing (Contenido del sitio) de punta a punta: mostrar, guardar e imágenes. */
final class AdminContenidoTest extends BaseDeDatosTestCase
{
    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private string $dir;
    private string $snapshot;
    private string $uploads;
    private ImageStore $imagenes;

    protected function setUp(): void
    {
        parent::setUp();

        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', '0');
            ini_set('session.cache_limiter', '');
            session_start();
        }
        $_SESSION = ['admin' => true, 'csrf' => self::CSRF];

        $this->dir = sys_get_temp_dir() . '/contenido-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
        $this->uploads = "{$this->dir}/uploads/landing";
        mkdir($this->uploads, 0755, true);
        $this->imagenes = new ImageStore($this->uploads);
        // Las imágenes del documento de prueba
        foreach (['ban-flor', 'ban-acc', 'ban-cem2', 'folleto'] as $nombre) {
            touch("{$this->uploads}/{$nombre}.webp");
        }

        $this->contenido()->guardar(DocumentoDePrueba::valido());
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testMuestraElFormularioConElContenidoPublicado(): void
    {
        [$status, $html] = $this->get('/admin/contenido');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Contenido del sitio · Admin · DICAS</title>', $html);
        $this->assertStringContainsString('Guardar publica al instante en dicas.uy.', $html);
        $this->assertMatchesRegularExpression('#<form id="contenido" method="post" action="/admin/contenido" enctype="multipart/form-data"#', $html);
        $this->assertMatchesRegularExpression('#<button[^>]*form="contenido"[^>]*>.*Guardar y publicar#s', $html);
        $this->assertStringContainsString('name="feria[titulo]" value="Feria Navideña"', $html);
        $this->assertStringContainsString('name="feria[dias][1][fecha]" value="2026-11-21"', $html);
        $this->assertStringContainsString('name="cuadro_contacto[antetitulo_feria]" value="¿No podés venir a la feria?"', $html);
        $this->assertMatchesRegularExpression('#<input type="radio" name="modo" value="auto" checked>#', $html);
    }

    public function testTieneUnIndiceConUnaTarjetaPorSeccion(): void
    {
        [, $html] = $this->get('/admin/contenido');

        preg_match_all('#<a href="\#([a-z-]+)" class="indice-item[^"]*"[^>]*>([^<]+)</a>#', $html, $m);
        $this->assertSame(['Modo', 'Feria', 'Portada con Feria', 'Portada sin Feria', 'Sobre mis creaciones', 'Creaciones', 'Cuadro de contacto', 'Preguntas frecuentes', 'Sitio (compartir)', 'Catálogo', 'Pie de página'], $m[2]);
        foreach ($m[1] as $id) {
            $this->assertMatchesRegularExpression('#<details id="' . $id . '" class="tarjeta-plegable"#', $html);
        }
    }

    public function testLasTarjetasSobreYCatalogoTienenSusTextos(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $sobre = DocumentoDePrueba::valido()['sobre'];
        $this->assertStringContainsString('name="sobre[antetitulo]" value="de mi taller a tus manos"', $html);
        $this->assertStringContainsString('name="sobre[titulo]" value="Sobre mis creaciones"', $html);
        $this->assertMatchesRegularExpression('#<textarea id="sobre-texto" name="sobre\[texto\]"[^>]*>' . preg_quote(htmlspecialchars($sobre['texto']), '#') . '</textarea>#', $html);
        $this->assertStringNotContainsString('como_comprar', $html);
        $this->assertStringNotContainsString('catalogo[sobre]', $html);
        $this->assertStringContainsString('name="catalogo[entrega]" value="Retiro en Malvín o envío a todo el país"', $html);
        $this->assertMatchesRegularExpression('#<textarea id="catalogo-fotos_con_ia" name="catalogo\[fotos_con_ia\]"[^>]*>Algunas fotos están hechas con#', $html);
        $this->assertMatchesRegularExpression('#<textarea id="catalogo-whatsapp_creacion" name="catalogo\[whatsapp_creacion\]"#', $html);
        $this->assertMatchesRegularExpression('#<textarea id="catalogo-whatsapp_sin_stock" name="catalogo\[whatsapp_sin_stock\]"#', $html);
    }

    public function testLasPlantillasMuestranLosMarcadoresYUnaVistaPreviaConUnaCreacionDeEjemplo(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $marcadores = implode(' ', array_map(fn (string $marcador) => '<code>{' . $marcador . '}</code>', TextosDelCatalogo::MARCADORES));
        $this->assertSame(2, substr_count($html, "Marcadores: {$marcadores}"));
        // admin-contenido.js arma la vista previa con la misma lista
        $this->assertStringContainsString('data-marcadores="' . htmlspecialchars(json_encode(TextosDelCatalogo::MARCADORES)) . '"', $html);
        $this->assertStringContainsString(
            '<output id="catalogo-whatsapp_creacion-vista-previa" for="catalogo-whatsapp_creacion" class="vista-previa-mensaje">¡Hola! Me interesa *Collar de flores* (ACC-010): https://dicas.uy/catalogo/producto/collar-de-flores</output>',
            $html,
        );
        $this->assertStringContainsString(
            '<output id="catalogo-whatsapp_sin_stock-vista-previa" for="catalogo-whatsapp_sin_stock" class="vista-previa-mensaje">¡Hola! ¿Va a volver a haber *Collar de flores* (ACC-010)? https://dicas.uy/catalogo/producto/collar-de-flores</output>',
            $html,
        );
    }

    public function testUnMarcadorQueNoExisteAvisaPeroSeGuarda(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['catalogo']['whatsapp_sin_stock'] = '¿Vuelve {nombre} a {precio}?';

        [$status] = $this->post($post);
        [, $html] = $this->get('/admin/contenido');

        $this->assertSame(302, $status);
        $this->assertSame('¿Vuelve {nombre} a {precio}?', (require $this->snapshot)['catalogo']['whatsapp_sin_stock']);
        $this->assertMatchesRegularExpression('#<textarea id="catalogo-whatsapp_sin_stock"[^>]*aria-describedby="[^"]*catalogo-whatsapp_sin_stock-aviso#', $html);
        $this->assertStringContainsString('<p id="catalogo-whatsapp_sin_stock-aviso" class="campo-aviso">{precio} no existe y va a quedar así en el mensaje. Se pueden usar {nombre}, {codigo} y {link}.</p>', $html);
        $this->assertStringNotContainsString('catalogo-whatsapp_creacion-aviso', $html);
        // El aviso abre la tarjeta para que se vea
        $this->assertMatchesRegularExpression('#<details id="catalogo" class="tarjeta-plegable" open#', $html);
    }

    public function testSobreEsObligatorio(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['sobre']['texto'] = " \r\n";

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('<p id="sobre-texto-error" class="campo-error">Obligatorio.</p>', $html);
        $this->assertMatchesRegularExpression('#<details id="sobre" class="tarjeta-plegable" open#', $html);
    }

    public function testUnDocumentoSinSobrePideSuTextoAlGuardar(): void
    {
        // El contenido de antes de esas secciones: el formulario trae los valores por defecto
        $documento = DocumentoDePrueba::valido();
        unset($documento['sobre'], $documento['catalogo']);
        file_put_contents($this->snapshot, '<?php return ' . var_export($documento, true) . ';');

        [, $formulario] = $this->get('/admin/contenido');
        [$status, $html] = $this->post(Formulario::documento($documento + ['sobre' => SobreMisCreaciones::POR_DEFECTO, 'catalogo' => TextosDelCatalogo::POR_DEFECTO]));

        $this->assertStringContainsString('name="catalogo[entrega]" value="Retiro en Malvín o envío a todo el país"', $formulario);
        $this->assertSame(422, $status);
        $this->assertStringContainsString('<p id="sobre-texto-error" class="campo-error">Obligatorio.</p>', $html);
    }

    public function testLosTextosDelSitioYDelCatalogoSeEditan(): void
    {
        $cambios = [
            'sitio' => ['titulo' => 'DICAS, hecho a mano'],
            'creaciones' => ['antetitulo' => 'lo que hago', 'titulo' => 'De todo.'],
            'cuadro_contacto' => ['titulo' => 'Hablemos.', 'texto' => 'Te respondo hoy.'],
            'encabezado_preguntas' => ['antetitulo' => '¿algo más?'],
            'catalogo' => [
                'antetitulo' => 'Hecho acá.',
                'intro' => 'Mirá y elegí.',
                'oportunidades' => 'Últimas',
                'ayuda_whatsapp' => 'Escribime.',
                'ayuda_sin_stock' => 'Se terminó.',
                'artesanal' => 'No hay dos iguales',
                'sin_resultados_titulo' => '¿No está?',
                'sin_resultados_texto' => 'Lo hago.',
            ],
            'pie' => ['titulo' => 'Hecho en casa.', 'lema' => 'Una por una'],
        ];
        $post = array_replace_recursive(DocumentoDePrueba::valido(), $cambios);

        [$status] = $this->post($post);
        [, $html] = $this->get('/admin/contenido');

        $this->assertSame(302, $status);
        $this->assertSame($post, $this->contenido()->deLaBase());
        foreach ($cambios as $seccion => $textos) {
            foreach ($textos as $campo => $valor) {
                // El valor está en su campo, sea de una línea o de varias
                $this->assertMatchesRegularExpression('#name="' . preg_quote("{$seccion}[{$campo}]", '#') . '"[^>]*(value="|>)' . preg_quote($valor, '#') . '["<]#', $html);
            }
        }
    }

    public function testUnTextoDelSitioVacioSeMarcaYAbreSuTarjeta(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['pie']['lema'] = ' ';
        $post['encabezado_preguntas']['antetitulo'] = '';

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('<p id="pie-lema-error" class="campo-error">Obligatorio.</p>', $html);
        $this->assertStringContainsString('<p id="encabezado_preguntas-antetitulo-error" class="campo-error">Obligatorio.</p>', $html);
        $this->assertMatchesRegularExpression('#<details id="pie" class="tarjeta-plegable" open#', $html);
        $this->assertMatchesRegularExpression('#<details id="preguntas" class="tarjeta-plegable" open#', $html);
        $this->assertMatchesRegularExpression('#<details id="catalogo" class="tarjeta-plegable">#', $html);
    }

    public function testUnSnapshotSinLosTextosNuevosLosTraePorDefectoYSeGuarda(): void
    {
        $viejo = DocumentoDePrueba::sinTextosDelSitio();
        file_put_contents($this->snapshot, '<?php return ' . var_export($viejo, true) . ';');

        [, $html] = $this->get('/admin/contenido');
        // Lo que manda el formulario sin tocar nada
        [$status] = $this->post(Formulario::documento($this->contenido()->documento()));

        $this->assertStringContainsString('name="catalogo[antetitulo]" value="Piezas hechas a mano, una por una."', $html);
        $this->assertStringContainsString('name="pie[titulo]" value="Accesorios, flores y más."', $html);
        $this->assertSame(302, $status);
        $this->assertSame('Creaciones artesanales con identidad propia', (require $this->snapshot)['pie']['lema']);
    }

    public function testLasPreguntasSeAgreganYReordenanYSePublicanEnEseOrden(): void
    {
        $post = DocumentoDePrueba::valido();
        // Como las manda el navegador: la nueva con su clave inventada, en el lugar donde quedó
        $post['preguntas'] = [
            1 => $post['preguntas'][1],
            'n1' => ['pregunta' => '¿Cuánto demora un encargo?', 'respuesta' => "Depende.

Escribime."],
            0 => $post['preguntas'][0],
        ];

        [$status] = $this->post($post);
        $preguntas = (require $this->snapshot)['preguntas'];

        $this->assertSame(302, $status);
        $this->assertSame(['¿Hacen envíos?', '¿Cuánto demora un encargo?', '¿Cómo compro una creación?'], array_column($preguntas, 'pregunta'));
        $this->assertSame("Depende.

Escribime.", $preguntas[1]['respuesta']);
        $this->assertStringContainsString('name="preguntas[1][pregunta]" value="¿Cuánto demora un encargo?"', $this->get('/admin/contenido')[1]);
    }

    public function testSePuedenSacarTodasLasPreguntas(): void
    {
        $post = DocumentoDePrueba::valido();
        unset($post['preguntas']);

        $this->assertSame(302, $this->post($post)[0]);
        $this->assertSame([], (require $this->snapshot)['preguntas']);
    }

    public function testUnaPreguntaSinRespuestaSeMarcaEnSuCampo(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['preguntas'][1]['respuesta'] = '';

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('<p id="preguntas-1-respuesta-error" class="campo-error">Obligatorio.</p>', $html);
        $this->assertMatchesRegularExpression('#<details id="preguntas" class="tarjeta-plegable" open#', $html);
    }

    public function testLaVistaPreviaAbreLaLandingConYSinFeria(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $this->assertMatchesRegularExpression('#<a href="/\?modo=feria" target="_blank"[^>]*>Con Feria#', $html);
        $this->assertMatchesRegularExpression('#<a href="/\?modo=sin-feria" target="_blank"[^>]*>Sin Feria#', $html);
    }

    public function testMuestraLoQueSeDerivaDeLosDias(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $this->assertStringContainsString('Se va a leer: «20 y 21 de noviembre» · menú: «Feria 2026»', $html);
        $this->assertStringContainsString('Hoy se ve: ', $html);
    }

    public function testCambiarLasFechasSoloCambiaLosDias(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['dias'] = [
            ['fecha' => '2026-12-12', 'abre' => '11:00', 'cierra' => '20:00'],
            ['fecha' => '2026-12-13', 'abre' => '11:00', 'cierra' => '19:00'],
        ];

        [$status, , $headers] = $this->post($post);

        $this->assertSame(302, $status);
        $this->assertSame('/admin/contenido', $headers['Location'][0]);
        $esperado = DocumentoDePrueba::valido();
        $esperado['feria']['dias'] = $post['feria']['dias'];
        $this->assertSame($esperado, json_decode($this->db->query('SELECT documento FROM landing_contenido')->fetchColumn(), true));
        $this->assertSame($esperado['feria'], (require $this->snapshot)['feria']);

        [, $html] = $this->get('/admin/contenido');
        $this->assertStringContainsString('Se publicó el contenido del sitio.', $html);
        $this->assertStringContainsString('Se va a leer: «12 y 13 de diciembre» · menú: «Feria 2026»', $html);
    }

    public function testUnDocumentoInvalidoNoSeGuardaYMuestraLosErroresJuntoACadaCampo(): void
    {
        $antes = file_get_contents($this->snapshot);
        $post = DocumentoDePrueba::valido();
        $post['portada_feria']['titulo'] = '   ';
        $post['feria']['extras'] = array_fill(0, 5, ['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => 'Entre asistentes.']);

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertSame($antes, file_get_contents($this->snapshot));
        $this->assertStringContainsString('<div class="mensaje error" role="alert">', $html);
        $this->assertMatchesRegularExpression('#<div class="campo con-error">\s*<label for="portada_feria-titulo">Título</label>\s*<input[^>]*name="portada_feria\[titulo\]"[^>]*aria-invalid="true"#', $html);
        $this->assertMatchesRegularExpression('#id="portada_feria-titulo-error" class="campo-error">Obligatorio\.#', $html);
        $this->assertMatchesRegularExpression('#class="campo-error"[^>]*>Tiene que haber entre 1 y 4\.#', $html);
        // Lo que se escribió no se pierde: vuelven los 5 extras
        $this->assertStringContainsString('name="feria[extras][4][titulo]"', $html);
        // Sigue en Contenido del sitio
        $this->assertMatchesRegularExpression('#aria-current="page"[^>]*>.*?<span class="texto-nav">Contenido del sitio</span>#s', $html);
        // Las tarjetas con errores quedan abiertas
        $this->assertMatchesRegularExpression('#<details id="portada-feria" class="tarjeta-plegable" open#', $html);
    }

    public function testLosSaltosDeLineaSeGuardanComoLF(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['nota_a_mano'] = "Traé efectivo\r\no tarjeta";

        $this->post($post);

        $this->assertSame("Traé efectivo\no tarjeta", (require $this->snapshot)['feria']['nota_a_mano']);
    }

    public function testSubirElFolletoLoGuardaEnWebpYJpgYBorraElAnterior(): void
    {
        [$status] = $this->post(DocumentoDePrueba::valido(), ['feria.folleto' => $this->imagen()]);

        $this->assertSame(302, $status);
        $folleto = (require $this->snapshot)['feria']['folleto'];
        $this->assertNotSame('folleto', $folleto);
        $this->assertFileExists("{$this->uploads}/{$folleto}.webp");
        $this->assertFileExists("{$this->uploads}/{$folleto}.jpg");
        $this->assertFileDoesNotExist("{$this->uploads}/folleto.webp");
    }

    public function testUnaPolaroidNuevaVaSoloEnWebpYNoBorraUnaImagenQueSigueEnUso(): void
    {
        // ban-flor es la primera polaroid y también la foto para compartir
        [$status] = $this->post(DocumentoDePrueba::valido(), ['portada_sin_feria.polaroids.0.foto' => $this->imagen()]);

        $this->assertSame(302, $status);
        $foto = (require $this->snapshot)['portada_sin_feria']['polaroids'][0]['foto'];
        $this->assertFileExists("{$this->uploads}/{$foto}.webp");
        $this->assertFileDoesNotExist("{$this->uploads}/{$foto}.jpg");
        $this->assertFileExists("{$this->uploads}/ban-flor.webp");
    }

    public function testUnArchivoQueNoEsImagenSeMarcaEnSuCampoYNoSeGuarda(): void
    {
        $antes = file_get_contents($this->snapshot);

        [$status, $html] = $this->post(DocumentoDePrueba::valido(), ['sitio.foto_compartir' => $this->archivo('no soy una imagen')]);

        $this->assertSame(422, $status);
        $this->assertSame($antes, file_get_contents($this->snapshot));
        $this->assertMatchesRegularExpression('#id="sitio-foto_compartir-error" class="campo-error">No es una imagen\.#', $html);
    }

    public function testSoloAceptaImagenesQueExisten(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['folleto'] = '../../app/config';

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertMatchesRegularExpression('#id="feria-folleto-error" class="campo-error">Obligatorio\.#', $html);
    }

    public function testUnaImagenSubidaSeConservaSiElRestoTieneErrores(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['titulo'] = '';

        [, $html] = $this->post($post, ['feria.folleto' => $this->imagen()]);

        preg_match('#name="feria\[folleto\]" value="([0-9a-f]{16})"#', $html, $m);
        $this->assertNotEmpty($m, 'el folleto nuevo vuelve en el formulario');
        $this->assertFileExists("{$this->uploads}/{$m[1]}.webp");
    }

    public function testCadaTarjetaDeCreacionesEligeSuCategoriaYMuestraSuImagen(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'acc52' WHERE slug = 'accesorios'");

        [, $html] = $this->get('/admin/contenido');

        $this->assertStringContainsString('<img src="/uploads/categorias/acc52.webp"', $html);
        $this->assertMatchesRegularExpression('#<select id="creaciones-categorias-0-categoria" name="creaciones\[categorias\]\[0\]\[categoria\]"[^>]*>#', $html);
        $this->assertMatchesRegularExpression('#<option value="accesorios" data-imagen="/uploads/categorias/acc52.webp" selected>Accesorios</option>#', $html);
        $this->assertStringContainsString('<option value="oportunidades" data-imagen="">Oportunidades</option>', $html);
        // El nombre y la foto ya no se editan acá: son los de la Categoría
        $this->assertStringNotContainsString('creaciones[categorias][0][nombre]', $html);
        $this->assertStringNotContainsString('creaciones[categorias][0][foto]', $html);
        $this->assertStringNotContainsString('archivo[creaciones.categorias', $html);
    }

    public function testUnaTarjetaSinCategoriaConImagenLlevaACategorias(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $this->assertMatchesRegularExpression('#Sin imagen.*?<a href="/admin/categorias"#s', $html);
    }

    public function testSePuedeAgregarUnaCategoria(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $this->assertMatchesRegularExpression('#<template>.*?name="creaciones\[categorias\]\[__i__\]\[categoria\]".*?</template>\s*<button type="button" class="agregar" data-agregar>\+ Agregar Categoría</button>#s', $html);
    }

    public function testLasTarjetasDeCreacionesSePuedenAgregarReordenarYQuitar(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['creaciones']['categorias'] = [
            'n1' => ['categoria' => 'mesa', 'texto' => 'Individuales.'],
            '1' => ['categoria' => 'flores', 'texto' => 'De tela.'],
            '0' => ['categoria' => 'accesorios', 'texto' => 'Collares y bolsos.'],
        ];

        $this->post($post);

        $this->assertSame(['Mesa', 'Flores', 'Accesorios'], array_column((require $this->snapshot)['creaciones']['categorias'], 'nombre'));
    }

    public function testUnaCategoriaRepetidaNoSeGuardaYSeMarcaEnSuTarjeta(): void
    {
        $antes = file_get_contents($this->snapshot);
        $post = DocumentoDePrueba::valido();
        $post['creaciones']['categorias'][] = ['categoria' => 'accesorios', 'texto' => 'Otra vez.'];

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertMatchesRegularExpression('#<p id="creaciones-categorias-1-categoria-error" class="campo-error">Ya está en otra tarjeta.</p>#', $html);
        $this->assertSame($antes, file_get_contents($this->snapshot));
    }

    public function testLosExtrasEligenSuIconoDeLaListaCerrada(): void
    {
        [, $html] = $this->get('/admin/contenido');

        preg_match('#<select[^>]*name="feria\[extras\]\[0\]\[icono\]"[^>]*>(.*?)</select>#s', $html, $m);
        preg_match_all('#<option value="([a-z-]+)"#', $m[1], $opciones);
        $this->assertSame(['calendar', 'credit-card', 'gift', 'map-pin', 'palette', 'sparkles'], $opciones[1]);
        $this->assertStringContainsString('<option value="gift" selected>Regalo</option>', $m[1]);
    }

    public function testSiFallaLaPublicacionNoQuedanLasImagenesSubidas(): void
    {
        // El lock de var/ es un directorio: Contenido::guardar no puede tomarlo y tira RuntimeException
        $lock = dirname($this->snapshot) . '/landing.lock';
        unlink($lock);
        mkdir($lock);
        $antes = $this->archivosSubidos();

        [$status] = $this->post(DocumentoDePrueba::valido(), ['feria.folleto' => $this->imagen(), 'sitio.foto_compartir' => $this->imagen()]);

        $this->assertSame(500, $status);
        $this->assertSame($antes, $this->archivosSubidos());
    }

    public function testUnaImagenDeDemasiadosPixelesSeRechazaSinDecodificarla(): void
    {
        $antes = $this->archivosSubidos();

        // Solo la cabecera de un PNG de 8000 × 6000 (48 megapíxeles): GD no llega a leerlo
        [$status, $html] = $this->post(DocumentoDePrueba::valido(), ['feria.folleto' => $this->archivo(CabeceraPng::de(8000, 6000))]);

        $this->assertSame(422, $status);
        $this->assertMatchesRegularExpression('#id="feria-folleto-error" class="campo-error">La imagen es demasiado grande \(más de 40 megapíxeles\)\.#', $html);
        $this->assertSame($antes, $this->archivosSubidos());
    }

    public function testUnErrorAlGuardarLaImagenSeMarcaEnSuCampo(): void
    {
        // La carpeta de las imágenes pasa a ser un archivo: Intervention no puede guardar el WebP
        exec('rm -rf ' . escapeshellarg($this->uploads));
        touch($this->uploads);

        [$status, $html] = $this->post(DocumentoDePrueba::valido(), ['feria.folleto' => $this->imagen()]);

        $this->assertSame(422, $status);
        $this->assertMatchesRegularExpression('#id="feria-folleto-error" class="campo-error">No se pudo procesar la imagen\.#', $html);
    }

    public function testCambiarLasFechasCambiaElCalendarioDeLaFeria(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['dias'] = [['fecha' => '2026-12-12', 'abre' => '11:00', 'cierra' => '20:00']];

        $this->post($post);
        [$status, $ics] = $this->get('/feria.ics');

        $this->assertSame(200, $status);
        // 11:00 en Montevideo = 14:00 UTC
        $this->assertStringContainsString('DTSTART:20261212T140000Z', $ics);
        $this->assertStringNotContainsString('DTSTART:20261120', $ics);
    }

    public function testHoySeVeVaDebajoDelControlDeModo(): void
    {
        [, $html] = $this->get('/admin/contenido');

        $this->assertMatchesRegularExpression('#<div class="segmentado">.*?</fieldset>\s*</div>\s*<p class="hoy-se-ve">Hoy se ve: #s', $html);
        preg_match('#<details id="modo".*?</summary>#s', $html, $resumen);
        $this->assertStringNotContainsString('Hoy se ve', $resumen[0]);
    }

    public function testElHorarioDeUnDiaApuntaASuError(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['dias'][0]['abre'] = '25:00';

        [, $html] = $this->post($post);

        $this->assertMatchesRegularExpression('#<input type="time" name="feria\[dias\]\[0\]\[abre\]"[^>]*aria-invalid="true" aria-describedby="feria-dias-0-abre-error"#', $html);
        $this->assertStringContainsString('<p id="feria-dias-0-abre-error" class="campo-error">Hora inválida (HH:MM).</p>', $html);
    }

    public function testElIndiceMarcaLaPrimeraSeccionConErrores(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['cuadro_contacto']['antetitulo_feria'] = '';

        [, $html] = $this->post($post);

        preg_match_all('#<a href="\#([a-z-]+)" class="indice-item[^"]*" aria-current="true"#', $html, $m);
        $this->assertSame(['contacto'], $m[1]);
    }

    public function testSinContenidoAbreElFormularioVacioConUnAviso(): void
    {
        $this->sinContenido();

        [$status, $html] = $this->get('/admin/contenido');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Todavía no hay contenido cargado: completalo y guardá para publicar la landing. Las tarjetas de Creaciones eligen Categorías del Catálogo: si no hay ninguna, creala primero en Categorías.', $html);
        $this->assertStringContainsString('name="feria[titulo]" value=""', $html);
        $this->assertMatchesRegularExpression('#<input type="radio" name="modo" value="sin feria" checked>#', $html);
        $this->assertStringContainsString('name="feria[dias][0][fecha]" value=""', $html);
        $this->assertStringNotContainsString('feria[dias][1]', $html);
        $this->assertStringContainsString('name="feria[extras][0][titulo]" value=""', $html);
        $this->assertStringNotContainsString('feria[extras][1]', $html);
        $this->assertStringContainsString('name="portada_sin_feria[datos][1][principal]" value=""', $html);
        $this->assertStringNotContainsString('portada_sin_feria[datos][2]', $html);
        $this->assertStringContainsString('name="portada_sin_feria[polaroids][2][texto]" value=""', $html);
        $this->assertStringNotContainsString('portada_sin_feria[polaroids][3]', $html);
        $this->assertStringNotContainsString('creaciones[categorias][0]', $html);
        $this->assertStringContainsString('name="catalogo[entrega]" value="Retiro en Malvín o envío a todo el país"', $html);
        $this->assertStringContainsString('name="creaciones[titulo]" value="Un poco de todo, hecho por mí."', $html);
        $this->assertStringContainsString('name="creaciones[mas_boton]" value=""', $html);
        $this->assertStringContainsString('name="pie[lema]" value="Creaciones artesanales con identidad propia"', $html);
    }

    public function testSinContenidoGuardarPublicaElPrimero(): void
    {
        $this->sinContenido();

        [$status, , $headers] = $this->post(DocumentoDePrueba::valido());
        [, $html] = $this->get('/admin/contenido');

        $this->assertSame(302, $status);
        $this->assertSame(['/admin/contenido'], $headers['Location']);
        $this->assertSame('Feria Navideña', $this->contenido()->deLaBase()['feria']['titulo']);
        $this->assertSame('Feria Navideña', (require $this->snapshot)['feria']['titulo']);
        $this->assertStringContainsString('Se publicó el contenido del sitio.', $html);
        $this->assertStringNotContainsString('Todavía no hay contenido cargado', $html);
    }

    public function testSinContenidoUnDocumentoInvalidoNoSeGuardaYSigueElAviso(): void
    {
        $this->sinContenido();
        $post = DocumentoDePrueba::valido();
        $post['feria']['titulo'] = '';

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertNull($this->contenido()->deLaBase());
        $this->assertFileDoesNotExist($this->snapshot);
        $this->assertStringContainsString('<p id="feria-titulo-error" class="campo-error">Obligatorio.</p>', $html);
        $this->assertStringContainsString('Todavía no hay contenido cargado: completalo y guardá para publicar la landing.', $html);
    }

    public function testSinFeriaSeGuardaConLaFeriaSinCompletar(): void
    {
        $this->sinContenido();
        // Como llega del formulario vacío: un día en blanco y un extra que solo tiene el ícono del select
        $post = DocumentoDePrueba::conFeriaVacia();
        $post['feria']['dias'] = [['fecha' => '', 'abre' => '', 'cierra' => '']];
        $post['feria']['extras'] = [['icono' => 'calendar', 'titulo' => '', 'texto' => '']];

        [$status] = $this->post($post);
        [$status2, $html] = $this->get('/admin/contenido');

        $this->assertSame(302, $status);
        $this->assertSame(DocumentoDePrueba::conFeriaVacia()['feria'], (require $this->snapshot)['feria']);
        $this->assertSame(200, $status2);
        $this->assertStringContainsString('Hoy se ve: Sin Feria', $html);
        $this->assertStringNotContainsString('Se va a leer:', $html);
    }

    public function testConAutoOFeriaLaFeriaVaciaNoSeGuarda(): void
    {
        $antes = file_get_contents($this->snapshot);

        foreach (['auto', 'feria'] as $modo) {
            $post = DocumentoDePrueba::conFeriaVacia($modo);
            $post['feria']['dias'] = [['fecha' => '', 'abre' => '', 'cierra' => '']];
            $post['feria']['extras'] = [['icono' => 'calendar', 'titulo' => '', 'texto' => '']];

            [$status, $html] = $this->post($post);

            $this->assertSame(422, $status, $modo);
            $this->assertSame($antes, file_get_contents($this->snapshot));
            $this->assertStringContainsString('<p id="feria-titulo-error" class="campo-error">Obligatorio.</p>', $html);
            $this->assertStringContainsString('<p id="feria-dias-0-fecha-error" class="campo-error">Falta la fecha.</p>', $html);
            $this->assertStringContainsString('<p id="feria-extras-0-titulo-error" class="campo-error">Obligatorio.</p>', $html);
            $this->assertStringContainsString('<p id="portada_feria-bajada-error" class="campo-error">Obligatorio.</p>', $html);
            $this->assertStringContainsString('data-solo-sin-feria hidden>', $html);
        }
    }

    public function testSinFeriaUnDiaAMedioCompletarSeMarca(): void
    {
        $post = DocumentoDePrueba::conFeriaVacia();
        $post['feria']['dias'] = [['fecha' => '2026-11-20', 'abre' => '', 'cierra' => '']];

        [$status, $html] = $this->post($post);

        $this->assertSame(422, $status);
        $this->assertStringContainsString('<p id="feria-dias-0-abre-error" class="campo-error">Falta la hora.</p>', $html);
        $this->assertStringContainsString('<p id="feria-dias-0-cierra-error" class="campo-error">Falta la hora.</p>', $html);
        // Safari muestra hoy en los vacíos: se atenúan para que no parezcan cargados
        $this->assertMatchesRegularExpression('#<input type="date" name="feria\[dias\]\[0\]\[fecha\]" value="2026-11-20" aria-label="Fecha">#', $html);
        $this->assertMatchesRegularExpression('#<input type="time" name="feria\[dias\]\[0\]\[abre\]" value="" aria-label="Abre" class="vacio" aria-invalid="true"#', $html);
    }

    public function testConElModoSinFeriaAvisaQueNoHaceFaltaCompletarLaFeria(): void
    {
        $nota = 'Con el modo Sin Feria no hace falta completar la Feria.';
        [, $conAuto] = $this->get('/admin/contenido');
        $this->post(DocumentoDePrueba::conFeriaVacia());
        [, $sinFeria] = $this->get('/admin/contenido');

        $this->assertStringContainsString($nota, $sinFeria);
        // admin-contenido.js la muestra u oculta al cambiar el modo
        $this->assertMatchesRegularExpression('#<p class="campo-ayuda" data-solo-sin-feria hidden>' . $nota . '</p>#', $conAuto);
    }

    /** La base recién creada: ni fila en landing_contenido ni snapshot */
    private function sinContenido(): void
    {
        $this->db->exec('DELETE FROM landing_contenido');
        unlink($this->snapshot);
    }

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, $this->snapshot);
    }

    private function imagen(): UploadedFile
    {
        $gd = imagecreatetruecolor(40, 30);
        ob_start();
        imagepng($gd);

        return $this->archivo(ob_get_clean());
    }

    /** Los archivos de public/uploads/landing */
    private function archivosSubidos(): array
    {
        $archivos = scandir($this->uploads);
        sort($archivos);

        return $archivos;
    }

    private function archivo(string $bytes): UploadedFile
    {
        $ruta = tempnam($this->dir, 'subida-');
        file_put_contents($ruta, $bytes);

        return new UploadedFile($ruta, 'foto.png', 'image/png', strlen($bytes), UPLOAD_ERR_OK);
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function get(string $path): array
    {
        return $this->pedir((new ServerRequestFactory())->createServerRequest('GET', 'https://dicas.uy' . $path));
    }

    /**
     * @param array<string, UploadedFile> $archivos por ruta del campo ("feria.folleto")
     * @return array{int, string, array<string, list<string>>}
     */
    private function post(array $datos, array $archivos = []): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', 'https://dicas.uy/admin/contenido')
            ->withParsedBody(['_csrf' => self::CSRF, ...$datos])
            ->withUploadedFiles($archivos ? ['archivo' => $archivos] : []);

        return $this->pedir($request);
    }

    /** @return array{int, string, array<string, list<string>>} */
    private function pedir(ServerRequestInterface $request): array
    {
        $twig = Vistas::crear(SitioTest::sitio(), base: '', cache: false);
        $container = new Container();
        $container->set(Settings::class, new Settings(debug: true, db: [], adminPasswordHash: '', migrateToken: '', takeoutToken: ''));
        $container->set(Twig::class, $twig);
        $container->set(Navegacion::class, new Navegacion(fn () => 0, fn () => []));
        $container->set(Contenido::class, $this->contenido());
        $container->set(Sitio::class, SitioTest::sitio());
        $container->set(\PDO::class, $this->db);
        $container->set(ContenidoController::class, new ContenidoController(
            $twig,
            $this->contenido(),
            $this->imagenes,
            SitioTest::sitio(),
            fn () => (new Catalogo($this->db))->categorias(),
            fn () => (new Categorias($this->db))->todas(),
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
