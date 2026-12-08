<?php

declare(strict_types=1);

namespace App;

use DomainException;
use PDO;
use PDOException;

/**
 * Las Creaciones como las lista, da de alta y edita el admin. Cada guardado registra un Cambio de origen admin en la misma
 * transacción (si cambió algo). No se borran: se ocultan. El Código es único y se puede cambiar.
 * Lo que muestra la landing depende de las Creaciones: después de guardar, el que llama regenera su snapshot.
 */
final class Creaciones
{
    /** Los campos de texto opcionales: vacíos se guardan como null */
    private const OPCIONALES = ['descripcion_corta', 'descripcion_larga', 'medidas', 'precio'];

    /** Los filtros del listado (chips), en orden; su condición está en condicion() */
    public const FILTROS = ['todas', 'publicadas', 'ocultas', 'destacadas', 'sin-stock', 'sin-fotos'];

    public function __construct(private PDO $db, private Catalogo $catalogo, private Cambios $cambios)
    {
    }

    /**
     * Las Creaciones del listado del admin, de la más nueva a la más vieja, con su `portada`, cuántas `fotos` tiene
     * y su Clasificación principal (`categoria_principal` y `subcategoria_principal`, aunque esté oculta).
     *
     * @param array{buscar?: string, categoria?: string, disponibilidad?: string, filtro?: string} $filtros `buscar`
     *        en el nombre o el Código, `categoria` (slug) en cualquier lugar de la Clasificación y `filtro`, uno de FILTROS
     */
    public function listado(array $filtros): array
    {
        [$donde, $parametros] = self::donde($filtros);
        [$filtro, $deFiltro] = self::condicion($filtros['filtro'] ?? 'todas');
        $stmt = $this->db->prepare(
            "SELECT c.id, c.codigo, c.nombre, c.estado, c.disponibilidad, c.destacada, c.precio,
                " . Catalogo::PORTADA . " AS portada,
                (SELECT COUNT(*) FROM medios m WHERE m.creacion_id = c.id AND m.tipo = 'foto') AS fotos,
                cat.nombre AS categoria_principal, sub.nombre AS subcategoria_principal
             FROM creaciones c
             LEFT JOIN clasificaciones principal ON principal.creacion_id = c.id AND principal.posicion = 0
             LEFT JOIN categorias cat ON cat.id = principal.categoria_id
             LEFT JOIN subcategorias sub ON sub.id = principal.subcategoria_id
             WHERE {$donde} AND {$filtro}
             ORDER BY c.created_at DESC, c.id DESC"
        );
        $stmt->execute([...$parametros, ...$deFiltro]);

        return array_map(fn (array $fila) => ['destacada' => (bool) $fila['destacada']] + $fila, $stmt->fetchAll());
    }

    /**
     * Cuántas Creaciones muestra cada filtro de FILTROS con la búsqueda, la Categoría y la Disponibilidad de `$filtros`
     * (el filtro elegido no cuenta: cada chip dice cuántas habría si se lo elige).
     *
     * @return array<string, int>
     */
    public function contadores(array $filtros): array
    {
        [$donde, $parametros] = self::donde($filtros);
        $sumas = [];
        $deSumas = [];
        foreach (self::FILTROS as $filtro) {
            [$condicion, $deCondicion] = self::condicion($filtro);
            $sumas[] = "COALESCE(SUM({$condicion}), 0)";
            array_push($deSumas, ...$deCondicion);
        }
        $stmt = $this->db->prepare('SELECT ' . implode(', ', $sumas) . " FROM creaciones c WHERE {$donde}");
        $stmt->execute([...$deSumas, ...$parametros]);

        return array_combine(self::FILTROS, array_map('intval', $stmt->fetch(PDO::FETCH_NUM)));
    }

    /** @return array{total: int, publicadas: int, ocultas: int} todas las Creaciones, sin filtros */
    public function resumen(): array
    {
        $contadores = $this->contadores([]);

        return ['total' => $contadores['todas'], 'publicadas' => $contadores['publicadas'], 'ocultas' => $contadores['ocultas']];
    }

    /**
     * La condición de un filtro de FILTROS (uno desconocido es «todas») y sus parámetros. «Sin stock» y «sin fotos»
     * cuentan solo las Publicadas: son las que se ven así en el Catálogo.
     *
     * @return array{string, list<string>}
     */
    private static function condicion(string $filtro): array
    {
        $publicada = 'c.estado = ?';
        $p = Catalogo::PUBLICADA;

        return match ($filtro) {
            'publicadas' => [$publicada, [$p]],
            'ocultas' => ['c.estado = ?', [Catalogo::OCULTA]],
            'destacadas' => ['c.destacada', []],
            'sin-stock' => ["{$publicada} AND c.disponibilidad = 'sin_stock'", [$p]],
            'sin-fotos' => ["{$publicada} AND NOT EXISTS (SELECT 1 FROM medios m WHERE m.creacion_id = c.id AND m.tipo = 'foto')", [$p]],
            default => ['TRUE', []],
        };
    }

