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
    /** Columnas de Productos que se leen, con los títulos que puede tener cada una. */
    private const PRODUCTOS = [
        'codigo' => ['código'],
        'nombre' => ['nombre del producto'],
        'descripcion_corta' => ['descripción corta'],
        'descripcion_larga' => ['descripción larga'],
        'medidas' => ['medidas'],
        'precio' => ['precio (uyu)', 'precio'],
        'disponibilidad' => ['disponibilidad'],
        'estado' => ['estado en el catálogo'],
    ];

    /** Columnas de Clasificación. La planilla va a pasar de Sección/Subsección a Categoría/Subcategoría. */
    private const CLASIFICACION = [
        'codigo' => ['código'],
        'categoria' => ['categoría', 'sección'],
        'subcategoria' => ['subcategoría', 'subsección'],
        'principal' => ['principal'],
    ];

    private const ESTADOS = ['visible' => 'publicada', 'borrador' => 'oculta', 'no visible' => 'oculta'];

    private const DISPONIBILIDADES = [
        'disponible' => 'disponible', 'por encargo' => 'por_encargo', 'no disponible' => 'sin_stock',
    ];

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
        $productos = $this->filas($libro->getSheetByName('Productos'), 'Productos', self::PRODUCTOS);
        $clasificacion = $this->filas($libro->getSheetByName('Clasificación'), 'Clasificación', self::CLASIFICACION);

        $filasPorCodigo = [];
        foreach ($clasificacion as $fila) {
            $filasPorCodigo[$fila['codigo']][] = $fila;
        }
        $repetidos = array_count_values(array_column($productos, 'codigo'));

        $lectura = ['creaciones' => [], 'errores' => [], 'avisos' => []];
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
            $estado = self::ESTADOS[mb_strtolower((string) $fila['estado'])] ?? null;
            if ($estado === null) {
                $errores[] = "No se reconoce el Estado «{$fila['estado']}» (visible, borrador o no visible).";
            }
            $disponibilidad = self::DISPONIBILIDADES[mb_strtolower((string) $fila['disponibilidad'])] ?? null;
            if ($disponibilidad === null) {
                $errores[] = "No se reconoce la Disponibilidad «{$fila['disponibilidad']}» (Disponible, Por encargo o No Disponible).";
            }
            [$lugares, $erroresClasificacion, $aviso] = $this->clasificacion($filasPorCodigo[$codigo] ?? []);
            array_push($errores, ...$erroresClasificacion);

            if ($errores !== []) {
                $lectura['errores'][$codigo] = $errores;
                continue;
            }
            if ($aviso !== null) {
                $lectura['avisos'][$codigo] = [$aviso];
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
                'clasificacion' => $lugares,
            ];
        }

        return $lectura;
    }

    /**
     * ONLYOFFICE declara una columna más de las 16384 que admite PhpSpreadsheet, que entonces no abre el archivo.
     * Las declaraciones de columnas solo traen anchos y estilos, así que se leen los datos de una copia sin ellas.
     */
    private function abrir(string $archivo): Spreadsheet
    {
        $copia = tempnam(sys_get_temp_dir(), 'planilla');
        try {
            copy($archivo, $copia);
            $zip = new ZipArchive();
            if ($zip->open($copia) !== true || ($contenido = $zip->getFromName('content.xml')) === false) {
                throw new DomainException('El archivo no es una planilla .ods.');
            }
            $zip->addFromString('content.xml', preg_replace('~<table:table-column\b[^>]*/>~', '', $contenido));
            $zip->close();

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
     * de los bordes, o null si están vacías. Las filas sin Código no son de ninguna Creación y se ignoran.
     *
     * @param array<string, list<string>> $columnas
     * @return list<array<string, ?string>>
     */
    private function filas(?Worksheet $hoja, string $nombre, array $columnas): array
    {
        if ($hoja === null) {
            throw new DomainException("Falta la hoja {$nombre}.");
        }
        $datos = $hoja->toArray(null, false, false, false);
        $titulos = array_map(fn ($titulo) => mb_strtolower(trim((string) $titulo)), array_shift($datos) ?? []);

        $indices = [];
        foreach ($columnas as $clave => $posibles) {
            $indices[$clave] = array_find_key($titulos, fn ($titulo) => in_array($titulo, $posibles, true))
                ?? throw new DomainException('Falta la columna «' . mb_ucfirst($posibles[0]) . "» en la hoja {$nombre}.");
        }

        $filas = [];
        foreach ($datos as $fila) {
            $valores = array_map(function ($indice) use ($fila) {
                $valor = trim((string) ($fila[$indice] ?? ''));

                return $valor === '' ? null : $valor;
            }, $indices);
            if ($valores['codigo'] !== null) {
                $filas[] = $valores;
            }
        }

        return $filas;
    }

    /**
     * La Clasificación de una Creación a partir de sus filas: la principal primero y las demás en el orden de la hoja.
     *
     * @param list<array<string, ?string>> $filas
     * @return array{0: list<array{categoria: string, subcategoria: ?string}>, 1: list<string>, 2: ?string}
     *         los lugares, los errores y el aviso si no hay principal
     */
    private function clasificacion(array $filas): array
    {
        if ($filas === []) {
            return [[], ['No tiene ninguna fila en Clasificación.'], null];
        }

        $principal = array_find_key($filas, fn ($fila) => mb_strtolower((string) $fila['principal']) === 'si');
        if ($principal !== null) {
            array_unshift($filas, ...array_splice($filas, $principal, 1));
        }

        $lugares = [];
        $nombres = [];
        $errores = [];
        foreach ($filas as $fila) {
            try {
                [$lugares[], $nombres[]] = $this->lugar((string) $fila['categoria'], $fila['subcategoria']);
            } catch (DomainException $e) {
                $errores[] = $e->getMessage();
            }
        }

        $aviso = $principal === null && $errores === []
            ? "No tiene Clasificación principal: se toma la primera fila ({$nombres[0]})."
            : null;

        return [$lugares, $errores, $aviso];
    }

    /**
     * Busca la Categoría y la Subcategoría por nombre, sin distinguir mayúsculas.
     *
     * @return array{0: array{categoria: string, subcategoria: ?string}, 1: string} los slugs y "Categoría › Subcategoría"
     */
    private function lugar(string $categoria, ?string $subcategoria): array
    {
        $cat = array_find($this->estructura, fn ($cat) => mb_strtolower($cat['nombre']) === mb_strtolower($categoria))
            ?? throw new DomainException("No existe la Categoría «{$categoria}».");
        if ($subcategoria === null) {
            return [['categoria' => $cat['slug'], 'subcategoria' => null], $cat['nombre']];
        }

        $sub = array_find($cat['subcategorias'], fn ($sub) => mb_strtolower($sub['nombre']) === mb_strtolower($subcategoria))
            ?? throw new DomainException("No existe la Subcategoría «{$subcategoria}» en {$cat['nombre']}.");

        return [['categoria' => $cat['slug'], 'subcategoria' => $sub['slug']], "{$cat['nombre']} › {$sub['nombre']}"];
    }
}
