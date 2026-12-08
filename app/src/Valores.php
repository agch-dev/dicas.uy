<?php

declare(strict_types=1);

namespace App;

/**
 * Los valores de una Creación en su forma canónica, para compararlos y guardarlos en el historial de Cambios.
 * Cada campo es un valor, la Clasificación entera es un valor y el conjunto de medios en orden es otro.
 */
final class Valores
{
    public const CAMPOS = [
        'nombre', 'descripcion_corta', 'descripcion_larga', 'medidas', 'precio',
        'estado', 'disponibilidad', 'destacada',
    ];

    /** @param array $creacion como la devuelve Catalogo::porCodigo, con `clasificacion` y `medios` */
    public static function de(array $creacion): array
    {
        $valores = [];
        foreach (self::CAMPOS as $campo) {
            $valores[$campo] = self::canonico($campo, $creacion[$campo] ?? null);
        }
        $valores['clasificacion'] = array_map(
            fn (array $lugar) => [$lugar['categoria_slug'], $lugar['subcategoria_slug']],
            $creacion['clasificacion'],
        );
        // Un medio se reconoce por el hash del original; los subidos desde el admin no tienen, y se usa su archivo
        $valores['medios'] = array_map(
            fn (array $medio) => $medio['hash'] !== null
                ? ['tipo' => $medio['tipo'], 'hash' => $medio['hash']]
                : ['tipo' => $medio['tipo'], 'archivo' => $medio['archivo']],
            $creacion['medios'],
        );

        return $valores;
    }

    /**
     * La forma canónica de un valor: `destacada` es booleano y un texto vacío es null.
     * La Clasificación (lista de pares [categoría, subcategoría]) y los medios (lista de {tipo, hash})
     * ya llegan canónicos y solo se reindexan.
     */
    public static function canonico(string $valor, mixed $dato): mixed
    {
        return match (true) {
            $valor === 'destacada' => (bool) $dato,
            is_string($dato) => trim($dato) === '' ? null : $dato,
            is_array($dato) => array_values($dato),
            default => $dato,
        };
    }
}
