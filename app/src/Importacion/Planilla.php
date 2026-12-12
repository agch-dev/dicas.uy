<?php

declare(strict_types=1);

namespace App\Importacion;

use DomainException;
use PhpOffice\PhpSpreadsheet\Reader\Ods;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

/**
 * Lee `catalogo.ods` y devuelve los valores de cada Creación por Código, para el motor de la Importación.
 * Solo usa las hojas Productos y Clasificación, y busca sus columnas por título.
 */
final class Planilla
{
    /** Columnas de Productos que se leen, con los títulos que puede tener cada una (en minúsculas). */
    private const COLUMNAS_PRODUCTOS = [
        'codigo' => ['código'],
        'nombre' => ['nombre del producto'],
        'descripcion_corta' => ['descripción corta'],
        'descripcion_larga' => ['descripción larga'],
        'medidas' => ['medidas'],
        'precio' => ['precio (uyu)', 'precio'],
        'disponibilidad' => ['disponibilidad'],
        'estado' => ['estado en el catálogo'],
        'fotos_con_ia' => ['fotos con ia'],
    ];

    /** Las que pueden faltar en la hoja: sin la columna, la planilla no trae ese valor y la Importación no lo toca. */
    private const OPCIONALES = ['fotos_con_ia'];

    /** Columnas de Clasificación. La planilla va a pasar de Sección/Subsección a Categoría/Subcategoría. */
    private const COLUMNAS_CLASIFICACION = [
        'codigo' => ['código'],
        'categoria' => ['categoría', 'sección'],
        'subcategoria' => ['subcategoría', 'subsección'],
        'principal' => ['principal'],
    ];

    private const ESTADOS = ['visible' => 'publicada', 'borrador' => 'oculta', 'no visible' => 'oculta'];

    private const DISPONIBILIDADES = [
        'disponible' => 'disponible', 'por encargo' => 'por_encargo', 'no disponible' => 'sin_stock',
    ];

    private const SI = ['si', 'sí'];

    /** Una celda vacía es que no. */
    private const FOTOS_CON_IA = ['si' => true, 'sí' => true, 'no' => false, '' => false];

    private const MIME = 'application/vnd.oasis.opendocument.spreadsheet';

    /**
     * @param list<array{nombre: string, slug: string, subcategorias: list<array{nombre: string, slug: string}>}> $estructura
     *        las Categorías con todas sus Subcategorías, como las da Catalogo::estructura()
     */
    public function __construct(private array $estructura)
    {
    }

    /**
     * @return array{
     *     creaciones: array<string, array<string, mixed>>,
     *     errores: array<string, list<string>>,
     *     avisos: array<string, list<string>>,
     * } las Creaciones sin errores (con su `clasificacion` en slugs, la primera es la principal), y los errores
     *   y avisos por Código. Una Creación con errores no está en `creaciones`.
     */
    public function leer(string $archivo): array
    {
        $libro = $this->abrir($archivo);
        $productos = $this->filas($libro->getSheetByName('Productos'), 'Productos', self::COLUMNAS_PRODUCTOS);
        $clasificacion = $this->filas($libro->getSheetByName('Clasificación'), 'Clasificación', self::COLUMNAS_CLASIFICACION);

        $filasPorCodigo = [];
        foreach ($clasificacion as $fila) {
            $filasPorCodigo[$fila['codigo']][] = $fila;
        }
        $repetidos = array_count_values(array_column($productos, 'codigo'));

        $lectura = ['creaciones' => [], 'errores' => [], 'avisos' => []];
        foreach (array_keys(array_diff_key($filasPorCodigo, $repetidos)) as $codigo) {
            $lectura['avisos'][$codigo] = ['Está en Clasificación pero no en Productos: se ignora.'];
        }

        foreach ($productos as $fila) {
            $codigo = $fila['codigo'];
            if ($repetidos[$codigo] > 1) {
                $lectura['errores'][$codigo] = ["El Código está repetido en Productos ({$repetidos[$codigo]} filas)."];
                continue;
            }

            $errores = [];
            if ($fila['nombre'] === null) {
                $errores[] = 'No tiene nombre.';
            }
            $estado = self::ESTADOS[self::clave($fila['estado'])] ?? null;
            if ($estado === null) {
                $errores[] = "No se reconoce el Estado «{$fila['estado']}» (visible, borrador o no visible).";
            }
            $disponibilidad = self::DISPONIBILIDADES[self::clave($fila['disponibilidad'])] ?? null;
            if ($disponibilidad === null) {
                $errores[] = "No se reconoce la Disponibilidad «{$fila['disponibilidad']}» (Disponible, Por encargo o No Disponible).";
            }
            $conIa = [];
            if (array_key_exists('fotos_con_ia', $fila)) {
                $conIa = ['fotos_con_ia' => self::FOTOS_CON_IA[self::clave($fila['fotos_con_ia'])] ?? null];
                if ($conIa['fotos_con_ia'] === null) {
                    $errores[] = "No se reconoce Fotos con IA «{$fila['fotos_con_ia']}» (si o no).";
                }
            }
            [$lugares, $erroresClasificacion, $avisos] = $this->clasificacion($filasPorCodigo[$codigo] ?? []);
            array_push($errores, ...$erroresClasificacion);

            if ($errores !== []) {
                $lectura['errores'][$codigo] = $errores;
                continue;
            }
            if ($avisos !== []) {
                $lectura['avisos'][$codigo] = $avisos;
            }
            $lectura['creaciones'][$codigo] = [
                'codigo' => $codigo,
                'nombre' => $fila['nombre'],
                'descripcion_corta' => $fila['descripcion_corta'],
                'descripcion_larga' => $fila['descripcion_larga'],
                'medidas' => $fila['medidas'],
                'precio' => $fila['precio'],
                'estado' => $estado,
                'disponibilidad' => $disponibilidad,
                ...$conIa,
                'clasificacion' => $lugares,
            ];
        }

        return $lectura;
    }

