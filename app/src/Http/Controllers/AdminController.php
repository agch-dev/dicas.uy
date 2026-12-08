<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Redirect;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Routing\RouteContext;
use Slim\Views\Twig;

final class AdminController
{
    public function __construct(private Twig $view)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return Redirect::to($request, '/admin/creaciones');
    }

    /** Una pantalla sin datos propios: la ruta 'admin.categorias' dibuja admin/categorias.twig. */
    public function pantalla(Request $request, Response $response): Response
    {
        $nombre = RouteContext::fromRequest($request)->getRoute()->getName();

        return $this->view->render($response, str_replace('.', '/', $nombre) . '.twig');
    }

    /** Ayuda de desarrollo: los componentes del marco con datos de ejemplo. Con ?edicion, como pantalla de edición. */
    public function muestrario(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/muestrario.twig', [
            'modo_edicion' => array_key_exists('edicion', $request->getQueryParams()),
        ]);
    }
}
