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

    public function testCadaDiaCierraDespuesDeAbrir(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['feria']['dias'][0]['cierra'] = '17:00';

        $this->assertSame(['feria.dias.0.cierra' => 'Tiene que ser posterior a la apertura.'], Validacion::errores($documento));
    }

    public function testLosOpcionalesPuedenEstarVaciosOFaltar(): void
    {
        $documento = DocumentoDePrueba::valido();
        unset($documento['feria']['esquina'], $documento['feria']['mapa_url'], $documento['feria']['nota_a_mano']);
        $documento['portada_sin_feria']['etiqueta'] = '';

        $this->assertSame([], Validacion::errores($documento));
    }
}
