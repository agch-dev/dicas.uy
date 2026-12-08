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
                'estado', 'disponibilidad', 'destacada', 'clasificacion', 'medios',
            ],
            Valores::importables(),
        );
    }
}
