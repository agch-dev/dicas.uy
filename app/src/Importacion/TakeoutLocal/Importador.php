<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use Intervention\Image\Exceptions\RuntimeException as ErrorDeImagen;
use RuntimeException;

/**
 * La Importación de fotos del lado del script: abre la Importación, le pide al servidor los hashes que ya tiene,
 * procesa solo lo nuevo de cada álbum válido, sube el conjunto de cada Creación y al final cierra la Importación.
 *
 * Un conjunto que no entra en un pedido (por `post_max_size` o `max_file_uploads` del servidor) se sube en varios:
 * cada pedido manda el conjunto hasta ahí, con los archivos solo de los medios que se agregan. El servidor reconoce
 * los que ya se subieron en esta Importación, y el último pedido deja el conjunto completo.
 */
final class Importador
{
    /** El servidor acepta 64 MB por pedido (post_max_size): queda margen para el resto del multipart. */
    public const MAX_BYTES_POR_PEDIDO = 48 * 1024 * 1024;
    /** El servidor recibe 100 archivos por pedido (max_file_uploads) y avisa si llegan todos. */
    public const MAX_ARCHIVOS_POR_PEDIDO = 98;

    /** @var \Closure(string): void */
    private \Closure $progreso;

    /** @param ?callable(string): void $progreso recibe una línea por cada paso, para mostrar mientras corre */
    public function __construct(
        private Api $api,
        private Procesador $procesador,
        private int $maxBytesPorPedido = self::MAX_BYTES_POR_PEDIDO,
        private int $maxArchivosPorPedido = self::MAX_ARCHIVOS_POR_PEDIDO,
        ?callable $progreso = null,
    ) {
        $this->progreso = \Closure::fromCallable($progreso ?? fn (string $linea) => null);
    }

    /**
     * @throws ErrorDeApi si la API falla, salvo cuando rechaza el conjunto de una Creación (422): eso queda como
     *         error de ese álbum y sigue con los demás
     */
    public function importar(Lectura $lectura): Informe
    {
        $errores = $lectura->errores;
        $avisos = $lectura->avisos;
        $subidos = [];

        $importacion = $this->api->abrir();
        ($this->progreso)("Importación {$importacion} abierta.");
        // El Código como lo tiene el servidor, sin distinguir mayúsculas, y sus hashes
        $delServidor = [];
        foreach ($this->api->hashes() as $codigo => $hashes) {
            $delServidor[mb_strtoupper((string) $codigo)] = ['codigo' => (string) $codigo, 'hashes' => array_flip($hashes)];
        }

        foreach ($lectura->albumes as $codigo => $medios) {
            // El Lector ya dejó afuera los Códigos que la API no acepta
            $codigo = (string) $codigo;
            $creacion = $delServidor[mb_strtoupper($codigo)] ?? null;
            $procesados = [];
            try {
                $conjunto = $this->conjunto($codigo, $medios, $creacion['hashes'] ?? null, $avisos, $procesados);
                if ($conjunto === []) {
                    $errores[$codigo][] = 'No queda ningún medio para subir.';
                    continue;
                }
                $this->subir($importacion, $creacion['codigo'] ?? $codigo, $conjunto);
            } catch (ErrorDeApi $e) {
                if (!$e->esDelConjunto()) {
                    // Un token inválido, una Importación cerrada o la red caída no son de este álbum: no sigue
                    throw new ErrorDeApi(
                        "Se cortó en {$codigo}: {$e->getMessage()} La Importación {$importacion} quedó sin cerrar; "
                        . 'al volver a correr el script se abre otra y se descarta esa.',
                        $e->estado,
                    );
                }
                $errores[$codigo][] = $e->getMessage();
                continue;
            } catch (RuntimeException $e) {
                $errores[$codigo][] = $e->getMessage();
                continue;
            } finally {
                array_map(fn (string $ruta) => is_file($ruta) && unlink($ruta), $procesados);
            }

            if ($creacion === null) {
                $avisos[$codigo][] = 'no hay una Creación con ese Código: no se crea y queda como error en el plan.';
                continue;
            }
            $subidos[$creacion['codigo']] = [
                'fotos' => count(array_filter($conjunto, fn (array $medio) => $medio['tipo'] === TipoDeMedio::Foto->value)),
                'reels' => count(array_filter($conjunto, fn (array $medio) => $medio['tipo'] === TipoDeMedio::Reel->value)),
                'nuevos' => count(array_filter($conjunto, fn (array $medio) => $medio['archivos'] !== [])),
            ];
        }

        $plan = $this->api->cerrar($importacion);
        ($this->progreso)("Importación {$importacion} cerrada.");
        ksort($errores);
        ksort($avisos);

        return new Informe($importacion, Informe::leidos($lectura), $lectura->ignorados, $errores, $avisos, $subidos, $plan);
    }

