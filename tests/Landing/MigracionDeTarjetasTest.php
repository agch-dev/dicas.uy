<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Images\ImageStore;
use App\Landing\CargaInicial;
use App\Landing\Contenido;
use App\Landing\MigracionDeTarjetas;
use App\Landing\TarjetasSinCategoria;
use App\Landing\Validacion;
use Tests\BaseDeDatosTestCase;

/** La migración de las tarjetas de Creaciones de (nombre, texto, foto) a (Categoría, texto). */
final class MigracionDeTarjetasTest extends BaseDeDatosTestCase
{
    private string $dir;
    private string $snapshot;
    private ImageStore $landing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/migracion-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
        $this->landing = new ImageStore("{$this->dir}/uploads/landing");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testCadaTarjetaPasaASuCategoriaPorNombreYCementoADecoracion(): void
    {
        $this->guardarViejo([
            ['nombre' => 'Accesorios', 'texto' => 'Collares.', 'foto' => 'ban-acc'],
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => 'ban-cem'],
            ['nombre' => 'Objetos útiles', 'texto' => 'Soportes.', 'foto' => 'ban-obj'],
        ]);

        $this->migracion()->correr();

        $this->assertSame([
            ['categoria' => 'accesorios', 'texto' => 'Collares.'],
            ['categoria' => 'decoracion', 'texto' => 'Portavelas.'],
            ['categoria' => 'objetos-utiles', 'texto' => 'Soportes.'],
        ], $this->guardado()['creaciones']['categorias']);
        $this->assertSame(
            ['Accesorios', 'Decoración', 'Objetos útiles'],
            array_column((require $this->snapshot)['creaciones']['categorias'], 'nombre'),
        );
    }

    public function testLaFotoDeLaTarjetaPasaASerLaImagenDeSuCategoriaRecortadaAlCentroEn5a2(): void
    {
        $foto = $this->landing->storeLarge($this->png(1000, 600));
        $this->db->exec("UPDATE categorias SET imagen = 'ya-tenia' WHERE slug = 'flores'");
        $this->guardarViejo([
            ['nombre' => 'Accesorios', 'texto' => 'Collares.', 'foto' => $foto],
            ['nombre' => 'Flores', 'texto' => 'De tela.', 'foto' => $foto],
        ]);

        $this->migracion()->correr();

        $imagenes = $this->db->query("SELECT slug, imagen FROM categorias WHERE slug IN ('accesorios', 'flores') ORDER BY slug")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame('ya-tenia', $imagenes['flores'], 'Una Categoría que ya tiene imagen la conserva.');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $imagenes['accesorios']);
        // 1000 × 600 → el recorte 5:2 más grande, al centro: 1000 × 400; la chica (la que usa imagen_categoria(n, 'chica')), de 800
        $this->assertSame([1000, 400], array_slice(getimagesize("{$this->dir}/uploads/categorias/{$imagenes['accesorios']}.webp"), 0, 2));
        $this->assertSame([800, 320], array_slice(getimagesize("{$this->dir}/uploads/categorias/{$imagenes['accesorios']}-chica.webp"), 0, 2));
        $this->assertSame($imagenes['accesorios'], (require $this->snapshot)['creaciones']['categorias'][0]['imagen']);
    }

    public function testSiUnaTarjetaNoTieneCategoriaAvisaYNoMigraNada(): void
    {
        $foto = $this->landing->storeLarge($this->png(1000, 600));
        $tarjetas = [
            ['nombre' => 'Accesorios', 'texto' => 'Collares.', 'foto' => $foto],
            ['nombre' => 'Cerámica', 'texto' => 'Tazas.', 'foto' => $foto],
        ];
        $this->guardarViejo($tarjetas);

        try {
            $this->migracion()->correr();
            $this->fail('Tendría que haber avisado');
        } catch (TarjetasSinCategoria $e) {
            $this->assertSame(['Cerámica'], $e->nombres);
        }

        $this->assertSame($tarjetas, $this->guardado()['creaciones']['categorias']);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM categorias WHERE imagen IS NOT NULL')->fetchColumn());
        $this->assertFileDoesNotExist($this->snapshot);
    }

    public function testEnUnDocumentoMixtoLasTarjetasYaMigradasQuedanComoEstan(): void
    {
        $this->guardarViejo([
            ['categoria' => 'flores', 'texto' => 'De tela.'],
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => ''],
        ]);

        $this->migracion()->correr();

        $this->assertSame([
            ['categoria' => 'flores', 'texto' => 'De tela.'],
            ['categoria' => 'decoracion', 'texto' => 'Portavelas.'],
        ], $this->guardado()['creaciones']['categorias']);
    }

    public function testUnDocumentoYaMigradoNoCambia(): void
    {
        (new Contenido(fn () => $this->db, $this->snapshot))->guardar(DocumentoDePrueba::valido());

        $this->assertFalse($this->migracion()->correr());

        $this->assertSame(DocumentoDePrueba::valido(), $this->guardado());
    }

    public function testConvertirSinFotosSoloAsignaLasCategorias(): void
    {
        $viejo = DocumentoDePrueba::valido();
        $viejo['creaciones']['categorias'] = [['nombre' => 'Temáticos', 'texto' => 'Navidad.', 'foto' => '']];

        $nuevo = $this->migracion()->convertir($viejo);

        $this->assertSame([['categoria' => 'tematicos', 'texto' => 'Navidad.']], $nuevo['creaciones']['categorias']);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM categorias WHERE imagen IS NOT NULL')->fetchColumn());
    }

    public function testLaCargaInicialMigradaEsValidaSalvoLosTextosQueCargaElSeed(): void
    {
        $viejo = require dirname(__DIR__) . '/fixtures/dicas-landing-contenido.php';
        $documento = CargaInicial::convertir($viejo, fn (string $ruta) => pathinfo($ruta, PATHINFO_FILENAME), 'Montevideo');

        $migrado = $this->migracion()->convertir($documento);

        $this->assertSame(
            ['accesorios', 'flores', 'objetos-utiles', 'decoracion', 'infantiles', 'tematicos'],
            array_column($migrado['creaciones']['categorias'], 'categoria'),
        );
        $slugs = $this->db->query('SELECT slug FROM categorias')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(CargaInicial::VACIOS, array_keys(Validacion::errores($migrado, categorias: $slugs)));
    }

    private function migracion(): MigracionDeTarjetas
    {
        return new MigracionDeTarjetas(
            $this->db,
            new Contenido(fn () => $this->db, $this->snapshot),
            "{$this->dir}/uploads/landing",
            new ImageStore("{$this->dir}/uploads/categorias"),
        );
    }

    /** El documento como estaba guardado antes de #40, con su snapshot */
    private function guardarViejo(array $tarjetas): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = $tarjetas;
        $this->db->prepare('INSERT INTO landing_contenido (id, documento) VALUES (1, ?)')->execute([json_encode($documento)]);
    }

    private function guardado(): array
    {
        return json_decode($this->db->query('SELECT documento FROM landing_contenido')->fetchColumn(), true);
    }

    private function png(int $ancho, int $alto): string
    {
        $gd = imagecreatetruecolor($ancho, $alto);
        ob_start();
        imagepng($gd);

        return ob_get_clean();
    }
}