    /** @return array{string, list<string>} la condición de la búsqueda, la Categoría y la Disponibilidad, y sus parámetros */
    private static function donde(array $filtros): array
    {
        $condiciones = ['TRUE'];
        $parametros = [];
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            $condiciones[] = '(c.nombre LIKE ? OR c.codigo LIKE ?)';
            $patron = '%' . addcslashes($buscar, '%_\\') . '%';
            array_push($parametros, $patron, $patron);
        }
        if (($filtros['categoria'] ?? '') !== '') {
            $condiciones[] = 'EXISTS (SELECT 1 FROM clasificaciones cl JOIN categorias en ON en.id = cl.categoria_id
                WHERE cl.creacion_id = c.id AND en.slug = ?)';
            $parametros[] = $filtros['categoria'];
        }
        if (($filtros['disponibilidad'] ?? '') !== '') {
            $condiciones[] = 'c.disponibilidad = ?';
            $parametros[] = $filtros['disponibilidad'];
        }

        return [implode(' AND ', $condiciones), $parametros];
    }

    /**
     * Crea (sin `$id`) o guarda la Creación con su Clasificación, y registra el Cambio. Devuelve su id y si cambió algo
     * (si no, no hay Cambio y no hace falta regenerar nada).
     *
     * @param array<string, mixed> $datos los campos de Catalogo::CAMPOS, como llegan del formulario
     * @param list<array{0: string, 1: ?string}> $clasificacion pares [categoría, subcategoría] de slugs, en orden
     * @throws CreacionInvalida sin guardar nada
     * @return array{0: int, 1: bool}
     * @throws DomainException si `$id` no es una Creación
     */
    public function guardar(?int $id, array $datos, array $clasificacion, string $autor): array
    {
        $datos = self::normalizados($datos);
        $errores = $this->errores($id, $datos, $clasificacion);
        if ($errores) {
            throw new CreacionInvalida($errores);
        }
        $lugares = array_map(fn (array $par) => ['categoria' => $par[0], 'subcategoria' => $par[1]], $clasificacion);

        $this->db->beginTransaction();
        try {
            $anterior = null;
            if ($id === null) {
                $id = $this->catalogo->crear($datos, $lugares);
            } else {
                $anterior = $this->catalogo->porId($id) ?? throw new DomainException("No existe la Creación {$id}.");
                $this->catalogo->actualizar($id, $datos, $lugares);
            }
            // El admin no toca los medios (los trae la Importación del Takeout)
            $nuevos = array_diff_key(Valores::de($this->catalogo->porId($id)), ['medios' => true]);
            $cambio = $this->cambios->registrar($id, Cambios::ADMIN, $autor, $anterior !== null ? Valores::de($anterior) : [], $nuevos);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            // Otro guardado (o una Importación) tomó el Código mientras tanto
            if ($e->getCode() === '23000' && $this->usado($datos['codigo'], $id) !== null) {
                throw new CreacionInvalida($this->errores($id, $datos, $clasificacion));
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return [$id, $cambio];
    }

    /**
     * Lo que impide guardar la Creación, por campo: codigo, nombre, estado, disponibilidad y clasificacion.
     *
     * @return array<string, string> vacío si se puede guardar
     */
    private function errores(?int $id, array $datos, array $clasificacion): array
    {
        $errores = [];
        if ($datos['codigo'] === '') {
            $errores['codigo'] = 'Obligatorio.';
        } elseif (mb_strlen($datos['codigo']) > 32) {
            $errores['codigo'] = 'Hasta 32 caracteres.';
        } elseif (($otra = $this->usado($datos['codigo'], $id)) !== null) {
            $errores['codigo'] = "Ya lo usa «{$otra}».";
        }
        if ($datos['nombre'] === '') {
            $errores['nombre'] = 'Obligatorio.';
        }
        if (!array_key_exists($datos['estado'], Vistas::ESTADOS)) {
            $errores['estado'] = 'Elegí ' . Formato::enumerar(Vistas::ESTADOS, 'o') . '.';
        }
        if (!array_key_exists($datos['disponibilidad'], Vistas::DISPONIBILIDADES)) {
            $errores['disponibilidad'] = 'Elegí ' . Formato::enumerar(array_column(Vistas::DISPONIBILIDADES, 'etiqueta'), 'o') . '.';
        }
        $error = $this->errorDeClasificacion($clasificacion);
        if ($error !== null) {
            $errores['clasificacion'] = $error;
        }

        return $errores;
    }

    /** @param list<array{0: string, 1: ?string}> $clasificacion */
    private function errorDeClasificacion(array $clasificacion): ?string
    {
        if ($clasificacion === []) {
            return 'Necesita al menos una Clasificación.';
        }

        $lugares = $this->catalogo->lugares();
        $vistos = [];
        foreach ($clasificacion as [$categoria, $subcategoria]) {
            $clave = $subcategoria !== null ? "{$categoria}/{$subcategoria}" : $categoria;
            if (!isset($lugares[$clave])) {
                return 'No existe «' . str_replace('/', ' › ', $clave) . '».';
            }
            if (isset($vistos[$clave])) {
                return "{$lugares[$clave]['texto']} está dos veces.";
            }
            $vistos[$clave] = true;
        }

        return null;
    }

    /** El nombre de otra Creación que ya tiene ese Código, o null */
    private function usado(string $codigo, ?int $id): ?string
    {
        $stmt = $this->db->prepare('SELECT nombre FROM creaciones WHERE codigo = ? AND id <> ?');
        $stmt->execute([$codigo, $id ?? 0]);
        $nombre = $stmt->fetchColumn();

        return $nombre === false ? null : $nombre;
    }

    /**
     * Los campos como se guardan: sin espacios de más, con los saltos de línea de la base (el navegador manda \r\n)
     * y los opcionales vacíos en null, así un guardado sin cambios no registra un Cambio ni una Discrepancia.
     */
    private static function normalizados(array $datos): array
    {
        $normalizados = [];
        foreach (Catalogo::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;
            $normalizados[$campo] = $campo === 'destacada' ? (bool) $valor : trim(str_replace("\r\n", "\n", (string) $valor));
            if (in_array($campo, self::OPCIONALES, true) && $normalizados[$campo] === '') {
                $normalizados[$campo] = null;
            }
        }

        return $normalizados;
    }
}
