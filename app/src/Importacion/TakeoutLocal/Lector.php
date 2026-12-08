<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use InvalidArgumentException;

/**
 * Lee la carpeta descomprimida del Takeout: los álbumes `CAT_<Código>` de `Google Fotos` y, en cada uno, los archivos
 * con `f<n>` (foto) o `r<n>` (Reel) en la descripción de su JSON, en orden: primero las fotos por número y después
 * los Reels. Los demás álbumes y archivos se ignoran. Un álbum con un índice repetido, o sin ningún archivo con
 * descripción, queda con error y esa Creación no se toca.
 *
 * Los nombres de los JSON son inestables (`foto.jpg.json`, `foto.jpg.supplemental-metadata.json`, recortados, con
 * el `(1)` cambiado de lugar), así que cada JSON se empareja con su archivo probando, en orden: el nombre que sale
 * del JSON, el `title` que trae adentro y, si el nombre está recortado, el único archivo que empieza igual. Si el
 * álbum trae además la versión editada en Google Photos (`foto-editado.jpg`, sin JSON), se usa esa: cuenta como una
 * foto nueva.
 */
final class Lector
{
    private const FOTOS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'];
    private const REELS = ['mp4', 'mov', 'm4v', '3gp'];
    /** Los sufijos que Google Photos les pone a las editadas, según el idioma de la cuenta. */
    private const EDITADAS = ['-editado', '-editada', '-ha editado', '-edited'];

    /** @throws InvalidArgumentException si la carpeta no tiene `Google Fotos` */
    public function leer(string $carpeta): Lectura
    {
        $carpeta = rtrim($carpeta, '/');
        // `Google Fotos` lleva un espacio duro: se busca con un glob, nunca escrito a mano
        $raices = array_merge(...array_map(
            fn (string $patron) => glob($patron, GLOB_ONLYDIR) ?: [],
            ["{$carpeta}/Google*Fotos", "{$carpeta}/Google*Photos", "{$carpeta}/Takeout/Google*Fotos", "{$carpeta}/Takeout/Google*Photos"],
        ));
        if (preg_match('/^Google.(Fotos|Photos)$/u', basename($carpeta))) {
            $raices[] = $carpeta;
        }
        if ($raices === []) {
            throw new InvalidArgumentException("No encontré la carpeta «Google Fotos» en {$carpeta}.");
        }

        $albumes = [];
        $ignorados = [];
        $errores = [];
        $avisos = [];
        $vistos = [];
        foreach ($raices as $raiz) {
            foreach (glob("{$raiz}/*", GLOB_ONLYDIR) ?: [] as $album) {
                if (!preg_match('/^\s*CAT\s*_\s*(\S+)\s*$/iu', basename($album), $nombre)) {
                    $ignorados[] = basename($album);
                    continue;
                }
                $codigo = mb_strtoupper($nombre[1]);
                if (isset($vistos[$codigo])) {
                    $errores[$codigo][] = "Hay dos álbumes con este Código: «{$vistos[$codigo]}» y «" . basename($album) . '».';
                    unset($albumes[$codigo]);
                    continue;
                }
                $vistos[$codigo] = basename($album);

                [$medios, $erroresDelAlbum, $avisosDelAlbum] = self::leerAlbum($album);
                if ($avisosDelAlbum !== []) {
                    $avisos[$codigo] = $avisosDelAlbum;
                }
                if ($erroresDelAlbum !== []) {
                    $errores[$codigo] = $erroresDelAlbum;
                } else {
                    $albumes[$codigo] = $medios;
                }
            }
        }
        ksort($albumes);
        sort($ignorados);
        ksort($errores);

        return new Lectura($albumes, $ignorados, $errores, $avisos);
    }