    /**
     * Para comparar títulos, nombres y valores de la planilla: sin los espacios de los bordes (también los duros),
     * con los de adentro como un espacio común y en minúsculas.
     */
    private static function clave(?string $texto): string
    {
        return mb_strtolower(preg_replace('/[\s\p{Z}]+/u', ' ', self::recortar((string) $texto)));
    }

    /** Saca los espacios de los bordes, también los duros y los demás espacios Unicode, que trim() deja. */
    private static function recortar(string $texto): string
    {
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $texto);
    }

    /**
     * ONLYOFFICE declara una columna más de las 16384 que admite PhpSpreadsheet, que entonces no abre el archivo.
     * Las declaraciones de columnas solo traen anchos y estilos, así que se leen los datos de una copia sin ellas.
     */
    private function abrir(string $archivo): Spreadsheet
    {
        $copia = tempnam(sys_get_temp_dir(), 'planilla');
        if ($copia === false) {
            throw new DomainException('No se pudo preparar la lectura de la planilla.');
        }
        try {
            if (!is_file($archivo) || !copy($archivo, $copia)) {
                throw new DomainException('No se pudo leer el archivo.');
            }

            $zip = new ZipArchive();
            if ($zip->open($copia) !== true) {
                throw new DomainException('El archivo no es una planilla .ods.');
            }
            try {
                // Todo documento OpenDocument dice su tipo en la entrada `mimetype` (un .xlsx también es un zip)
                if ($zip->getFromName('mimetype') !== self::MIME) {
                    throw new DomainException('El archivo no es una planilla .ods.');
                }
                $contenido = $zip->getFromName('content.xml');
                if ($contenido === false) {
                    throw new DomainException('El archivo no es una planilla .ods.');
                }
                $contenido = preg_replace('~<table:table-column\b[^>]*?(?:/>|>.*?</table:table-column>)~s', '', $contenido);
                if ($contenido === null) {
                    throw new DomainException('No se pudo leer el contenido de la planilla.');
                }
                $zip->addFromString('content.xml', $contenido);
            } finally {
                $zip->close();
            }

            $lector = new Ods();
            $lector->setReadDataOnly(true);
            $lector->setLoadSheetsOnly(['Productos', 'Clasificación']);

            return $lector->load($copia);
        } finally {
            unlink($copia);
        }
    }

    /**
     * Las filas de datos de una hoja (sin las vacías), con las columnas pedidas como texto sin los espacios
     * de los bordes, o null si están vacías, y el Código en mayúsculas. Las fórmulas dan su valor.
     * Las filas sin Código no son de ninguna Creación y se ignoran. Una columna de OPCIONALES que no está no
     * aparece en las filas.
     *
     * @param array<string, list<string>> $columnas
     * @return list<array<string, ?string>>
     */
    private function filas(?Worksheet $hoja, string $nombre, array $columnas): array
    {
        if ($hoja === null) {
            throw new DomainException("Falta la hoja {$nombre}.");
        }
        $datos = $hoja->toArray(null, true, false, false);
        $titulos = array_map(fn ($titulo) => self::clave((string) $titulo), array_shift($datos) ?? []);

        $indices = [];
        foreach ($columnas as $clave => $posibles) {
            $indice = array_find_key($titulos, fn ($titulo) => in_array($titulo, $posibles, true));
            if ($indice !== null) {
                $indices[$clave] = $indice;
            } elseif (!in_array($clave, self::OPCIONALES, true)) {
                throw new DomainException('Falta la columna «' . mb_ucfirst($posibles[0]) . "» en la hoja {$nombre}.");
            }
        }

        $filas = [];
        foreach ($datos as $fila) {
            $valores = array_map(function ($indice) use ($fila) {
                $valor = self::recortar((string) ($fila[$indice] ?? ''));

                return $valor === '' ? null : $valor;
            }, $indices);
            if ($valores['codigo'] !== null) {
                $valores['codigo'] = mb_strtoupper($valores['codigo']);
                $filas[] = $valores;
            }
        }

        return $filas;
    }

    /**
     * La Clasificación de una Creación a partir de sus filas: la principal primero y las demás en el orden
     * de la hoja, sin repetidas.
     *
     * @param list<array<string, ?string>> $filas
     * @return array{0: list<array{categoria: string, subcategoria: ?string}>, 1: list<string>, 2: list<string>}
     *         los lugares, los errores y los avisos
     */
    private function clasificacion(array $filas): array
    {
        if ($filas === []) {
            return [[], ['No tiene ninguna fila en Clasificación.'], []];
        }

        $principales = array_keys(array_filter(
            $filas,
            fn ($fila) => in_array(self::clave($fila['principal']), self::SI, true),
        ));
        if ($principales !== []) {
            array_unshift($filas, ...array_splice($filas, $principales[0], 1));
        }

        $lugares = [];
        $nombres = [];
        $errores = [];
        $avisos = [];
        foreach ($filas as $fila) {
            try {
                [$lugar, $nombre] = $this->lugar((string) $fila['categoria'], $fila['subcategoria']);
            } catch (DomainException $e) {
                $errores[] = $e->getMessage();
                continue;
            }
            if (in_array($lugar, $lugares, true)) {
                $avisos[] = "La Clasificación {$nombre} está repetida: se toma una sola vez.";
                continue;
            }
            $lugares[] = $lugar;
            $nombres[] = $nombre;
        }

        if ($errores === [] && count($principales) !== 1) {
            array_unshift($avisos, $principales === []
                ? "No tiene Clasificación principal: se toma la primera fila ({$nombres[0]})."
                : 'Tiene ' . count($principales) . " filas principales: se toma la primera ({$nombres[0]}).");
        }

        return [$lugares, $errores, $avisos];
    }

    /**
     * Busca la Categoría y la Subcategoría por nombre, sin distinguir mayúsculas.
     *
     * @return array{0: array{categoria: string, subcategoria: ?string}, 1: string} los slugs y "Categoría › Subcategoría"
     */
    private function lugar(string $categoria, ?string $subcategoria): array
    {
        $cat = array_find($this->estructura, fn ($cat) => self::clave($cat['nombre']) === self::clave($categoria))
            ?? throw new DomainException("No existe la Categoría «{$categoria}».");
        if ($subcategoria === null) {
            return [['categoria' => $cat['slug'], 'subcategoria' => null], $cat['nombre']];
        }

        $sub = array_find($cat['subcategorias'], fn ($sub) => self::clave($sub['nombre']) === self::clave($subcategoria))
            ?? throw new DomainException("No existe la Subcategoría «{$subcategoria}» en {$cat['nombre']}.");

        return [['categoria' => $cat['slug'], 'subcategoria' => $sub['slug']], "{$cat['nombre']} › {$sub['nombre']}"];
    }
}
