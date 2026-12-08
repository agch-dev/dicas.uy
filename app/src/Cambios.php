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

    public function __construct(private PDO $db)
    {
    }

    /**
     * Registra un Cambio con los valores que cambiaron, comparados en su forma canónica (ver Valores).
     * Si no cambió ninguno, no registra nada. `$importacion` va si y solo si el origen es una Importación.
     *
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
    ): void {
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
            return;
        }

        $this->db->prepare(
            'INSERT INTO cambios (creacion_id, origen, importacion_id, autor, valores) VALUES (?, ?, ?, ?, ?)'
        )->execute([$creacion, $origen, $importacion, $autor, json_encode($valores, JSON_UNESCAPED_UNICODE)]);
    }

    /** El valor nuevo del último Cambio de origen Importación que tocó ese valor; null si ninguno lo tocó. */
    public function ultimoImportado(int $creacion, string $valor): mixed
    {
        return $this->ultimo($creacion, $valor, self::IMPORTACION)['nuevo'] ?? null;
    }

    /** El origen del último Cambio que tocó ese valor; null si ninguno lo tocó. */
    public function origenDelUltimoCambio(int $creacion, string $valor): ?string
    {
        return $this->ultimo($creacion, $valor)['origen'] ?? null;
    }

    /** Los Cambios de la Creación, del más reciente al más viejo, con `valores` decodificados. */
    public function historial(int $creacion): array
    {
        $stmt = $this->db->prepare('SELECT * FROM cambios WHERE creacion_id = ? ORDER BY id DESC');
        $stmt->execute([$creacion]);

        return array_map(
            fn (array $cambio) => ['valores' => json_decode($cambio['valores'], true)] + $cambio,
            $stmt->fetchAll(),
        );
    }

    /** @return ?array{origen: string, nuevo: mixed} */
    private function ultimo(int $creacion, string $valor, ?string $origen = null): ?array
    {
        foreach ($this->historial($creacion) as $cambio) {
            if ($origen !== null && $cambio['origen'] !== $origen) {
                continue;
            }
            foreach ($cambio['valores'] as $cambiado) {
                if ($cambiado['valor'] === $valor) {
                    return ['origen' => $cambio['origen'], 'nuevo' => $cambiado['nuevo']];
                }
            }
        }

        return null;
    }
}
