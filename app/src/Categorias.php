<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * Las Categorías y sus Subcategorías, como las edita el admin. Las Categorías se crean, renombran, reordenan
 * y cambian su intro e imagen, pero no se borran. Las Subcategorías se crean, renombran, reordenan, ocultan,
 * cambian su intro y se borran solo si no tienen Creaciones. Los slugs se generan al crear y no cambian.
 */
final class Categorias
{
    /** Ancho sobre alto de la imagen de una Categoría (ver ImageStore::storeRecorte) */
    public const PROPORCION_IMAGEN = 5 / 2;

    private const TIENE_CREACIONES = 'Tiene Creaciones: no se puede borrar. Ocultala o mové sus Creaciones.';

    /** Las rutas de /catalogo que no pueden ser una Categoría (ver routes.php) */
    private const RESERVADOS = ['producto', 'buscar'];

    public function __construct(private PDO $db)
    {
    }

    /**
     * Todas las Categorías en el orden del admin, con `cantidad` = Creaciones Publicadas
     * y `subcategorias` = todas sus Subcategorías en orden (también las ocultas).
     */
    public function todas(): array
    {
        $categorias = [];
        foreach ($this->db->query(
            "SELECT cat.*,
                (SELECT COUNT(DISTINCT c.id)
                 FROM clasificaciones cl JOIN creaciones c ON c.id = cl.creacion_id
                 WHERE cl.categoria_id = cat.id AND c.estado = 'publicada') AS cantidad
             FROM categorias cat
             ORDER BY cat.orden, cat.id"
        ) as $categoria) {
            $categorias[$categoria['id']] = $categoria + ['subcategorias' => []];
        }
        foreach ($this->db->query('SELECT * FROM subcategorias ORDER BY orden, id') as $sub) {
            $categorias[$sub['categoria_id']]['subcategorias'][] = $sub;
        }

        return array_values($categorias);
    }

    /**
     * La Categoría con `cantidad` = Creaciones Publicadas y `subcategorias` = todas sus Subcategorías en orden,
     * cada una con `creaciones` = cuántas Creaciones la tienen en su Clasificación (también las Ocultas). Null si no existe.
     */
    public function una(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT cat.*,
                (SELECT COUNT(DISTINCT c.id)
                 FROM clasificaciones cl JOIN creaciones c ON c.id = cl.creacion_id
                 WHERE cl.categoria_id = cat.id AND c.estado = 'publicada') AS cantidad
             FROM categorias cat WHERE cat.id = ?"
        );
        $stmt->execute([$id]);
        $categoria = $stmt->fetch();

