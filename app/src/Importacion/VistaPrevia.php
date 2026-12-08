<?php

declare(strict_types=1);

namespace App\Importacion;

use App\Formato;

/**
 * Lo que muestra el admin de una Importación pendiente, armado a partir de su `vista_previa` (ver Motor): los
 * contadores que son los filtros, las filas agrupadas por Clasificación principal con lo que pasa con cada Creación,
 * las Discrepancias con sus tres valores y el resumen de la selección. No lee la base: los nombres de las Categorías
 * salen de la estructura del Catálogo.
 */
final class VistaPrevia
{
    /** Los filtros (en la URL) con el tipo de Creación que dejan ver; `todas` no filtra. */
    public const FILTROS = [
        'todas' => null,
        'nuevas' => Motor::NUEVA,
        'con-cambios' => Motor::ACTUALIZA,
        'en-discrepancia' => Motor::DISCREPANCIA,
        'con-errores' => Motor::ERROR,
        'sin-cambios' => Motor::SIN_CAMBIOS,
        'no-esta' => Motor::NO_ESTA,
    ];

    /** Cómo se nombra cada valor: en la tabla y en el detalle, y con su artículo en una oración. */
    private const VALORES = [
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

    /** Los textos largos no entran en el detalle de una fila: solo se dice que cambian. */
    private const LARGOS = ['descripcion_corta', 'descripcion_larga'];

    private const ESTADOS = ['publicada' => 'Publicada', 'oculta' => 'Oculta'];
    private const DISPONIBILIDADES = ['disponible' => 'Disponible', 'por_encargo' => 'Por encargo', 'sin_stock' => 'Sin stock'];
    private const ORIGENES = ['admin' => 'admin', 'agente' => 'agente', 'importacion' => 'Importación'];

    private const SIN_CLASIFICACION = 'Sin Clasificación';

    /** @var array<string, string> el nombre de cada Categoría por slug, en orden */
    private array $categorias = [];

    /** @var array<string, array<string, string>> el nombre de cada Subcategoría por slug de Categoría y slug */
    private array $subcategorias = [];

    /**
     * @param array $importacion como la da Motor::importacion, con `vista_previa` y sus plazos
     * @param list<array{nombre: string, slug: string, subcategorias: list<array{nombre: string, slug: string}>}> $estructura
     *        como la da Catalogo::estructura
     */
    public function __construct(private array $importacion, array $estructura = [])
    {
        foreach ($estructura as $categoria) {
            $this->categorias[$categoria['slug']] = $categoria['nombre'];
            $this->subcategorias[$categoria['slug']] = array_column($categoria['subcategorias'], 'nombre', 'slug');
        }
    }

    /** @return list<array{filtro: string, texto: string, cantidad: int, tono: ?string}> */
    public function contadores(): array
    {
        $cantidades = array_count_values(array_column($this->creaciones(), 'tipo'));
        $textos = [
            'todas' => ['Todas', null],
            'nuevas' => ['Nuevas', 'verde'],
            'con-cambios' => ['Con cambios', null],
            'en-discrepancia' => ['En Discrepancia', 'rojo'],
            'con-errores' => ['Con errores', 'rojo'],
            'sin-cambios' => ['Sin cambios', 'suave'],
            'no-esta' => ['No está en ' . $this->la(), 'suave'],
        ];

        $contadores = [];
        foreach (self::FILTROS as $filtro => $tipo) {
            $contadores[] = [
                'filtro' => $filtro,
                'texto' => $textos[$filtro][0],
                'cantidad' => $tipo === null ? count($this->creaciones()) : $cantidades[$tipo] ?? 0,
                'tono' => $textos[$filtro][1],
            ];
        }

        return $contadores;
    }

    /**
     * Las filas que deja ver el filtro, agrupadas por la Categoría de su Clasificación principal en el orden del
     * Catálogo (las que no tienen van al final) y por Código dentro de cada grupo. Sin grupos vacíos.
     *
     * @return list<array{categoria: string, filas: list<array>}>
     */
    public function grupos(?string $filtro): array
    {
        $tipo = self::FILTROS[$filtro ?? 'todas'] ?? null;
        $grupos = array_fill_keys([...array_values($this->categorias), self::SIN_CLASIFICACION], []);

        $creaciones = $this->creaciones();
        ksort($creaciones, SORT_STRING);
        foreach ($creaciones as $codigo => $plan) {
            if ($tipo !== null && $plan['tipo'] !== $tipo) {
                continue;
            }
            $slug = $plan['clasificacion_principal'][0] ?? null;
            $grupos[$this->categorias[$slug] ?? self::SIN_CLASIFICACION][] = $this->fila((string) $codigo, $plan);
        }

        $lista = [];
        foreach ($grupos as $categoria => $filas) {
            if ($filas !== []) {
                $lista[] = ['categoria' => $categoria, 'filas' => $filas];
            }
        }

        return $lista;
    }

    /** Los avisos de la fuente sobre Códigos que no están en el plan (por ejemplo, en Clasificación y no en Productos). */
    public function avisosSueltos(): array
    {
        return array_diff_key($this->importacion['vista_previa']['avisos'] ?? [], $this->creaciones());
    }

    /**
     * @return array{elegibles: int, seleccionadas: int, por_elegir: int, cerrada: bool, hace: string, vence: string}
     *         ver Motor::resumenDeSeleccion
     */
    public function resumen(): array
    {
        return Motor::resumenDeSeleccion($this->importacion['vista_previa']) + self::plazos($this->importacion);
    }

    /**
     * El aviso de cada Importación pendiente, arriba de Creaciones y en la navegación: lo que da Motor::avisos, con
     * su nombre y los plazos en palabras. No lee la `vista_previa`.
     *
     * @return list<array{id: int, fuente: string, nombre: string, elegibles: int, seleccionadas: int, por_elegir: int, cerrada: bool, hace: string, vence: string}>
     */
    public static function avisos(Motor $motor): array
    {
        return array_map(fn (array $fila) => [
            'id' => (int) $fila['id'],
            'fuente' => $fila['fuente'],
            'nombre' => Fuente::nombre($fila),
            'elegibles' => (int) $fila['elegibles'],
            'seleccionadas' => (int) $fila['seleccionadas'],
            'por_elegir' => (int) $fila['por_elegir'],
            'cerrada' => $fila['cerrada'],
        ] + self::plazos($fila), $motor->avisos());
    }

    /** @return array{hace: string, vence: string} */
    private static function plazos(array $importacion): array
    {
        return [
            'hace' => Formato::hace((int) ($importacion['minutos'] ?? 0)),
            'vence' => Formato::dentroDe((int) ($importacion['vence_en'] ?? 0)),
        ];
    }

    private function fila(string $codigo, array $plan): array
    {
        $tipo = $plan['tipo'];
        $seleccion = $this->importacion['vista_previa']['seleccion'];
        $elegible = in_array($tipo, Motor::ELEGIBLES, true);

        return [
            'codigo' => $codigo,
            'nombre' => $plan['nombre'] ?? null,
            'tipo' => $tipo,
            'pill' => $this->pill($tipo),
            'elegible' => $elegible,
            'elegida' => $elegible && in_array($codigo, $seleccion['elegidas'], true),
            'detalle' => $this->detalle($plan),
            'avisos' => $this->importacion['vista_previa']['avisos'][$codigo] ?? [],
            'discrepancia' => $tipo === Motor::DISCREPANCIA ? [
                'tomar_la_fuente' => in_array($codigo, $seleccion['tomar_la_fuente'], true),
                'decidida' => in_array($codigo, $seleccion['decididas'] ?? [], true),
                'valores' => array_map(fn (string $valor, array $cambiado) => [
                    'campo' => self::VALORES[$valor][0],
                    'ultimo_importado' => $this->texto($valor, $cambiado['ultimo_importado']),
                    'actual' => $this->texto($valor, $cambiado['actual']),
                    'origen' => self::origen($cambiado),
                    'fuente' => $this->texto($valor, $cambiado['fuente']),
                    'en_conflicto' => $cambiado['decision'] === Motor::EN_CONFLICTO,
                ], array_keys($plan['valores']), $plan['valores']),
            ] : null,
            // El conjunto de medios que trae el Takeout, para las miniaturas (por posición en el conjunto)
            'medios' => array_map(
                fn (int $i, array $medio) => ['tipo' => $medio['tipo'], 'posicion' => $i],
                array_keys($this->importacion['vista_previa']['fuente'][$codigo]['medios'] ?? []),
                $this->importacion['vista_previa']['fuente'][$codigo]['medios'] ?? [],
            ),
        ];
    }

    /** @return array{texto: string, tono: ?string} el tono de la pill, o null si sale del texto (ver ui.pill) */
    private function pill(string $tipo): array
    {
        return match ($tipo) {
            Motor::NUEVA => ['texto' => 'Nueva', 'tono' => null],
            Motor::ACTUALIZA => ['texto' => 'Con cambios', 'tono' => null],
            Motor::DISCREPANCIA => ['texto' => 'Discrepancia', 'tono' => null],
            Motor::ERROR => ['texto' => 'Error', 'tono' => null],
            Motor::SIN_CAMBIOS => ['texto' => 'Sin cambios', 'tono' => 'suave'],
            Motor::NO_ESTA => ['texto' => 'No está en ' . $this->la(), 'tono' => 'suave'],
        };
    }

    /** La línea que explica qué pasa con la Creación. */
    private function detalle(array $plan): string
    {
        return match ($plan['tipo']) {
            Motor::NUEVA => 'Entra como ' . (self::ESTADOS[$plan['valores']['estado'] ?? 'oculta'] ?? 'Oculta')
                . (($plan['valores']['medios'] ?? []) === [] ? ' · sin fotos' : ''),
            Motor::ACTUALIZA => $this->cambios($plan['valores']),
            Motor::DISCREPANCIA => $this->conflicto($plan['valores']),
            Motor::ERROR => trim('Se saltea: ' . self::minuscula(implode(' ', $plan['errores'])) . ' '
                . Fuente::textos($this->importacion['fuente'])['corregir']),
            Motor::SIN_CAMBIOS => 'No hay nada para cambiar.',
            Motor::NO_ESTA => 'Está en la base y no en ' . $this->la() . '. Una Importación nunca borra ni oculta.',
        };
    }

    /** «Precio: $600 → $650 · se sobrescribe solo», para los valores que se escriben sin preguntar. */
    private function cambios(array $valores): string
    {
        $partes = [];
        foreach ($valores as $valor => $cambiado) {
            $partes[] = self::VALORES[$valor][0] . ': ' . (in_array($valor, self::LARGOS, true)
                ? 'cambia'
                : $this->texto($valor, $cambiado['actual']) . ' → ' . $this->texto($valor, $cambiado['fuente']));
        }
        $importados = array_filter($valores, fn (array $cambiado) => $cambiado['origen_actual'] === 'importacion');

        return implode(' · ', $partes) . ' · se sobrescribe solo'
            . (count($importados) === count($valores) ? ' (el último Cambio vino de una Importación)' : '');
    }

    /** «Cambiaste el precio en el admin y la planilla trae otro». */
    private function conflicto(array $valores): string
    {
        $porOrigen = [];
        foreach ($valores as $valor => $cambiado) {
            if ($cambiado['decision'] === Motor::EN_CONFLICTO) {
                $porOrigen[$cambiado['origen_actual']][] = self::VALORES[$valor][1];
            }
        }
        $quien = [];
        if (isset($porOrigen['admin'])) {
            $quien[] = 'cambiaste ' . Formato::enumerar($porOrigen['admin']) . ' en el admin';
        }
        if (isset($porOrigen['agente'])) {
            $quien[] = 'un agente cambió ' . Formato::enumerar($porOrigen['agente']);
        }
        $cuantos = count($porOrigen, COUNT_RECURSIVE) - count($porOrigen);

        return ucfirst(implode(' y ', $quien)) . ' y ' . $this->la() . ' trae ' . ($cuantos === 1 ? 'otro' : 'otros');
    }

    /** Un valor en su forma canónica (ver Valores), como se lee. */
    private function texto(string $valor, mixed $dato): string
    {
        return match (true) {
            $valor === 'destacada' => $dato ? 'Sí' : 'No',
            $valor === 'estado' => self::ESTADOS[$dato] ?? '—',
            $valor === 'disponibilidad' => self::DISPONIBILIDADES[$dato] ?? '—',
            $valor === 'clasificacion' => $dato ? implode(', ', array_map($this->lugar(...), $dato)) : '—',
            $valor === 'medios' => self::medios($dato ?? []),
            $dato === null => '—',
            default => (string) $dato,
        };
    }

    /** @param array{0: string, 1: ?string} $lugar */
    private function lugar(array $lugar): string
    {
        [$categoria, $subcategoria] = $lugar;
        $texto = $this->categorias[$categoria] ?? $categoria;

        return $subcategoria === null ? $texto : $texto . ' › ' . ($this->subcategorias[$categoria][$subcategoria] ?? $subcategoria);
    }

    private static function medios(array $medios): string
    {
        $cuantos = array_count_values(array_column($medios, 'tipo'));
        $fotos = $cuantos['foto'] ?? 0;
        $reels = $cuantos['reel'] ?? 0;
        $partes = array_filter([
            $fotos ? Formato::cantidad($fotos, 'foto', 'fotos') : null,
            $reels ? Formato::cantidad($reels, 'Reel', 'Reels') : null,
        ]);

        return $partes ? Formato::enumerar($partes) : 'sin fotos';
    }

    /** «admin, 12 dic»: de dónde vino el valor actual y cuándo; null si nunca se cambió. */
    private static function origen(array $cambiado): ?string
    {
        if ($cambiado['origen_actual'] === null) {
            return null;
        }

        return self::ORIGENES[$cambiado['origen_actual']]
            . ($cambiado['fecha_actual'] !== null ? ', ' . Formato::fechaCorta($cambiado['fecha_actual']) : '');
    }

    private static function minuscula(string $texto): string
    {
        return mb_strtolower(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
    }

    /** «la planilla» o «el Takeout» (ver Fuente). */
    private function la(): string
    {
        return Fuente::textos($this->importacion['fuente'])['la'];
    }

    private function creaciones(): array
    {
        return $this->importacion['vista_previa']['creaciones'] ?? [];
    }
}
