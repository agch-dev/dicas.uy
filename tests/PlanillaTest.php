<?php

declare(strict_types=1);

namespace Tests;

use App\Importacion\Planilla;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use PHPUnit\Framework\TestCase;

final class PlanillaTest extends TestCase
{
    private const PRODUCTOS = [
        'prioridad', 'pronto', 'CÓDIGO', 'Nombre del producto', 'Descripción corta', 'Descripción larga',
        'Medidas', 'Precio (UYU)', 'Disponibilidad', 'Estado en el catálogo', 'Destacado', 'Notas',
    ];
    private const CLASIFICACION = ['CÓDIGO', 'Nombre del producto', 'Sección', 'Subsección', 'Principal'];

    /** Una parte del árbol de la hoja Estructura, como lo da Catalogo::estructura(). */
    private const ESTRUCTURA = [
        ['nombre' => 'Accesorios', 'slug' => 'accesorios', 'subcategorias' => [
            ['nombre' => 'Bolsos y carteras', 'slug' => 'bolsos-y-carteras'],
            ['nombre' => 'Prendedores', 'slug' => 'prendedores'],
            ['nombre' => 'Otros', 'slug' => 'otros'],
        ]],
        ['nombre' => 'Decoración', 'slug' => 'decoracion', 'subcategorias' => [
            ['nombre' => 'Cemento', 'slug' => 'cemento'],
        ]],
        ['nombre' => 'Mesa', 'slug' => 'mesa', 'subcategorias' => []],
        ['nombre' => 'Objetos útiles', 'slug' => 'objetos-utiles', 'subcategorias' => []],
        ['nombre' => 'Temáticos', 'slug' => 'tematicos', 'subcategorias' => [
            ['nombre' => 'Otros', 'slug' => 'otros'],
        ]],
        ['nombre' => 'Oportunidades', 'slug' => 'oportunidades', 'subcategorias' => []],
    ];

