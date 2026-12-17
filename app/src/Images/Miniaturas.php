<?php

declare(strict_types=1);

namespace App\Images;

use PDO;

/**
 * Rehace, por tandas, las miniaturas de las fotos de las Creaciones que todavía son un recorte 3:4 (las de antes).
 * Solo mira las fotos que están en `medios`: no toca los Reels ni las imágenes de la landing y de las Categorías.
 * No guarda por dónde va: cada miniatura dice por sus medidas si ya está, así que se puede cortar y volver a empezar.
 */
final class Miniaturas
{
    /** @param float $segundos cuándo termina una tanda, lejos del límite de 30 segundos que suele tener PHP */
    public function __construct(private PDO $db, private ImageStore $imagenes, private float $segundos = 10)
    {
    }

    /**
     * Una tanda: al menos una foto y, después, todas las que entren en el tiempo. Si una falla, la informa y sigue.
     *
     * @param int $desde el `siguiente` de la tanda anterior; 0 para empezar
     * @return array{regeneradas: int, al_dia: int, fallidas: list<array{codigo: string, archivo: string, error: string}>, siguiente: ?int}
     *         `siguiente` es null cuando no quedan más fotos
     */
    public function regenerar(int $desde = 0): array
    {
        $limite = microtime(true) + $this->segundos;
        if ($desde === 0) {
            $this->imagenes->borrarTemporales();
        }

        $stmt = $this->db->prepare(
            "SELECT m.id, m.archivo, c.codigo FROM medios m JOIN creaciones c ON c.id = m.creacion_id
             WHERE m.tipo = 'foto' AND m.id > ? ORDER BY m.id"
        );
        $stmt->execute([$desde]);
        $fotos = $stmt->fetchAll();

        $tanda = ['regeneradas' => 0, 'al_dia' => 0, 'fallidas' => [], 'siguiente' => null];
        foreach ($fotos as $i => $foto) {
            try {
                $tanda[$this->imagenes->regenerarMiniatura($foto['archivo']) ? 'regeneradas' : 'al_dia']++;
            } catch (\Throwable $e) {
                $tanda['fallidas'][] = ['codigo' => $foto['codigo'], 'archivo' => $foto['archivo'], 'error' => $e->getMessage()];
            }
            if (isset($fotos[$i + 1]) && microtime(true) >= $limite) {
                $tanda['siguiente'] = (int) $foto['id'];
                break;
            }
        }

        return $tanda;
    }
}
