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
        'fotos_con_ia' => ['Fotos con IA', 'si tiene fotos con IA'],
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
     * La forma canónica de un valor: los Catalogo::BOOLEANOS son booleanos y un texto vacío es null, también dentro de una lista.
     * La Clasificación (lista de pares [categoría, subcategoría]) y los medios (lista de {tipo, hash}, o
     * {tipo, archivo} si se subió desde el admin) llegan en orden y solo se reindexan.
     */
    public static function canonico(string $valor, mixed $dato): mixed
    {
        return match (true) {
            in_array($valor, Catalogo::BOOLEANOS, true) => (bool) $dato,
            is_string($dato) => trim($dato) === '' ? null : $dato,
            is_array($dato) => self::reindexar(array_map(fn ($parte) => self::canonico('', $parte), $dato)),
            default => $dato,
        };
    }

    /**
     * Un valor en su forma canónica, como se lee en el admin: la Disponibilidad y el Estado con su etiqueta, los
     * Catalogo::BOOLEANOS con Sí o No, la Clasificación como sus lugares separados por coma y los medios como cuántas fotos y Reels son.
     * Lo vacío es «—».
     *
     * @param array<string, array{texto: string, corto: string}> $lugares como Catalogo::lugares, para la Clasificación
     */
    public static function texto(string $valor, mixed $dato, array $lugares = []): string
    {
        return match (true) {
            in_array($valor, Catalogo::BOOLEANOS, true) => $dato ? 'Sí' : 'No',
            $valor === 'estado' => Vistas::ESTADOS[$dato] ?? '—',
            $valor === 'disponibilidad' => Vistas::DISPONIBILIDADES[$dato]['etiqueta'] ?? '—',
            $valor === 'clasificacion' => $dato ? implode(', ', array_map(fn (array $lugar) => self::lugar($lugar, $lugares), $dato)) : '—',
            $valor === 'medios' => self::medios($dato ?? []),
            $dato === null => '—',
            default => (string) $dato,
        };
    }

    /**
     * «Accesorios › Collares». Si la Categoría o la Subcategoría ya no existe, se nombra con su slug.
     *
     * @param array{0: string, 1: ?string} $lugar
     * @param array<string, array{texto: string, corto: string}> $lugares como Catalogo::lugares
     */
    public static function lugar(array $lugar, array $lugares): string
    {
        [$categoria, $subcategoria] = $lugar;
        $nombre = $lugares[$categoria]['texto'] ?? $categoria;
        if ($subcategoria === null) {
            return $nombre;
        }

        return $lugares["{$categoria}/{$subcategoria}"]['texto'] ?? "{$nombre} › {$subcategoria}";
    }

    /** «2 fotos y 1 Reel», o «sin fotos». */
    private static function medios(array $medios): string
    {
        $cuantos = array_count_values(array_column($medios, 'tipo'));
        $partes = array_filter([
            ($cuantos['foto'] ?? 0) ? Formato::cantidad($cuantos['foto'], 'foto', 'fotos') : null,
            ($cuantos['reel'] ?? 0) ? Formato::cantidad($cuantos['reel'], 'Reel', 'Reels') : null,
        ]);

        return $partes ? Formato::enumerar($partes) : 'sin fotos';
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
