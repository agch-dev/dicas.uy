<?php

declare(strict_types=1);

namespace App\Importacion;

use App\Cambios;
use App\Catalogo;
use App\Valores;
use Closure;
use DomainException;
use PDO;
use PDOException;
use Throwable;

/**
 * El motor de la Importación, común a la planilla y al Takeout. Recibe los valores que trae la fuente por Código,
 * arma el plan que muestra la vista previa y, al aplicar, escribe las Creaciones elegidas y registra sus Cambios.
 * Nunca borra ni oculta Creaciones.
 *
 * `vista_previa` guarda:
 * - `creaciones`: el plan por Código (ver planDe), también las que están en la base y no en la fuente;
 * - `avisos`: por Código;
 * - `fuente`: los valores que trajo la fuente por Código, tal como llegaron;
 * - `seleccion`: las Creaciones elegidas (al planear, todas las que se pueden aplicar), aquellas en Discrepancia en las
 *   que se toma la fuente (al planear, ninguna: se mantiene lo actual) y las Discrepancias en las que ya se eligió;
 * - `cerrada`: si ya tiene plan. La planilla nace cerrada; el Takeout se abre para ir subiendo los medios y se
 *   cierra al planear, y desde ahí ya no recibe más;
 * - al aplicar, `aplicadas` (Códigos) y `salteadas` (motivo por Código).
 */
final class Motor
{
    public const PLANILLA = 'planilla';
    public const TAKEOUT = 'takeout';
    public const FUENTES = [self::PLANILLA, self::TAKEOUT];

    /** El `tipo` de cada Creación en el plan. */
    public const NUEVA = 'nueva';
    public const SIN_CAMBIOS = 'sin_cambios';
    public const ACTUALIZA = 'actualiza';
    public const DISCREPANCIA = 'discrepancia';
    public const ERROR = 'error';
    public const NO_ESTA = 'no_esta';

    /** La `decision` sobre cada valor que cambió: se escribe solo, o está en conflicto y se elige por Creación. */
    public const SE_SOBRESCRIBE = 'sobrescribe';
    public const EN_CONFLICTO = 'conflicto';

    /** Los tipos de las Creaciones que se pueden elegir para aplicar: con las demás, aplicar no hace nada. */
    public const ELEGIBLES = [self::NUEVA, self::ACTUALIZA, self::DISCREPANCIA];

    /** Una Importación pendiente vence a las 24 horas. La regla está solo acá: VENCIO y PLAZOS la usan. */
    private const VIGENCIA = 'created_at + INTERVAL 24 HOUR';
    private const VENCIO = self::VIGENCIA . ' < NOW()';

    /** Hace cuántos minutos se subió, en cuántos vence y si ya venció, según el reloj de la base. */
    private const PLAZOS = 'TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS minutos, TIMESTAMPDIFF(MINUTE, NOW(), '
        . self::VIGENCIA . ') AS vence_en, ' . self::VENCIO . ' AS vencio';

    /** El resumen de la selección que se guarda en columnas, para el aviso y la navegación (ver resumenDeSeleccion). */
    private const RESUMEN = ['elegibles', 'seleccionadas', 'por_elegir', 'cerrada'];

    /** Lo del plan de una Creación que se vuelve a calcular y comparar al aplicar: lo que hace con lo que trae la fuente. */
    private const VERIFICADO = ['tipo', 'valores', 'actuales'];

    private Catalogo $catalogo;
    private Cambios $cambios;

    /**
     * @param array<string, Gancho> $ganchos por fuente
     * @param ?Closure(): void $alCambiarElCatalogo se llama una vez por Importación aplicada que escribió alguna
     *        Creación, después de escribirlas (la landing regenera su snapshot: Contenido::regenerar). Si falla,
     *        se anota en el log y la Importación queda aplicada igual.
     */
    public function __construct(private PDO $db, private array $ganchos = [], private ?Closure $alCambiarElCatalogo = null)
    {
        $this->catalogo = new Catalogo($db);
        $this->cambios = new Cambios($db);
    }

