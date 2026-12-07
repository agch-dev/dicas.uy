<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Redirect;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RequireAdmin implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (empty($_SESSION['admin'])) {
            return Redirect::to($request, '/admin/login');
        }

        return $handler->handle($request);
    }
}
