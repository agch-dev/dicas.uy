<?php

declare(strict_types=1);

namespace App;

/**
 * Lo que alguien escribió en el buscador del Catálogo: el `texto` para mostrar y las `palabras` que se buscan.
 * Las tildes y las mayúsculas las ignora la base (utf8mb4_unicode_ci).
 */
final class Busqueda
{
    private const LARGO_MAXIMO = 80;

    /** No dicen nada de la pieza: «bolso de corbatas» busca «bolso» y «corbatas» */
    private const SIN_PESO = ['a', 'al', 'con', 'de', 'del', 'el', 'en', 'la', 'las', 'lo', 'los', 'o', 'para', 'por', 'un', 'una', 'y'];

    public readonly string $texto;

    /** @var list<string> en singular: «collares» busca «collar», que también encuentra «collares» */
    public readonly array $palabras;

    /** @param mixed $texto el parámetro `q` tal como llega del pedido */
    public function __construct(mixed $texto)
    {
        $texto = is_string($texto) ? mb_scrub($texto, 'UTF-8') : '';
        $this->texto = trim(mb_substr(trim(preg_replace('/\s+/u', ' ', $texto)), 0, self::LARGO_MAXIMO));

        // El guion queda: es parte del Código (ACC-001)
        $palabras = preg_split('/[^\p{L}\p{N}-]+/u', mb_strtolower($this->texto), -1, PREG_SPLIT_NO_EMPTY);
        $palabras = array_filter($palabras, fn (string $palabra) => trim($palabra, '-') !== '');
        $conPeso = array_diff($palabras, self::SIN_PESO);
        $this->palabras = array_values(array_unique(array_map(self::singular(...), $conPeso ?: $palabras)));
    }

    /**
     * La condición SQL de que `$columna` tenga todas las palabras, con sus parámetros.
     *
     * @return array{string, list<string>}
     */
    public function condicion(string $columna): array
    {
        return [
            '(' . implode(' AND ', array_fill(0, count($this->palabras), "{$columna} LIKE ?")) . ')',
            // Las palabras no tienen «%», «_» ni barras: solo letras, números y guiones
            array_map(fn (string $palabra) => "%{$palabra}%", $this->palabras),
        ];
    }

    /** «collares» → «collar», «corbatas» → «corbata». Las de tres letras («mes») quedan como están. */
    private static function singular(string $palabra): string
    {
        return preg_replace(['/^(.{2,}[lrnd])es$/u', '/^(.{2,}[aeiouáéíóú])s$/u'], '$1', $palabra);
    }
}
