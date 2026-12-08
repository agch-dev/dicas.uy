<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Admin\Mensajes;
use App\Admin\Navegacion;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Routing\RouteContext;
use Slim\Views\Twig;
use Twig\Environment;
use Twig\TwigFunction;

/** Lo que necesita layouts/admin.twig y no tienen las páginas públicas: `navegacion` y `mensajes()`. */
final class MarcoAdmin implements MiddlewareInterface
{
    public function __construct(private Twig $view, private Navegacion $navegacion)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ruta = RouteContext::fromRequest($request);
        self::preparar(
            $this->view->getEnvironment(),
            $this->navegacion->enRuta($ruta->getRouteParser(), $ruta->getRoute()?->getName()),
        );

        return $handler->handle($request);
    }

    public static function preparar(Environment $twig, Navegacion $navegacion): void
    {
        $twig->addGlobal('navegacion', $navegacion);
        $twig->addFunction(new TwigFunction('mensajes', Mensajes::sacar(...)));
    }
}
