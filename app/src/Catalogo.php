<?php

declare(strict_types=1);

namespace App;

use DomainException;
use PDO;

/** Las Creaciones del Catálogo, sus Categorías y su Clasificación, para el sitio público y el admin. */
final class Catalogo
{
    /** Los estados de una Creación (ver Vistas::ESTADOS) */
    public const PUBLICADA = 'publicada';
    public const OCULTA = 'oculta';

    /**
     * La Portada de la Creación `c`: su foto de menor posición (un Reel nunca es la Portada).
     * Se usa como columna: «… AS portada».
     */
    public const PORTADA = "(SELECT m.archivo FROM medios m
             WHERE m.creacion_id = c.id AND m.tipo = 'foto'
             ORDER BY m.posicion, m.id LIMIT 1)";

    /** El slug de Oportunidades, que en el Catálogo va siempre última y con su propia bajada */
    public const OPORTUNIDADES = 'oportunidades';

    /** Con menos Creaciones que estas, el detalle no recomienda ninguna: la sección quedaría pobre */
    private const MINIMO_PARECIDAS = 3;

    /** Las columnas de `creaciones` que se cargan a mano o por Importación (el slug se genera). */
    public const CAMPOS = [
        'codigo', 'nombre', 'descripcion_corta', 'descripcion_larga', 'medidas', 'precio',
        'estado', 'disponibilidad', 'destacada', 'fotos_con_ia',
    ];

    /** Los CAMPOS que son sí o no; los demás son texto. */
    public const BOOLEANOS = ['destacada', 'fotos_con_ia'];

    /**
     * Lo que necesita la tarjeta de cada Creación en una lista: sus datos, su Portada y su Clasificación principal.
     * Una Subcategoría oculta no sale en el Catálogo: la tarjeta muestra su Categoría.
     */
    private const LISTADO = "
        SELECT c.*, " . self::PORTADA . " AS portada,
            cp.nombre AS categoria_principal, cp.slug AS categoria_principal_slug,
            sp.nombre AS subcategoria_principal, sp.slug AS subcategoria_principal_slug
        FROM creaciones c
        JOIN clasificaciones principal ON principal.creacion_id = c.id AND principal.posicion = 0
        JOIN categorias cp ON cp.id = principal.categoria_id
        LEFT JOIN subcategorias sp ON sp.id = principal.subcategoria_id AND sp.visible";

    /**
     * Se suma a LISTADO para quedarse con las Creaciones que aparecen en una Categoría (y Subcategoría, si no es null).
     * `aca.posicion` es su mejor lugar en esa Clasificación: 0 si es la principal. Parámetros: categoría, subcategoría dos veces.
     */
    private const EN_CLASIFICACION = "
        JOIN (
            SELECT cl.creacion_id, MIN(cl.posicion) AS posicion
            FROM clasificaciones cl
            JOIN categorias cat ON cat.id = cl.categoria_id
            LEFT JOIN subcategorias sub ON sub.id = cl.subcategoria_id
            WHERE cat.slug = ? AND (? IS NULL OR sub.slug = ?)
            GROUP BY cl.creacion_id
        ) aca ON aca.creacion_id = c.id";

    /** El orden fijo de una lista (ver creaciones). `aca` es el lugar de la Creación `c` en esa Clasificación. */
    private const ORDEN = 'aca.posicion = 0 AND c.destacada DESC, aca.posicion = 0 DESC, c.created_at DESC, c.id DESC';

    public function __construct(private PDO $db)
    {
    }

    /** Cuántas Creaciones hay, Publicadas y Ocultas. */
    public function total(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM creaciones')->fetchColumn();
    }

    /** Las Categorías en orden (Oportunidades siempre última), con `cantidad` = Creaciones Publicadas e `imagen` (null = placeholder). */
    public function categorias(): array
    {
        $stmt = $this->db->prepare(
            "SELECT cat.*,
                (SELECT COUNT(DISTINCT c.id)
                 FROM clasificaciones cl JOIN creaciones c ON c.id = cl.creacion_id
                 WHERE cl.categoria_id = cat.id AND c.estado = 'publicada') AS cantidad
             FROM categorias cat
             ORDER BY cat.slug = ?, cat.orden, cat.id"
        );
        $stmt->execute([self::OPORTUNIDADES]);

        return $stmt->fetchAll();
    }

    /**
     * La Categoría con `subcategorias` = sus Subcategorías visibles y con Creaciones Publicadas, en orden, con su
     * `cantidad` y su `portada`: la de la primera Creación de su lista que tenga foto (null si ninguna tiene).
     * Null si no existe.
     */
    public function categoria(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM categorias WHERE slug = ?');
        $stmt->execute([$slug]);
        $categoria = $stmt->fetch();

        if ($categoria === false) {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT sub.*, COUNT(DISTINCT c.id) AS cantidad,
                (SELECT m.archivo
                 FROM clasificaciones aca
                 JOIN creaciones c ON c.id = aca.creacion_id AND c.estado = 'publicada'
                 JOIN medios m ON m.creacion_id = c.id AND m.tipo = 'foto'
                 WHERE aca.subcategoria_id = sub.id
                 ORDER BY " . self::ORDEN . ", m.posicion, m.id
                 LIMIT 1) AS portada
             FROM subcategorias sub
             JOIN clasificaciones cl ON cl.subcategoria_id = sub.id
             JOIN creaciones c ON c.id = cl.creacion_id AND c.estado = 'publicada'
             WHERE sub.categoria_id = ? AND sub.visible
             GROUP BY sub.id
             ORDER BY sub.orden, sub.id"
        );
        $stmt->execute([$categoria['id']]);
        $categoria['subcategorias'] = $stmt->fetchAll();

        return $categoria;
    }

    /**
     * Todas las Categorías en orden, cada una con `subcategorias` = todas sus Subcategorías en orden (también
     * las no visibles), solo con nombre y slug. Es lo que necesita la Importación para ubicar la Clasificación.
     *
     * @return list<array{nombre: string, slug: string, subcategorias: list<array{nombre: string, slug: string}>}>
     */
    public function estructura(): array
    {
        $estructura = [];
        foreach ($this->db->query('SELECT id, nombre, slug FROM categorias ORDER BY orden, id') as $categoria) {
            $estructura[$categoria['id']] = ['nombre' => $categoria['nombre'], 'slug' => $categoria['slug'], 'subcategorias' => []];
        }
        foreach ($this->db->query('SELECT categoria_id, nombre, slug FROM subcategorias ORDER BY orden, id') as $sub) {
            $estructura[$sub['categoria_id']]['subcategorias'][] = ['nombre' => $sub['nombre'], 'slug' => $sub['slug']];
        }

        return array_values($estructura);
    }

    /**
     * Todos los lugares posibles de una Clasificación, en orden, por su clave: «categoría» o «categoría/subcategoría»
     * (slugs). `texto` es «Accesorios › Collares» y `corto`, «Collares» (o el nombre de la Categoría sola).
     *
     * @return array<string, array{texto: string, corto: string}>
     */
    public function lugares(): array
    {
        return self::lugaresDe($this->estructura());
    }

    /**
     * Como lugares, a partir de una estructura ya leída.
     *
     * @param list<array{nombre: string, slug: string, subcategorias: list<array{nombre: string, slug: string}>}> $estructura como estructura()
     * @return array<string, array{texto: string, corto: string}>
     */
    public static function lugaresDe(array $estructura): array
    {
        $lugares = [];
        foreach ($estructura as $categoria) {
            $lugares[$categoria['slug']] = ['texto' => $categoria['nombre'], 'corto' => $categoria['nombre']];
            foreach ($categoria['subcategorias'] as $sub) {
                $lugares["{$categoria['slug']}/{$sub['slug']}"] = ['texto' => "{$categoria['nombre']} › {$sub['nombre']}", 'corto' => $sub['nombre']];
            }
        }

        return $lugares;
    }

    /**
     * Las Creaciones Publicadas de una Categoría (o de una de sus Subcategorías) en el orden fijo:
     * las Destacadas que la tienen como Clasificación principal, las demás que la tienen como principal
     * y las que la tienen como secundaria. Dentro de cada grupo, las más recientes primero.
     */
    public function creaciones(string $categoria, ?string $subcategoria = null): array
    {
        $stmt = $this->db->prepare(
            self::LISTADO . self::EN_CLASIFICACION . "
             WHERE c.estado = 'publicada'
             ORDER BY " . self::ORDEN
        );
        $stmt->execute([$categoria, $subcategoria, $subcategoria]);

        return $stmt->fetchAll();
    }

    /**
     * Las Creaciones Publicadas que tienen todas las palabras de la búsqueda en su nombre, su Código, sus descripciones
     * o los nombres de las Categorías y Subcategorías donde aparecen (no las Subcategorías ocultas, que no se ven).
     * Primero las que las tienen todas en el nombre o el Código; dentro de cada grupo, las Destacadas y las más recientes.
     */
    public function buscar(Busqueda $busqueda): array
    {
        if ($busqueda->palabras === []) {
            return [];
        }
        [$enNombre, $patronesNombre] = $busqueda->condicion("CONCAT_WS(' ', c.nombre, c.codigo)");
        [$enTodo, $patronesTodo] = $busqueda->condicion("CONCAT_WS(' ', c.nombre, c.codigo, c.descripcion_corta, c.descripcion_larga, lugares.nombres)");
        $stmt = $this->db->prepare(
            self::LISTADO . "
             JOIN (
                SELECT cl.creacion_id, GROUP_CONCAT(CONCAT_WS(' ', cat.nombre, sub.nombre) SEPARATOR ' ') AS nombres
                FROM clasificaciones cl
                JOIN categorias cat ON cat.id = cl.categoria_id
                LEFT JOIN subcategorias sub ON sub.id = cl.subcategoria_id AND sub.visible
                GROUP BY cl.creacion_id
             ) lugares ON lugares.creacion_id = c.id
             WHERE c.estado = 'publicada' AND {$enTodo}
             ORDER BY {$enNombre} DESC, c.destacada DESC, c.created_at DESC, c.id DESC"
        );
        $stmt->execute([...$patronesTodo, ...$patronesNombre]);

        return $stmt->fetchAll();
    }

    /**
     * Las Categorías y Subcategorías visibles, con Creaciones Publicadas, cuyo nombre tiene todas las palabras de la
     * búsqueda: primero las Categorías, en su orden. `subcategoria` y `subcategoria_slug` son null en una Categoría.
     *
     * @return list<array{categoria: string, categoria_slug: string, subcategoria: ?string, subcategoria_slug: ?string, cantidad: int}>
     */
    public function buscarLugares(Busqueda $busqueda): array
    {
        if ($busqueda->palabras === []) {
            return [];
        }
        [$enCategoria, $patrones] = $busqueda->condicion('cat.nombre');
        [$enSubcategoria] = $busqueda->condicion('sub.nombre');
        $publicadas = "JOIN creaciones c ON c.id = cl.creacion_id AND c.estado = 'publicada'";
        $stmt = $this->db->prepare(
            "SELECT categoria, categoria_slug, subcategoria, subcategoria_slug, cantidad FROM (
                SELECT cat.nombre AS categoria, cat.slug AS categoria_slug, NULL AS subcategoria, NULL AS subcategoria_slug,
                    COUNT(DISTINCT c.id) AS cantidad, cat.orden AS orden, cat.id AS id, 0 AS orden_sub, 0 AS id_sub
                FROM categorias cat
                JOIN clasificaciones cl ON cl.categoria_id = cat.id
                {$publicadas}
                WHERE {$enCategoria}
                GROUP BY cat.id
                UNION ALL
                SELECT cat.nombre, cat.slug, sub.nombre, sub.slug, COUNT(DISTINCT c.id), cat.orden, cat.id, sub.orden, sub.id
                FROM subcategorias sub
                JOIN categorias cat ON cat.id = sub.categoria_id
                JOIN clasificaciones cl ON cl.subcategoria_id = sub.id
                {$publicadas}
                WHERE sub.visible AND {$enSubcategoria}
                GROUP BY sub.id
             ) lugares
             ORDER BY subcategoria IS NOT NULL, orden, id, orden_sub, id_sub"
        );
        $stmt->execute([...$patrones, ...$patrones]);

        return $stmt->fetchAll();
    }

    /**
     * Las que se recomiendan en el detalle de `$creacion`: hasta `$cuantas` Creaciones Publicadas de su Clasificación
     * principal, sin ella, al azar (distintas en cada llamada). Las Sin stock solo completan si las demás no alcanzan.
     * Con menos de MINIMO_PARECIDAS no se recomienda ninguna.
     *
     * @param array $creacion una Creación de porSlug o porCodigo
     */
    public function parecidas(array $creacion, int $cuantas = 4): array
    {
        $principal = $creacion['clasificacion'][0];
        $stmt = $this->db->prepare(
            self::LISTADO . self::EN_CLASIFICACION . "
             WHERE c.estado = 'publicada' AND c.id <> ?
             ORDER BY c.disponibilidad = 'sin_stock', RAND()
             LIMIT {$cuantas}"
        );
        $stmt->execute([
            $principal['categoria_slug'], $principal['subcategoria_slug'], $principal['subcategoria_slug'], $creacion['id'],
        ]);
        $parecidas = $stmt->fetchAll();

        return count($parecidas) < self::MINIMO_PARECIDAS ? [] : $parecidas;
    }

    /**
     * La Creación con su `portada`, su `clasificacion` (en orden, la primera es la principal) y sus `medios`
     * (primero las fotos y después los Reels). Null si no existe. Incluye las Ocultas.
     */
    public function porSlug(string $slug): ?array
    {
        return $this->una('slug', $slug);
    }

    /** Como porSlug, buscando por Código. */
    public function porCodigo(string $codigo): ?array
    {
        return $this->una('codigo', $codigo);
    }

    /** Como porSlug, buscando por id: el admin la encuentra así aunque cambie su Código. */
    public function porId(int $id): ?array
    {
        return $this->una('id', (string) $id);
    }

    /**
     * El archivo de cada medio que llegó por el Takeout, por el hash de su original (el que guarda el historial).
     * Los hashes que ya no tiene ningún medio no están.
     *
     * @param list<string> $hashes
     * @return array<string, string>
     */
    public function archivosDeMedios(array $hashes): array
    {
        if ($hashes === []) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT hash, archivo FROM medios WHERE hash IN (' . implode(', ', array_fill(0, count($hashes), '?')) . ')'
        );
        $stmt->execute(array_values($hashes));

        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Crea una Creación y devuelve su id. El slug se genera acá, a partir del nombre, y no cambia después.
     * Si ya hay una transacción abierta (por ejemplo, para registrar su Cambio), corre dentro de ella.
     *
     * @param array<string, mixed> $datos columnas de `creaciones` (codigo y nombre obligatorios)
     * @param list<array{categoria: string, subcategoria: ?string}> $clasificacion slugs, la primera es la principal
     */
    public function crear(array $datos, array $clasificacion): int
    {
        $datos = array_intersect_key($datos, array_flip(self::CAMPOS));
        if (trim((string) ($datos['nombre'] ?? '')) === '') {
            throw new DomainException('La Creación necesita un nombre.');
        }
        if ($clasificacion === []) {
            throw new DomainException("La Creación «{$datos['nombre']}» necesita al menos una Clasificación.");
        }
        $datos['slug'] = $this->slugLibre($datos['nombre']);

        return $this->enTransaccion(function () use ($datos, $clasificacion) {
            $columnas = implode(', ', array_keys($datos));
            $marcas = implode(', ', array_fill(0, count($datos), '?'));
            $this->db->prepare("INSERT INTO creaciones ({$columnas}) VALUES ({$marcas})")
                ->execute(self::paraLaBase(array_values($datos)));
            $id = (int) $this->db->lastInsertId();
            $this->guardarClasificacion($id, $clasificacion);

            return $id;
        });
    }

    /**
     * Cambia los valores de una Creación. Solo se tocan las columnas que vienen en `$datos`, y la Clasificación
     * y los medios si no son null; cada uno se reemplaza entero. El slug no cambia.
     *
     * @param array<string, mixed> $datos columnas de `creaciones`
     * @param ?list<array{categoria: string, subcategoria: ?string}> $clasificacion slugs, la primera es la principal
     * @param ?list<array{tipo: string, archivo: string, hash: ?string}> $medios en orden: las fotos y después los Reels
     */
    public function actualizar(int $id, array $datos, ?array $clasificacion = null, ?array $medios = null): void
    {
        $datos = array_intersect_key($datos, array_flip(self::CAMPOS));
        if (array_key_exists('nombre', $datos) && trim((string) $datos['nombre']) === '') {
            throw new DomainException('La Creación necesita un nombre.');
        }
        if ($clasificacion === []) {
            throw new DomainException('La Creación necesita al menos una Clasificación.');
        }

        $this->enTransaccion(function () use ($id, $datos, $clasificacion, $medios) {
            if ($datos !== []) {
                $columnas = implode(', ', array_map(fn ($columna) => "{$columna} = ?", array_keys($datos)));
                $this->db->prepare("UPDATE creaciones SET {$columnas} WHERE id = ?")
                    ->execute([...self::paraLaBase(array_values($datos)), $id]);
            }
            if ($clasificacion !== null) {
                $this->db->prepare('DELETE FROM clasificaciones WHERE creacion_id = ?')->execute([$id]);
                $this->guardarClasificacion($id, $clasificacion);
            }
            if ($medios !== null) {
                $this->db->prepare('DELETE FROM medios WHERE creacion_id = ?')->execute([$id]);
                $insertar = $this->db->prepare(
                    'INSERT INTO medios (creacion_id, tipo, archivo, hash, posicion) VALUES (?, ?, ?, ?, ?)'
                );
                foreach (array_values($medios) as $posicion => $medio) {
                    $insertar->execute([$id, $medio['tipo'], $medio['archivo'], $medio['hash'] ?? null, $posicion]);
                }
            }
        });
    }

    /** Corre `$escribir` en una transacción, o en la del que llama si ya hay una abierta. */
    private function enTransaccion(callable $escribir): mixed
    {
        if ($this->db->inTransaction()) {
            return $escribir();
        }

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

    /** @param list<array{categoria: string, subcategoria: ?string}> $clasificacion */
    private function guardarClasificacion(int $id, array $clasificacion): void
    {
        $insertar = $this->db->prepare(
            'INSERT INTO clasificaciones (creacion_id, categoria_id, subcategoria_id, posicion) VALUES (?, ?, ?, ?)'
        );
        foreach (array_values($clasificacion) as $posicion => $lugar) {
            [$categoriaId, $subcategoriaId] = $this->idsDe($lugar['categoria'], $lugar['subcategoria'] ?? null);
            $insertar->execute([$id, $categoriaId, $subcategoriaId, $posicion]);
        }
    }

    private static function paraLaBase(array $valores): array
    {
        return array_map(fn ($valor) => is_bool($valor) ? (int) $valor : $valor, $valores);
    }

    private function una(string $columna, string $valor): ?array
    {
        $stmt = $this->db->prepare("SELECT c.*, " . self::PORTADA . " AS portada FROM creaciones c WHERE c.{$columna} = ?");
        $stmt->execute([$valor]);
        $creacion = $stmt->fetch();

        if ($creacion === false) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT cl.posicion,
                cat.nombre AS categoria, cat.slug AS categoria_slug,
                sub.nombre AS subcategoria, sub.slug AS subcategoria_slug, sub.visible AS subcategoria_visible
             FROM clasificaciones cl
             JOIN categorias cat ON cat.id = cl.categoria_id
             LEFT JOIN subcategorias sub ON sub.id = cl.subcategoria_id
             WHERE cl.creacion_id = ?
             ORDER BY cl.posicion'
        );
        $stmt->execute([$creacion['id']]);
        $creacion['clasificacion'] = $stmt->fetchAll();

        $stmt = $this->db->prepare(
            "SELECT * FROM medios WHERE creacion_id = ? ORDER BY tipo = 'reel', posicion, id"
        );
        $stmt->execute([$creacion['id']]);
        $creacion['medios'] = $stmt->fetchAll();

        return $creacion;
    }

    /** @return array{0: int, 1: ?int} ids de la Categoría y de la Subcategoría */
    private function idsDe(string $categoria, ?string $subcategoria): array
    {
        $stmt = $this->db->prepare(
            'SELECT cat.id, sub.id
             FROM categorias cat LEFT JOIN subcategorias sub ON sub.categoria_id = cat.id AND sub.slug = ?
             WHERE cat.slug = ?'
        );
        $stmt->execute([$subcategoria, $categoria]);
        $ids = $stmt->fetch(PDO::FETCH_NUM);

        if ($ids === false || ($subcategoria !== null && $ids[1] === null)) {
            throw new DomainException("No existe la Clasificación «{$categoria}» › «{$subcategoria}».");
        }

        return [$ids[0], $ids[1]];
    }

    /** "Objetos útiles" → "objetos-utiles": la forma de los slugs de Creaciones y Categorías */
    public static function slug(string $nombre): string
    {
        $texto = strtr(mb_strtolower($nombre), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim(preg_replace('/[^a-z0-9]+/', '-', $texto), '-');
    }

    /** "Collar Ñandú" → "collar-nandu" (o "collar-nandu-2" si ya existe) */
    private function slugLibre(string $nombre): string
    {
        $base = self::slug($nombre) ?: 'creacion';

        $existe = $this->db->prepare('SELECT 1 FROM creaciones WHERE slug = ?');
        $slug = $base;
        for ($n = 2; $existe->execute([$slug]) && $existe->fetchColumn(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
