<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use PDO;
use PHPUnit\Framework\TestCase;

final class ContenidoTest extends TestCase
{
    private PDO $db;
    private string $dir;
    private string $snapshot;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE landing_contenido (id INTEGER PRIMARY KEY, documento TEXT NOT NULL)');

        $this->dir = sys_get_temp_dir() . '/landing-' . bin2hex(random_bytes(4));
        $this->snapshot = "{$this->dir}/var/landing.php";
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/var/*") ?: []);
        @rmdir("{$this->dir}/var");
        @rmdir($this->dir);
    }

    public function testGuardarPublicaElSnapshot(): void
    {
        $documento = DocumentoDePrueba::valido();

        $this->contenido()->guardar($documento);

        $this->assertSame($documento, require $this->snapshot);
        $this->assertSame([basename($this->snapshot)], array_values(array_diff(scandir(dirname($this->snapshot)), ['.', '..'])));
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

    public function testGuardarDeNuevoReemplazaElDocumento(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        $documento['feria']['titulo'] = 'Feria de Otoño';

        $this->contenido()->guardar($documento);
        unlink($this->snapshot);

        $this->assertSame('Feria de Otoño', $this->contenido()->documento()['feria']['titulo']);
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

    private function contenido(): Contenido
    {
        return new Contenido(fn () => $this->db, $this->snapshot);
    }
}
