<?php

declare(strict_types=1);

namespace Tests\TakeoutLocal;

use App\Importacion\TakeoutLocal\Api;
use App\Importacion\TakeoutLocal\ErrorDeApi;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;

/**
 * La API del servidor de verdad (rutas, controller y Takeout), llamada en el mismo proceso en vez de por HTTP.
 * Anota cada pedido de subida, para ver cuántos archivos mandó el script.
 */
final class ApiEnProceso implements Api
{
    private const API = '/admin/api/importaciones/takeout';

    /** @var list<array{codigo: string, medios: int, archivos: int}> */
    public array $subidas = [];

    /** @var array<string, ErrorDeApi> lo que tira la subida de cada Código, para simular una respuesta del servidor */
    public array $fallas = [];

    public function __construct(private App $app, private string $token)
    {
    }

    public function abrir(): int
    {
        return $this->pedir('POST', self::API)['id'];
    }

    public function hashes(): array
    {
        return $this->pedir('GET', self::API . '/hashes');
    }

    public function subir(int $importacion, string $codigo, array $medios): array
    {
        $campos = [];
        $archivos = [];
        foreach ($medios as $i => $medio) {
            $campos['medios'][$i] = ['tipo' => $medio['tipo'], 'hash' => $medio['hash']];
            foreach ($medio['archivos'] as $campo => $ruta) {
                // Una copia, como el archivo temporal que arma PHP con lo que llega: el servidor la mueve
                $copia = tempnam(sys_get_temp_dir(), 'takeout');
                copy($ruta, $copia);
                $archivos['medios'][$i][$campo] = new UploadedFile($copia, basename($ruta), null, filesize($copia));
            }
        }
        if (isset($this->fallas[$codigo])) {
            $this->subidas[] = ['codigo' => $codigo, 'medios' => count($medios), 'archivos' => 0];
            throw $this->fallas[$codigo];
        }
        $this->subidas[] = ['codigo' => $codigo, 'medios' => count($medios), 'archivos' => array_sum(array_map(fn ($medio) => count($medio['archivos']), $medios))];

        return $this->pedir('POST', self::API . "/{$importacion}/creaciones/" . rawurlencode($codigo), $campos, $archivos);
    }

    public function cerrar(int $importacion): array
    {
        return $this->pedir('POST', self::API . "/{$importacion}/cerrar");
    }

    private function pedir(string $metodo, string $ruta, array $campos = [], array $archivos = []): array
    {
        $respuesta = $this->app->handle(
            (new ServerRequestFactory())->createServerRequest($metodo, $ruta)
                ->withParsedBody($campos)
                ->withUploadedFiles($archivos)
                ->withHeader('Authorization', "Bearer {$this->token}"),
        );
        $datos = json_decode((string) $respuesta->getBody(), true, flags: JSON_THROW_ON_ERROR);
        if ($respuesta->getStatusCode() >= 400) {
            throw new ErrorDeApi("{$respuesta->getStatusCode()}: {$datos['error']}", $respuesta->getStatusCode());
        }

        return $datos;
    }
}
