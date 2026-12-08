<?php

declare(strict_types=1);

namespace App\Landing;

use PDO;

/**
 * La carga inicial de la hoja «Textos web» de la planilla (app/seeds/textos_web.php), una sola vez y sin pasar por
 * la Importación: las intros de Categorías y Subcategorías, por nombre, y «Sobre nuestras creaciones» y «Cómo comprar».
 */
final class TextosWeb
{
    /** Los textos generales que carga, con el nombre que lleva en el informe */
    private const GENERALES = ['sobre' => 'Sobre nuestras creaciones', 'como_comprar' => 'Cómo comprar'];

    public function __construct(private PDO $db, private Contenido $contenido)
    {
    }

    /**
     * Solo completa lo vacío: no pisa un texto ya editado en el admin. Correrlo de nuevo no cambia nada.
     * @param array{catalogo: array{sobre?: string, como_comprar?: string},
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

        $this->cargarGenerales($textos['catalogo'], $informe);

        return $informe;
    }

    /** @throws DocumentoInvalido si el documento guardado no pasa la validación de hoy: no guarda nada */
    private function cargarGenerales(array $generales, array &$informe): void
    {
        $nombres = array_intersect_key(self::GENERALES, $generales);
        if (!$nombres) {
            return;
        }

        try {
            $documento = $this->contenido->documento();
        } catch (SinContenido) {
            // Van en el documento, que todavía no existe: hay que volver a correrlo después de la carga de la landing
            $informe['sin_contenido'] = array_values($nombres);

            return;
        }

        $completados = 0;
        foreach ($nombres as $campo => $nombre) {
            if (trim($documento['catalogo'][$campo]) !== '') {
                $informe['ya_tenian'][] = $nombre;
                continue;
            }
            $documento['catalogo'][$campo] = $generales[$campo];
            $informe['cargados'][] = $nombre;
            $completados++;
        }
        if ($completados === 0) {
            return;
        }

        // Si el seed no trae alguno de los dos, sigue vacío como lo dejó la carga inicial de la landing
        $vacios = [];
        foreach (array_keys(self::GENERALES) as $campo) {
            if (trim($documento['catalogo'][$campo]) === '') {
                $vacios[] = "catalogo.{$campo}";
            }
        }
        $this->contenido->guardar($documento, vacios: $vacios);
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