        if ($categoria === false) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT sub.*, COUNT(DISTINCT cl.creacion_id) AS creaciones
             FROM subcategorias sub LEFT JOIN clasificaciones cl ON cl.subcategoria_id = sub.id
             WHERE sub.categoria_id = ?
             GROUP BY sub.id
             ORDER BY sub.orden, sub.id'
        );
        $stmt->execute([$id]);
        $categoria['subcategorias'] = $stmt->fetchAll();

        return $categoria;
    }

    /**
     * Crea una Categoría al final, con sus Subcategorías, y devuelve su id.
     * @param array{nombre: string, intro: ?string, imagen?: ?string} $datos
     * @param list<array{id: null, nombre: string, intro: ?string, visible: bool}> $subcategorias
     * @throws CategoriaInvalida sin crear nada
     */
    public function crear(array $datos, array $subcategorias = []): int
    {
        $errores = $this->errores(null, $datos, $subcategorias);
        if ($errores) {
            throw new CategoriaInvalida($errores);
        }

        return $this->enTransaccion(function () use ($datos, $subcategorias): int {
            $this->db->prepare(
                'INSERT INTO categorias (nombre, slug, orden, intro, imagen)
                 SELECT ?, ?, COALESCE(MAX(orden), 0) + 1, ?, ? FROM categorias'
            )->execute([
                trim($datos['nombre']),
                $this->slugLibre('SELECT 1 FROM categorias WHERE slug = ?', [], $datos['nombre'], 'categoria'),
                self::texto($datos['intro']),
                $datos['imagen'] ?? null,
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->escribirSubcategorias($id, $subcategorias);

            return $id;
        });
    }

    /**
     * Guarda el nombre y la intro de la Categoría y sus Subcategorías en el orden en que vienen: las que traen
     * `id` se actualizan (o se borran, con `borrar`) y las que no, se crean. Con `imagen` en `$datos`, también
     * cambia la imagen (null la quita). Todo o nada.
     *
     * @param array{nombre: string, intro: ?string, imagen?: ?string} $datos
     * @param list<array{id: ?int, nombre: string, intro: ?string, visible: bool, borrar?: bool}> $subcategorias
     * @return ?string la imagen que tenía, si cambió: ya no la usa nadie
     * @throws CategoriaInvalida sin tocar nada
     */
    public function guardar(int $id, array $datos, array $subcategorias): ?string
    {
        $errores = $this->errores($id, $datos, $subcategorias);
        if ($errores) {
            throw new CategoriaInvalida($errores);
        }

        return $this->enTransaccion(function () use ($id, $datos, $subcategorias): ?string {
            $this->db->prepare('UPDATE categorias SET nombre = ?, intro = ? WHERE id = ?')
                ->execute([trim($datos['nombre']), self::texto($datos['intro']), $id]);
            $this->escribirSubcategorias($id, $subcategorias);

            if (!array_key_exists('imagen', $datos)) {
                return null;
            }
            $anterior = $this->cambiarImagen($id, $datos['imagen']);

            return $anterior !== $datos['imagen'] ? $anterior : null;
        });
    }

    /**
     * Cambia solo la intro de una Categoría o, con `$subcategoria`, la de una de sus Subcategorías. Vacía (o solo
     * espacios) la quita: en el Catálogo no se muestra nada.
     * @return bool false si no existe (o la Subcategoría no es de esa Categoría), sin tocar nada
     */
    public function cambiarIntro(int $categoria, ?int $subcategoria, string $intro): bool
    {
        if ($this->lugar($categoria, $subcategoria) === null) {
            return false;
        }

        if ($subcategoria === null) {
            $this->db->prepare('UPDATE categorias SET intro = ? WHERE id = ?')->execute([self::texto($intro), $categoria]);
        } else {
            $this->db->prepare('UPDATE subcategorias SET intro = ? WHERE id = ? AND categoria_id = ?')
                ->execute([self::texto($intro), $subcategoria, $categoria]);
        }

        return true;
    }

    /**
     * La Categoría (o, con `$subcategoria`, una de sus Subcategorías) cuya intro se edita: `categoria` con su nombre y
     * slug, y `subcategoria` (null si es la de la Categoría) con su nombre, slug y visible; `intro` es la de la elegida.
     * Null si no existe o la Subcategoría no es de esa Categoría.
     * @return ?array{categoria: array, subcategoria: ?array, intro: ?string}
     */
    public function lugar(int $categoria, ?int $subcategoria): ?array
    {
        $stmt = $this->db->prepare('SELECT id, nombre, slug, intro FROM categorias WHERE id = ?');
        $stmt->execute([$categoria]);
        $cat = $stmt->fetch();
        if ($cat === false) {
            return null;
        }
        if ($subcategoria === null) {
            return ['categoria' => $cat, 'subcategoria' => null, 'intro' => $cat['intro']];
        }

        $stmt = $this->db->prepare('SELECT id, nombre, slug, visible, intro FROM subcategorias WHERE id = ? AND categoria_id = ?');
        $stmt->execute([$subcategoria, $categoria]);
        $sub = $stmt->fetch();

        return $sub === false ? null : ['categoria' => $cat, 'subcategoria' => $sub, 'intro' => $sub['intro']];
    }

    /**
     * Lo que impide guardar (o crear, con `$id` null) la Categoría, por ruta del campo: "nombre",
     * "subcategorias.2.nombre" o "subcategorias.2" (la Subcategoría entera, por ejemplo si no se puede borrar).
     * Las Subcategorías se cuentan por su posición en la lista.
     *
     * @return array<string, string> vacío si se puede guardar
     */
    public function errores(?int $id, array $datos, array $subcategorias): array
    {
        $actuales = $id !== null ? array_column($this->una($id)['subcategorias'] ?? [], null, 'id') : [];

        $errores = [];
        if (trim($datos['nombre']) === '') {
            $errores['nombre'] = 'Obligatorio.';
        }
        foreach (array_values($subcategorias) as $i => $sub) {
            $actual = $sub['id'] !== null ? $actuales[$sub['id']] ?? null : null;
            if ($sub['id'] !== null && $actual === null) {
                $errores["subcategorias.{$i}"] = 'No es una Subcategoría de esta Categoría.';
            } elseif ($sub['borrar'] ?? false) {
                if ($actual !== null && $actual['creaciones'] > 0) {
                    $errores["subcategorias.{$i}"] = self::TIENE_CREACIONES;
                }
            } elseif (trim($sub['nombre']) === '') {
                $errores["subcategorias.{$i}.nombre"] = 'Obligatorio.';
            }
        }

        return $errores;
    }

    /**
     * Actualiza, borra y crea las Subcategorías; el orden es el de la lista.
     * @throws CategoriaInvalida si una que se borra ya tiene Creaciones (por ejemplo, de una Importación que
     *         terminó mientras tanto): el que llama deshace la transacción
     */
    private function escribirSubcategorias(int $id, array $subcategorias): void
    {
        $orden = 0;
        foreach (array_values($subcategorias) as $i => $sub) {
            if ($sub['borrar'] ?? false) {
                if ($sub['id'] !== null) {
                    $borrar = $this->db->prepare(
                        'DELETE FROM subcategorias
                         WHERE id = ? AND NOT EXISTS (SELECT 1 FROM clasificaciones WHERE subcategoria_id = ?)'
                    );
                    $borrar->execute([$sub['id'], $sub['id']]);
                    if ($borrar->rowCount() === 0) {
                        throw new CategoriaInvalida(["subcategorias.{$i}" => self::TIENE_CREACIONES]);
                    }
                }
                continue;
            }

            $valores = [trim($sub['nombre']), self::texto($sub['intro']), (int) $sub['visible'], ++$orden];
            if ($sub['id'] !== null) {
                $this->db->prepare('UPDATE subcategorias SET nombre = ?, intro = ?, visible = ?, orden = ? WHERE id = ?')
                    ->execute([...$valores, $sub['id']]);
            } else {
                $slug = $this->slugLibre('SELECT 1 FROM subcategorias WHERE categoria_id = ? AND slug = ?', [$id], $sub['nombre'], 'subcategoria');
                $this->db->prepare('INSERT INTO subcategorias (nombre, intro, visible, orden, categoria_id, slug) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([...$valores, $id, $slug]);
            }
        }
    }

    private function enTransaccion(callable $escribir): mixed
    {
        $this->db->beginTransaction();
        try {
            $resultado = $escribir();
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $resultado;
    }

    /**
     * El nuevo orden de las Categorías del admin. En el Catálogo, Oportunidades va siempre última (ver Catalogo::categorias).
     * @param list<int> $ids todas las Categorías, cada una una vez
     * @throws CategoriaInvalida si no son exactamente todas
     */
    public function ordenar(array $ids): void
    {
        $ids = array_map('intval', array_values($ids));
        $todas = array_map('intval', $this->db->query('SELECT id FROM categorias')->fetchAll(PDO::FETCH_COLUMN));
        $ordenados = $ids;
        sort($ordenados);
        sort($todas);
        if ($ordenados !== $todas) {
            throw new CategoriaInvalida(['orden' => 'El orden tiene que tener todas las Categorías, una vez cada una.']);
        }

        $this->enTransaccion(function () use ($ids): void {
            $actualizar = $this->db->prepare('UPDATE categorias SET orden = ? WHERE id = ?');
            foreach ($ids as $i => $id) {
                $actualizar->execute([$i + 1, $id]);
            }
        });
    }

    /** Cambia (o quita, con null) la imagen 5:2 de la Categoría y devuelve la que tenía. */
    public function cambiarImagen(int $id, ?string $imagen): ?string
    {
        $stmt = $this->db->prepare('SELECT imagen FROM categorias WHERE id = ?');
        $stmt->execute([$id]);
        $anterior = $stmt->fetchColumn();
        $this->db->prepare('UPDATE categorias SET imagen = ? WHERE id = ?')->execute([$imagen, $id]);

        return $anterior ?: null;
    }

    /** Un texto opcional: vacío es null */
    private static function texto(?string $texto): ?string
    {
        $texto = trim(str_replace("\r\n", "\n", (string) $texto));

        return $texto === '' ? null : $texto;
    }

    /**
     * "Flores" → "flores" o, si ya existe (o es una ruta reservada), "flores-2".
     * @param string $existe consulta que da una fila si el slug (último parámetro) ya está usado
     */
    private function slugLibre(string $existe, array $parametros, string $nombre, string $siNoHay): string
    {
        $base = Catalogo::slug($nombre) ?: $siNoHay;

        $stmt = $this->db->prepare($existe);
        $slug = $base;
        for ($n = 2; in_array($slug, self::RESERVADOS, true) || ($stmt->execute([...$parametros, $slug]) && $stmt->fetchColumn()); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
