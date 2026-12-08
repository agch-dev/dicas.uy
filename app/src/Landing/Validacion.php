<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * Valida el documento de contenido de la landing antes de guardarlo.
 * Para sumar una sección o un campo alcanza con agregarlo a ESQUEMA.
 */
final class Validacion
{
    /** Los íconos editables (los SVG de app/templates/iconos), con su nombre para el admin */
    public const ICONOS = [
        'calendar' => 'Calendario',
        'credit-card' => 'Tarjeta',
        'gift' => 'Regalo',
        'map-pin' => 'Ubicación',
        'palette' => 'Paleta',
        'sparkles' => 'Destellos',
    ];
    public const MODOS = ['auto', 'feria', 'sin feria'];

    /**
     * Cada campo es un tipo ('texto', 'opcional', 'imagen', 'icono', 'fecha', 'hora', 'modo', 'plantilla', 'categoria') o una lista:
     * ['lista' => [mínimo, máximo o null], 'de' => campos de cada elemento].
     * Una imagen es el nombre base que devuelve ImageStore::storeLarge. Una plantilla es un texto obligatorio con los
     * marcadores de TextosDelCatalogo. Una categoria es el slug de una Categoría del Catálogo: de ella salen el nombre
     * y la imagen de la tarjeta (ver Contenido). Formulario arma el documento con este mismo esquema.
     */
    public const ESQUEMA = [
        'modo' => 'modo',
        'sitio' => [
            'descripcion' => 'texto',
            'foto_compartir' => 'imagen',
        ],
        'feria' => [
            'titulo' => 'texto',
            'dias' => ['lista' => [1, null], 'de' => ['fecha' => 'fecha', 'abre' => 'hora', 'cierra' => 'hora']],
            'calle' => 'texto',
            'esquina' => 'opcional',
            'barrio' => 'texto',
            'mapa_url' => 'opcional',
            'folleto' => 'imagen',
            'folleto_texto' => 'texto',
            'nota_a_mano' => 'opcional',
            'antetitulo' => 'texto',
            'extras' => ['lista' => [1, 4], 'de' => ['icono' => 'icono', 'titulo' => 'texto', 'texto' => 'texto']],
        ],
        'portada_feria' => [
            'titulo' => 'texto',
            'bajada' => 'texto',
        ],
        'portada_sin_feria' => [
            'etiqueta' => 'opcional',
            'titulo' => 'texto',
            'bajada' => 'texto',
            'datos' => ['lista' => [2, 2], 'de' => ['icono' => 'icono', 'principal' => 'texto', 'secundario' => 'texto']],
            'polaroids' => ['lista' => [3, 3], 'de' => ['foto' => 'imagen', 'texto' => 'texto']],
            'aviso_feria' => 'texto',
            'aviso_feria_bajada' => 'texto',
        ],
        'creaciones' => [
            'intro' => 'texto',
            'categorias' => ['lista' => [1, null], 'de' => ['categoria' => 'categoria', 'texto' => 'texto']],
            'mas_antetitulo' => 'texto',
            'mas_texto' => 'texto',
            'mas_boton' => 'texto',
        ],
        'cuadro_contacto' => [
            'antetitulo_feria' => 'texto',
            'antetitulo_sin_feria' => 'texto',
        ],
        'catalogo' => [
            'sobre' => 'texto',
            'como_comprar' => 'texto',
            'entrega' => 'texto',
            'whatsapp_creacion' => 'plantilla',
            'whatsapp_sin_stock' => 'plantilla',
        ],
    ];

    /**
     * @param list<string> $opcionales rutas de campos obligatorios que esta vez pueden quedar vacíos
     *        (la carga inicial: CargaInicial::VACIOS)
     * @param ?list<string> $categorias los slugs de las Categorías del Catálogo, para exigir que cada tarjeta de
     *        Creaciones tenga una que exista. Contenido::guardar siempre los pasa; sin ellos no se mira la base.
     * @return array<string, string> mensaje por campo con error ("feria.extras.0.titulo" => "Obligatorio."); vacío si es válido
     */
    public static function errores(array $documento, array $opcionales = [], ?array $categorias = null): array
    {
        $errores = self::validarCampos(self::ESQUEMA, $documento, '', $opcionales);

        // Cada Categoría va en una sola tarjeta, y tiene que existir en el Catálogo
        $usadas = [];
        foreach ($documento['creaciones']['categorias'] ?? [] as $i => $tarjeta) {
            $ruta = "creaciones.categorias.{$i}.categoria";
            $slug = $tarjeta['categoria'] ?? null;
            if (isset($errores[$ruta]) || !is_string($slug)) {
                continue;
            }
            if ($categorias !== null && !in_array($slug, $categorias, true)) {
                $errores[$ruta] = 'No existe esa Categoría.';
            } elseif (isset($usadas[$slug])) {
                $errores[$ruta] = 'Ya está en otra tarjeta.';
            }
            $usadas[$slug] = true;
        }

        // Las derivaciones de la Feria cuentan con días ordenados y sin repetir
        $dias = $documento['feria']['dias'] ?? [];
        if (!isset($errores['feria.dias'])) {
            foreach ($dias as $i => $dia) {
                $anterior = "feria.dias." . ($i - 1) . ".fecha";
                if ($i > 0 && !isset($errores["feria.dias.{$i}.fecha"]) && !isset($errores[$anterior]) && $dia['fecha'] <= $dias[$i - 1]['fecha']) {
                    $errores["feria.dias.{$i}.fecha"] = 'Tiene que ser posterior al día anterior.';
                }
            }
        }

        return $errores;
    }

