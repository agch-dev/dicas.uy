<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use App\Http\Middleware\RequireTakeoutToken;
use CURLFile;

/**
 * La API de la Importación de fotos por HTTP, con curl y `X-Takeout-Token: <token>`. Abrir, pedir los hashes y
 * cerrar se vuelven a intentar si no hubo respuesta o fue un 5xx; subir no, porque manda archivos grandes y el script
 * corta ahí.
 */
final class ApiHttp implements Api
{
    private const RUTA = '/admin/api/importaciones/takeout';
    private const INTENTOS = 3;
    /** La primera espera antes de volver a intentar; después se duplica. */
    private const ESPERA = 1.0;

    /** @var \Closure(float): void */
    private \Closure $esperar;

    /**
     * @param string $url la del sitio, sin `/` final (p. ej. https://dicas.uy o http://localhost:8080)
     * @param ?callable(float): void $esperar cómo esperar esos segundos entre intentos (los tests no esperan)
     */
    public function __construct(private string $url, private string $token, ?callable $esperar = null)
    {
        $this->url = rtrim($url, '/');
        $this->esperar = \Closure::fromCallable($esperar ?? fn (float $segundos) => usleep((int) ($segundos * 1_000_000)));
    }

    public function abrir(): int
    {
        return $this->conReintentos(fn () => $this->pedir('POST', self::RUTA))['id'];
    }

    public function hashes(): array
    {
        return $this->conReintentos(fn () => $this->pedir('GET', self::RUTA . '/hashes'));
    }

    public function subir(int $importacion, string $codigo, array $medios): array
    {
        $campos = [];
        foreach ($medios as $i => $medio) {
            $campos["medios[{$i}][tipo]"] = $medio['tipo'];
            $campos["medios[{$i}][hash]"] = $medio['hash'];
            foreach ($medio['archivos'] as $campo => $ruta) {
                $tipo = str_ends_with($ruta, '.mp4') ? 'video/mp4' : 'image/webp';
                $campos["medios[{$i}][{$campo}]"] = new CURLFile($ruta, $tipo, basename($ruta));
            }
        }

        return $this->pedir('POST', self::RUTA . "/{$importacion}/creaciones/" . rawurlencode($codigo), $campos);
    }

    public function cerrar(int $importacion): array
    {
        return $this->conReintentos(fn () => $this->pedir('POST', self::RUTA . "/{$importacion}/cerrar"));
    }

    /** @throws ErrorDeApi el último error, si ningún intento salió bien o el error no es pasajero */
    private function conReintentos(callable $pedido): array
    {
        $espera = self::ESPERA;
        for ($intento = 1; ; $intento++) {
            try {
                return $pedido();
            } catch (ErrorDeApi $e) {
                if (!$e->esPasajero() || $intento === self::INTENTOS) {
                    throw $e;
                }
            }
            ($this->esperar)($espera);
            $espera *= 2;
        }
    }

    /** @throws ErrorDeApi */
    private function pedir(string $metodo, string $ruta, ?array $campos = null): array
    {
        $curl = curl_init($this->url . $ruta);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [RequireTakeoutToken::ENCABEZADO . ": {$this->token}", 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 20,
            // Subir los archivos de una Creación puede tardar con una conexión lenta
            CURLOPT_TIMEOUT => 600,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $campos ?? []);
        }
        $cuerpo = curl_exec($curl);
        $estado = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        if ($cuerpo === false) {
            throw new ErrorDeApi("No se pudo conectar con {$this->url}: {$error}");
        }

        $datos = json_decode((string) $cuerpo, true);
        if ($estado >= 400 || !is_array($datos)) {
            $mensaje = is_array($datos) && is_string($datos['error'] ?? null) ? $datos['error'] : mb_substr(trim(strip_tags((string) $cuerpo)), 0, 200);
            throw new ErrorDeApi("{$metodo} {$ruta} respondió {$estado}: {$mensaje}", $estado ?: null);
        }

        return $datos;
    }
}
