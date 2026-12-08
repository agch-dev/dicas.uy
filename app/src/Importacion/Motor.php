<?php

declare(strict_types=1);

namespace App\Importacion;

use App\Cambios;
use App\Catalogo;
use App\Valores;
use DomainException;
use PDO;
use PDOException;

/**
 * El motor de la Importación, común a la planilla y al Takeout. Recibe los valores que trae la fuente por Código,
 * arma el plan que muestra la vista previa y, al aplicar, escribe las Creaciones elegidas y registra sus Cambios.
 * Nunca borra ni oculta Creaciones.
 */
final class Motor
{
    public const PLANILLA = 'planilla';
    public const TAKEOUT = 'takeout';
    public const FUENTES = [self::PLANILLA, self::TAKEOUT];

    /** Lo que puede pasar con cada Creación en el plan. */
    public const NUEVA = 'nueva';
    public const SIN_CAMBIOS = 'sin_cambios';
    public const ACTUALIZA = 'actualiza';
    public const DISCREPANCIA = 'discrepancia';
    public const ERROR = 'error';
    public const NO_ESTA = 'no_esta';

    /** Lo que pasa con cada valor que cambió: se escribe solo o hay que elegir. */
    public const SOBRESCRIBE = 'sobrescribe';

    /** Una Importación pendiente vence a las 24 horas. */
    private const VENCE = 'created_at < NOW() - INTERVAL 24 HOUR';

    private Catalogo $catalogo;
    private Cambios $cambios;

    /** @param array<string, Gancho> $ganchos por fuente */
    public function __construct(private PDO $db, private array $ganchos = [])
    {
        $this->catalogo = new Catalogo($db);
        $this->cambios = new Cambios($db);
    }