    /** @return array{0: list<Medio>, 1: list<string>, 2: list<string>} los medios en orden, los errores y los avisos */
    private static function leerAlbum(string $album): array
    {
        $archivos = [];
        $jsons = [];
        foreach (scandir($album) ?: [] as $nombre) {
            if (!is_file("{$album}/{$nombre}")) {
                continue;
            }
            if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) === 'json') {
                $jsons[] = $nombre;
            } else {
                $archivos[] = $nombre;
            }
        }

        $porIndice = [];
        $errores = [];
        $avisos = [];
        $emparejados = [];
        foreach ($jsons as $json) {
            $datos = json_decode((string) file_get_contents("{$album}/{$json}"), true);
            $descripcion = is_array($datos) && is_string($datos['description'] ?? null) ? trim($datos['description']) : '';
            if ($descripcion === '') {
                continue;
            }
            $archivo = self::emparejar($json, is_string($datos['title'] ?? null) ? $datos['title'] : null, $archivos, $emparejados);
            if (!preg_match('/^([fr])\s*(\d+)$/i', $descripcion, $indice)) {
                $avisos[] = "Se ignora " . ($archivo ?? $json) . ": su descripción («{$descripcion}») no es f<n> ni r<n>.";
                continue;
            }
            $clave = strtolower($indice[1]) . (int) $indice[2];
            if ($archivo === null) {
                $errores[] = "No encontré el archivo de {$json} ({$clave}).";
                continue;
            }
            $emparejados[$archivo] = true;
            $porIndice[$clave][] = $archivo;
        }

        $medios = [];
        foreach ($porIndice as $clave => $nombres) {
            if (count($nombres) > 1) {
                sort($nombres);
                $errores[] = "Hay dos archivos con {$clave}: " . implode(' y ', $nombres) . '.';
                continue;
            }
            $tipo = $clave[0] === 'f' ? 'foto' : 'reel';
            $archivo = self::editada($nombres[0], $archivos) ?? $nombres[0];
            $extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
            if (!in_array($extension, $tipo === 'foto' ? self::FOTOS : self::REELS, true)) {
                $errores[] = "{$archivo} tiene {$clave}, pero no es " . ($tipo === 'foto' ? 'una foto' : 'un video') . '.';
                continue;
            }
            $medios[] = new Medio($tipo, (int) substr($clave, 1), "{$album}/{$archivo}");
        }
        if ($porIndice === [] && $errores === []) {
            $errores[] = 'No tiene archivos con f<n> o r<n> en la descripción.';
        }
        usort($medios, fn (Medio $a, Medio $b) => [$a->tipo === 'reel', $a->numero] <=> [$b->tipo === 'reel', $b->numero]);
        sort($errores);

        return [$medios, $errores, $avisos];
    }

    /**
     * El archivo de un JSON, o null si no aparece.
     *
     * @param list<string> $archivos los archivos del álbum que no son JSON
     * @param array<string, true> $emparejados los que ya tienen su JSON
     */
    private static function emparejar(string $json, ?string $titulo, array $archivos, array $emparejados): ?string
    {
        $base = substr($json, 0, -strlen('.json'));
        // `IMG.jpg(1).json` o `IMG.jpg.supplemental-metadata(1).json` son de `IMG(1).jpg`
        $copia = '';
        if (preg_match('/^(.*)(\(\d+\))$/', $base, $partes)) {
            [, $base, $copia] = $partes;
        }
        // `.supplemental-metadata`, o lo que quedó de eso si el nombre se recortó
        $sufijo = strrchr($base, '.');
        if ($sufijo !== false && $sufijo !== '.' && str_starts_with('.supplemental-metadata', strtolower($sufijo)) && str_contains(substr($base, 0, -strlen($sufijo)), '.')) {
            $base = substr($base, 0, -strlen($sufijo));
        }

        $candidatos = [self::conCopia($base, $copia)];
        if ($titulo !== null) {
            $candidatos[] = self::conCopia(basename($titulo), $copia);
        }
        foreach ($candidatos as $candidato) {
            if (in_array($candidato, $archivos, true)) {
                return $candidato;
            }
        }

        // Nombre recortado: el único archivo libre que empieza como el JSON
        $libres = array_filter(
            $archivos,
            fn (string $archivo) => !isset($emparejados[$archivo]) && !self::esEditada($archivo) && str_starts_with($archivo, $base),
        );

        return count($libres) === 1 ? reset($libres) : null;
    }

    private static function conCopia(string $nombre, string $copia): string
    {
        if ($copia === '') {
            return $nombre;
        }
        $extension = pathinfo($nombre, PATHINFO_EXTENSION);

        return $extension === '' ? "{$nombre}{$copia}" : substr($nombre, 0, -strlen($extension) - 1) . "{$copia}.{$extension}";
    }

    /**
     * La versión editada de un archivo, si el álbum la trae.
     *
     * @param list<string> $archivos
     */
    private static function editada(string $archivo, array $archivos): ?string
    {
        $extension = pathinfo($archivo, PATHINFO_EXTENSION);
        $nombre = pathinfo($archivo, PATHINFO_FILENAME);
        foreach ($archivos as $otro) {
            foreach (self::EDITADAS as $sufijo) {
                if (mb_strtolower($otro) === mb_strtolower("{$nombre}{$sufijo}.{$extension}")) {
                    return $otro;
                }
            }
        }

        return null;
    }

    private static function esEditada(string $archivo): bool
    {
        $nombre = mb_strtolower(pathinfo($archivo, PATHINFO_FILENAME));
        foreach (self::EDITADAS as $sufijo) {
            if (str_ends_with($nombre, $sufijo)) {
                return true;
            }
        }

        return false;
    }
}