    /**
     * Lo que conviene revisar pero no impide guardar: una plantilla que usa un marcador que no existe.
     * Las plantillas son campos de una sección (como `catalogo`): no se buscan dentro de listas ni más abajo.
     * @return array<string, string> mensaje por campo, como errores()
     */
    public static function avisos(array $documento): array
    {
        $avisos = [];
        foreach (self::ESQUEMA as $seccion => $campos) {
            foreach (is_array($campos) && !isset($campos['lista']) ? $campos : [] as $nombre => $regla) {
                $valor = $documento[$seccion][$nombre] ?? null;
                $desconocidos = $regla === 'plantilla' && is_string($valor) ? TextosDelCatalogo::marcadoresDesconocidos($valor) : [];
                if ($desconocidos) {
                    $avisos["{$seccion}.{$nombre}"] = self::avisoDeMarcadores($desconocidos);
                }
            }
        }

        return $avisos;
    }

    /** @param non-empty-list<string> $desconocidos */
    private static function avisoDeMarcadores(array $desconocidos): string
    {
        $marcadores = array_map(fn (string $marcador) => '{' . $marcador . '}', $desconocidos);
        $ultimo = array_pop($marcadores);
        $lista = $marcadores ? implode(', ', $marcadores) . " y {$ultimo}" : $ultimo;
        $existen = array_map(fn (string $marcador) => '{' . $marcador . '}', TextosDelCatalogo::MARCADORES);

        return $lista . ($marcadores ? ' no existen y van' : ' no existe y va') . ' a quedar así en el mensaje. Se pueden usar '
            . implode(', ', array_slice($existen, 0, -1)) . ' y ' . end($existen) . '.';
    }

    private static function validarCampos(array $campos, array $valores, string $prefijo, array $opcionales): array
    {
        $errores = [];
        foreach ($campos as $nombre => $regla) {
            $errores += self::validar($regla, $valores[$nombre] ?? null, $prefijo . $nombre, $opcionales);
        }

        return $errores;
    }

    private static function validar(string|array $regla, mixed $valor, string $ruta, array $opcionales): array
    {
        if (is_string($regla)) {
            $error = self::errorDeValor(in_array($ruta, $opcionales, true) ? 'opcional' : $regla, $valor);

            return $error === null ? [] : [$ruta => $error];
        }

        if (!isset($regla['lista'])) {
            return self::validarCampos($regla, is_array($valor) ? $valor : [], "{$ruta}.", $opcionales);
        }

        return self::validarLista($regla['lista'], $regla['de'], $valor, $ruta, $opcionales);
    }

    private static function validarLista(array $cantidad, array $campos, mixed $valor, string $ruta, array $opcionales): array
    {
        $elementos = is_array($valor) && array_is_list($valor) ? $valor : [];
        [$minimo, $maximo] = $cantidad;

        if (count($elementos) < $minimo || ($maximo !== null && count($elementos) > $maximo)) {
            return [$ruta => match (true) {
                $minimo === $maximo => "Tiene que haber exactamente {$minimo}.",
                $maximo === null => "Tiene que haber al menos {$minimo}.",
                default => "Tiene que haber entre {$minimo} y {$maximo}.",
            }];
        }

        $errores = [];
        foreach ($elementos as $i => $elemento) {
            $errores += self::validarCampos($campos, is_array($elemento) ? $elemento : [], "{$ruta}.{$i}.", $opcionales);
        }

        return $errores;
    }

    private static function errorDeValor(string $tipo, mixed $valor): ?string
    {
        if ($valor !== null && !is_string($valor)) {
            return 'Tiene que ser texto.';
        }
        $texto = trim($valor ?? '');

        if ($tipo === 'opcional') {
            return null;
        }
        if ($texto === '') {
            return $tipo === 'categoria' ? 'Elegí una Categoría.' : 'Obligatorio.';
        }

        return match ($tipo) {
            'icono' => isset(self::ICONOS[$texto]) ? null : 'Ícono desconocido.',
            'modo' => in_array($texto, self::MODOS, true) ? null : 'Modo desconocido.',
            'fecha' => self::esFormato('Y-m-d', $texto) ? null : 'Fecha inválida (AAAA-MM-DD).',
            'hora' => self::esFormato('H:i', $texto) ? null : 'Hora inválida (HH:MM).',
            default => null,
        };
    }

    private static function esFormato(string $formato, string $texto): bool
    {
        $fecha = \DateTimeImmutable::createFromFormat("!{$formato}", $texto);

        return $fecha !== false && $fecha->format($formato) === $texto;
    }
}
