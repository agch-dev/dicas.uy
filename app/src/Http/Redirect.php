<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;
use Slim\Routing\RouteContext;

final class Redirect
{
    /** Redirige a una ruta de la app, respetando la subcarpeta donde esté instalada. */
    public static function to(ServerRequestInterface $request, string $path): ResponseInterface
    {
        $basePath = RouteContext::fromRequest($request)->getBasePath();

        return (new Response(302))->withHeader('Location', $basePath . $path);
    }
}
