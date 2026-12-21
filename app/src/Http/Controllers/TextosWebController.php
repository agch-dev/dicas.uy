<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Landing\DocumentoInvalido;
use App\Landing\TextosWeb;
use App\Settings;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpForbiddenException;

/**
 * La carga inicial de los textos web (app/seeds/textos_web.php) en el hosting, que no tiene consola: se llama una vez
 * con curl y el token de las migraciones. Solo completa lo vacío, así que llamarla de nuevo no cambia nada.
 */
final class TextosWebController
{
    public function __construct(private TextosWeb $textosWeb, private Settings $settings)
    {
    }

    public function cargar(Request $request, Response $response): Response
    {
        $token = $request->getHeaderLine('X-Migrate-Token');
        if ($this->settings->migrateToken === '' || !hash_equals($this->settings->migrateToken, $token)) {
            throw new HttpForbiddenException($request);
        }

        try {
            $respuesta = $this->textosWeb->cargar(require dirname(__DIR__, 3) . '/seeds/textos_web.php');
        } catch (DocumentoInvalido $e) {
            // Las intros ya quedaron cargadas; el documento no se tocó
            $respuesta = ['error' => 'El contenido de la landing guardado no es válido', 'errores' => $e->errores];
            $response = $response->withStatus(422);
        }

        $response->getBody()->write(json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
