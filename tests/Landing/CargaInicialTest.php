<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\CargaInicial;
use App\Landing\MigracionDeTarjetas;
use App\Landing\Feria;
use App\Landing\TextosDelCatalogo;
use App\Landing\Validacion;
use PHPUnit\Framework\TestCase;
use Tests\SitioTest;

/** El contenido.php de dicas-landing (commit ef08892) pasado al documento nuevo. */
final class CargaInicialTest extends TestCase
{
    private array $viejo;
    private array $documento;
    /** @var list<array{string, bool}> */
    private array $imagenes = [];

    protected function setUp(): void
    {
        $this->viejo = require dirname(__DIR__) . '/fixtures/dicas-landing-contenido.php';
        $this->documento = CargaInicial::convertir($this->viejo, function (string $ruta, bool $conJpg): string {
            $this->imagenes[] = [$ruta, $conJpg];

            return pathinfo($ruta, PATHINFO_FILENAME);
        }, 'Montevideo');
    }

    public function testElDocumentoEsValidoSalvoElTextoQueCargaElSeedYLasTarjetasQueMigraMigracionDeTarjetas(): void
    {
        $errores = Validacion::errores($this->documento);

        $this->assertEqualsCanonicalizing([
            ...CargaInicial::VACIOS,
            ...array_map(fn ($i) => "creaciones.categorias.{$i}.categoria", array_keys($this->viejo['creaciones']['categorias'])),
        ], array_keys($errores));
        $this->assertTrue(MigracionDeTarjetas::faltaMigrar($this->documento));
    }

    public function testLosTextosDelCatalogoTomanSusValoresPorDefecto(): void
    {
        $this->assertSame(TextosDelCatalogo::POR_DEFECTO, $this->documento['catalogo']);
    }

    public function testLosTextosDelSitioSonLosQueYaEstabanEscritos(): void
    {
        $this->assertSame($this->viejo['sitio']['titulo'], $this->documento['sitio']['titulo']);
        $this->assertSame($this->viejo['creaciones']['antetitulo'], $this->documento['creaciones']['antetitulo']);
        $this->assertSame($this->viejo['creaciones']['titulo'], $this->documento['creaciones']['titulo']);
        $this->assertSame($this->viejo['cuadro_contacto']['titulo'], $this->documento['cuadro_contacto']['titulo']);
        $this->assertSame($this->viejo['cuadro_contacto']['texto'], $this->documento['cuadro_contacto']['texto']);
        $this->assertSame($this->viejo['pie']['frase'], $this->documento['pie']['titulo']);
        $this->assertSame($this->viejo['pie']['derechos'], 'DICAS · ' . $this->documento['pie']['lema']);
    }

    public function testLasDerivacionesReproducenLoQueHoyEstaEscritoAMano(): void
    {
        $feria = new Feria($this->documento['feria'], SitioTest::sitio());

        $this->assertSame('Feria Navideña', $this->documento['feria']['titulo']);
        $this->assertSame($this->viejo['feria']['titulo'], $feria->tituloConAnio());
        $this->assertSame($this->viejo['feria']['nombre'], $feria->tituloConAnio());
        $this->assertSame($this->viejo['menu']['feria'], $feria->menu());
        $this->assertSame($this->viejo['portada_feria']['etiqueta'], $feria->etiquetaPortada());

        [$fechas, $direccion] = $this->viejo['portada_feria']['datos'];
        $this->assertSame(['principal' => $fechas['principal'], 'secundario' => $fechas['secundario']], $feria->datoFechas());
        $this->assertSame(['principal' => $direccion['principal'], 'secundario' => $direccion['secundario']], $feria->datoDireccion());

        $this->assertSame('Yacó 1478 esq. Almería, Malvín, Montevideo', $feria->direccionCompleta());
        $this->assertSame($this->viejo['feria']['mapa_url'], $feria->mapaUrl());
    }

    public function testSeparaLaDireccion(): void
    {
        $this->assertSame('Yacó 1478', $this->documento['feria']['calle']);
        $this->assertSame('Almería', $this->documento['feria']['esquina']);
        $this->assertSame('Malvín', $this->documento['feria']['barrio']);
    }

