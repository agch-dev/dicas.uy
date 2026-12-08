<?php

declare(strict_types=1);

namespace App\Importacion;

/**
 * Lo que muestra el admin de una Importación pendiente, armado a partir de su `vista_previa` (ver Motor): los
 * contadores que son los filtros, las filas agrupadas por Clasificación principal con lo que pasa con cada Creación,
 * las Discrepancias con sus tres valores y el resumen de la selección. También aplica a la selección lo que se
 * marca en la pantalla. No lee la base: los nombres de las Categorías salen de la estructura del Catálogo.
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
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];

    private const SIN_CLASIFICACION = 'Sin Clasificación';

    /** @var array<string, string> el nombre de cada Categoría por slug, en orden */
    private array $categorias = [];

    /** @var array<string, array<string, string>> el nombre de cada Subcategoría por slug de Categoría y slug */
    private array $subcategorias = [];

    /**
     * @param array $importacion como la da Motor::importacion, con `vista_previa` y `minutos`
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

    /** «la planilla» o «el Takeout», para armar los textos. */
    public function laFuente(): string
    {
        return $this->importacion['fuente'] === Motor::TAKEOUT ? 'el Takeout' : 'la planilla';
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
            'no-esta' => ['No está en ' . $this->laFuente(), 'suave'],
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
     * @return array{seleccionadas: int, elegibles: int, por_elegir: int, hace: string, vence: string, cerrada: bool}
     *         `por_elegir` son las Discrepancias elegidas en las que todavía no se eligió qué hacer
     */
    public function resumen(): array
    {
        $seleccion = $this->seleccion();
        $elegidas = array_intersect($seleccion['elegidas'], $this->codigos(Motor::ELEGIBLES));
        $minutos = (int) ($this->importacion['minutos'] ?? 0);

        return [
            'seleccionadas' => count($elegidas),
            'elegibles' => count($this->codigos(Motor::ELEGIBLES)),
            'por_elegir' => count(array_diff(
                array_intersect($elegidas, $this->codigos([Motor::DISCREPANCIA])),
                $seleccion['decididas'],
            )),
            'hace' => self::hace($minutos),
            'vence' => self::dentroDe(Motor::VIGENCIA_HORAS * 60 - $minutos),
            'cerrada' => (bool) ($this->importacion['vista_previa']['cerrada'] ?? false),
        ];
    }

    /** @return list<array> el aviso de cada Importación pendiente (ver aviso) */
    public static function avisos(Motor $motor): array
    {
        return array_map(fn (array $importacion) => (new self($importacion))->aviso(), $motor->pendientes());
    }

    /**
     * Lo que dice el aviso de una Importación pendiente arriba de Creaciones (y la navegación).
     *
     * @return array{id: int, fuente: string, archivo: ?string, seleccionadas: int, elegibles: int, por_elegir: int, hace: string, vence: string, cerrada: bool}
     */
    public function aviso(): array
    {
        return [
            'id' => (int) $this->importacion['id'],
            'fuente' => $this->importacion['fuente'],
            'archivo' => $this->importacion['archivo'],
        ] + $this->resumen();
    }

    /**
     * La selección con lo que se marcó en la pantalla: se marcan o desmarcan solo las que se pueden elegir, y se
     * toma la fuente o se mantiene lo actual solo en las que están en Discrepancia (que quedan decididas).
     *
     * @param list<string> $marcar Códigos
     * @return array{elegidas: list<string>, tomar_la_fuente: list<string>, decididas: list<string>}
     */
    public function elegir(array $marcar, array $desmarcar, array $tomar, array $mantener): array
    {
        $seleccion = $this->seleccion();
        $elegibles = $this->codigos(Motor::ELEGIBLES);
        $discrepancias = $this->codigos([Motor::DISCREPANCIA]);
        $tomar = array_intersect($tomar, $discrepancias);
        $mantener = array_intersect($mantener, $discrepancias);

        return [
            'elegidas' => self::lista(array_diff(
                [...$seleccion['elegidas'], ...array_intersect($marcar, $elegibles)],
                array_intersect($desmarcar, $elegibles),
            )),
            'tomar_la_fuente' => self::lista(array_diff([...$seleccion['tomar_la_fuente'], ...$tomar], $mantener)),
            'decididas' => self::lista([...$seleccion['decididas'], ...$tomar, ...$mantener]),
        ];
    }

    /** Hace cuánto pasó algo, con palabras: «hace 2 horas». */
    public static function hace(int $minutos): string
    {
        return $minutos < 1 ? 'recién' : 'hace ' . self::duracion($minutos);
    }

    private static function dentroDe(int $minutos): string
    {
        return $minutos < 1 ? 'en menos de un minuto' : 'en ' . self::duracion($minutos);
    }

    private static function duracion(int $minutos): string
    {
        [$cantidad, $unidad] = match (true) {
            $minutos < 60 => [$minutos, 'minuto'],
            $minutos < 48 * 60 => [intdiv($minutos, 60), 'hora'],
            default => [intdiv($minutos, 24 * 60), 'día'],
        };

        return "{$cantidad} {$unidad}" . ($cantidad === 1 ? '' : 's');
    }

    private function fila(string $codigo, array $plan): array
    {
        $tipo = $plan['tipo'];
        $seleccion = $this->seleccion();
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
                'decidida' => in_array($codigo, $seleccion['decididas'], true),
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
            Motor::NO_ESTA => ['texto' => 'No está en ' . $this->laFuente(), 'tono' => 'suave'],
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
            Motor::ERROR => 'Se saltea: ' . self::minuscula(implode(' ', $plan['errores']))
                . ($this->importacion['fuente'] === Motor::PLANILLA ? ' Corregí la planilla y volvé a subirla.' : ''),
            Motor::SIN_CAMBIOS => 'No hay nada para cambiar.',
            Motor::NO_ESTA => 'Está en la base y no en ' . $this->laFuente() . '. Una Importación nunca borra ni oculta.',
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
            $quien[] = 'cambiaste ' . self::enumerar($porOrigen['admin']) . ' en el admin';
        }
        if (isset($porOrigen['agente'])) {
            $quien[] = 'un agente cambió ' . self::enumerar($porOrigen['agente']);
        }
        $cuantos = count($porOrigen, COUNT_RECURSIVE) - count($porOrigen);

        return ucfirst(implode(' y ', $quien)) . ' y ' . $this->laFuente() . ' trae ' . ($cuantos === 1 ? 'otro' : 'otros');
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
            $fotos ? $fotos . ($fotos === 1 ? ' foto' : ' fotos') : null,
            $reels ? $reels . ($reels === 1 ? ' Reel' : ' Reels') : null,
        ]);

        return $partes ? implode(' y ', $partes) : 'sin fotos';
    }

    /** «admin, 12 dic»: de dónde vino el valor actual y cuándo; null si nunca se cambió. */
    private static function origen(array $cambiado): ?string
    {
        if ($cambiado['origen_actual'] === null) {
            return null;
        }
        return self::ORIGENES[$cambiado['origen_actual']]
            . ($cambiado['fecha_actual'] !== null ? ', ' . self::fechaCorta($cambiado['fecha_actual']) : '');
    }

    /** «12 dic», de una fecha como la da la base («2026-12-12 10:30:00»), sin cambiarle la zona horaria. */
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

    private static function enumerar(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes === [] ? $ultima : implode(', ', $partes) . ' y ' . $ultima;
    }

    private static function minuscula(string $texto): string
    {
        return mb_strtolower(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
    }

    /** @param list<string> $tipos */
    private function codigos(array $tipos): array
    {
        return array_map('strval', array_keys(array_filter($this->creaciones(), fn (array $plan) => in_array($plan['tipo'], $tipos, true))));
    }

    private function creaciones(): array
    {
        return $this->importacion['vista_previa']['creaciones'] ?? [];
    }

    /** @return array{elegidas: list<string>, tomar_la_fuente: list<string>, decididas: list<string>} */
    private function seleccion(): array
    {
        return ($this->importacion['vista_previa']['seleccion'] ?? []) + ['elegidas' => [], 'tomar_la_fuente' => [], 'decididas' => []];
    }

    private static function lista(array $codigos): array
    {
        return array_values(array_unique($codigos));
    }
}
