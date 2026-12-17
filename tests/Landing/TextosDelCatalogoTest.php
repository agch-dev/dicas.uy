<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\TextosDelCatalogo;
use App\Vistas;
use PHPUnit\Framework\TestCase;

final class TextosDelCatalogoTest extends TestCase
{
    private const LINK = 'https://dicas.uy/catalogo/producto/collar-de-flores';

    public function testUnaCreacionDisponibleUsaLaPlantillaGeneral(): void
    {
        $this->assertSame(
            '¡Hola! Me interesa *Collar de flores* (ACC-010): ' . self::LINK,
            TextosDelCatalogo::mensaje(TextosDelCatalogo::POR_DEFECTO, $this->creacion('disponible'), self::LINK),
        );
    }

    public function testUnaCreacionSinStockUsaLaPlantillaDeSinStock(): void
    {
        $textos = ['whatsapp_sin_stock' => '¿Vuelve {nombre}? Código {codigo}, {link}. Otra vez: {nombre}'] + TextosDelCatalogo::POR_DEFECTO;

        $this->assertSame(
            '¿Vuelve Collar de flores? Código ACC-010, ' . self::LINK . '. Otra vez: Collar de flores',
            TextosDelCatalogo::mensaje($textos, $this->creacion('sin_stock'), self::LINK),
        );
    }

    public function testPorEncargoUsaLaGeneral(): void
    {
        $this->assertSame(
            '¡Hola! Me interesa *Collar de flores* (ACC-010): ' . self::LINK,
            TextosDelCatalogo::mensaje(TextosDelCatalogo::POR_DEFECTO, $this->creacion('por_encargo'), self::LINK),
        );
    }

    public function testLosValoresNoSeVuelvenAReemplazar(): void
    {
        // Un nombre que trae un marcador no se toma como marcador
        $creacion = ['nombre' => 'Bolso {codigo}', 'codigo' => 'ACC-001', 'disponibilidad' => 'disponible'];

        $this->assertSame('Bolso {codigo} ACC-001', TextosDelCatalogo::mensaje(['whatsapp_creacion' => '{nombre} {codigo}'] + TextosDelCatalogo::POR_DEFECTO, $creacion, self::LINK));
    }

    public function testUnMarcadorQueNoExisteQuedaTalCual(): void
    {
        $textos = ['whatsapp_creacion' => '{nombre} a {precio}'] + TextosDelCatalogo::POR_DEFECTO;

        $this->assertSame('Collar de flores a {precio}', TextosDelCatalogo::mensaje($textos, $this->creacion('disponible'), self::LINK));
    }

    public function testCadaDisponibilidadTieneSuPlantilla(): void
    {
        $textos = TextosDelCatalogo::POR_DEFECTO;

        $this->assertSame(
            ['disponible' => $textos['whatsapp_creacion'], 'por_encargo' => $textos['whatsapp_creacion'], 'sin_stock' => $textos['whatsapp_sin_stock']],
            array_map(fn (string $d) => TextosDelCatalogo::plantilla($textos, $d), array_combine(array_keys(Vistas::DISPONIBILIDADES), array_keys(Vistas::DISPONIBILIDADES))),
        );
    }

    public function testUnaDisponibilidadDesconocidaEsUnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TextosDelCatalogo::plantilla(TextosDelCatalogo::POR_DEFECTO, 'agotada');
    }

    public function testCompletaUnaPlantillaConElNombreElCodigoYElLink(): void
    {
        $this->assertSame(
            'Collar (ACC-010) ' . self::LINK . ' {precio}',
            TextosDelCatalogo::completar('{nombre} ({codigo}) {link} {precio}', 'Collar', 'ACC-010', self::LINK),
        );
    }

    public function testDiceQueMarcadoresNoExisten(): void
    {
        $this->assertSame([], TextosDelCatalogo::marcadoresDesconocidos('¡Hola! {nombre} ({codigo}) {link}'));
        $this->assertSame(['precio', 'Nombre'], TextosDelCatalogo::marcadoresDesconocidos('{precio} {nombre} {Nombre} {precio}'));
        $this->assertSame([], TextosDelCatalogo::marcadoresDesconocidos('Llaves sueltas { } y {} no son marcadores'));
    }

    public function testLosValoresPorDefecto(): void
    {
        $this->assertSame([
            'antetitulo' => 'Piezas hechas a mano, una por una.',
            'intro' => 'Aclaración: No hay carrito de compras: elegí lo que te guste y escribime por WhatsApp.',
            'oportunidades' => 'Piezas para liberar',
            'ayuda_whatsapp' => 'Escribime para confirmar disponibilidad y coordinar compra.',
            'ayuda_sin_stock' => 'Ahora no hay, pero escribime y te aviso cuando vuelva o vemos de hacer una por encargo.',
            'entrega' => 'Retiro en Malvín o envío a todo el país',
            'artesanal' => 'Cada pieza es artesanal y puede variar',
            'fotos_con_ia' => 'Algunas fotos están hechas con inteligencia artificial para mostrar cómo se usa. Las fotos en las que se ve solo el producto no están retocadas.',
            'whatsapp_creacion' => '¡Hola! Me interesa *{nombre}* ({codigo}): {link}',
            'whatsapp_sin_stock' => '¡Hola! ¿Va a volver a haber *{nombre}* ({codigo})? {link}',
            'sin_resultados_titulo' => '¿Tenés algo en mente?',
            'sin_resultados_texto' => 'Muchas piezas las hago por encargo, con las telas y colores que elijas. Contame qué buscás y vemos si se puede.',
        ], TextosDelCatalogo::POR_DEFECTO);
    }

    public function testParteUnTextoEnParrafos(): void
    {
        $this->assertSame(
            ['Uno.', "Dos\nsigue.", 'Tres.'],
            TextosDelCatalogo::parrafos("  Uno.\n\nDos\nsigue.\n \n\n\nTres.\n"),
        );
        $this->assertSame([], TextosDelCatalogo::parrafos("  \n "));
    }

    private function creacion(string $disponibilidad): array
    {
        return ['nombre' => 'Collar de flores', 'codigo' => 'ACC-010', 'disponibilidad' => $disponibilidad];
    }
}
