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
 * La API que llama el script local del Takeout: `X-Takeout-Token: <takeoutToken>` de config.php, sin sesión ni CSRF.
 * Sin token en la configuración, la API queda cerrada. No usa `Authorization` porque el hosting no se lo pasa a PHP.
 */
final class RequireTakeoutToken implements MiddlewareInterface
{
    public const ENCABEZADO = 'X-Takeout-Token';

    public function __construct(private Settings $settings)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $this->settings->takeoutToken;
        if ($token !== '' && hash_equals($token, $request->getHeaderLine(self::ENCABEZADO))) {
            return $handler->handle($request);
        }

        $response = new Response(401);
        $response->getBody()->write(json_encode(['error' => 'Falta el token o no es válido.'], JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
