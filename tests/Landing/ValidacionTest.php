<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Validacion;
use PHPUnit\Framework\TestCase;

final class ValidacionTest extends TestCase
{
    public function testUnDocumentoCompletoNoTieneErrores(): void
    {
        $this->assertSame([], Validacion::errores(DocumentoDePrueba::valido()));
    }

    public function testLosObligatoriosNoPuedenEstarVacios(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['portada_feria']['titulo'] = '  ';
        unset($documento['sitio']['descripcion']);

        $this->assertSame([
            'sitio.descripcion' => 'Obligatorio.',
            'portada_feria.titulo' => 'Obligatorio.',
        ], Validacion::errores($documento));
    }

    public function testCantidades(): void
    {
        $extra = ['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => 'Entre asistentes.'];
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['extras'] = array_fill(0, 5, $extra);
        $documento['portada_sin_feria']['datos'] = array_slice($documento['portada_sin_feria']['datos'], 0, 1);
        $documento['portada_sin_feria']['polaroids'][] = ['foto' => 'otra', 'texto' => 'Otra'];
        $documento['creaciones']['categorias'] = [];

        $this->assertSame([
            'feria.extras' => 'Tiene que haber entre 1 y 4.',
            'portada_sin_feria.datos' => 'Tiene que haber exactamente 2.',
            'portada_sin_feria.polaroids' => 'Tiene que haber exactamente 3.',
            'creaciones.categorias' => 'Tiene que haber al menos 1.',
        ], Validacion::errores($documento));
    }

    public function testLosElementosDeUnaListaSeValidanUnoPorUno(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['extras'][] = ['icono' => 'star', 'titulo' => '', 'texto' => 'Algo.'];
        $documento['portada_sin_feria']['datos'][1]['icono'] = '';

        $this->assertSame([
            'feria.extras.1.icono' => 'Ícono desconocido.',
            'feria.extras.1.titulo' => 'Obligatorio.',
            'portada_sin_feria.datos.1.icono' => 'Obligatorio.',
        ], Validacion::errores($documento));
    }

    public function testModoDiasYHorarios(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['modo'] = 'siempre';
        $documento['feria']['dias'][0] = ['fecha' => '2026-02-30', 'abre' => '9', 'cierra' => '20:00'];

        $this->assertSame([
            'modo' => 'Modo desconocido.',
            'feria.dias.0.fecha' => 'Fecha inválida (AAAA-MM-DD).',
            'feria.dias.0.abre' => 'Hora inválida (HH:MM).',
        ], Validacion::errores($documento));
    }

    public function testLosDiasVanEnOrdenYSinRepetirse(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['dias'][1]['fecha'] = '2026-11-20';

        $this->assertSame(['feria.dias.1.fecha' => 'Tiene que ser posterior al día anterior.'], Validacion::errores($documento));
    }

    public function testUnDiaPuedeCerrarDespuesDeMedianoche(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['dias'][0] = ['fecha' => '2026-11-20', 'abre' => '19:00', 'cierra' => '01:00'];

        $this->assertSame([], Validacion::errores($documento));
    }

    public function testLosOpcionalesPuedenEstarVaciosOFaltar(): void
    {
        $documento = DocumentoDePrueba::valido();
        unset($documento['feria']['esquina'], $documento['feria']['mapa_url'], $documento['feria']['nota_a_mano']);
        $documento['portada_sin_feria']['etiqueta'] = '';

        $this->assertSame([], Validacion::errores($documento));
    }

    public function testLosTextosDeSobreYDelCatalogoSonObligatorios(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre'] = ['antetitulo' => '', 'titulo' => '', 'texto' => ' '];
        $documento['catalogo'] = ['entrega' => '', 'fotos_con_ia' => '', 'whatsapp_creacion' => '', 'whatsapp_sin_stock' => "\n"];

        $this->assertSame([
            'sobre.antetitulo' => 'Obligatorio.',
            'sobre.titulo' => 'Obligatorio.',
            'sobre.texto' => 'Obligatorio.',
            'catalogo.antetitulo' => 'Obligatorio.',
            'catalogo.intro' => 'Obligatorio.',
            'catalogo.oportunidades' => 'Obligatorio.',
            'catalogo.ayuda_whatsapp' => 'Obligatorio.',
            'catalogo.ayuda_sin_stock' => 'Obligatorio.',
            'catalogo.entrega' => 'Obligatorio.',
            'catalogo.artesanal' => 'Obligatorio.',
            'catalogo.fotos_con_ia' => 'Obligatorio.',
            'catalogo.whatsapp_creacion' => 'Obligatorio.',
            'catalogo.whatsapp_sin_stock' => 'Obligatorio.',
            'catalogo.sin_resultados_titulo' => 'Obligatorio.',
            'catalogo.sin_resultados_texto' => 'Obligatorio.',
        ], Validacion::errores($documento));
    }

    public function testPuedeHaberCualquierCantidadDePreguntasPeroCompletas(): void
    {
        $documento = DocumentoDePrueba::valido();
        foreach ([0, 1, 40] as $cantidad) {
            $documento['preguntas'] = array_fill(0, $cantidad, ['pregunta' => '¿Hacen envíos?', 'respuesta' => 'Sí.']);
            $this->assertSame([], Validacion::errores($documento));
        }

        $documento['preguntas'] = [['pregunta' => '¿Hacen envíos?', 'respuesta' => " \n"], ['pregunta' => '', 'respuesta' => 'Sí.']];
        $this->assertSame(['preguntas.0.respuesta' => 'Obligatorio.', 'preguntas.1.pregunta' => 'Obligatorio.'], Validacion::errores($documento));
    }

    public function testUnaPlantillaConUnMarcadorQueNoExisteEsUnAvisoNoUnError(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['catalogo']['whatsapp_creacion'] = 'Hola, quiero {nombre} a {precio}';
        $documento['catalogo']['whatsapp_sin_stock'] = '¿Vuelve {Nombre} ({codigo})? {link} {foto}';
        // En los textos que no son plantillas, las llaves no avisan nada
        $documento['catalogo']['entrega'] = 'Retiro {en Malvín}';

        $this->assertSame([], Validacion::errores($documento));
        $this->assertSame([
            'catalogo.whatsapp_creacion' => '{precio} no existe y va a quedar así en el mensaje. Se pueden usar {nombre}, {codigo} y {link}.',
            'catalogo.whatsapp_sin_stock' => '{Nombre} y {foto} no existen y van a quedar así en el mensaje. Se pueden usar {nombre}, {codigo} y {link}.',
        ], Validacion::avisos($documento));
    }

    public function testSinMarcadoresDesconocidosNoHayAvisos(): void
    {
        $this->assertSame([], Validacion::avisos(DocumentoDePrueba::valido()));
        // Una plantilla que falta ya es un error, no un aviso
        $documento = DocumentoDePrueba::valido();
        unset($documento['catalogo']);
        $this->assertSame([], Validacion::avisos($documento));
    }

    public function testSePuedenPedirComoOpcionalesAlgunosCamposPorSuRuta(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre']['texto'] = '';
        $documento['catalogo']['entrega'] = '';

        $this->assertSame(['catalogo.entrega' => 'Obligatorio.'], Validacion::errores($documento, opcionales: ['sobre.texto']));
    }

    public function testCadaTarjetaDeCreacionesTieneUnaCategoria(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'][0]['categoria'] = '';

        $this->assertSame(['creaciones.categorias.0.categoria' => 'Elegí una Categoría.'], Validacion::errores($documento));
    }

    public function testUnaCategoriaNoSePuedeRepetir(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = [
            ['categoria' => 'accesorios', 'texto' => 'Collares.'],
            ['categoria' => 'flores', 'texto' => 'De tela.'],
            ['categoria' => 'accesorios', 'texto' => 'Bolsos.'],
        ];

        $this->assertSame(['creaciones.categorias.2.categoria' => 'Ya está en otra tarjeta.'], Validacion::errores($documento));
    }

    public function testConLasCategoriasDelCatalogoCadaUnaTieneQueExistir(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'][] = ['categoria' => 'ceramica', 'texto' => 'Tazas.'];

        $this->assertSame([], Validacion::errores($documento));
        $this->assertSame(
            ['creaciones.categorias.1.categoria' => 'No existe esa Categoría.'],
            Validacion::errores($documento, categorias: ['accesorios', 'flores']),
        );
    }

    public function testSinFeriaLaFeriaPuedeQuedarVacia(): void
    {
        $documento = DocumentoDePrueba::conFeriaVacia('sin feria');

        $this->assertSame([], Validacion::errores($documento));
        unset($documento['feria'], $documento['portada_feria']);
        $this->assertSame([], Validacion::errores($documento));
    }

    public function testEnAutoLaFeriaVaciaTieneLosErroresDeSiempre(): void
    {
        $this->assertSame([
            'feria.titulo' => 'Obligatorio.',
            'feria.dias' => 'Tiene que haber al menos 1.',
            'feria.calle' => 'Obligatorio.',
            'feria.barrio' => 'Obligatorio.',
            'feria.folleto' => 'Obligatorio.',
            'feria.folleto_texto' => 'Obligatorio.',
            'feria.antetitulo' => 'Obligatorio.',
            'feria.extras' => 'Tiene que haber entre 1 y 4.',
            'portada_feria.titulo' => 'Obligatorio.',
            'portada_feria.bajada' => 'Obligatorio.',
        ], Validacion::errores(DocumentoDePrueba::conFeriaVacia('auto')));
    }

    public function testSinFeriaLoQueSeCompletaDeLaFeriaSeValida(): void
    {
        $documento = DocumentoDePrueba::conFeriaVacia('sin feria');
        $documento['feria']['dias'] = [
            ['fecha' => '2026-11-21', 'abre' => '', 'cierra' => '25:00'],
            ['fecha' => '2026-11-20', 'abre' => '11:00', 'cierra' => '20:00'],
        ];
        $documento['feria']['extras'] = [['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => '']];

        $this->assertSame([
            'feria.dias.0.abre' => 'Falta la hora.',
            'feria.dias.0.cierra' => 'Hora inválida (HH:MM).',
            'feria.extras.0.texto' => 'Obligatorio.',
            'feria.dias.1.fecha' => 'Tiene que ser posterior al día anterior.',
        ], Validacion::errores($documento));
    }

    public function testAUnDiaLeFaltanLaFechaOLaHora(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['dias'][0] = ['fecha' => '', 'abre' => '', 'cierra' => '20:00'];

        $this->assertSame([
            'feria.dias.0.fecha' => 'Falta la fecha.',
            'feria.dias.0.abre' => 'Falta la hora.',
        ], Validacion::errores($documento));
    }
}
