<?php

declare(strict_types=1);

namespace App\Landing;

use App\Sitio;

/**
 * Del formulario del admin al documento de contenido de la landing, con la forma de Validacion::ESQUEMA:
 * toma solo sus campos, deja las listas en el orden en que llegan y normaliza los saltos de línea.
 * No valida: lo que falta o no es texto llega vacío, para que Validacion lo marque junto al campo.
 */
final class Formulario
{
    public static function documento(array $post): array
    {
        $documento = self::campos(Validacion::ESQUEMA, $post);

        return $documento['modo'] === 'sin feria' ? self::sinFilasEnBlanco($documento) : $documento;
    }

    /**
     * El documento del que parte el formulario cuando todavía no hay contenido: todo vacío, cada lista con su mínimo
     * de filas vacías, sin Feria y con los textos que tienen un valor por defecto (los de «Sobre mis creaciones»,
     * el sitio y el Catálogo). Las tarjetas de Creaciones empiezan sin ninguna: cada una elige una Categoría del
     * Catálogo, que puede no tener todavía.
     */
    public static function vacio(): array
    {
        $documento = self::conMinimos(Validacion::ESQUEMA, self::campos(Validacion::ESQUEMA, []));
        $documento['modo'] = Validacion::MODOS[2]; // sin feria
        $documento['sobre'] = SobreMisCreaciones::POR_DEFECTO;
        $documento['catalogo'] = TextosDelCatalogo::POR_DEFECTO;

        return array_replace_recursive($documento, TextosDelSitio::POR_DEFECTO);
    }

    /** @return array<string, string> las imágenes del documento por ruta ("feria.folleto" => nombre base) */
    public static function imagenes(array $documento): array
    {
        return self::imagenesDe(Validacion::ESQUEMA, $documento, '');
    }

    /** El documento con $valor en la ruta "feria.folleto" o "portada_sin_feria.polaroids.0.foto" */
    public static function conValor(array $documento, string $ruta, string $valor): array
    {
        $lugar = &$documento;
        foreach (explode('.', $ruta) as $clave) {
            $lugar = &$lugar[$clave];
        }
        $lugar = $valor;

        return $documento;
    }

    /** "Hoy se ve: Con Feria (auto: la Feria termina el 22 nov)": lo que muestra la landing ahora, bajo el Modo */
    public static function hoySeVe(array $documento, Sitio $sitio, \DateTimeImmutable $ahora): string
    {
        $feria = new Feria($documento['feria'], $sitio);
        $hay = $feria->hayFeria($documento['modo'], $ahora);
        $texto = 'Hoy se ve: ' . ($hay ? 'Con Feria' : 'Sin Feria');

        return $documento['modo'] === 'auto'
            ? $texto . ' (auto: la Feria ' . ($hay ? 'termina' : 'terminó') . " el {$feria->ultimoDiaCorto()})"
            : $texto;
    }

    /**
     * Sin Feria, la Feria puede quedar vacía (ver Validacion::SOLO_CON_FERIA), pero el formulario manda sus filas en
     * blanco: un día sin nada y un extra con solo el ícono, que el select siempre trae. No se guardan.
     */
    private static function sinFilasEnBlanco(array $documento): array
    {
        foreach (Validacion::SOLO_CON_FERIA as $seccion) {
            foreach (Validacion::ESQUEMA[$seccion] as $nombre => $regla) {
                if (is_array($regla) && isset($regla['lista'])) {
                    $documento[$seccion][$nombre] = array_values(array_filter(
                        $documento[$seccion][$nombre],
                        fn (array $fila) => array_filter(array_diff_key($fila, ['icono' => true]), fn (string $valor) => trim($valor) !== '') !== [],
                    ));
                }
            }
        }

        return $documento;
    }

    private static function imagenesDe(array $campos, array $valores, string $prefijo): array
    {
        $imagenes = [];
        foreach ($campos as $nombre => $regla) {
            $valor = $valores[$nombre] ?? null;
            if ($regla === 'imagen') {
                $imagenes[$prefijo . $nombre] = is_string($valor) ? $valor : '';
            } elseif (is_array($regla) && !isset($regla['lista'])) {
                $imagenes += self::imagenesDe($regla, is_array($valor) ? $valor : [], "{$prefijo}{$nombre}.");
            } elseif (is_array($regla)) {
                foreach (is_array($valor) ? $valor : [] as $i => $elemento) {
                    $imagenes += self::imagenesDe($regla['de'], is_array($elemento) ? $elemento : [], "{$prefijo}{$nombre}.{$i}.");
                }
            }
        }

        return $imagenes;
    }

    private static function conMinimos(array $campos, array $valores): array
    {
        foreach ($campos as $nombre => $regla) {
            if (is_array($regla) && !isset($regla['lista'])) {
                $valores[$nombre] = self::conMinimos($regla, $valores[$nombre]);
            } elseif (is_array($regla) && !in_array('categoria', $regla['de'], true)) {
                $valores[$nombre] = array_fill(0, $regla['lista'][0], self::campos($regla['de'], []));
            }
        }

        return $valores;
    }

    private static function campos(array $campos, array $valores): array
    {
        $documento = [];
        foreach ($campos as $nombre => $regla) {
            $documento[$nombre] = self::valor($regla, $valores[$nombre] ?? null);
        }

        return $documento;
    }

    private static function valor(string|array $regla, mixed $valor): string|array
    {
        if (is_string($regla)) {
            // El .ics y los textos de la landing cuentan con \n: un \r suelto llegaría crudo
            return is_string($valor) ? str_replace(["\r\n", "\r"], "\n", $valor) : '';
        }

        $valor = is_array($valor) ? $valor : [];
        if (!isset($regla['lista'])) {
            return self::campos($regla, $valor);
        }

        // Las filas nuevas llegan con claves del navegador ("n1"): vale el orden, no la clave
        return array_values(array_map(fn (mixed $elemento) => self::campos($regla['de'], is_array($elemento) ? $elemento : []), $valor));
    }
}
