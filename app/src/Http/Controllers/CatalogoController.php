<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

final class CatalogoController
{
    public function __construct(private Twig $view)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'catalogo/index.twig');
    }
}
