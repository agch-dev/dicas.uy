<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\TextosDelCatalogo;
use Tests\BaseDeDatosTestCase;

final class ContenidoTest extends BaseDeDatosTestCase
{
    private string $dir;
    private string $snapshot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/landing-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testGuardarPublicaElSnapshot(): void
    {
        $documento = DocumentoDePrueba::valido();

        $this->contenido()->guardar($documento);

        $this->assertSame($documento, require $this->snapshot);
        $this->assertSame(['landing.lock', 'landing.php'], $this->archivosEnVar());
    }

    public function testLaLandingLeeSoloElSnapshot(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);

        $this->db->exec('DROP TABLE landing_contenido');

        $this->assertSame($documento, $this->contenido()->documento());
    }

    public function testSiFaltaElSnapshotSeRegeneraDesdeLaBase(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        unlink($this->snapshot);

        $this->assertSame($documento, $this->contenido()->documento());
        $this->assertFileExists($this->snapshot);
        $this->assertSame($documento, require $this->snapshot);
    }

    public function testRegenerarVuelveAPublicarElSnapshotDesdeLaBase(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        file_put_contents($this->snapshot, "<?php\n\nreturn ['viejo' => true];\n");

        $this->contenido()->regenerar();

        $this->assertSame($documento, require $this->snapshot);
    }

    public function testRegenerarSinContenidoEnLaBaseNoHaceNada(): void
    {
        $this->contenido()->regenerar();

        $this->assertFileDoesNotExist($this->snapshot);
    }

    public function testGuardarDeNuevoReemplazaElDocumento(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        $documento['feria']['titulo'] = 'Feria de Otoño';

        $this->contenido()->guardar($documento);
        unlink($this->snapshot);

        $this->assertSame('Feria de Otoño', $this->contenido()->documento()['feria']['titulo']);
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM landing_contenido')->fetchColumn());
    }

    public function testUnDocumentoInvalidoNoSeGuardaYElSnapshotNoCambia(): void
    {
        $valido = DocumentoDePrueba::valido();
        $this->contenido()->guardar($valido);
        $invalido = $valido;
        $invalido['portada_feria']['titulo'] = '';

        try {
            $this->contenido()->guardar($invalido);
            $this->fail('Tendría que haber rechazado el documento');
        } catch (DocumentoInvalido $e) {
            $this->assertSame(['portada_feria.titulo' => 'Obligatorio.'], $e->errores);
        }

        $this->assertSame($valido, require $this->snapshot);
        unlink($this->snapshot);
        $this->assertSame($valido, $this->contenido()->documento());
    }

    public function testUnDocumentoDeAntesDeLosTextosDelCatalogoSeLeeConLosValoresPorDefecto(): void
    {
        $viejo = DocumentoDePrueba::valido();
        unset($viejo['catalogo']);
        $this->guardarSinValidar($viejo);

        // Del snapshot y, si falta, de la base
        $this->assertSame(TextosDelCatalogo::POR_DEFECTO, $this->contenido()->documento()['catalogo']);
        unlink($this->snapshot);
        $this->assertSame(TextosDelCatalogo::POR_DEFECTO, $this->contenido()->documento()['catalogo']);
    }

    public function testLosTextosDelCatalogoQueFaltanTomanSuValorPorDefecto(): void
    {
        $documento = DocumentoDePrueba::valido();
        unset($documento['catalogo']['whatsapp_sin_stock']);
        $this->guardarSinValidar($documento);

        $catalogo = $this->contenido()->documento()['catalogo'];

        $this->assertSame(TextosDelCatalogo::POR_DEFECTO['whatsapp_sin_stock'], $catalogo['whatsapp_sin_stock']);
        $this->assertSame(DocumentoDePrueba::valido()['catalogo']['sobre'], $catalogo['sobre']);
    }

    public function testLaCargaInicialPuedeDejarVaciosLosTextosQueCargaElSeed(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['catalogo'] = TextosDelCatalogo::POR_DEFECTO;

        $this->contenido()->guardar($documento, vacios: ['catalogo.sobre', 'catalogo.como_comprar']);
        $this->assertSame($documento, require $this->snapshot);

        // Solo esos, y solo vacíos
        $documento['catalogo']['entrega'] = '';
        try {
            $this->contenido()->guardar($documento, vacios: ['catalogo.sobre', 'catalogo.como_comprar']);
            $this->fail('Tendría que haber rechazado el documento');
        } catch (DocumentoInvalido $e) {
            $this->assertSame(['catalogo.entrega' => 'Obligatorio.'], $e->errores);
        }
    }

    public function testSinFilaEnLaBaseNoHayLanding(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cargar-contenido-landing.php');

        $this->contenido()->documento();
    }

    public function testSiNoSePuedePublicarFallaSinDejarTemporales(): void
    {
        // Un directorio en el lugar del snapshot hace fallar el rename
        mkdir($this->snapshot, 0755, true);

        try {
            $this->contenido()->guardar(DocumentoDePrueba::valido());
            $this->fail('Tendría que haber fallado al publicar');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('landing.php', $e->getMessage());
        }

        $this->assertSame(['landing.lock', 'landing.php'], $this->archivosEnVar());
        $this->assertDirectoryExists($this->snapshot);
    }

    public function testSiNoSePuedeCrearElDirectorioDelSnapshotFalla(): void
    {
        mkdir($this->dir);
        touch("{$this->dir}/var");

        $this->expectException(\RuntimeException::class);

        $this->contenido()->guardar(DocumentoDePrueba::valido());
    }

    public function testUnaRegeneracionNoPisaElSnapshotQuePublicaOtroProcesoMientrasEspera(): void
    {
        $viejo = DocumentoDePrueba::valido();
        $this->contenido()->guardar($viejo);
        unlink($this->snapshot);
        $nuevo = $viejo;
        $nuevo['feria']['titulo'] = 'Feria de Otoño';

        // Otro proceso toma el lock (como un guardar() en curso) y publica el documento nuevo antes de soltarlo
        $tomado = "{$this->dir}/tomado";
        $otro = proc_open([PHP_BINARY, '-r', sprintf(
            '$l = fopen(%s, "c"); flock($l, LOCK_EX); touch(%s); usleep(300000); file_put_contents(%s, %s); flock($l, LOCK_UN);',
            var_export("{$this->dir}/var/landing.lock", true),
            var_export($tomado, true),
            var_export($this->snapshot, true),
            var_export('<?php return ' . var_export($nuevo, true) . ';', true),
        )], [], $pipes);
        for ($i = 0; $i < 100 && !is_file($tomado); $i++) {
            usleep(20000);
        }
        $this->assertFileExists($tomado);

        $documento = $this->contenido()->documento();
        proc_close($otro);

        $this->assertSame('Feria de Otoño', $documento['feria']['titulo']);
        $this->assertSame('Feria de Otoño', (require $this->snapshot)['feria']['titulo']);
    }

    /** Un documento tal como quedó guardado antes de que la validación pidiera lo que hoy pide */
    private function guardarSinValidar(array $documento): void
    {
        $this->db->prepare('INSERT INTO landing_contenido (id, documento) VALUES (1, ?)')->execute([json_encode($documento)]);
        mkdir(dirname($this->snapshot), 0755, true);
        file_put_contents($this->snapshot, '<?php return ' . var_export($documento, true) . ';');
    }

    private function archivosEnVar(): array
    {
        return array_values(array_diff(scandir(dirname($this->snapshot)), ['.', '..']));
    }

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, $this->snapshot);
    }
}
