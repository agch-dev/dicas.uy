<?php

declare(strict_types=1);

namespace App\Landing;

use PDO;

/**
 * La carga inicial de la hoja «Textos web» de la planilla (app/seeds/textos_web.php), una sola vez y sin pasar por
 * la Importación: las intros de Categorías y Subcategorías, por nombre, el texto de «Sobre mis creaciones» y
 * «Cómo comprar», que es la primera de las Preguntas frecuentes.
 */
final class TextosWeb
{
    /** Los textos generales que carga, con el nombre que lleva en el informe */
    private const GENERALES = ['sobre' => 'Sobre mis creaciones', 'como_comprar' => 'Cómo comprar'];

    public function __construct(private PDO $db, private Contenido $contenido)
    {
    }

    /**
     * Solo completa lo vacío: no pisa un texto ya editado en el admin. Correrlo de nuevo no cambia nada.
     * @param array{generales: array{sobre?: string, como_comprar?: string},
     *              intros: list<array{categoria: string, subcategoria: ?string, intro: string}>} $textos
     * @return array{cargados: list<string>, ya_tenian: list<string>, no_encontrados: list<string>, sin_contenido: list<string>}
     *         con «Categoría», «Categoría › Subcategoría» o el nombre del texto general. `sin_contenido`: los textos
     *         generales que no se pudieron cargar porque todavía no hay contenido de la landing (cargar-contenido-landing.php)
     */
    public function cargar(array $textos): array
    {
        $informe = ['cargados' => [], 'ya_tenian' => [], 'no_encontrados' => [], 'sin_contenido' => []];

        foreach ($textos['intros'] as $texto) {
            $nombre = $texto['subcategoria'] === null ? $texto['categoria'] : "{$texto['categoria']} › {$texto['subcategoria']}";
            $id = $this->buscar($texto['categoria'], $texto['subcategoria']);
            if ($id === null) {
                $informe['no_encontrados'][] = $nombre;
                continue;
            }

            // El admin guarda NULL una intro vacía (Categorias::texto)
            $tabla = $texto['subcategoria'] === null ? 'categorias' : 'subcategorias';
            $completar = $this->db->prepare("UPDATE {$tabla} SET intro = ? WHERE id = ? AND (intro IS NULL OR intro = '')");
            $completar->execute([$texto['intro'], $id]);
            $informe[$completar->rowCount() > 0 ? 'cargados' : 'ya_tenian'][] = $nombre;
        }

        $this->cargarGenerales($textos['generales'], $informe);

        return $informe;
    }

    /** @throws DocumentoInvalido si el documento guardado no pasa la validación de hoy: no guarda nada */
    private function cargarGenerales(array $generales, array &$informe): void
    {
        $nombres = array_intersect_key(self::GENERALES, $generales);
        if (!$nombres) {
            return;
        }

        // De la base y no del snapshot, que trae en las tarjetas los datos de sus Categorías: guardados, quedarían fijos
        $documento = $this->contenido->deLaBase();
        if ($documento === null) {
            // Van en el documento, que todavía no existe: hay que volver a correrlo después de la carga de la landing
            $informe['sin_contenido'] = array_values($nombres);

            return;
        }

        $vacios = array_filter([
            'sobre' => trim($documento['sobre']['texto']) === '',
            // Con alguna pregunta ya cargada, la lista es la del admin
            'como_comprar' => $documento['preguntas'] === [],
        ]);
        $completar = array_intersect_key($nombres, $vacios);
        array_push($informe['ya_tenian'], ...array_values(array_diff_key($nombres, $vacios)));
        if (!$completar) {
            return;
        }

        if (isset($completar['sobre'])) {
            $documento['sobre']['texto'] = $generales['sobre'];
        }
        if (isset($completar['como_comprar'])) {
            $documento['preguntas'] = [['pregunta' => Contenido::COMO_COMPRAR, 'respuesta' => $generales['como_comprar']]];
        }

        // Si el seed no trae «Sobre mis creaciones», sigue vacío como lo dejó la carga inicial de la landing
        $this->contenido->guardar($documento, vacios: CargaInicial::VACIOS);
        array_push($informe['cargados'], ...array_values($completar));
    }

    /** El id de la Categoría o, con $subcategoria, el de esa Subcategoría dentro de ella («Otros» está en varias) */
    private function buscar(string $categoria, ?string $subcategoria): ?int
    {
        if ($subcategoria === null) {
            $consulta = $this->db->prepare('SELECT id FROM categorias WHERE nombre = ?');
            $consulta->execute([$categoria]);
        } else {
            $consulta = $this->db->prepare(
                'SELECT s.id FROM subcategorias s JOIN categorias c ON c.id = s.categoria_id WHERE c.nombre = ? AND s.nombre = ?'
            );
            $consulta->execute([$categoria, $subcategoria]);
        }
        $id = $consulta->fetchColumn();

        return $id === false ? null : (int) $id;
    }
}
