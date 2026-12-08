<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use App\Importacion\Takeout;
use InvalidArgumentException;
use Normalizer;

/**
 * Lee la carpeta descomprimida del Takeout: los álbumes `CAT_<Código>` de `Google Fotos` y, en cada uno, los archivos
 * con `f<n>` (foto) o `r<n>` (Reel) en la descripción de su JSON, en orden: primero las fotos por número y después
 * los Reels. Los demás álbumes y archivos se ignoran. Un álbum con un índice repetido, o sin ningún archivo con
 * descripción, queda con error y esa Creación no se toca.
 *
 * Los nombres de los JSON son inestables (`foto.jpg.json`, `foto.jpg.supplemental-metadata.json`, recortados, con
 * el `(1)` cambiado de lugar), así que cada JSON se empareja con su archivo probando, en orden: el nombre que sale
 * del JSON, el `title` que trae adentro y, si el nombre está recortado, el único archivo que empieza igual. Si el
 * álbum trae además la versión editada en Google Photos (`foto-editado.jpg`, sin JSON, que puede tener otra
 * extensión), se usa esa: cuenta como una foto nueva. Los nombres se comparan en NFC, por las tildes.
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
                $codigo = mb_strtoupper(self::nfc($nombre[1]));
                if (isset($vistos[$codigo])) {
                    $errores[$codigo][] = "Hay dos álbumes con este Código: «{$vistos[$codigo]}» y «" . basename($album) . '».';
                    unset($albumes[$codigo]);
                    continue;
                }
                $vistos[$codigo] = basename($album);
                if (!preg_match(Takeout::CODIGO, $codigo)) {
                    $errores[$codigo][] = "El Código «{$codigo}» tiene caracteres que no se aceptan. " . Takeout::CODIGO_INVALIDO;
                    continue;
                }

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
        // Los archivos que no son JSON, por su nombre en NFC: así se comparan con lo que dicen los JSON
        $archivos = [];
        $jsons = [];
        foreach (scandir($album) ?: [] as $nombre) {
            if (!is_file("{$album}/{$nombre}")) {
                continue;
            }
            if (mb_strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) === 'json') {
                $jsons[] = $nombre;
            } else {
                $archivos[self::nfc($nombre)] = $nombre;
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
            $titulo = is_string($datos['title'] ?? null) ? $datos['title'] : null;
            if (!preg_match('/^([fr])\s*(\d+)$/i', $descripcion, $indice)) {
                $archivo = self::emparejar($json, $titulo, $archivos, $emparejados, null);
                $avisos[] = 'Se ignora ' . ($archivo ?? $json) . ": su descripción («{$descripcion}») no es f<n> ni r<n>.";
                continue;
            }
            $tipo = TipoDeMedio::deLetra($indice[1]);
            $clave = $tipo->letra() . (int) $indice[2];
            $archivo = self::emparejar($json, $titulo, $archivos, $emparejados, $tipo);
            if ($archivo === null) {
                $errores[] = "No encontré el archivo de {$json} ({$clave}).";
                continue;
            }
            $emparejados[$archivo] = true;
            $porIndice[$clave][] = [$tipo, (int) $indice[2], $archivo];
        }

        $medios = [];
        foreach ($porIndice as $clave => $deEseIndice) {
            if (count($deEseIndice) > 1) {
                $nombres = array_map(fn (array $medio) => $archivos[$medio[2]], $deEseIndice);
                sort($nombres);
                $errores[] = "Hay dos archivos con {$clave}: " . implode(' y ', $nombres) . '.';
                continue;
            }
            [$tipo, $numero, $archivo] = $deEseIndice[0];
            if (!self::sirvePara($archivo, $tipo)) {
                $errores[] = "{$archivos[$archivo]} tiene {$clave}, pero no sirve para " . ($tipo === TipoDeMedio::Foto ? 'una foto' : 'un Reel') . '.';
                continue;
            }
            $editadas = self::editadas($archivo, $tipo, $archivos);
            if (count($editadas) > 1) {
                $avisos[] = "{$archivos[$archivo]} tiene varias versiones editadas (" . implode(', ', array_map(fn ($editada) => $archivos[$editada], $editadas)) . '): se usa la original.';
            } elseif ($editadas !== []) {
                $archivo = $editadas[0];
            }
            $medios[] = new Medio($tipo, $numero, "{$album}/{$archivos[$archivo]}");
        }
        if ($porIndice === [] && $errores === []) {
            $errores[] = 'No tiene archivos con f<n> o r<n> en la descripción.';
        }
        usort($medios, fn (Medio $a, Medio $b) => [$a->tipo === TipoDeMedio::Reel, $a->numero] <=> [$b->tipo === TipoDeMedio::Reel, $b->numero]);
        sort($errores);

        return [$medios, $errores, $avisos];
    }

    /**
     * El archivo de un JSON (su nombre en NFC), o null si no aparece. Si hay dos que podrían ser, como la foto y el
     * video de una Live Photo, se queda con el que sirve para el tipo que dice la descripción.
     *
     * @param array<string, string> $archivos los archivos del álbum que no son JSON: su nombre en el disco, por su nombre en NFC
     * @param array<string, true> $emparejados los que ya tienen su JSON
     */
    private static function emparejar(string $json, ?string $titulo, array $archivos, array $emparejados, ?TipoDeMedio $tipo): ?string
    {
        $base = mb_substr(self::nfc($json), 0, -mb_strlen('.json'));
        // `IMG.jpg(1).json` o `IMG.jpg.supplemental-metadata(1).json` son de `IMG(1).jpg`
        $copia = '';
        if (preg_match('/^(.*)(\(\d+\))$/u', $base, $partes)) {
            [, $base, $copia] = $partes;
        }
        // `.supplemental-metadata`, o lo que quedó de eso si el nombre se recortó
        $punto = mb_strrpos($base, '.');
        if ($punto !== false && $punto > 0) {
            $sufijo = mb_substr($base, $punto);
            $resto = mb_substr($base, 0, $punto);
            if ($sufijo !== '.' && str_starts_with('.supplemental-metadata', mb_strtolower($sufijo)) && str_contains($resto, '.')) {
                $base = $resto;
            }
        }

        $candidatos = [self::conCopia($base, $copia)];
        if ($titulo !== null) {
            $candidatos[] = self::conCopia(self::nfc(basename($titulo)), $copia);
        }
        foreach ($candidatos as $candidato) {
            if (isset($archivos[$candidato])) {
                return $candidato;
            }
        }

        // Nombre recortado: el único archivo libre que empieza como el JSON
        $libres = array_values(array_filter(
            array_keys($archivos),
            fn (string $archivo) => !isset($emparejados[$archivo]) && !self::esEditada($archivo) && str_starts_with($archivo, $base),
        ));
        if (count($libres) > 1 && $tipo !== null) {
            $libres = array_values(array_filter($libres, fn (string $archivo) => self::sirvePara($archivo, $tipo)));
        }

        return count($libres) === 1 ? $libres[0] : null;
    }

    private static function conCopia(string $nombre, string $copia): string
    {
        if ($copia === '') {
            return $nombre;
        }
        $extension = pathinfo($nombre, PATHINFO_EXTENSION);

        return $extension === '' ? "{$nombre}{$copia}" : mb_substr($nombre, 0, -mb_strlen($extension) - 1) . "{$copia}.{$extension}";
    }

    /**
     * Las versiones editadas de un archivo que trae el álbum (sin JSON), con cualquier extensión que sirva para su
     * tipo: una HEIC puede tener su editada en JPG.
     *
     * @param array<string, string> $archivos
     * @return list<string> sus nombres en NFC
     */
    private static function editadas(string $archivo, TipoDeMedio $tipo, array $archivos): array
    {
        $nombre = mb_strtolower(pathinfo($archivo, PATHINFO_FILENAME));
        $editadas = [];
        foreach (array_keys($archivos) as $otro) {
            $suNombre = mb_strtolower(pathinfo($otro, PATHINFO_FILENAME));
            foreach (self::EDITADAS as $sufijo) {
                if ($suNombre === "{$nombre}{$sufijo}" && self::sirvePara($otro, $tipo)) {
                    $editadas[] = $otro;
                }
            }
        }
        sort($editadas);

        return $editadas;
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

    private static function sirvePara(string $archivo, TipoDeMedio $tipo): bool
    {
        return in_array(mb_strtolower(pathinfo($archivo, PATHINFO_EXTENSION)), $tipo === TipoDeMedio::Foto ? self::FOTOS : self::REELS, true);
    }

    /** El nombre en NFC: macOS y los zip pueden escribir las tildes descompuestas (NFD), y el JSON no. */
    private static function nfc(string $nombre): string
    {
        return class_exists(Normalizer::class) ? (Normalizer::normalize($nombre, Normalizer::FORM_C) ?: $nombre) : $nombre;
    }
}
