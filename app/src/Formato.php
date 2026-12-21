<?php

declare(strict_types=1);

namespace App;

/**
 * Cómo se escriben en el admin las fechas, los plazos, las cantidades y las listas, y en todo el sitio un texto de
 * varias líneas donde entra una sola. Las fechas llegan como las da la base («2026-12-12 10:30:00») y se muestran
 * sin cambiarles la zona horaria.
 */
final class Formato
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];

    /** «12 dic». */
    public static function fechaCorta(string $fecha): string
    {
        $momento = strtotime($fecha);

        return date('j', $momento) . ' ' . self::MESES[(int) date('n', $momento) - 1];
    }

    /** «14 dic 2026, 11:20». */
    public static function fechaYHora(string $fecha): string
    {
        return self::fechaCorta($fecha) . ' ' . date('Y, H:i', strtotime($fecha));
    }

    /** Hace cuánto pasó algo: «hace 2 horas», o «recién». */
    public static function hace(int $minutos): string
    {
        return $minutos < 1 ? 'recién' : 'hace ' . self::duracion($minutos);
    }

    /** Dentro de cuánto pasa algo: «en 21 horas». */
    public static function dentroDe(int $minutos): string
    {
        return $minutos < 1 ? 'en menos de un minuto' : 'en ' . self::duracion($minutos);
    }

    /** «1 Creación», «3 Creaciones». */
    public static function cantidad(int $cantidad, string $singular, string $plural): string
    {
        return $cantidad . ' ' . ($cantidad === 1 ? $singular : $plural);
    }

    /** «a», «a y b», «a, b y c» (o «a, b o c», con `$conjuncion` «o», que es «u» antes de «o»: «Publicada u Oculta»). */
    public static function enumerar(array $partes, string $conjuncion = 'y'): string
    {
        $partes = array_values($partes);
        $ultima = array_pop($partes);
        if ($conjuncion === 'o' && preg_match('/^h?o/iu', (string) $ultima)) {
            $conjuncion = 'u';
        }

        return $partes === [] ? (string) $ultima : implode(', ', $partes) . " {$conjuncion} " . $ultima;
    }

    /** «1: $450 / 2: $850»: un texto de varias líneas (el precio) en una sola, sin las líneas vacías. */
    public static function enUnaLinea(?string $texto): string
    {
        $lineas = array_map(trim(...), preg_split('/\r\n|\r|\n/', (string) $texto));

        return implode(' / ', array_filter($lineas, fn (string $linea) => $linea !== ''));
    }

    private static function duracion(int $minutos): string
    {
        return match (true) {
            $minutos < 60 => self::cantidad($minutos, 'minuto', 'minutos'),
            $minutos < 48 * 60 => self::cantidad(intdiv($minutos, 60), 'hora', 'horas'),
            default => self::cantidad(intdiv($minutos, 24 * 60), 'día', 'días'),
        };
    }
}
