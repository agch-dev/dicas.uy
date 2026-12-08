<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

/** Lo que pasó en una corrida del script: álbumes leídos, ignorados, con errores y subidos, y el plan del servidor. */
final readonly class Informe
{
    /**
     * @param ?int $importacion el id de la Importación, o null si fue una simulación
     * @param list<string> $leidos los Códigos de los álbumes `CAT_` (también los que tienen errores)
     * @param list<string> $ignorados los álbumes que no son `CAT_<Código>`
     * @param array<string, list<string>> $errores por Código: esa Creación no se tocó
     * @param array<string, list<string>> $avisos por Código
     * @param array<string, array{fotos: int, reels: int, nuevos: ?int}> $subidos por Código; en una simulación, lo que se subiría
     * @param ?array{creaciones: array<string, string>, errores: array<string, list<string>>} $plan la respuesta de cerrar
     */
    public function __construct(
        public ?int $importacion,
        public array $leidos,
        public array $ignorados,
        public array $errores,
        public array $avisos,
        public array $subidos,
        public ?array $plan,
    ) {
    }

    /** Lo que se subiría, sin contactar al servidor ni procesar nada (`--simular`). */
    public static function simulacion(Lectura $lectura): self
    {
        $subidos = array_map(fn (array $medios) => [
            'fotos' => count(array_filter($medios, fn (Medio $medio) => $medio->tipo === TipoDeMedio::Foto)),
            'reels' => count(array_filter($medios, fn (Medio $medio) => $medio->tipo === TipoDeMedio::Reel)),
            'nuevos' => null,
        ], $lectura->albumes);

        return new self(null, self::leidos($lectura), $lectura->ignorados, $lectura->errores, $lectura->avisos, $subidos, null);
    }

    /** @return list<string> */
    public static function leidos(Lectura $lectura): array
    {
        $leidos = array_map('strval', [...array_keys($lectura->albumes), ...array_keys($lectura->errores)]);
        sort($leidos);

        return $leidos;
    }

    public function texto(): string
    {
        $lineas = [$this->importacion === null ? 'Simulación: no se subió nada.' : "Importación {$this->importacion}.", ''];
        $lineas[] = 'Álbumes leídos: ' . count($this->leidos);
        $lineas[] = 'Ignorados (' . count($this->ignorados) . ')' . ($this->ignorados === [] ? '' : ': ' . implode(', ', $this->ignorados));
        $lineas = [...$lineas, ...self::porCodigo('Con errores (no se tocan)', $this->errores)];
        $lineas = [...$lineas, ...self::porCodigo('Avisos', $this->avisos)];

        $lineas[] = ($this->importacion === null ? 'Se subirían' : 'Subidos') . ' (' . count($this->subidos) . ')' . ($this->subidos === [] ? '' : ':');
        foreach ($this->subidos as $codigo => $subido) {
            $nuevos = $subido['nuevos'] === null ? '' : " ({$subido['nuevos']} " . ($subido['nuevos'] === 1 ? 'nuevo' : 'nuevos') . ')';
            $lineas[] = "  {$codigo}: {$subido['fotos']} " . ($subido['fotos'] === 1 ? 'foto' : 'fotos')
                . ", {$subido['reels']} " . ($subido['reels'] === 1 ? 'Reel' : 'Reels') . $nuevos;
        }

        if ($this->plan !== null) {
            $lineas[] = '';
            $lineas[] = 'Plan del servidor:';
            foreach ($this->plan['creaciones'] as $codigo => $tipo) {
                $lineas[] = "  {$codigo}: {$tipo}";
            }
            $lineas = [...$lineas, ...self::porCodigo('Errores del plan', $this->plan['errores'])];
            $lineas[] = '';
            $lineas[] = 'Falta revisarla y aplicarla en el admin.';
        }

        return implode("\n", $lineas) . "\n";
    }

    /**
     * @param array<string, list<string>> $mensajes
     * @return list<string>
     */
    private static function porCodigo(string $titulo, array $mensajes): array
    {
        if ($mensajes === []) {
            return [];
        }
        $lineas = ["{$titulo} (" . count($mensajes) . '):'];
        foreach ($mensajes as $codigo => $deEseCodigo) {
            foreach ($deEseCodigo as $mensaje) {
                $lineas[] = "  {$codigo}: {$mensaje}";
            }
        }

        return $lineas;
    }
}