    public function testDireccionSinEsquinaNiCiudad(): void
    {
        $viejo = $this->viejo;
        $viejo['feria']['direccion'] = 'Av. Italia 3000';
        $viejo['feria']['barrio'] = 'Buceo';

        $feria = CargaInicial::convertir($viejo, fn (string $ruta) => 'x', 'Montevideo')['feria'];

        $this->assertSame(['Av. Italia 3000', '', 'Buceo'], [$feria['calle'], $feria['esquina'], $feria['barrio']]);
    }

    public function testCopiaLoEditableTalCual(): void
    {
        $this->assertSame('auto', $this->documento['modo']);
        $this->assertSame($this->viejo['sitio']['descripcion'], $this->documento['sitio']['descripcion']);
        $this->assertSame($this->viejo['feria']['dias'], $this->documento['feria']['dias']);
        $this->assertSame($this->viejo['feria']['extras'], $this->documento['feria']['extras']);
        $this->assertSame('¡hay sorteo! ★', $this->documento['feria']['nota_a_mano']);
        $this->assertSame($this->viejo['portada_sin_feria']['datos'], $this->documento['portada_sin_feria']['datos']);
        $this->assertSame('La Feria Navideña vuelve en noviembre.', $this->documento['portada_sin_feria']['aviso_feria']);
        $this->assertSame('Ver catálogo completo', $this->documento['creaciones']['mas_boton']);
        $this->assertSame('¿No pudiste venir a la feria?', $this->documento['cuadro_contacto']['antetitulo_sin_feria']);
    }

    public function testDescartaLoDerivadoYLoFijo(): void
    {
        $this->assertSame(['titulo', 'bajada'], array_keys($this->documento['portada_feria']));
        $this->assertSame(['titulo', 'descripcion', 'foto_compartir'], array_keys($this->documento['sitio']));
        $this->assertSame(['antetitulo_feria', 'antetitulo_sin_feria', 'titulo', 'texto'], array_keys($this->documento['cuadro_contacto']));
        $this->assertArrayNotHasKey('menu', $this->documento);
        $this->assertArrayNotHasKey('nombre', $this->documento['feria']);
        $this->assertArrayNotHasKey('boton_mapa', $this->documento['feria']);
        $this->assertArrayNotHasKey('boton_principal', $this->documento['portada_sin_feria']);
        $this->assertArrayNotHasKey('lugar', $this->documento['pie']);
    }

    public function testLasImagenesSeImportanUnaVezYSoloFolletoYFotoParaCompartirLlevanJpg(): void
    {
        $this->assertSame('ban_flor', $this->documento['sitio']['foto_compartir']);
        $this->assertSame('Feria2026_posteo', $this->documento['feria']['folleto']);
        $this->assertSame('ban_cem2', $this->documento['portada_sin_feria']['polaroids'][2]['foto']);
        $this->assertSame('ban_navi', $this->documento['creaciones']['categorias'][5]['foto']);

        $this->assertEqualsCanonicalizing([
            ['/fotos/ban_flor.jpg', true],
            ['/fotos/Feria2026_posteo.png', true],
            ['/fotos/ban_acc.jpg', false],
            ['/fotos/ban_cem2.jpg', false],
            ['/fotos/ban_obj.jpg', false],
            ['/fotos/ban_ninos.jpg', false],
            ['/fotos/ban_navi.jpg', false],
        ], $this->imagenes);
    }

    public function testLaUrlDeUnaFotoEsDeDicasUy(): void
    {
        $this->assertSame('https://dicas.uy/fotos/ban_acc.jpg', CargaInicial::urlDeFoto('/fotos/ban_acc.jpg'));
        $this->assertSame('https://dicas.uy/fotos/Feria2026_posteo.png', CargaInicial::urlDeFoto('/fotos/Feria2026_posteo.png'));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['/otra/ban_acc.jpg'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['fotos/ban_acc.jpg'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/fotos/../app/config.php'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/fotos/@evil.example/x.jpg'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['https://evil.example/fotos/x.jpg'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['/fotos/x.jpg?u=file://etc/passwd'])]
    public function testRechazaRutasQueNoSonDeFotos(string $ruta): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CargaInicial::urlDeFoto($ruta);
    }
}
