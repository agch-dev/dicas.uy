<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Formulario;
use App\Landing\Validacion;
use PHPUnit\Framework\TestCase;
use Tests\SitioTest;

final class FormularioTest extends TestCase
{
    public function testUnDocumentoEnviadoTalCualVuelveIgual(): void
    {
        $documento = DocumentoDePrueba::valido();

        $this->assertSame($documento, Formulario::documento($documento));
    }

    public function testLasListasQuedanEnElOrdenEnQueLlegan(): void
    {
        // Las filas nuevas llegan con claves inventadas por el navegador, y las arrastradas en otro orden
        $post = DocumentoDePrueba::valido();
        $post['feria']['extras'] = [
            'n1' => ['icono' => 'sparkles', 'titulo' => 'Nueva', 'texto' => 'Agregada recién.'],
            '0' => ['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => 'Entre asistentes.'],
        ];

        $extras = Formulario::documento($post)['feria']['extras'];

        $this->assertSame(['Nueva', 'Sorteo'], array_column($extras, 'titulo'));
        $this->assertTrue(array_is_list($extras));
    }

    public function testSinFeriaSeSacanLasFilasEnBlancoYQuedanLasAMedioCompletar(): void
    {
        $post = DocumentoDePrueba::conFeriaVacia();
        $post['feria']['dias'] = [['fecha' => '', 'abre' => ' ', 'cierra' => '']];
        $post['feria']['extras'] = [
            ['icono' => 'calendar', 'titulo' => '', 'texto' => ''],
            ['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => ''],
        ];

        $documento = Formulario::documento($post);

        $this->assertSame([], $documento['feria']['dias']);
        $this->assertSame([['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => '']], $documento['feria']['extras']);
        $this->assertSame(['feria.extras.0.texto' => 'Obligatorio.'], Validacion::errores($documento));
    }

    public function testConOtroModoLasFilasEnBlancoQuedanParaQueLaValidacionLasMarque(): void
    {
        $post = DocumentoDePrueba::conFeriaVacia('auto');
        $post['feria']['extras'] = [['icono' => 'calendar', 'titulo' => '', 'texto' => '']];

        $this->assertCount(1, Formulario::documento($post)['feria']['extras']);
    }

    public function testLosSaltosDeLineaQuedanComoLF(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['nota_a_mano'] = "Traé efectivo\r\no tarjeta\rgracias";
        $post['feria']['extras'][0]['texto'] = "Uno\r\nDos";

        $documento = Formulario::documento($post);

        $this->assertSame("Traé efectivo\no tarjeta\ngracias", $documento['feria']['nota_a_mano']);
        $this->assertSame("Uno\nDos", $documento['feria']['extras'][0]['texto']);
    }

    public function testSoloTomaLosCamposDelDocumento(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['_csrf'] = 'abc';
        $post['feria']['otra_cosa'] = 'x';
        $post['feria']['dias'][0]['extra'] = 'x';

        $documento = Formulario::documento($post);

        $this->assertSame(DocumentoDePrueba::valido(), $documento);
    }

    public function testLoQueFaltaLlegaVacioParaQueLaValidacionLoMarque(): void
    {
        $post = DocumentoDePrueba::valido();
        unset($post['feria']['titulo'], $post['feria']['extras']);
        $post['portada_feria'] = 'no es una sección';

        $documento = Formulario::documento($post);

        $this->assertSame('', $documento['feria']['titulo']);
        $this->assertSame([], $documento['feria']['extras']);
        $this->assertSame(['titulo' => '', 'bajada' => ''], $documento['portada_feria']);
    }

    public function testUnValorQueNoEsTextoLlegaVacio(): void
    {
        $post = DocumentoDePrueba::valido();
        $post['feria']['titulo'] = ['x'];

        $this->assertSame('', Formulario::documento($post)['feria']['titulo']);
    }

    public function testHoySeVeSegunElModo(): void
    {
        $documento = DocumentoDePrueba::valido(); // la Feria termina el 21 de noviembre de 2026
        $antes = new \DateTimeImmutable('2026-11-21 20:00', new \DateTimeZone('America/Montevideo'));
        $despues = new \DateTimeImmutable('2026-11-22 09:00', new \DateTimeZone('America/Montevideo'));

        $this->assertSame('Hoy se ve: Con Feria (auto: la Feria termina el 21 nov)', Formulario::hoySeVe($documento, SitioTest::sitio(), $antes));
        $this->assertSame('Hoy se ve: Sin Feria (auto: la Feria terminó el 21 nov)', Formulario::hoySeVe($documento, SitioTest::sitio(), $despues));

        $documento['modo'] = 'feria';
        $this->assertSame('Hoy se ve: Con Feria', Formulario::hoySeVe($documento, SitioTest::sitio(), $despues));
        $documento['modo'] = 'sin feria';
        $this->assertSame('Hoy se ve: Sin Feria', Formulario::hoySeVe($documento, SitioTest::sitio(), $antes));
    }

    public function testEnSetiembreLaAbreviaturaEsSet(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['dias'] = [['fecha' => '2026-09-05', 'abre' => '11:00', 'cierra' => '20:00']];

        $this->assertStringEndsWith('el 5 set)', Formulario::hoySeVe($documento, SitioTest::sitio(), new \DateTimeImmutable('2026-09-01')));
    }

    public function testLasImagenesDelDocumentoPorRuta(): void
    {
        $this->assertSame([
            'sitio.foto_compartir' => 'ban-flor',
            'feria.folleto' => 'folleto',
            'portada_sin_feria.polaroids.0.foto' => 'ban-flor',
            'portada_sin_feria.polaroids.1.foto' => 'ban-acc',
            'portada_sin_feria.polaroids.2.foto' => 'ban-cem2',
        ], Formulario::imagenes(DocumentoDePrueba::valido()));
    }

    public function testConValorCambiaUnCampoPorSuRuta(): void
    {
        $documento = Formulario::conValor(DocumentoDePrueba::valido(), 'portada_sin_feria.polaroids.1.foto', 'nueva');

        $this->assertSame('nueva', $documento['portada_sin_feria']['polaroids'][1]['foto']);
        $this->assertSame('ban-flor', $documento['portada_sin_feria']['polaroids'][0]['foto']);
    }
}
