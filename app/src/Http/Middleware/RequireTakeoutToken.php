<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Settings;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * La API que llama el script local del Takeout: `Authorization: Bearer <takeoutToken>` de config.php, sin sesión
 * ni CSRF. Sin token en la configuración, la API queda cerrada.
 */
final class RequireTakeoutToken implements MiddlewareInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $this->settings->takeoutToken;
        if (
            $token !== ''
            && preg_match('/^Bearer\s+(\S+)$/', $request->getHeaderLine('Authorization'), $enviado)
            && hash_equals($token, $enviado[1])
        ) {
            return $handler->handle($request);
        }

        $response = new Response(401);
        $response->getBody()->write(json_encode(['error' => 'Falta el token o no es válido.'], JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json')->withHeader('WWW-Authenticate', 'Bearer');
    }
}