    /** @var list<string> */
    private array $archivos = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->archivos);
    }

    public function testLeeLosCamposDeUnaCreacionComoTexto(): void
    {
        $lectura = $this->leer($this->planilla(
            [[1, 'si', 'ACC-001', ' Bolso japonés ', 'Reversible.', "Bolso reversible.\nCon asas.", 'Aprox 24 x 38 cm', '$1500', 'Disponible', 'visible', 'no', 'nota']],
            [['ACC-001', 'Bolso japonés', 'ACCESORIOS', 'Bolsos y carteras', 'si']],
        ));

        $this->assertSame([
            'codigo' => 'ACC-001',
            'nombre' => 'Bolso japonés',
            'descripcion_corta' => 'Reversible.',
            'descripcion_larga' => "Bolso reversible.\nCon asas.",
            'medidas' => 'Aprox 24 x 38 cm',
            'precio' => '$1500',
            'estado' => 'publicada',
            'disponibilidad' => 'disponible',
            'clasificacion' => [['categoria' => 'accesorios', 'subcategoria' => 'bolsos-y-carteras']],
        ], $lectura['creaciones']['ACC-001']);
        $this->assertSame([], $lectura['errores']);
        $this->assertSame([], $lectura['avisos']);
    }

    public function testTraduceElEstadoYLaDisponibilidad(): void
    {
        $lectura = $this->leer($this->planilla(
            [
                $this->producto('ACC-001', disponibilidad: 'Disponible', estado: 'visible'),
                $this->producto('ACC-002', disponibilidad: 'Por encargo', estado: 'borrador'),
                $this->producto('ACC-003', disponibilidad: 'No Disponible', estado: 'no visible'),
            ],
            [$this->lugar('ACC-001'), $this->lugar('ACC-002'), $this->lugar('ACC-003')],
        ));

        $this->assertSame(
            ['ACC-001' => 'publicada', 'ACC-002' => 'oculta', 'ACC-003' => 'oculta'],
            array_column($lectura['creaciones'], 'estado', 'codigo'),
        );
        $this->assertSame(
            ['ACC-001' => 'disponible', 'ACC-002' => 'por_encargo', 'ACC-003' => 'sin_stock'],
            array_column($lectura['creaciones'], 'disponibilidad', 'codigo'),
        );
    }

    public function testConservaLosSaltosDeLineaDeUnPrecioEnVariasLineas(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('DECO-001', precio: "1: \$450 \n2: \$850\n")],
            [$this->lugar('DECO-001', 'DECORACIÓN', 'Cemento')],
        ));

        $this->assertSame("1: \$450 \n2: \$850", $lectura['creaciones']['DECO-001']['precio']);
    }

    public function testUnCampoVacioQuedaNull(): void
    {
        $lectura = $this->leer($this->planilla(
            [[3, null, 'OPO-030', 'Portavelas', '', null, '  ', '$200', 'Disponible', 'borrador', 'no', null]],
            [$this->lugar('OPO-030', 'OPORTUNIDADES', '')],
        ));

        $creacion = $lectura['creaciones']['OPO-030'];
        $this->assertNull($creacion['descripcion_corta']);
        $this->assertNull($creacion['descripcion_larga']);
        $this->assertNull($creacion['medidas']);
    }

    public function testUnPrecioNumericoSeLeeComoTexto(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('MESA-001', precio: 1500)],
            [$this->lugar('MESA-001', 'MESA', null)],
        ));

        $this->assertSame('1500', $lectura['creaciones']['MESA-001']['precio']);
    }

    public function testLaClasificacionPrincipalVaPrimeroYLasDemasEnElOrdenDeLaHoja(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-034')],
            [
                $this->lugar('ACC-034', 'OBJETOS ÚTILES', null, 'no'),
                $this->lugar('ACC-034', 'ACCESORIOS', 'Prendedores', 'SI'),
                $this->lugar('ACC-034', 'oportunidades', null, 'no'),
            ],
        ));

        $this->assertSame([
            ['categoria' => 'accesorios', 'subcategoria' => 'prendedores'],
            ['categoria' => 'objetos-utiles', 'subcategoria' => null],
            ['categoria' => 'oportunidades', 'subcategoria' => null],
        ], $lectura['creaciones']['ACC-034']['clasificacion']);
        $this->assertSame([], $lectura['avisos']);
    }

    public function testSinPrincipalTomaLaPrimeraFilaYAvisa(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-037')],
            [
                $this->lugar('ACC-037', 'ACCESORIOS', 'Prendedores', ''),
                $this->lugar('ACC-037', 'OPORTUNIDADES', null, 'no'),
            ],
        ));

        $this->assertSame([
            ['categoria' => 'accesorios', 'subcategoria' => 'prendedores'],
            ['categoria' => 'oportunidades', 'subcategoria' => null],
        ], $lectura['creaciones']['ACC-037']['clasificacion']);
        $this->assertSame(
            ['ACC-037' => ['No tiene Clasificación principal: se toma la primera fila (Accesorios › Prendedores).']],
            $lectura['avisos'],
        );
    }

    public function testUnaSubcategoriaQueNoExisteEsUnErrorDeEsaCreacionYNoFrenaAlResto(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001'), $this->producto('ACC-002')],
            [$this->lugar('ACC-001', 'ACCESORIOS', 'Cuellos'), $this->lugar('ACC-002')],
        ));

        $this->assertSame(['ACC-002'], array_keys($lectura['creaciones']));
        $this->assertSame(['ACC-001' => ['No existe la Subcategoría «Cuellos» en Accesorios.']], $lectura['errores']);
    }

    public function testUnaCategoriaQueNoExisteEsUnError(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001')],
            [$this->lugar('ACC-001'), $this->lugar('ACC-001', 'ZAPATOS', null, 'no')],
        ));

        $this->assertSame([], $lectura['creaciones']);
        $this->assertSame(['ACC-001' => ['No existe la Categoría «ZAPATOS».']], $lectura['errores']);
    }

    public function testUnaSubcategoriaDeOtraCategoriaNoSirve(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('MESA-001')],
            [$this->lugar('MESA-001', 'MESA', 'Cemento')],
        ));

        $this->assertSame(['MESA-001' => ['No existe la Subcategoría «Cemento» en Mesa.']], $lectura['errores']);
    }

    public function testLasSubcategoriasConElMismoNombreSeDistinguenPorSuCategoria(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('TEM-001')],
            [$this->lugar('TEM-001', 'TEMÁTICOS', 'otros')],
        ));

        $this->assertSame(
            [['categoria' => 'tematicos', 'subcategoria' => 'otros']],
            $lectura['creaciones']['TEM-001']['clasificacion'],
        );
    }

    public function testUnCodigoRepetidoEsUnErrorYNoSeTomaNingunaDeSusFilas(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001', nombre: 'Bolso'), $this->producto('ACC-002'), $this->producto('ACC-001', nombre: 'Cartera')],
            [$this->lugar('ACC-001'), $this->lugar('ACC-002')],
        ));

        $this->assertSame(['ACC-002'], array_keys($lectura['creaciones']));
        $this->assertSame(['ACC-001' => ['El Código está repetido en Productos (2 filas).']], $lectura['errores']);
    }

    public function testUnaCreacionSinNombreEsUnError(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001', nombre: ' ')],
            [$this->lugar('ACC-001')],
        ));

        $this->assertSame([], $lectura['creaciones']);
        $this->assertSame(['ACC-001' => ['No tiene nombre.']], $lectura['errores']);
    }

    public function testUnaCreacionSinClasificacionEsUnError(): void
    {
        $lectura = $this->leer($this->planilla([$this->producto('ACC-001')], []));

        $this->assertSame(['ACC-001' => ['No tiene ninguna fila en Clasificación.']], $lectura['errores']);
    }

    public function testUnEstadoOUnaDisponibilidadDesconocidosSonErrores(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001', disponibilidad: 'Agotado', estado: 'publicado')],
            [$this->lugar('ACC-001')],
        ));

        $this->assertSame(['ACC-001' => [
            'No se reconoce el Estado «publicado» (visible, borrador o no visible).',
            'No se reconoce la Disponibilidad «Agotado» (Disponible, Por encargo o No Disponible).',
        ]], $lectura['errores']);
    }

    public function testIgnoraLasFilasVacias(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001'), array_fill(0, 12, null), [null, null, ' ', null]],
            [$this->lugar('ACC-001'), [null, null, null, null, null]],
        ));

        $this->assertSame(['ACC-001'], array_keys($lectura['creaciones']));
        $this->assertSame([], $lectura['errores']);
    }

    public function testBuscaLasColumnasPorTituloYAceptaCategoriaYSubcategoria(): void
    {
        $lectura = $this->leer($this->planilla(
            [['$900', 'Prendedor', 'ACC-005', 'visible', 'Por encargo', 'Corta.', 'Larga.', '8 cm']],
            [['si', 'Prendedores', 'Accesorios', 'ACC-005']],
            ['Precio (UYU)', 'Nombre del producto', 'Código', 'Estado en el catálogo', 'Disponibilidad', 'Descripción corta', 'Descripción larga', 'Medidas'],
            ['Principal', 'Subcategoría', 'Categoría', 'CÓDIGO'],
        ));

        $creacion = $lectura['creaciones']['ACC-005'];
        $this->assertSame('Prendedor', $creacion['nombre']);
        $this->assertSame('$900', $creacion['precio']);
        $this->assertSame('por_encargo', $creacion['disponibilidad']);
        $this->assertSame([['categoria' => 'accesorios', 'subcategoria' => 'prendedores']], $creacion['clasificacion']);
    }

    public function testSinUnaColumnaNoSePuedeLeer(): void
    {
        $archivo = $this->planilla([], [], array_diff(self::PRODUCTOS, ['Medidas']));

        $this->expectExceptionMessage('Falta la columna «Medidas» en la hoja Productos.');
        $this->leer($archivo);
    }

    public function testLaColumnaFotosConIaEsOpcionalYVaciaEsQueNo(): void
    {
        $codigos = ['ACC-001' => 'si', 'ACC-002' => ' SÍ ', 'ACC-003' => 'no', 'ACC-004' => null, 'ACC-005' => 'capaz'];
        $lectura = $this->leer($this->planilla(
            array_map(fn ($codigo, $conIa) => [...$this->producto($codigo), $conIa], array_keys($codigos), $codigos),
            array_map(fn ($codigo) => $this->lugar($codigo), array_keys($codigos)),
            [...self::PRODUCTOS, 'Fotos con IA'],
        ));

        $this->assertSame(
            ['ACC-001' => true, 'ACC-002' => true, 'ACC-003' => false, 'ACC-004' => false],
            array_column($lectura['creaciones'], 'fotos_con_ia', 'codigo'),
        );
        $this->assertSame(['ACC-005' => ['No se reconoce Fotos con IA «capaz» (si o no).']], $lectura['errores']);

        // Sin la columna, la planilla no trae el valor: no apaga lo que se prendió en el admin
        $sinColumna = $this->leer($this->planilla([$this->producto('ACC-001')], [$this->lugar('ACC-001')]));
        $this->assertArrayNotHasKey('fotos_con_ia', $sinColumna['creaciones']['ACC-001']);
    }

    public function testSinUnaHojaNoSePuedeLeer(): void
    {
        $libro = new Spreadsheet();
        $libro->getActiveSheet()->setTitle('Productos')->fromArray([self::PRODUCTOS]);
        $archivo = $this->guardar($libro);

        $this->expectExceptionMessage('Falta la hoja Clasificación.');
        $this->leer($archivo);
    }

    public function testUnArchivoQueNoEsUnaPlanillaNoSePuedeLeer(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'planilla');
        $this->archivos[] = $archivo;
        file_put_contents($archivo, 'CÓDIGO,Nombre');

        $this->expectExceptionMessage('El archivo no es una planilla .ods.');
        $this->leer($archivo);
    }

    /** ONLYOFFICE declara una columna de más (16385) y PhpSpreadsheet no abre el archivo tal cual. */
    public function testUnZipQueNoEsUnOdsNoSePuedeLeer(): void
    {
        $base = tempnam(sys_get_temp_dir(), 'planilla');
        $archivo = "{$base}.xlsx";
        array_push($this->archivos, $base, $archivo);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx(new Spreadsheet()))->save($archivo);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('El archivo no es una planilla .ods.');
        $this->leer($archivo);
    }

    public function testLeeUnaPlanillaConColumnasDeclaradasDeMas(): void
    {
        $archivo = $this->planilla([$this->producto('ACC-001')], [$this->lugar('ACC-001')]);
        $this->agregarAlContenido($archivo, '<table:table-column table:number-columns-repeated="16384"/><table:table-column/>');

        $this->assertSame(['ACC-001'], array_keys($this->leer($archivo)['creaciones']));
    }

    public function testNormalizaLosCodigosConEspaciosDurosYMinusculas(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto("\u{00A0}ACC-001\u{00A0}")],
            [$this->lugar(' acc-001'), $this->lugar("Acc-001\u{00A0}", 'OPORTUNIDADES', null, 'no')],
        ));

        $this->assertSame(['ACC-001'], array_keys($lectura['creaciones']));
        $this->assertSame('ACC-001', $lectura['creaciones']['ACC-001']['codigo']);
        $this->assertSame([
            ['categoria' => 'accesorios', 'subcategoria' => 'bolsos-y-carteras'],
            ['categoria' => 'oportunidades', 'subcategoria' => null],
        ], $lectura['creaciones']['ACC-001']['clasificacion']);
        $this->assertSame([], $lectura['errores']);
    }

    public function testUnCodigoRepetidoConOtraEscrituraTambienEstaRepetido(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001'), $this->producto("acc-001\u{00A0}")],
            [$this->lugar('ACC-001')],
        ));

        $this->assertSame([], $lectura['creaciones']);
        $this->assertSame(['ACC-001' => ['El Código está repetido en Productos (2 filas).']], $lectura['errores']);
    }

    public function testLosTitulosYLosNombresSeComparanSinMayusculasNiEspaciosDuros(): void
    {
        $titulos = self::PRODUCTOS;
        $titulos[7] = "PRECIO\u{00A0}(UYU)";
        $titulos[3] = " nombre del producto\u{00A0}";

        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001', precio: '$300')],
            [$this->lugar('ACC-001', "accesorios\u{00A0}", "Bolsos\u{00A0}y carteras")],
            $titulos,
        ));

        $this->assertSame('$300', $lectura['creaciones']['ACC-001']['precio']);
        $this->assertSame(
            [['categoria' => 'accesorios', 'subcategoria' => 'bolsos-y-carteras']],
            $lectura['creaciones']['ACC-001']['clasificacion'],
        );
    }

    public function testPrincipalAceptaSiConTildeYSinDistinguirMayusculas(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001'), $this->producto('ACC-002')],
            [
                $this->lugar('ACC-001', 'OPORTUNIDADES', null, 'no'),
                $this->lugar('ACC-001', 'ACCESORIOS', 'Prendedores', 'Sí'),
                $this->lugar('ACC-002', 'OPORTUNIDADES', null, 'no'),
                $this->lugar('ACC-002', 'ACCESORIOS', 'Prendedores', 'SÍ'),
            ],
        ));

        foreach (['ACC-001', 'ACC-002'] as $codigo) {
            $this->assertSame('prendedores', $lectura['creaciones'][$codigo]['clasificacion'][0]['subcategoria']);
        }
        $this->assertSame([], $lectura['avisos']);
    }

    public function testConMasDeUnaPrincipalQuedaLaPrimeraYAvisa(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001')],
            [
                $this->lugar('ACC-001', 'OPORTUNIDADES', null, 'no'),
                $this->lugar('ACC-001', 'ACCESORIOS', 'Prendedores', 'si'),
                $this->lugar('ACC-001', 'ACCESORIOS', 'Otros', 'si'),
            ],
        ));

        $this->assertSame(['prendedores', null, 'otros'], array_column($lectura['creaciones']['ACC-001']['clasificacion'], 'subcategoria'));
        $this->assertSame(
            ['ACC-001' => ['Tiene 2 filas principales: se toma la primera (Accesorios › Prendedores).']],
            $lectura['avisos'],
        );
    }

    public function testLeeElValorDeUnaFormulaYNoSuTexto(): void
    {
        $lectura = $this->leer($this->planilla(
            [[1, null, 'MESA-001', '="Servilleteros"&" x6"', 'Corta.', 'Larga.', '10 cm', '="$"&(1000+500)', 'Disponible', 'visible', 'no', null]],
            [$this->lugar('MESA-001', 'MESA', null)],
        ));

        $this->assertSame('Servilleteros x6', $lectura['creaciones']['MESA-001']['nombre']);
        $this->assertSame('$1500', $lectura['creaciones']['MESA-001']['precio']);
    }

    public function testUnaFilaDeClasificacionRepetidaSeTomaUnaVezYAvisa(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001')],
            [
                $this->lugar('ACC-001', 'ACCESORIOS', 'Prendedores', 'si'),
                $this->lugar('ACC-001', 'MESA', null, 'no'),
                $this->lugar('ACC-001', 'accesorios', 'prendedores', 'no'),
            ],
        ));

        $this->assertSame([
            ['categoria' => 'accesorios', 'subcategoria' => 'prendedores'],
            ['categoria' => 'mesa', 'subcategoria' => null],
        ], $lectura['creaciones']['ACC-001']['clasificacion']);
        $this->assertSame(
            ['ACC-001' => ['La Clasificación Accesorios › Prendedores está repetida: se toma una sola vez.']],
            $lectura['avisos'],
        );
    }

    public function testUnaFilaDeClasificacionSinCreacionEnProductosAvisa(): void
    {
        $lectura = $this->leer($this->planilla(
            [$this->producto('ACC-001')],
            [$this->lugar('ACC-001'), $this->lugar('ACC-099')],
        ));

        $this->assertSame(['ACC-001'], array_keys($lectura['creaciones']));
        $this->assertSame(['ACC-099' => ['Está en Clasificación pero no en Productos: se ignora.']], $lectura['avisos']);
    }

    public function testUnArchivoQueNoExisteNoSePuedeLeer(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('No se pudo leer el archivo.');
        $this->leer(sys_get_temp_dir() . '/no-existe.ods');
    }

    public function testLeeUnaPlanillaConColumnasDeMasDeclaradasConEtiquetaDeCierre(): void
    {
        $archivo = $this->planilla([$this->producto('ACC-001')], [$this->lugar('ACC-001')]);
        $this->agregarAlContenido($archivo, '<table:table-column table:number-columns-repeated="16384"></table:table-column><table:table-column></table:table-column>');

        $this->assertSame(['ACC-001'], array_keys($this->leer($archivo)['creaciones']));
    }

    /** Una fila de Productos con valores de ejemplo. */
    private function producto(
        string $codigo,
        mixed $precio = '$1500',
        string $disponibilidad = 'Disponible',
        string $estado = 'visible',
        ?string $nombre = null,
    ): array {
        $nombre ??= "Creación {$codigo}";

        return [1, null, $codigo, $nombre, 'Corta.', 'Larga.', '10 cm', $precio, $disponibilidad, $estado, 'no', null];
    }

    /** Una fila de Clasificación. */
    private function lugar(string $codigo, string $categoria = 'ACCESORIOS', ?string $subcategoria = 'Bolsos y carteras', string $principal = 'si'): array
    {
        return [$codigo, "Creación {$codigo}", $categoria, $subcategoria, $principal];
    }

    /** Agrega XML al principio de la hoja Productos del .ods. */
    private function agregarAlContenido(string $archivo, string $xml): void
    {
        $zip = new \ZipArchive();
        $zip->open($archivo);
        $zip->addFromString('content.xml', preg_replace(
            '~(<table:table table:name="Productos"[^>]*>)~',
            '$1' . $xml,
            $zip->getFromName('content.xml'),
        ));
        $zip->close();
    }

    private function leer(string $archivo): array
    {
        return (new Planilla(self::ESTRUCTURA))->leer($archivo);
    }

    /**
     * Arma un .ods con las hojas Productos y Clasificación (más una hoja Listado que se ignora).
     * Cada hoja es una lista de filas debajo de sus títulos.
     */
    private function planilla(
        array $productos,
        array $clasificacion,
        array $titulosProductos = self::PRODUCTOS,
        array $titulosClasificacion = self::CLASIFICACION,
    ): string {
        $libro = new Spreadsheet();
        $libro->getActiveSheet()->setTitle('Listado')->fromArray([['', 'Bolso', 1500, '']]);
        $libro->createSheet()->setTitle('Productos')->fromArray([$titulosProductos, ...$productos]);
        $libro->createSheet()->setTitle('Clasificación')->fromArray([$titulosClasificacion, ...$clasificacion]);

        return $this->guardar($libro);
    }

    private function guardar(Spreadsheet $libro): string
    {
        $base = tempnam(sys_get_temp_dir(), 'planilla');
        $archivo = "{$base}.ods";
        (new Ods($libro))->save($archivo);
        array_push($this->archivos, $base, $archivo);

        return $archivo;
    }
}
