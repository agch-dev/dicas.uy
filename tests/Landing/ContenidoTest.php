<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Catalogo;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\SobreMisCreaciones;
use App\Landing\TextosDelCatalogo;
use App\Landing\TextosDelSitio;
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

        $this->assertSame(self::publicado($documento), require $this->snapshot);
        $this->assertSame(['landing.lock', 'landing.php'], $this->archivosEnVar());
    }

    public function testLaLandingLeeSoloElSnapshot(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);

        $this->db->exec('DROP TABLE landing_contenido');

        $this->assertSame(self::publicado($documento), $this->contenido()->documento());
    }

    public function testSiFaltaElSnapshotSeRegeneraDesdeLaBase(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        unlink($this->snapshot);

        $this->assertSame(self::publicado($documento), $this->contenido()->documento());
        $this->assertFileExists($this->snapshot);
        $this->assertSame(self::publicado($documento), require $this->snapshot);
    }

    public function testRegenerarVuelveAPublicarElSnapshotDesdeLaBase(): void
    {
        $documento = DocumentoDePrueba::valido();
        $this->contenido()->guardar($documento);
        file_put_contents($this->snapshot, "<?php\n\nreturn ['viejo' => true];\n");

        $this->contenido()->regenerar();

        $this->assertSame(self::publicado($documento), require $this->snapshot);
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

        $this->assertSame(self::publicado($valido), require $this->snapshot);
        unlink($this->snapshot);
        $this->assertSame(self::publicado($valido), $this->contenido()->documento());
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

    public function testElComoComprarDeUnDocumentoViejoPasaASerLaPrimeraPregunta(): void
    {
        $viejo = DocumentoDePrueba::valido();
        unset($viejo['preguntas']);
        $viejo['catalogo']['como_comprar'] = 'Escribime por WhatsApp.';
        $this->guardarSinValidar($viejo);

        $documento = $this->contenido()->documento();

        $this->assertSame([['pregunta' => '¿Cómo compro una creación?', 'respuesta' => 'Escribime por WhatsApp.']], $documento['preguntas']);
        $this->assertSame(DocumentoDePrueba::valido()['catalogo'], $documento['catalogo']);
    }

    public function testSinPreguntasNiComoComprarNoHayPreguntas(): void
    {
        $viejo = DocumentoDePrueba::valido();
        unset($viejo['preguntas']);
        $this->guardarSinValidar($viejo);
        $this->assertSame([], $this->contenido()->preguntas());
    }

    public function testSacarTodasLasPreguntasNoTraeDeVueltaElComoComprar(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['preguntas'] = [];
        $documento['catalogo']['como_comprar'] = 'Escribime por WhatsApp.';
        $this->guardarSinValidar($documento);

        $this->assertSame([], $this->contenido()->preguntas());
    }

    public function testLosTextosDelCatalogoQueFaltanTomanSuValorPorDefecto(): void
    {
        $documento = DocumentoDePrueba::valido();
        unset($documento['catalogo']['whatsapp_sin_stock']);
        $this->guardarSinValidar($documento);

        $catalogo = $this->contenido()->documento()['catalogo'];

        $this->assertSame(TextosDelCatalogo::POR_DEFECTO['whatsapp_sin_stock'], $catalogo['whatsapp_sin_stock']);
        $this->assertSame(DocumentoDePrueba::valido()['catalogo']['whatsapp_creacion'], $catalogo['whatsapp_creacion']);
    }

    public function testUnDocumentoDeAntesDeLosTextosDelSitioLosTomaPorDefectoYSePuedeGuardar(): void
    {
        $this->guardarSinValidar(DocumentoDePrueba::sinTextosDelSitio());

        // Del snapshot viejo y de la base
        foreach ([$this->contenido()->documento(), $this->contenido()->deLaBase()] as $documento) {
            foreach (TextosDelSitio::POR_DEFECTO as $seccion => $textos) {
                $this->assertSame($textos, array_intersect_key($documento[$seccion], $textos), $seccion);
            }
            // Lo que ya tenía no cambia
            $this->assertSame('Cada material abre una posibilidad.', $documento['creaciones']['intro']);
            $this->assertSame('Retiro en Malvín o envío a todo el país', $documento['catalogo']['entrega']);
        }
        $this->assertSame(TextosDelSitio::POR_DEFECTO['pie'], $this->contenido()->pie());

        // Y se puede volver a guardar tal cual
        $this->contenido()->guardar($this->contenido()->deLaBase());
        $this->assertSame(TextosDelSitio::POR_DEFECTO['pie'], (require $this->snapshot)['pie']);
    }

    public function testUnTextoDelSitioYaGuardadoNoVuelveAlValorPorDefecto(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['pie'] = ['titulo' => 'Hecho en casa.'];
        $this->guardarSinValidar($documento);

        $this->assertSame(
            ['titulo' => 'Hecho en casa.', 'lema' => 'Creaciones artesanales con identidad propia'],
            $this->contenido()->pie(),
        );
    }

    public function testSinDocumentoElPieTieneLosTextosPorDefecto(): void
    {
        $this->assertSame(TextosDelSitio::POR_DEFECTO['pie'], $this->contenido()->pie());
    }

    public function testElTextoQueEstabaEnElCatalogoPasaASobreMisCreaciones(): void
    {
        $viejo = DocumentoDePrueba::valido();
        unset($viejo['sobre']);
        $viejo['catalogo']['sobre'] = 'Hechas a mano en Malvín.';
        $this->guardarSinValidar($viejo);
        $esperado = ['texto' => 'Hechas a mano en Malvín.'] + SobreMisCreaciones::POR_DEFECTO;

        // Del snapshot, de la base y con el snapshot regenerado
        $this->assertEquals($esperado, $this->contenido()->documento()['sobre']);
        $this->assertArrayNotHasKey('sobre', $this->contenido()->documento()['catalogo']);
        $this->assertEquals($esperado, $this->contenido()->deLaBase()['sobre']);
        $this->contenido()->regenerar();
        $this->assertEquals($esperado, (require $this->snapshot)['sobre']);
        // Y se puede volver a guardar tal cual
        $this->contenido()->guardar($this->contenido()->deLaBase());
    }

    public function testLaCargaInicialPuedeDejarVacioElTextoQueCargaElSeed(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['sobre'] = SobreMisCreaciones::POR_DEFECTO;
        $documento['catalogo'] = TextosDelCatalogo::POR_DEFECTO;

        $this->contenido()->guardar($documento, vacios: ['sobre.texto']);
        $this->assertSame(self::publicado($documento), require $this->snapshot);

        // Solo ese, y solo vacío
        $documento['catalogo']['entrega'] = '';
        try {
            $this->contenido()->guardar($documento, vacios: ['sobre.texto']);
            $this->fail('Tendría que haber rechazado el documento');
        } catch (DocumentoInvalido $e) {
            $this->assertSame(['catalogo.entrega' => 'Obligatorio.'], $e->errores);
        }
    }

    public function testSinFilaEnLaBaseNoHayLanding(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('/admin/contenido');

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

    public function testElSnapshotGuardaDeCadaTarjetaElNombreElSlugLaImagenYLaCantidadDeSuCategoria(): void
    {
        $this->db->exec("UPDATE categorias SET imagen = 'flores52' WHERE slug = 'flores'");
        $this->crearCreacion('FLO-001', 'flores', 'publicada');
        $this->crearCreacion('FLO-002', 'flores', 'publicada');
        $this->crearCreacion('FLO-003', 'flores', 'oculta');
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = [
            ['categoria' => 'flores', 'texto' => 'De tela.'],
            ['categoria' => 'objetos-utiles', 'texto' => 'Soportes.'],
        ];

        $this->contenido()->guardar($documento);

        $this->assertSame([
            ['categoria' => 'flores', 'texto' => 'De tela.', 'nombre' => 'Flores', 'slug' => 'flores', 'imagen' => 'flores52', 'cantidad' => 2],
            ['categoria' => 'objetos-utiles', 'texto' => 'Soportes.', 'nombre' => 'Objetos útiles', 'slug' => 'objetos-utiles', 'imagen' => null, 'cantidad' => 0],
        ], (require $this->snapshot)['creaciones']['categorias']);
    }

    public function testUnaCategoriaRepetidaOInexistenteNoSeGuardaYElSnapshotNoCambia(): void
    {
        $valido = DocumentoDePrueba::valido();
        $this->contenido()->guardar($valido);

        foreach (['repetida' => 'accesorios', 'inexistente' => 'ceramica'] as $caso => $slug) {
            $invalido = $valido;
            $invalido['creaciones']['categorias'][] = ['categoria' => $slug, 'texto' => 'Otra.'];
            try {
                $this->contenido()->guardar($invalido);
                $this->fail("Tendría que haber rechazado la Categoría {$caso}");
            } catch (DocumentoInvalido $e) {
                $this->assertSame(['creaciones.categorias.1.categoria'], array_keys($e->errores), $caso);
            }
        }

        $this->assertSame(self::publicado($valido), require $this->snapshot);
    }

    public function testRegenerarActualizaLasCantidadesSinGuardarElContenido(): void
    {
        $this->contenido()->guardar(DocumentoDePrueba::valido());
        $publicada = $this->crearCreacion('ACC-001', 'accesorios', 'publicada');
        $this->crearCreacion('ACC-002', 'accesorios', 'oculta');

        $this->contenido()->regenerar();
        $this->assertSame(1, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);

        (new Catalogo($this->db))->actualizar($publicada, ['estado' => 'oculta']);
        $this->contenido()->regenerar();
        $this->assertSame(0, (require $this->snapshot)['creaciones']['categorias'][0]['cantidad']);
    }

    public function testRenombrarUnaCategoriaYRegenerarCambiaElNombreEnLaLanding(): void
    {
        $this->contenido()->guardar(DocumentoDePrueba::valido());
        $this->db->exec("UPDATE categorias SET nombre = 'Accesorios y bijou', imagen = 'acc52' WHERE slug = 'accesorios'");

        $this->contenido()->regenerar();

        $tarjeta = $this->contenido()->documento()['creaciones']['categorias'][0];
        $this->assertSame(['Accesorios y bijou', 'accesorios', 'acc52'], [$tarjeta['nombre'], $tarjeta['slug'], $tarjeta['imagen']]);
    }

    public function testAntesDeMigrarLasTarjetasViejasSeRegeneranTalCual(): void
    {
        $viejas = [
            ['nombre' => 'Accesorios', 'texto' => 'Collares.', 'foto' => 'ban-acc'],
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => 'ban-cem'],
        ];
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = $viejas;
        $this->guardarSinValidar($documento);

        $this->contenido()->regenerar();

        $this->assertSame($viejas, (require $this->snapshot)['creaciones']['categorias']);
    }

    public function testEnUnDocumentoMixtoSoloLasTarjetasMigradasTomanSuCategoria(): void
    {
        $documento = DocumentoDePrueba::valido();
        $documento['creaciones']['categorias'] = [
            ['categoria' => 'flores', 'texto' => 'De tela.'],
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => 'ban-cem'],
        ];
        $this->guardarSinValidar($documento);

        $this->contenido()->regenerar();

        $this->assertSame([
            ['categoria' => 'flores', 'texto' => 'De tela.', 'nombre' => 'Flores', 'slug' => 'flores', 'imagen' => null, 'cantidad' => 0],
            ['nombre' => 'Cemento', 'texto' => 'Portavelas.', 'foto' => 'ban-cem'],
        ], (require $this->snapshot)['creaciones']['categorias']);
    }

    /** El documento de prueba tal como queda publicado: su única tarjeta es Accesorios, sin imagen ni Creaciones */
    private static function publicado(array $documento): array
    {
        $documento['creaciones']['categorias'] = [
            ['categoria' => 'accesorios', 'texto' => 'Collares y bolsos.', 'nombre' => 'Accesorios', 'slug' => 'accesorios', 'imagen' => null, 'cantidad' => 0],
        ];

        return $documento;
    }

    private function crearCreacion(string $codigo, string $categoria, string $estado): int
    {
        return (new Catalogo($this->db))->crear(
            ['codigo' => $codigo, 'nombre' => "Creación {$codigo}", 'estado' => $estado],
            [['categoria' => $categoria, 'subcategoria' => null]],
        );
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
