<?php

declare(strict_types=1);

namespace Tests\TakeoutLocal;

use App\Importacion\TakeoutLocal\ApiHttp;
use App\Importacion\TakeoutLocal\ErrorDeApi;
use PHPUnit\Framework\TestCase;

/** El cliente HTTP de la API del Takeout, contra un servidor local que responde lo que dice un guion. */
final class ApiHttpTest extends TestCase
{
    private string $guion;
    private int $puerto;
    /** @var resource */
    private $servidor;
    /** @var list<float> las esperas entre intentos */
    private array $esperas = [];

    protected function setUp(): void
    {
        if (!extension_loaded('curl')) {
            $this->markTestSkipped('Falta la extensión curl.');
        }
        $this->guion = tempnam(sys_get_temp_dir(), 'guion');
        $this->puerto = random_int(20000, 40000);
        $this->servidor = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$this->puerto}", dirname(__DIR__) . '/fixtures/api-takeout-falla.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $tuberias,
            env_vars: ['GUION' => $this->guion],
        );
        for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $this->puerto) === false; $i++) {
            usleep(100_000);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->servidor)) {
            proc_terminate($this->servidor);
            proc_close($this->servidor);
        }
        @unlink($this->guion);
        @unlink("{$this->guion}.pedidos");
    }

    public function testAbrirVuelveAIntentarDespuesDeUn5xxConEsperasCadaVezMasLargas(): void
    {
        $this->guion([[503, ['error' => 'Mantenimiento.']], [502, []], [201, ['id' => 7]]]);

        $this->assertSame(7, $this->api()->abrir());
        $this->assertSame(3, $this->pedidos());
        $this->assertSame([1.0, 2.0], $this->esperas);
    }

    public function testHashesYCerrarTambienVuelvenAIntentar(): void
    {
        $this->guion([[500, []], [200, ['ACC-001' => []]], [500, []], [200, ['creaciones' => [], 'errores' => []]]]);

        $this->assertSame(['ACC-001' => []], $this->api()->hashes());
        $this->assertSame(['creaciones' => [], 'errores' => []], $this->api()->cerrar(7));
        $this->assertSame(4, $this->pedidos());
    }

    public function testDespuesDeTresIntentosSeRinde(): void
    {
        $this->guion([[503, ['error' => 'Mantenimiento.']], [503, ['error' => 'Mantenimiento.']], [503, ['error' => 'Mantenimiento.']], [201, ['id' => 7]]]);

        try {
            $this->api()->abrir();
            $this->fail('Tenía que rendirse.');
        } catch (ErrorDeApi $e) {
            $this->assertSame(503, $e->estado);
            $this->assertStringContainsString('respondió 503: Mantenimiento.', $e->getMessage());
        }
        $this->assertSame(3, $this->pedidos());
    }

    public function testUn4xxNoSeVuelveAIntentar(): void
    {
        $this->guion([[401, ['error' => 'Falta el token o no es válido.']], [201, ['id' => 7]]]);

        $this->expectExceptionMessage('respondió 401: Falta el token o no es válido.');
        try {
            $this->api()->abrir();
        } finally {
            $this->assertSame(1, $this->pedidos());
        }
    }

    public function testSubirNoSeVuelveAIntentar(): void
    {
        $this->guion([[503, []], [200, ['codigo' => 'ACC-001', 'medios' => 1]]]);

        try {
            $this->api()->subir(7, 'ACC-001', [['tipo' => 'foto', 'hash' => str_repeat('a', 64), 'archivos' => []]]);
            $this->fail('Tenía que fallar.');
        } catch (ErrorDeApi $e) {
            $this->assertSame(503, $e->estado);
        }
        $this->assertSame(1, $this->pedidos());
    }

    public function testSinServidorVuelveAIntentarYAvisaQueNoSePudoConectar(): void
    {
        $api = new ApiHttp('http://127.0.0.1:1', 'token', esperar: function (float $segundos) {
            $this->esperas[] = $segundos;
        });

        try {
            $api->hashes();
            $this->fail('Tenía que fallar.');
        } catch (ErrorDeApi $e) {
            $this->assertNull($e->estado);
            $this->assertStringContainsString('No se pudo conectar con http://127.0.0.1:1', $e->getMessage());
        }
        $this->assertSame([1.0, 2.0], $this->esperas);
    }

    private function api(): ApiHttp
    {
        return new ApiHttp("http://127.0.0.1:{$this->puerto}", 'token', esperar: function (float $segundos) {
            $this->esperas[] = $segundos;
        });
    }

    private function guion(array $respuestas): void
    {
        file_put_contents($this->guion, json_encode($respuestas));
    }

    private function pedidos(): int
    {
        return count(file("{$this->guion}.pedidos", FILE_IGNORE_NEW_LINES) ?: []);
    }
}