    /**
     * Abre la Importación pendiente de la fuente y descarta la que hubiera (y las vencidas). Con `$lectura`, arma
     * su plan antes de descartar la anterior, para no perderla si el plan falla; sin ella, el plan se arma después
     * con planear (el Takeout abre la Importación y va subiendo los medios antes). No escribe en el Catálogo.
     *
     * @param ?array $lectura ver planear
     * @return int el id de la Importación
     */
    public function abrir(string $fuente, ?string $archivo, string $autor, ?array $lectura = null): int
    {
        if (!in_array($fuente, self::FUENTES, true)) {
            throw new DomainException("«{$fuente}» no es una fuente de Importación.");
        }
        $this->vencer();
        $vistaPrevia = $this->vistaPrevia(
            $fuente,
            $lectura ?? ['creaciones' => [], 'errores' => [], 'avisos' => []],
            cerrada: $lectura !== null,
        );

        [$id, $anterior] = $this->enTransaccion(function () use ($fuente, $archivo, $autor, $vistaPrevia) {
            $stmt = $this->db->prepare("SELECT id FROM importaciones WHERE fuente = ? AND estado = 'pendiente' FOR UPDATE");
            $stmt->execute([$fuente]);
            $anterior = $stmt->fetchColumn();
            if ($anterior !== false) {
                $this->db->prepare("UPDATE importaciones SET estado = 'descartada' WHERE id = ?")->execute([$anterior]);
            }
            $this->db->prepare(
                'INSERT INTO importaciones (fuente, archivo, autor, vista_previa, ' . implode(', ', self::RESUMEN) . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$fuente, $archivo, $autor, Valores::json($vistaPrevia), ...array_map('intval', array_values(self::resumenDeSeleccion($vistaPrevia)))]);

            return [(int) $this->db->lastInsertId(), $anterior === false ? null : (int) $anterior];
        });
        if ($anterior !== null) {
            $this->gancho($fuente)?->alDescartar($anterior);
        }

