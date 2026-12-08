<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Redirect;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

/** Las secciones del admin mientras llegan sus pantallas, cada una con su ticket. */
final class AdminController
{
    public function __construct(private Twig $view)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return Redirect::to($request, '/admin/creaciones');
    }

    public function creaciones(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/creaciones.twig');
    }

    public function categorias(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/categorias.twig');
    }

    public function contenido(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/contenido.twig');
    }

    /** Muestrario de los componentes del marco, con datos de ejemplo. Con ?edicion, como pantalla de edición. */
    public function componentes(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/muestrario.twig', [
            'edicion' => array_key_exists('edicion', $request->getQueryParams()),
        ]);
    }
}
