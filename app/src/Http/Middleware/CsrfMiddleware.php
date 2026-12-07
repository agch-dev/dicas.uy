<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;
use Slim\Views\Twig;

/**
 * Todo formulario POST del admin tiene que traer el campo `_csrf` con el token de la sesión.
 * En los templates: <input type="hidden" name="_csrf" value="{{ csrf }}">
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(private Twig $view)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        $this->view->getEnvironment()->addGlobal('csrf', $_SESSION['csrf']);

        if ($request->getMethod() !== 'POST') {
            return $handler->handle($request);
        }

        $body = (array) $request->getParsedBody();
        $sent = $body['_csrf'] ?? '';
        if (is_string($sent) && hash_equals($_SESSION['csrf'], $sent)) {
            return $handler->handle($request);
        }

        // Si el formulario supera post_max_size, PHP lo descarta entero y llega vacío
        $message = $body === [] && (int) $request->getHeaderLine('Content-Length') > 0
            ? 'Las fotos pesan demasiado todas juntas. Volvé atrás y probá subir menos a la vez.'
            : 'La sesión expiró. Volvé atrás, recargá la página y probá de nuevo.';

        $response = new Response(400);
        $response->getBody()->write($message);

        return $response->withHeader('Content-Type', 'text/plain; charset=utf-8');
    }
}