        return $id;
    }

    /**
     * Arma (o vuelve a armar) el plan de una Importación pendiente y la deja cerrada. La selección vuelve a empezar.
     *
     * @param array{
     *     creaciones: array<string, array<string, mixed>>,
     *     errores: array<string, list<string>>,
     *     avisos: array<string, list<string>>,
     * } $lectura como la da Planilla::leer: los valores de cada Creación por Código (la Clasificación como
     *   {categoria, subcategoria} y los medios como {tipo, hash, archivo}) y los errores y avisos por Código
     */
    public function planear(int $id, array $lectura): void
    {
        $fuente = ($this->importacion($id) ?? throw new DomainException("No existe la Importación {$id}."))['fuente'];
        $vistaPrevia = $this->vistaPrevia($fuente, $lectura, cerrada: true);

        $this->enTransaccion(function () use ($id, $vistaPrevia) {
            $this->bloquearPendiente($id);
            $this->guardarVistaPrevia($id, $vistaPrevia);
        });
    }

    /**
     * Corre `$escribir` con la Importación pendiente bloqueada hasta el fin de su transacción: mientras tanto no se
     * puede descartar, aplicar ni vencer. Si `$escribir` falla, se deshace lo que escribió en la base.
     *
     * @param callable(array): mixed $escribir recibe la Importación, con su `vista_previa`
     * @throws ImportacionNoPendiente si no existe o ya no está pendiente
     */
    public function conPendiente(int $id, callable $escribir): mixed
    {
        return $this->enTransaccion(fn () => $escribir($this->bloquearPendiente($id)));
    }

    /**
     * Guarda en la Importación pendiente lo que se eligió en la vista previa.
     *
     * @param list<string> $elegidas Códigos
     * @param list<string> $tomarLaFuente Códigos de las Creaciones en Discrepancia en las que se toma la fuente
     * @param list<string> $decididas Códigos de las Creaciones en Discrepancia en las que ya se eligió qué hacer
     */
    public function guardarSeleccion(int $id, array $elegidas, array $tomarLaFuente, array $decididas = []): void
    {
        $this->enTransaccion(function () use ($id, $elegidas, $tomarLaFuente, $decididas) {
            $vistaPrevia = $this->bloquearPendiente($id)['vista_previa'];
            $vistaPrevia['seleccion'] = self::seleccion($elegidas, $tomarLaFuente, $decididas);
            $this->guardarVistaPrevia($id, $vistaPrevia);
        });
    }

    /**
     * Cambia la selección de la Importación pendiente con lo que se marcó en la vista previa: se marcan o desmarcan
     * solo las Creaciones que se pueden elegir, y se toma la fuente o se mantiene lo actual solo en las que están en
     * Discrepancia (que quedan decididas). Lo demás se ignora.
     *
     * @param list<string> $marcar Códigos
     * @return array{elegibles: int, seleccionadas: int, por_elegir: int, cerrada: bool} ver resumenDeSeleccion
     * @throws ImportacionNoPendiente si ya no está pendiente
     */
    public function cambiarSeleccion(int $id, array $marcar, array $desmarcar, array $tomar, array $mantener): array
    {
        return $this->enTransaccion(function () use ($id, $marcar, $desmarcar, $tomar, $mantener) {
            $vistaPrevia = $this->bloquearPendiente($id)['vista_previa'];
            $seleccion = $vistaPrevia['seleccion'];
            $elegibles = self::codigos($vistaPrevia['creaciones'], self::ELEGIBLES);
            $discrepancias = self::codigos($vistaPrevia['creaciones'], [self::DISCREPANCIA]);
            $tomar = array_intersect($tomar, $discrepancias);
            $mantener = array_intersect($mantener, $discrepancias);

            $vistaPrevia['seleccion'] = self::seleccion(
                array_diff([...$seleccion['elegidas'], ...array_intersect($marcar, $elegibles)], array_intersect($desmarcar, $elegibles)),
                array_diff([...$seleccion['tomar_la_fuente'], ...$tomar], $mantener),
                [...$seleccion['decididas'] ?? [], ...$tomar, ...$mantener],
            );
            $this->guardarVistaPrevia($id, $vistaPrevia);

            return self::resumenDeSeleccion($vistaPrevia);
        });
    }

    /**
     * Cuántas Creaciones se pueden elegir y cuántas están elegidas, cuántas Discrepancias elegidas faltan decidir
     * y si la Importación ya tiene plan. Se guarda en columnas cada vez que cambia la `vista_previa`.
     *
     * @return array{elegibles: int, seleccionadas: int, por_elegir: int, cerrada: bool}
     */
    public static function resumenDeSeleccion(array $vistaPrevia): array
    {
        $elegidas = array_intersect($vistaPrevia['seleccion']['elegidas'], self::codigos($vistaPrevia['creaciones'], self::ELEGIBLES));

        return [
            'elegibles' => count(self::codigos($vistaPrevia['creaciones'], self::ELEGIBLES)),
            'seleccionadas' => count($elegidas),
            'por_elegir' => count(array_diff(
                array_intersect($elegidas, self::codigos($vistaPrevia['creaciones'], [self::DISCREPANCIA])),
                $vistaPrevia['seleccion']['decididas'] ?? [],
            )),
            'cerrada' => (bool) ($vistaPrevia['cerrada'] ?? false),
        ];
    }

    /**
     * Los Códigos del plan de esos tipos, en el orden del plan.
     *
     * @param array<string, array> $creaciones el plan (`vista_previa.creaciones`)
     * @param list<string> $tipos
     * @return list<string>
     */
    public static function codigos(array $creaciones, array $tipos): array
    {
        return array_map('strval', array_keys(array_filter($creaciones, fn (array $plan) => in_array($plan['tipo'], $tipos, true))));
    }

    /**
     * Aplica la Importación pendiente a las Creaciones elegidas. En las que están en Discrepancia se mantiene lo
     * actual, salvo en las de `$tomarLaFuente`, y la elección vale para todos sus valores en conflicto.
     * Cada Creación se vuelve a calcular antes de escribirla, en su propia transacción: si cambió algo de lo que
     * trae la fuente desde la vista previa, o si tiene un error, se saltea con su motivo y el resto se aplica igual.
     * Un Takeout que todavía no se cerró no se aplica: se están subiendo sus medios.
     * Sin `$elegidas`, aplica la selección guardada, leída con la Importación ya bloqueada: así incluye todo lo que
     * se guardó antes de aplicar.
     *
     * @param ?list<string> $elegidas Códigos; null para la selección guardada
     * @param ?list<string> $tomarLaFuente Códigos; null para los de la selección guardada
     * @return array{creadas: int, actualizadas: int, en_discrepancia: int, con_errores: int, salteadas: array<string, string>}
     */
    public function aplicar(int $id, ?array $elegidas = null, ?array $tomarLaFuente = null): array
    {
        $this->vencer();
        // Pasa a `aplicando` antes de escribir: otro aplicar ya no la encuentra pendiente, no puede vencer
        // y ya no se le cambia la selección
        $importacion = $this->enTransaccion(function () use ($id) {
            $importacion = $this->bloquearPendiente($id);
            if (!($importacion['vista_previa']['cerrada'] ?? false)) {
                throw new ImportacionNoPendiente("Las fotos de la Importación {$id} todavía se están subiendo: se puede aplicar cuando termine el script.");
            }
            $this->db->prepare("UPDATE importaciones SET estado = 'aplicando' WHERE id = ?")->execute([$id]);

            return $importacion;
        });
        $vistaPrevia = $importacion['vista_previa'];
        $elegidas ??= $vistaPrevia['seleccion']['elegidas'];
        $tomarLaFuente ??= $vistaPrevia['seleccion']['tomar_la_fuente'];
        $vistaPrevia['seleccion'] = self::seleccion($elegidas, $tomarLaFuente, $vistaPrevia['seleccion']['decididas'] ?? []);
        $antes = $this->traidosAntes($importacion['fuente']);

        $resumen = [
            'creadas' => 0,
            'actualizadas' => 0,
            'en_discrepancia' => 0,
            'con_errores' => count(array_filter($vistaPrevia['creaciones'], fn ($plan) => $plan['tipo'] === self::ERROR)),
            'salteadas' => [],
        ];
        $aplicadas = [];
        $escribio = false;
        try {
            foreach (array_unique($elegidas) as $codigo) {
                $previsto = $vistaPrevia['creaciones'][$codigo] ?? null;
                if ($previsto === null || $previsto['tipo'] === self::NO_ESTA) {
                    continue;
                }
                if ($previsto['tipo'] === self::ERROR) {
                    $resumen['salteadas'][$codigo] = implode(' ', $previsto['errores']);
                    continue;
                }

                $valores = $vistaPrevia['fuente'][$codigo];
                $this->db->beginTransaction();
                try {
                    $plan = $this->planDe($importacion['fuente'], $codigo, $valores, $antes);
                    if (self::verificado($plan) !== self::verificado($previsto)) {
                        $this->db->rollBack();
                        $resumen['salteadas'][$codigo] = 'Cambió desde la vista previa.';
                        continue;
                    }
                    $resultado = $this->escribir(
                        $id, $importacion['autor'], $plan, $valores, in_array($codigo, $tomarLaFuente, true),
                        $this->gancho($importacion['fuente']), $codigo,
                    );
                    $this->db->commit();
                } catch (Throwable $e) {
                    $this->db->rollBack();
                    if (!$e instanceof DomainException && !$e instanceof PDOException) {
                        throw $e;
                    }
                    $resumen['salteadas'][$codigo] = $e->getMessage();
                    $resumen['con_errores']++;
                    continue;
                }

                $aplicadas[] = $codigo;
                if ($resultado !== null) {
                    $resumen[$resultado]++;
                    $escribio = true;
                }
                if ($plan['tipo'] === self::DISCREPANCIA) {
                    $resumen['en_discrepancia']++;
                }
            }
        } finally {
            // También si algo falló a mitad de camino: lo escrito queda registrado y el gancho lo completa
            $vistaPrevia['aplicadas'] = $aplicadas;
            $vistaPrevia['salteadas'] = $resumen['salteadas'];
            $this->db->prepare(
                "UPDATE importaciones
                 SET estado = 'aplicada', vista_previa = ?, creadas = ?, actualizadas = ?, en_discrepancia = ?, con_errores = ?
                 WHERE id = ?"
            )->execute([
                Valores::json($vistaPrevia), $resumen['creadas'], $resumen['actualizadas'],
                $resumen['en_discrepancia'], $resumen['con_errores'], $id,
            ]);
            $this->gancho($importacion['fuente'])?->alAplicar($id, $aplicadas);
        }

        if ($escribio) {
            $this->avisarQueCambioElCatalogo($id);
        }

        return $resumen;
    }

    /** Las Creaciones ya quedaron escritas: si lo que sigue falla, se anota y no se deshace nada. */
    private function avisarQueCambioElCatalogo(int $importacion): void
    {
        if ($this->alCambiarElCatalogo === null) {
            return;
        }
        try {
            ($this->alCambiarElCatalogo)();
        } catch (Throwable $e) {
            error_log("No se pudo regenerar el snapshot de la landing después de aplicar la Importación {$importacion}: " . $e);
        }
    }

    /** Descarta la Importación pendiente sin escribir nada. */
    public function descartar(int $id): void
    {
        $importacion = $this->enTransaccion(function () use ($id) {
            $importacion = $this->bloquearPendiente($id);
            $this->db->prepare("UPDATE importaciones SET estado = 'descartada' WHERE id = ?")->execute([$id]);

            return $importacion;
        });
        $this->gancho($importacion['fuente'])?->alDescartar($id);
    }

    /**
     * Marca como vencidas las Importaciones pendientes de más de 24 horas, con el efecto de descartarlas
     * (el gancho de la fuente borra sus archivos). Corre al abrir y al aplicar; las lecturas no la corren.
     */
    public function vencer(): void
    {
        $vencidas = $this->db->query("SELECT id, fuente FROM importaciones WHERE estado = 'pendiente' AND " . self::VENCIO)->fetchAll();
        $marcar = $this->db->prepare("UPDATE importaciones SET estado = 'vencida' WHERE id = ? AND estado = 'pendiente'");
        foreach ($vencidas as $importacion) {
            $marcar->execute([$importacion['id']]);
            if ($marcar->rowCount() === 1) {
                $this->gancho($importacion['fuente'])?->alDescartar((int) $importacion['id']);
            }
        }
    }

    /** La Importación pendiente de la fuente, si hay una que no venció. Solo lee: no marca las vencidas. */
    public function pendiente(string $fuente): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM importaciones WHERE fuente = ? AND estado = 'pendiente' AND NOT (" . self::VENCIO . ')'
        );
        $stmt->execute([$fuente]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : $this->importacion((int) $id);
    }

    /** @return list<array> las Importaciones pendientes que no vencieron, una por fuente como mucho, en el orden de FUENTES */
    public function pendientes(): array
    {
        return array_values(array_filter(array_map($this->pendiente(...), self::FUENTES)));
    }

    /**
     * Lo que necesitan el aviso de Creaciones y la navegación de cada Importación pendiente que no venció, sin la
     * `vista_previa`: id, fuente, archivo, los plazos (minutos, vence_en) y el resumen de la selección.
     *
     * @return list<array>
     */
    public function avisos(): array
    {
        $filas = $this->db->query(
            'SELECT id, fuente, archivo, ' . implode(', ', self::RESUMEN) . ', ' . self::PLAZOS . "
             FROM importaciones
             WHERE estado = 'pendiente' AND NOT (" . self::VENCIO . ')
             ORDER BY fuente'
        )->fetchAll();

        return array_map(fn (array $fila) => ['cerrada' => (bool) $fila['cerrada']] + $fila, $filas);
    }

    /** Cuántas Importaciones ya no están pendientes (ver anteriores). */
    public function cuantasAnteriores(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM importaciones WHERE estado <> 'pendiente' OR " . self::VENCIO)->fetchColumn();
    }

    /**
     * Las Importaciones que ya no están pendientes (aplicadas, descartadas o vencidas), de la más nueva a la más
     * vieja, con su resumen y sin la `vista_previa`. `salteadas` es cuántas Creaciones se saltearon al aplicar.
     */
    public function anteriores(): array
    {
        return $this->db->query(
            "SELECT id, fuente, archivo, estado, creadas, actualizadas, en_discrepancia, con_errores, autor, created_at,
                COALESCE(JSON_LENGTH(vista_previa, '$.salteadas'), 0) AS salteadas
             FROM importaciones
             WHERE estado <> 'pendiente' OR " . self::VENCIO . '
             ORDER BY id DESC'
        )->fetchAll();
    }

    /**
     * La Importación con su `vista_previa` decodificada y sus plazos: `minutos` desde que se subió, `vence_en`
     * (minutos) y `vencio`, según el reloj de la base. Null si no existe.
     */
    public function importacion(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT *, ' . self::PLAZOS . ' FROM importaciones WHERE id = ?');
        $stmt->execute([$id]);
        $importacion = $stmt->fetch();

        if ($importacion === false) {
            return null;
        }
        $importacion['vista_previa'] = json_decode($importacion['vista_previa'], true, flags: JSON_THROW_ON_ERROR);
        $importacion['vencio'] = (bool) $importacion['vencio'];

        return $importacion;
    }

    /** La vista previa de una lectura: el plan de cada Creación que trae y de las que están en la base y no en ella. */
    private function vistaPrevia(string $fuente, array $lectura, bool $cerrada): array
    {
        $enLaBase = $this->db->query(
            'SELECT c.id, c.codigo, c.nombre, cat.slug AS categoria, sub.slug AS subcategoria
             FROM creaciones c
             LEFT JOIN clasificaciones cl ON cl.creacion_id = c.id AND cl.posicion = 0
             LEFT JOIN categorias cat ON cat.id = cl.categoria_id
             LEFT JOIN subcategorias sub ON sub.id = cl.subcategoria_id
             ORDER BY c.codigo'
        )->fetchAll();
        $antes = $this->traidosAntes($fuente);

        $creaciones = [];
        foreach ($lectura['creaciones'] as $codigo => $valores) {
            $creaciones[$codigo] = $this->planDe($fuente, (string) $codigo, $valores, $antes);
        }
        foreach ($lectura['errores'] as $codigo => $errores) {
            $creaciones[$codigo] = ['tipo' => self::ERROR, 'errores' => $errores];
        }
        foreach ($enLaBase as $creacion) {
            $datos = [
                'id' => (int) $creacion['id'],
                'nombre' => $creacion['nombre'],
                'clasificacion_principal' => [$creacion['categoria'], $creacion['subcategoria']],
            ];
            $creaciones[$creacion['codigo']] = isset($creaciones[$creacion['codigo']])
                ? $creaciones[$creacion['codigo']] + $datos
                : ['tipo' => self::NO_ESTA] + $datos;
        }

        return [
            'creaciones' => $creaciones,
            'avisos' => $lectura['avisos'],
            'fuente' => $lectura['creaciones'],
            'seleccion' => self::seleccion(
                self::codigos($creaciones, self::ELEGIBLES),
                [],
            ),
            'cerrada' => $cerrada,
        ];
    }

    /**
     * Lo que pasa con una Creación que trae la fuente. Por cada valor que trae y que es distinto del actual:
     * si la fuente trae lo mismo que la vez anterior, no se hace nada (si se cambió a mano, gana lo actual);
     * si cambió y el último Cambio de ese valor vino de una Importación, o nunca hubo uno, se sobrescribe;
     * si vino del admin o de un agente, está en conflicto y la Creación queda en Discrepancia.
     * Un valor que la fuente no trae se ignora. `actuales` son los valores actuales de lo que trae la fuente.
     *
     * @param array<string, array> $antes lo que trajo la fuente la vez anterior, por Código (ver traidosAntes)
     */
    private function planDe(string $fuente, string $codigo, array $valores, array $antes): array
    {
        $traidos = self::canonicos($valores);
        $creacion = $this->catalogo->porCodigo($codigo);
        if ($creacion === null) {
            return $fuente === self::PLANILLA
                ? [
                    'tipo' => self::NUEVA,
                    'nombre' => $traidos['nombre'] ?? null,
                    'clasificacion_principal' => $traidos['clasificacion'][0] ?? null,
                    'valores' => $traidos,
                ]
                : ['tipo' => self::ERROR, 'errores' => ["No hay una Creación con el Código {$codigo}."]];
        }

        // El estado de la planilla vale solo para las Creaciones nuevas: una Importación nunca oculta nada
        unset($traidos['estado']);
        $actuales = Valores::de($creacion);
        $previos = isset($antes[$codigo]) ? self::canonicos($antes[$codigo]) : [];

        $cambiados = [];
        foreach ($traidos as $valor => $traido) {
            if ($traido === $actuales[$valor]) {
                continue;
            }
            $previo = match (true) {
                array_key_exists($valor, $previos) => [$previos[$valor]],
                $this->cambios->fueImportado($creacion['id'], $valor) => [$this->cambios->ultimoImportado($creacion['id'], $valor)],
                default => null,
            };
            if ($previo === [$traido]) {
                continue;
            }
            $ultimo = $this->cambios->ultimoCambio($creacion['id'], $valor);
            $cambiados[$valor] = [
                'decision' => in_array($ultimo['origen'] ?? null, [null, Cambios::IMPORTACION], true)
                    ? self::SE_SOBRESCRIBE
                    : self::EN_CONFLICTO,
                'ultimo_importado' => $this->cambios->ultimoImportado($creacion['id'], $valor),
                'actual' => $actuales[$valor],
                'origen_actual' => $ultimo['origen'] ?? null,
                'fecha_actual' => $ultimo['fecha'] ?? null,
                'fuente' => $traido,
            ];
        }

        $tipo = match (true) {
            in_array(self::EN_CONFLICTO, array_column($cambiados, 'decision'), true) => self::DISCREPANCIA,
            $cambiados !== [] => self::ACTUALIZA,
            default => self::SIN_CAMBIOS,
        };

        return [
            'tipo' => $tipo,
            'id' => $creacion['id'],
            'valores' => $cambiados,
            'actuales' => array_intersect_key($actuales, $traidos),
        ];
    }

    /**
     * Lo que trajo la fuente la vez anterior para cada Creación, para saber si cambió: lo que vio la última
     * Importación aplicada de la fuente que la incluyó, aunque se haya mantenido lo actual. Las que no están
     * se comparan con el último valor importado (ver planDe).
     *
     * @return array<string, array> los valores como llegaron, por Código
     */
    private function traidosAntes(string $fuente): array
    {
        $stmt = $this->db->prepare(
            "SELECT JSON_EXTRACT(vista_previa, '$.aplicadas') AS aplicadas, JSON_EXTRACT(vista_previa, '$.fuente') AS fuente
             FROM importaciones
             WHERE fuente = ? AND estado = 'aplicada'
             ORDER BY id DESC"
        );
        $stmt->execute([$fuente]);

        $antes = [];
        foreach ($stmt as $importacion) {
            $traidos = json_decode($importacion['fuente'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            foreach (json_decode($importacion['aplicadas'] ?? '[]', true, flags: JSON_THROW_ON_ERROR) as $codigo) {
                $antes[$codigo] ??= $traidos[$codigo];
            }
        }

        return $antes;
    }

    /**
     * Escribe una Creación del plan y registra su Cambio. En Discrepancia, los valores en conflicto se escriben
     * solo si se tomó la fuente; si se mantiene lo actual, no se registra nada por ellos. Antes de escribir, el
     * gancho de la fuente prepara lo suyo, dentro de la misma transacción.
     *
     * @return ?string el contador del resumen que suma, o null si no escribió nada
     */
    private function escribir(
        int $importacion,
        string $autor,
        array $plan,
        array $valores,
        bool $tomarLaFuente,
        ?Gancho $gancho,
        string $codigo,
    ): ?string {
        if ($plan['tipo'] === self::NUEVA) {
            $gancho?->alEscribir($importacion, $codigo);
            $id = $this->catalogo->crear($valores, $valores['clasificacion'] ?? []);
            $this->cambios->registrar($id, Cambios::IMPORTACION, $autor, [], $plan['valores'], $importacion);

            return 'creadas';
        }

        $escritos = array_filter(
            $plan['valores'],
            fn (array $cambiado) => $cambiado['decision'] === self::SE_SOBRESCRIBE || $tomarLaFuente,
        );
        if ($escritos === []) {
            return null;
        }
        $gancho?->alEscribir($importacion, $codigo);

        $nuevos = array_map(fn (array $cambiado) => $cambiado['fuente'], $escritos);
        $this->catalogo->actualizar(
            $plan['id'],
            array_intersect_key($nuevos, array_flip(Catalogo::CAMPOS)),
            array_key_exists('clasificacion', $nuevos) ? $valores['clasificacion'] : null,
            array_key_exists('medios', $nuevos) ? $valores['medios'] : null,
        );
        $this->cambios->registrar(
            $plan['id'], Cambios::IMPORTACION, $autor, array_map(fn (array $cambiado) => $cambiado['actual'], $escritos),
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

    /** @return array{elegidas: list<string>, tomar_la_fuente: list<string>, decididas: list<string>} */
    private static function seleccion(array $elegidas, array $tomarLaFuente, array $decididas = []): array
    {
        return [
            'elegidas' => array_values(array_unique($elegidas)),
            'tomar_la_fuente' => array_values(array_unique($tomarLaFuente)),
            'decididas' => array_values(array_unique($decididas)),
        ];
    }

    private static function verificado(array $plan): string
    {
        return Valores::json(array_intersect_key($plan, array_flip(self::VERIFICADO)));
    }

    /** Bloquea la fila de la Importación hasta el fin de la transacción; tiene que estar pendiente y no vencida. */
    private function bloquearPendiente(int $id): array
    {
        $stmt = $this->db->prepare('SELECT id, estado, ' . self::VENCIO . ' AS vencio FROM importaciones WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $fila = $stmt->fetch() ?: throw new ImportacionNoPendiente("No existe la Importación {$id}.");
        $estado = $fila['vencio'] && $fila['estado'] === 'pendiente' ? 'vencida' : $fila['estado'];
        if ($estado !== 'pendiente') {
            throw new ImportacionNoPendiente("La Importación {$id} está {$estado}: ya no se puede cambiar, aplicar ni descartar.");
        }

        return $this->importacion($id);
    }

    private function guardarVistaPrevia(int $id, array $vistaPrevia): void
    {
        $this->db->prepare('UPDATE importaciones SET vista_previa = ?, ' . implode(' = ?, ', self::RESUMEN) . ' = ? WHERE id = ?')
            ->execute([Valores::json($vistaPrevia), ...array_map('intval', array_values(self::resumenDeSeleccion($vistaPrevia))), $id]);
    }

    private function gancho(string $fuente): ?Gancho
    {
        return $this->ganchos[$fuente] ?? null;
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
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $resultado;
    }
}
