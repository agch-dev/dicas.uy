<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use CURLFile;

/** La API de la Importación de fotos por HTTP, con curl y `Authorization: Bearer <token>`. */
final class ApiHttp implements Api
{
    private const RUTA = '/admin/api/importaciones/takeout';

    /** @param string $url la del sitio, sin `/` final (p. ej. https://dicas.uy o http://localhost:8080) */
    public function __construct(private string $url, private string $token)
    {
        $this->url = rtrim($url, '/');
    }

    public function abrir(): int
    {
        return $this->pedir('POST', self::RUTA)['id'];
    }

    public function hashes(): array
    {
        return $this->pedir('GET', self::RUTA . '/hashes');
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
        return $this->pedir('POST', self::RUTA . "/{$importacion}/cerrar");
    }

    /** @throws ErrorDeApi */
    private function pedir(string $metodo, string $ruta, ?array $campos = null): array
    {
        $curl = curl_init($this->url . $ruta);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$this->token}", 'Accept: application/json'],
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
            throw new ErrorDeApi("{$metodo} {$ruta} respondió {$estado}: {$mensaje}");
        }

        return $datos;
    }
}
