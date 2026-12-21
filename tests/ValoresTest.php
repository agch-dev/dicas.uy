<?php

declare(strict_types=1);

namespace Tests;

use App\Catalogo;
use App\Valores;

final class ValoresTest extends BaseDeDatosTestCase
{
    public function testLosValoresDeUnaCreacionSonSusCamposSuClasificacionYSusMedios(): void
    {
        $catalogo = new Catalogo($this->db);
        $id = $catalogo->crear(
            ['codigo' => 'ACC-001', 'nombre' => 'Cartera de corbatas', 'precio' => '$ 1.200', 'estado' => 'publicada', 'destacada' => true],
            [['categoria' => 'accesorios', 'subcategoria' => 'con-corbatas'], ['categoria' => 'oportunidades', 'subcategoria' => null]],
        );
        $this->db->exec(
            "INSERT INTO medios (creacion_id, tipo, archivo, hash, posicion) VALUES
                ({$id}, 'reel', 'r1', 'cccc', 0),
                ({$id}, 'foto', 'f2', 'bbbb', 1),
                ({$id}, 'foto', 'f1', 'aaaa', 0),
                ({$id}, 'foto', 'f3', NULL, 2)"
        );

        $this->assertSame(
            [
                'codigo' => 'ACC-001',
                'nombre' => 'Cartera de corbatas',
                'descripcion_corta' => null,
                'descripcion_larga' => null,
                'medidas' => null,
                'precio' => '$ 1.200',
                'estado' => 'publicada',
                'disponibilidad' => 'disponible',
                'destacada' => true,
                'fotos_con_ia' => false,
                'clasificacion' => [['accesorios', 'con-corbatas'], ['oportunidades', null]],
                'medios' => [
                    ['tipo' => 'foto', 'hash' => 'aaaa'],
                    ['tipo' => 'foto', 'hash' => 'bbbb'],
                    ['tipo' => 'foto', 'archivo' => 'f3'],
                    ['tipo' => 'reel', 'hash' => 'cccc'],
                ],
            ],
            Valores::de($catalogo->porCodigo('ACC-001')),
        );
    }

    public function testElCodigoEsUnValorDelHistorialPeroNoSeImporta(): void
    {
        $this->assertSame(
            [
                'nombre', 'descripcion_corta', 'descripcion_larga', 'medidas', 'precio',
                'estado', 'disponibilidad', 'destacada', 'fotos_con_ia', 'clasificacion', 'medios',
            ],
            Valores::importables(),
        );
    }

    public function testCadaValorSeLeeComoEnElAdmin(): void
    {
        $lugares = ['accesorios' => ['texto' => 'Accesorios', 'corto' => 'Accesorios'], 'accesorios/collares' => ['texto' => 'Accesorios › Collares', 'corto' => 'Collares']];

        $this->assertSame('Sí', Valores::texto('destacada', true));
        $this->assertSame('No', Valores::texto('destacada', false));
        $this->assertSame('Sí', Valores::texto('fotos_con_ia', true));
        $this->assertSame('Oculta', Valores::texto('estado', 'oculta'));
        $this->assertSame('Por encargo', Valores::texto('disponibilidad', 'por_encargo'));
        $this->assertSame('—', Valores::texto('precio', null));
        $this->assertSame('$ 900', Valores::texto('precio', '$ 900'));
        $this->assertSame('Accesorios › Collares, Accesorios', Valores::texto('clasificacion', [['accesorios', 'collares'], ['accesorios', null]], $lugares));
        $this->assertSame('—', Valores::texto('clasificacion', [], $lugares));
        $this->assertSame('2 fotos y 1 Reel', Valores::texto('medios', [['tipo' => 'foto'], ['tipo' => 'reel'], ['tipo' => 'foto']]));
        $this->assertSame('sin fotos', Valores::texto('medios', null));
    }

    public function testUnLugarQueYaNoExisteSeNombraConLoQueQuedaYSusSlugs(): void
    {
        $lugares = ['accesorios' => ['texto' => 'Accesorios', 'corto' => 'Accesorios']];

        $this->assertSame('Accesorios', Valores::lugar(['accesorios', null], $lugares));
        $this->assertSame('Accesorios › vieja', Valores::lugar(['accesorios', 'vieja'], $lugares));
        $this->assertSame('mesa › vieja', Valores::lugar(['mesa', 'vieja'], $lugares));
    }
}
