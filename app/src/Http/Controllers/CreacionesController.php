<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Importacion\VistaPrevia;
use Closure;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

/**
 * Creaciones del admin. Por ahora solo la entrada a la Importación («Importar…» y, en el celular, la hoja del «⋯» con
 * las Importaciones anteriores) y el aviso de la pendiente; el listado llega con #34.
 */
final class CreacionesController
{
    /** @param Closure(): list<array> $anteriores las Importaciones anteriores, como Motor::anteriores */
    public function __construct(private Twig $view, private Closure $anteriores)
    {
    }

    public function listado(Request $request, Response $response): Response
    {
        $aplicadas = array_values(array_filter(($this->anteriores)(), fn (array $importacion) => $importacion['estado'] === 'aplicada'));

        return $this->view->render($response, 'admin/creaciones.twig', [
            'importaciones_aplicadas' => [
                'cantidad' => count($aplicadas),
                'ultima' => $aplicadas !== [] ? VistaPrevia::fechaCorta($aplicadas[0]['created_at']) : null,
            ],
        ]);
    }
}