    /**
     * El conjunto de medios de un álbum para la API, procesando solo los que el servidor no tiene. Un Reel que no
     * entra se saltea con un aviso.
     *
     * @param list<Medio> $medios
     * @param ?array<string, int> $enElServidor los hashes que ya tiene la Creación, o null si no existe (no se procesa nada)
     * @param array<string, list<string>> $avisos
     * @param list<string> $procesados se le agregan los archivos que genera, para borrarlos después
     * @return list<array{tipo: string, hash: string, archivos: array<string, string>}>
     * @throws RuntimeException si un archivo no se puede procesar o está repetido
     */
    private function conjunto(string $codigo, array $medios, ?array $enElServidor, array &$avisos, array &$procesados): array
    {
        $conjunto = [];
        $vistos = [];
        foreach ($medios as $i => $medio) {
            $nombre = basename($medio->ruta);
            $indice = $medio->indice();
            $hash = hash_file('sha256', $medio->ruta);
            if (isset($vistos[$hash])) {
                throw new RuntimeException("{$nombre} ({$indice}) es el mismo archivo que {$vistos[$hash]}.");
            }
            $vistos[$hash] = "{$nombre} ({$indice})";

            $archivos = [];
            if ($enElServidor !== null && !isset($enElServidor[$hash])) {
                ($this->progreso)("{$codigo}: procesando {$indice} ({$nombre}), " . ($i + 1) . ' de ' . count($medios) . '…');
                if ($medio->tipo === TipoDeMedio::Foto) {
                    try {
                        $archivos = $this->procesador->foto($medio->ruta);
                    } catch (ErrorDeImagen $e) {
                        throw new RuntimeException("No se pudo leer la foto {$nombre} ({$indice}): {$e->getMessage()}", previous: $e);
                    }
                } else {
                    $archivos = $this->procesador->reel($medio->ruta);
                    if ($archivos === null) {
                        $avisos[$codigo][] = "el Reel {$indice} ({$nombre}) no entra en el límite: se saltea.";
                        continue;
                    }
                }
                array_push($procesados, ...array_values($archivos));
            }
            $conjunto[] = ['tipo' => $medio->tipo->value, 'hash' => $hash, 'archivos' => $archivos];
        }

        return $conjunto;
    }

    /**
     * Sube el conjunto en tantos pedidos como haga falta.
     *
     * @param list<array{tipo: string, hash: string, archivos: array<string, string>}> $conjunto
     * @throws ErrorDeApi
     */
    private function subir(int $importacion, string $codigo, array $conjunto): void
    {
        $cortes = [];
        $archivos = 0;
        $bytes = 0;
        foreach ($conjunto as $i => $medio) {
            $susArchivos = count($medio['archivos']);
            $susBytes = array_sum(array_map('filesize', $medio['archivos']));
            if ($archivos > 0 && ($archivos + $susArchivos > $this->maxArchivosPorPedido || $bytes + $susBytes > $this->maxBytesPorPedido)) {
                $cortes[] = $i;
                $archivos = 0;
                $bytes = 0;
            }
            $archivos += $susArchivos;
            $bytes += $susBytes;
        }
        $cortes[] = count($conjunto);

        $desde = 0;
        foreach ($cortes as $hasta) {
            $pedido = [];
            foreach (array_slice($conjunto, 0, $hasta) as $i => $medio) {
                $pedido[] = $i < $desde ? ['archivos' => []] + $medio : $medio;
            }
            ($this->progreso)("{$codigo}: subiendo " . ($hasta === count($conjunto) ? 'el conjunto' : "{$hasta} de " . count($conjunto)) . '…');
            $this->api->subir($importacion, $codigo, $pedido);
            $desde = $hasta;
        }
    }
}
