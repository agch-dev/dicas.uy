<?php

declare(strict_types=1);

namespace App;

/**
 * Los valores de una Creación en su forma canónica, para compararlos y guardarlos en el historial de Cambios.
 * Cada campo es un valor, la Clasificación entera es un valor y el conjunto de medios en orden es otro.
 */
final class Valores
{
    /** Los valores que se cargan a mano pero no trae ninguna Importación, que empareja las Creaciones por Código. */
    public const SOLO_ADMIN = ['codigo'];

    /** Cómo se nombra cada valor en el admin: solo y con su artículo en una oración. */
    public const NOMBRES = [
        'codigo' => ['Código', 'el Código'],
        'nombre' => ['Nombre', 'el nombre'],
        'descripcion_corta' => ['Descripción corta', 'la descripción corta'],
        'descripcion_larga' => ['Descripción larga', 'la descripción larga'],
        'medidas' => ['Medidas', 'las medidas'],
        'precio' => ['Precio', 'el precio'],
        'estado' => ['Estado', 'el Estado'],
        'disponibilidad' => ['Disponibilidad', 'la Disponibilidad'],
        'destacada' => ['Destacada', 'si es Destacada'],
        'clasificacion' => ['Clasificación', 'la Clasificación'],
        'medios' => ['Fotos y Reels', 'las fotos'],
    ];

    /** Los nombres de todos los valores del historial: los campos de Catalogo::CAMPOS, la Clasificación y los medios. */
    public static function todos(): array
    {
        return [...Catalogo::CAMPOS, 'clasificacion', 'medios'];
    }

    /** Los valores que puede traer una Importación y en los que puede haber Discrepancia: todos menos SOLO_ADMIN. */
    public static function importables(): array
    {
        return array_values(array_diff(self::todos(), self::SOLO_ADMIN));
    }

    /** @param array $creacion como la devuelve Catalogo::porCodigo, con `clasificacion` y `medios` */
    public static function de(array $creacion): array
    {
        $valores = [];
        foreach (Catalogo::CAMPOS as $campo) {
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
     * La forma canónica de un valor: `destacada` es booleano y un texto vacío es null, también dentro de una lista.
     * La Clasificación (lista de pares [categoría, subcategoría]) y los medios (lista de {tipo, hash}, o
     * {tipo, archivo} si se subió desde el admin) llegan en orden y solo se reindexan.
     */
    public static function canonico(string $valor, mixed $dato): mixed
    {
        return match (true) {
            $valor === 'destacada' => (bool) $dato,
            is_string($dato) => trim($dato) === '' ? null : $dato,
            is_array($dato) => self::reindexar(array_map(fn ($parte) => self::canonico('', $parte), $dato)),
            default => $dato,
        };
    }

    /** Cómo se guardan los valores (y lo demás de la Importación y el historial) en columnas JSON. */
    public static function json(mixed $dato): string
    {
        return json_encode($dato, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Las listas se reindexan; los objetos ({tipo, hash}) conservan sus claves. */
    private static function reindexar(array $dato): array
    {
        $claves = array_keys($dato);

        return array_filter($claves, 'is_int') === $claves ? array_values($dato) : $dato;
    }
}
