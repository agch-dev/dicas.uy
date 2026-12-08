<?php

declare(strict_types=1);

namespace App\Admin;

use App\Cambios;
use App\Formato;
use App\Importacion\Fuente;
use App\Valores;
use App\Vistas;

/**
 * El historial de Cambios de una Creación como lo muestra su pestaña Historial: cada Cambio con su origen, su
 * fecha, su autor, el link a su Importación y, por valor, el anterior y el nuevo como se leen (la Clasificación como
 * lista de lugares y los medios como miniaturas). No lee la base: los lugares y los archivos se los da el que llama.
 */
final class Historial
{
    /** La pill y el ícono del punto de cada origen; el de una Importación es el de su fuente (ver Fuente). */
    private const ORIGENES = [
        Cambios::ADMIN => ['pill' => 'Admin', 'icono' => 'user-edit'],
        Cambios::IMPORTACION => ['pill' => 'Importación', 'icono' => null],
        Cambios::AGENTE => ['pill' => 'Agente', 'icono' => 'robot'],
    ];

    /**
     * @param array<string, array{texto: string, corto: string}> $lugares como los da Catalogo::lugares
     * @param array<string, string> $archivos el archivo de cada medio por su hash, como Catalogo::archivosDeMedios
     */
    public function __construct(private array $lugares, private array $archivos)
    {
    }

    /**
     * Los hashes de los medios que nombra el historial, para buscar sus archivos.
     *
     * @param list<array> $historial como Cambios::historial
     * @return list<string>
     */
    public static function hashes(array $historial): array
    {
        $hashes = [];
        foreach ($historial as $cambio) {
            foreach ($cambio['valores'] as $valor) {
                if ($valor['valor'] === 'medios') {
                    foreach ([...$valor['anterior'] ?? [], ...$valor['nuevo'] ?? []] as $medio) {
                        if (isset($medio['hash'])) {
                            $hashes[$medio['hash']] = true;
                        }
                    }
                }
            }
        }

        return array_keys($hashes);
    }

    /**
     * @param list<array> $historial como Cambios::historial, del más nuevo al más viejo
     * @return list<array{origen: string, pill: string, icono: string, fecha: string, autor: string, importacion: ?array{id: int, texto: string}, valores: list<array>}>
     *         cada valor es {campo, tipo, anterior, nuevo}: `tipo` texto (dos textos), lista (dos listas de lugares)
     *         o medios (dos listas de {tipo, archivo}, con archivo null si ese medio ya no está). Una lista es null
     *         si la Creación todavía no tenía ese valor (el anterior de una Creación nueva).
     */
    public function cambios(array $historial): array
    {
        return array_map(fn (array $cambio) => [
            'origen' => $cambio['origen'],
            'pill' => self::ORIGENES[$cambio['origen']]['pill'],
            'icono' => self::ORIGENES[$cambio['origen']]['icono'] ?? Fuente::textos($cambio['importacion_fuente'])['icono'],
            'fecha' => Formato::fechaYHora($cambio['created_at']),
            'autor' => $cambio['autor'],
            'importacion' => $cambio['importacion_id'] === null ? null : [
                'id' => (int) $cambio['importacion_id'],
                // «Planilla catalogo.ods · 3 dic», «Fotos (Takeout) · 28 nov»
                'texto' => trim(Fuente::textos($cambio['importacion_fuente'])['etiqueta'] . ' ' . $cambio['importacion_archivo'])
                    . ' · ' . Formato::fechaCorta($cambio['importacion_fecha']),
            ],
            'valores' => array_map($this->valor(...), $cambio['valores']),
        ], $historial);
    }

    /** @param array{valor: string, anterior: mixed, nuevo: mixed} $valor en su forma canónica (ver Valores) */
    private function valor(array $valor): array
    {
        $tipo = match ($valor['valor']) {
            'clasificacion' => 'lista',
            'medios' => 'medios',
            default => 'texto',
        };

        return [
            'campo' => Valores::NOMBRES[$valor['valor']][0],
            'tipo' => $tipo,
            'anterior' => $this->leido($valor['valor'], $tipo, $valor['anterior']),
            'nuevo' => $this->leido($valor['valor'], $tipo, $valor['nuevo']),
        ];
    }

    private function leido(string $valor, string $tipo, mixed $dato): mixed
    {
        return match (true) {
            $tipo !== 'texto' && $dato === null => null,
            $tipo === 'lista' => array_map($this->lugar(...), $dato),
            $tipo === 'medios' => array_map(fn (array $medio) => [
                'tipo' => $medio['tipo'],
                'archivo' => $medio['archivo'] ?? $this->archivos[$medio['hash'] ?? ''] ?? null,
            ], $dato),
            default => match (true) {
                $valor === 'destacada' => $dato ? 'Sí' : 'No',
                $valor === 'estado' => Vistas::ESTADOS[$dato] ?? '—',
                $valor === 'disponibilidad' => Vistas::DISPONIBILIDADES[$dato]['etiqueta'] ?? '—',
                $dato === null => '—',
                default => (string) $dato,
            },
        };
    }

    /** «Accesorios › Collares»; con sus slugs si la Categoría o la Subcategoría ya no existe. */
    private function lugar(array $lugar): string
    {
        [$categoria, $subcategoria] = $lugar;
        $clave = $subcategoria === null ? $categoria : "{$categoria}/{$subcategoria}";

        return $this->lugares[$clave]['texto'] ?? ($subcategoria === null ? $categoria : "{$categoria} › {$subcategoria}");
    }
}