    /**
     * Crea la Importación pendiente de la fuente con su plan, y descarta la que hubiera. No escribe en el Catálogo.
     *
     * @param array{
     *     creaciones: array<string, array<string, mixed>>,
     *     errores: array<string, list<string>>,
     *     avisos: array<string, list<string>>,
     * } $lectura como la da Planilla::leer: los valores de cada Creación por Código (la Clasificación como
     *   {categoria, subcategoria} y los medios como {tipo, hash, archivo}) y los errores y avisos por Código
     * @return int el id de la Importación
     */
    public function planear(string $fuente, ?string $archivo, string $autor, array $lectura): int
    {
        if (!in_array($fuente, self::FUENTES, true)) {
            throw new DomainException("«{$fuente}» no es una fuente de Importación.");
        }
        $anterior = $this->pendiente($fuente);
        if ($anterior !== null) {
            $this->descartar($anterior['id']);
        }

        $creaciones = [];
        foreach ($lectura['creaciones'] as $codigo => $valores) {
            $creaciones[$codigo] = $this->planDe($fuente, (string) $codigo, $valores);
        }
        foreach ($lectura['errores'] as $codigo => $errores) {
            $creaciones[$codigo] = ['tipo' => self::ERROR, 'errores' => $errores];
        }
        foreach ($this->db->query('SELECT codigo FROM creaciones ORDER BY codigo')->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
            $creaciones[$codigo] ??= ['tipo' => self::NO_ESTA];
        }

        $vistaPrevia = [
            'creaciones' => $creaciones,
            'avisos' => $lectura['avisos'],
            'fuente' => $lectura['creaciones'],
        ];
        $this->db->prepare('INSERT INTO importaciones (fuente, archivo, autor, vista_previa) VALUES (?, ?, ?, ?)')
            ->execute([$fuente, $archivo, $autor, self::json($vistaPrevia)]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Aplica la Importación pendiente a las Creaciones elegidas. En las que están en Discrepancia se mantiene lo
     * actual, salvo en las de `$tomarLaFuente`, y la elección vale para todos sus valores en conflicto.
     * Cada Creación se vuelve a calcular antes de escribirla: si cambió desde la vista previa, o si tiene un error,
     * se saltea con su motivo y el resto se aplica igual.
     *
     * @param list<string> $elegidas Códigos
     * @param list<string> $tomarLaFuente Códigos
     * @return array{creadas: int, actualizadas: int, en_discrepancia: int, con_errores: int, salteadas: array<string, string>}
     */
    public function aplicar(int $id, array $elegidas, array $tomarLaFuente = []): array
    {
        $importacion = $this->pendienteConId($id);
        $vistaPrevia = $importacion['vista_previa'];

        $resumen = [
            'creadas' => 0,
            'actualizadas' => 0,
            'en_discrepancia' => 0,
            'con_errores' => count(array_filter($vistaPrevia['creaciones'], fn ($plan) => $plan['tipo'] === self::ERROR)),
            'salteadas' => [],
        ];
        $aplicadas = [];
        foreach (array_unique($elegidas) as $codigo) {
            $previsto = $vistaPrevia['creaciones'][$codigo] ?? null;
            if ($previsto === null || $previsto['tipo'] === self::NO_ESTA) {
                continue;
            }
            if ($previsto['tipo'] === self::ERROR) {
                $resumen['salteadas'][$codigo] = implode(' ', $previsto['errores']);
                continue;
            }

            $this->db->beginTransaction();
            try {
                $plan = $this->planDe($importacion['fuente'], $codigo, $vistaPrevia['fuente'][$codigo]);
                if (self::json($plan) !== self::json($previsto)) {
                    $this->db->rollBack();
                    $resumen['salteadas'][$codigo] = 'Cambió desde la vista previa.';
                    continue;
                }
                $resultado = $this->escribir(
                    $id, $importacion['autor'], $codigo, $plan, $vistaPrevia['fuente'][$codigo],
                    in_array($codigo, $tomarLaFuente, true),
                );
                $this->db->commit();
            } catch (DomainException | PDOException $e) {
                $this->db->rollBack();
                $resumen['salteadas'][$codigo] = $e->getMessage();
                $resumen['con_errores']++;
                continue;
            }

            $aplicadas[] = $codigo;
            if ($resultado !== null) {
                $resumen[$resultado]++;
            }
            if ($plan['tipo'] === self::DISCREPANCIA) {
                $resumen['en_discrepancia']++;
            }
        }

        $vistaPrevia['aplicadas'] = $aplicadas;
        $vistaPrevia['salteadas'] = $resumen['salteadas'];
        $this->db->prepare(
            "UPDATE importaciones
             SET estado = 'aplicada', vista_previa = ?, creadas = ?, actualizadas = ?, en_discrepancia = ?, con_errores = ?
             WHERE id = ?"
        )->execute([
            self::json($vistaPrevia), $resumen['creadas'], $resumen['actualizadas'],
            $resumen['en_discrepancia'], $resumen['con_errores'], $id,
        ]);
        ($this->ganchos[$importacion['fuente']] ?? null)?->alAplicar($id, $aplicadas);

        return $resumen;
    }

    /** Descarta la Importación pendiente sin escribir nada. */
    public function descartar(int $id): void
    {
        $importacion = $this->pendienteConId($id);
        $this->db->prepare("UPDATE importaciones SET estado = 'descartada' WHERE id = ?")->execute([$id]);
        ($this->ganchos[$importacion['fuente']] ?? null)?->alDescartar($id);
    }

    /** La Importación pendiente de la fuente, si hay una que no venció. */
    public function pendiente(string $fuente): ?array
    {
        $this->vencer();
        $stmt = $this->db->prepare("SELECT id FROM importaciones WHERE fuente = ? AND estado = 'pendiente'");
        $stmt->execute([$fuente]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : $this->importacion((int) $id);
    }

    /** La Importación con su `vista_previa` decodificada; null si no existe. */
    public function importacion(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM importaciones WHERE id = ?');
        $stmt->execute([$id]);
        $importacion = $stmt->fetch();

        if ($importacion === false) {
            return null;
        }
        $importacion['vista_previa'] = json_decode($importacion['vista_previa'], true, flags: JSON_THROW_ON_ERROR);

        return $importacion;
    }

    /**
     * Lo que pasa con una Creación que trae la fuente. Por cada valor que trae y que es distinto del actual:
     * si la fuente trae lo mismo que la vez anterior, no se hace nada (si se cambió a mano, gana lo actual);
     * si cambió y el último Cambio de ese valor vino de una Importación, o nunca hubo uno, se sobrescribe;
     * si vino del admin o de un agente, hay Discrepancia. Un valor que la fuente no trae se ignora.
     */
    private function planDe(string $fuente, string $codigo, array $valores): array
    {
        $traidos = self::canonicos($valores);
        $creacion = $this->catalogo->porCodigo($codigo);
        if ($creacion === null) {
            return $fuente === self::PLANILLA
                ? ['tipo' => self::NUEVA, 'valores' => $traidos]
                : ['tipo' => self::ERROR, 'errores' => ["No hay una Creación con el Código {$codigo}."]];
        }

        // El estado de la planilla vale solo para las Creaciones nuevas: una Importación nunca oculta nada
        unset($traidos['estado']);
        $actuales = Valores::de($creacion);
        $antes = $this->traidoAntes($fuente, $codigo);

        $cambiados = [];
        foreach ($traidos as $valor => $traido) {
            if ($traido === $actuales[$valor]) {
                continue;
            }
            if (array_key_exists($valor, $antes) && $traido === $antes[$valor]) {
                continue;
            }
            $origen = $this->cambios->origenDelUltimoCambio($creacion['id'], $valor);
            $cambiados[$valor] = [
                'decision' => in_array($origen, [null, Cambios::IMPORTACION], true) ? self::SOBRESCRIBE : self::DISCREPANCIA,
                'ultimo_importado' => $this->cambios->ultimoImportado($creacion['id'], $valor),
                'actual' => $actuales[$valor],
                'fuente' => $traido,
            ];
        }

        $tipo = match (true) {
            in_array(self::DISCREPANCIA, array_column($cambiados, 'decision'), true) => self::DISCREPANCIA,
            $cambiados !== [] => self::ACTUALIZA,
            default => self::SIN_CAMBIOS,
        };

        return ['tipo' => $tipo, 'valores' => $cambiados, 'actuales' => $actuales];
    }

    /**
     * Lo que trajo esta fuente para la Creación la vez anterior, para saber si cambió: lo que vio la última
     * Importación aplicada de la fuente que la incluyó, aunque se haya mantenido lo actual. Si no la hay,
     * el último valor importado de cada valor que alguna vez se importó.
     *
     * @return array<string, mixed> valores en su forma canónica
     */
    private function traidoAntes(string $fuente, string $codigo): array
    {
        $stmt = $this->db->prepare(
            "SELECT JSON_EXTRACT(vista_previa, CONCAT('$.fuente.', JSON_QUOTE(?)))
             FROM importaciones
             WHERE fuente = ? AND estado = 'aplicada' AND JSON_CONTAINS(JSON_EXTRACT(vista_previa, '$.aplicadas'), ?)
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$codigo, $fuente, self::json($codigo)]);
        $traido = $stmt->fetchColumn();
        if ($traido !== false && $traido !== null) {
            return self::canonicos(json_decode($traido, true, flags: JSON_THROW_ON_ERROR));
        }

        $creacion = $this->catalogo->porCodigo($codigo);
        $antes = [];
        foreach (Valores::importables() as $valor) {
            if ($this->cambios->fueImportado($creacion['id'], $valor)) {
                $antes[$valor] = $this->cambios->ultimoImportado($creacion['id'], $valor);
            }
        }

        return $antes;
    }

    /**
     * Escribe una Creación del plan y registra su Cambio. En Discrepancia, los valores en conflicto se escriben
     * solo si se tomó la fuente; si se mantiene lo actual, no se registra nada por ellos.
     *
     * @return ?string el contador del resumen que suma, o null si no escribió nada
     */
    private function escribir(int $importacion, string $autor, string $codigo, array $plan, array $valores, bool $tomarLaFuente): ?string
    {
        if ($plan['tipo'] === self::NUEVA) {
            $id = $this->catalogo->crear($valores, $valores['clasificacion'] ?? []);
            $this->cambios->registrar($id, Cambios::IMPORTACION, $autor, [], $plan['valores'], $importacion);

            return 'creadas';
        }

        $escritos = array_filter(
            $plan['valores'],
            fn (array $cambiado) => $cambiado['decision'] === self::SOBRESCRIBE || $tomarLaFuente,
        );
        if ($escritos === []) {
            return null;
        }

        $nuevos = array_map(fn (array $cambiado) => $cambiado['fuente'], $escritos);
        $id = $this->catalogo->porCodigo($codigo)['id'];
        $this->catalogo->actualizar(
            $id,
            array_intersect_key($nuevos, array_flip(Catalogo::CAMPOS)),
            array_key_exists('clasificacion', $nuevos) ? $valores['clasificacion'] : null,
            array_key_exists('medios', $nuevos) ? $valores['medios'] : null,
        );
        $this->cambios->registrar(
            $id, Cambios::IMPORTACION, $autor, array_map(fn (array $cambiado) => $cambiado['actual'], $escritos),
            $nuevos, $importacion,
        );

        return 'actualizadas';
    }

    /**
     * Los valores que trae la fuente en su forma canónica (ver Valores), solo los importables que trae.
     * La Clasificación pasa de {categoria, subcategoria} a pares y los medios quedan como {tipo, hash}.
     */
    private static function canonicos(array $valores): array
    {
        $canonicos = [];
        foreach (Valores::importables() as $valor) {
            if (!array_key_exists($valor, $valores)) {
                continue;
            }
            $dato = match ($valor) {
                'clasificacion' => array_map(
                    fn (array $lugar) => [$lugar['categoria'], $lugar['subcategoria'] ?? null],
                    $valores[$valor],
                ),
                'medios' => array_map(fn (array $medio) => ['tipo' => $medio['tipo'], 'hash' => $medio['hash']], $valores[$valor]),
                default => $valores[$valor],
            };
            $canonicos[$valor] = Valores::canonico($valor, $dato);
        }

        return $canonicos;
    }

    /** La Importación, si está pendiente y no venció. */
    private function pendienteConId(int $id): array
    {
        $this->vencer();
        $importacion = $this->importacion($id) ?? throw new DomainException("No existe la Importación {$id}.");
        if ($importacion['estado'] !== 'pendiente') {
            throw new DomainException("La Importación {$id} está {$importacion['estado']}: ya no se puede aplicar ni descartar.");
        }

        return $importacion;
    }

    /** Marca como vencidas las Importaciones pendientes de más de 24 horas, con el efecto de descartarlas. */
    private function vencer(): void
    {
        $vencidas = $this->db->query("SELECT id, fuente FROM importaciones WHERE estado = 'pendiente' AND " . self::VENCE)->fetchAll();
        foreach ($vencidas as $importacion) {
            $this->db->prepare("UPDATE importaciones SET estado = 'vencida' WHERE id = ?")->execute([$importacion['id']]);
            ($this->ganchos[$importacion['fuente']] ?? null)?->alDescartar((int) $importacion['id']);
        }
    }

    private static function json(mixed $dato): string
    {
        return json_encode($dato, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
