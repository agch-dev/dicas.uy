<?php

declare(strict_types=1);

namespace App;

use DomainException;
use PDO;

/** El historial de Cambios de cada Creación. */
final class Cambios
{
    public const ADMIN = 'admin';
    public const IMPORTACION = 'importacion';
    public const AGENTE = 'agente';
    /**
     * Cada origen con cómo se muestra: su `etiqueta` en una oración («admin, 12 dic», «Último Cambio: 12 dic ·
     * Importación») y, en el historial, el `tono` de su pill (ver ui.pill) y el `icono` de su punto (el de una
     * Importación es el de su fuente, ver Fuente).
     *
     * @var array<string, array{etiqueta: string, tono: string, icono: ?string}>
     */
    public const ORIGENES = [
        self::ADMIN => ['etiqueta' => 'admin', 'tono' => 'verde', 'icono' => 'user-edit'],
        self::IMPORTACION => ['etiqueta' => 'Importación', 'tono' => 'ambar', 'icono' => null],
        self::AGENTE => ['etiqueta' => 'agente', 'tono' => 'neutra', 'icono' => 'robot'],
    ];

    /**
     * Los Cambios de una Creación que tocan un valor, del más reciente al más viejo. Parámetros: Creación y
     * valor (como texto JSON). `valores` es una lista de {valor, anterior, nuevo}.
     */
    private const QUE_TOCAN = "
        SELECT * FROM cambios
        WHERE creacion_id = ? AND JSON_CONTAINS(JSON_EXTRACT(valores, '$[*].valor'), ?)";

    public function __construct(private PDO $db)
    {
    }

    /**
     * Registra un Cambio con los valores que cambiaron, comparados en su forma canónica (ver Valores).
     * Si no cambió ninguno, no registra nada y devuelve false. `$importacion` va si y solo si el origen es una Importación.
     * No abre una transacción: corre dentro de la del que llama, junto con el guardado de la Creación.
     *
     * @param string $origen uno de ORIGENES
     * @param array<string, mixed> $anteriores
     * @param array<string, mixed> $nuevos
     */
    public function registrar(
        int $creacion,
        string $origen,
        string $autor,
        array $anteriores,
        array $nuevos,
        ?int $importacion = null,
    ): bool {
        if (!array_key_exists($origen, self::ORIGENES)) {
            throw new DomainException("«{$origen}» no es un origen de Cambio.");
        }
        if (($origen === self::IMPORTACION) !== ($importacion !== null)) {
            throw new DomainException('Un Cambio pertenece a una Importación si y solo si su origen es una Importación.');
        }

        $valores = [];
        foreach ($nuevos as $valor => $nuevo) {
            $anterior = Valores::canonico($valor, $anteriores[$valor] ?? null);
            $nuevo = Valores::canonico($valor, $nuevo);
            if ($anterior !== $nuevo) {
                $valores[] = ['valor' => $valor, 'anterior' => $anterior, 'nuevo' => $nuevo];
            }
        }
        if ($valores === []) {
            return false;
        }

        $this->db->prepare(
            'INSERT INTO cambios (creacion_id, origen, importacion_id, autor, valores) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $creacion, $origen, $importacion, $autor, Valores::json($valores),
        ]);

        return true;
    }

    /**
     * El valor nuevo del último Cambio de origen Importación que tocó ese valor. Es null si ninguno lo tocó
     * o si la Importación lo dejó vacío: fueImportado distingue los dos casos.
     */
    public function ultimoImportado(int $creacion, string $valor): mixed
    {
        return $this->ultimo($creacion, $valor, self::IMPORTACION)['nuevo'] ?? null;
    }

    /** Si algún Cambio de origen Importación tocó ese valor. */
    public function fueImportado(int $creacion, string $valor): bool
    {
        return $this->ultimo($creacion, $valor, self::IMPORTACION) !== null;
    }

    /** El origen del último Cambio que tocó ese valor; null si ninguno lo tocó. */
    public function origenDelUltimoCambio(int $creacion, string $valor): ?string
    {
        return $this->ultimo($creacion, $valor)['origen'] ?? null;
    }

    /**
     * El origen y la fecha del último Cambio que tocó ese valor; null si ninguno lo tocó.
     *
     * @return ?array{origen: string, fecha: string}
     */
    public function ultimoCambio(int $creacion, string $valor): ?array
    {
        $ultimo = $this->ultimo($creacion, $valor);

        return $ultimo === null ? null : ['origen' => $ultimo['origen'], 'fecha' => $ultimo['fecha']];
    }

    /**
     * Cuántos Cambios tiene la Creación y el origen y la fecha del último (null si no tiene), sin leer el historial.
     *
     * @return array{cantidad: int, ultimo: ?array{origen: string, fecha: string}}
     */
    public function resumen(int $creacion): array
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) AS cantidad,
                (SELECT origen FROM cambios WHERE creacion_id = ? ORDER BY id DESC LIMIT 1) AS origen,
                (SELECT created_at FROM cambios WHERE creacion_id = ? ORDER BY id DESC LIMIT 1) AS fecha
             FROM cambios WHERE creacion_id = ?'
        );
        $stmt->execute([$creacion, $creacion, $creacion]);
        $resumen = $stmt->fetch();

        return [
            'cantidad' => (int) $resumen['cantidad'],
            'ultimo' => $resumen['origen'] === null ? null : ['origen' => $resumen['origen'], 'fecha' => $resumen['fecha']],
        ];
    }

    /**
     * Los Cambios de la Creación, del más reciente al más viejo, con `valores` decodificados y, para nombrar su
     * Importación, `importacion_fuente`, `importacion_archivo` e `importacion_fecha` (null si no vino de una).
     */
    public function historial(int $creacion): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, i.fuente AS importacion_fuente, i.archivo AS importacion_archivo, i.created_at AS importacion_fecha
             FROM cambios c LEFT JOIN importaciones i ON i.id = c.importacion_id
             WHERE c.creacion_id = ? ORDER BY c.id DESC'
        );
        $stmt->execute([$creacion]);

        return array_map(fn (array $cambio) => $this->decodificado($cambio), $stmt->fetchAll());
    }

    /** @return ?array{origen: string, fecha: string, nuevo: mixed} el último Cambio (de ese origen, si se pide) que tocó el valor */
    private function ultimo(int $creacion, string $valor, ?string $origen = null): ?array
    {
        $stmt = $this->db->prepare(
            self::QUE_TOCAN . ($origen !== null ? ' AND origen = ?' : '') . ' ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([
            $creacion, Valores::json($valor),
            ...($origen !== null ? [$origen] : []),
        ]);
        $cambio = $stmt->fetch();

        if ($cambio === false) {
            return null;
        }

        $tocado = array_column($this->decodificado($cambio)['valores'], null, 'valor')[$valor];

        return ['origen' => $cambio['origen'], 'fecha' => $cambio['created_at'], 'nuevo' => $tocado['nuevo']];
    }

    private function decodificado(array $cambio): array
    {
        return ['valores' => json_decode($cambio['valores'], true, flags: JSON_THROW_ON_ERROR)] + $cambio;
    }
}
