<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Landing\Calendario;
use App\Landing\Contenido;
use App\Landing\SinContenido;
use App\Sitio;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;

final class FeriaController
{
    public function __construct(private Contenido $contenido, private Sitio $sitio)
    {
    }

    /**
     * El .ics del botón «Agendar»: sale aunque la Feria ya haya pasado o la landing esté sin Feria.
     * Sin contenido todavía no hay Feria: 404. Tampoco sin días (con el modo `sin feria` pueden no estar).
     */
    public function calendario(Request $request, Response $response): Response
    {
        try {
            $feria = $this->contenido->documento()['feria'];
        } catch (SinContenido) {
            throw new HttpNotFoundException($request);
        }
        if ($feria['dias'] === []) {
            throw new HttpNotFoundException($request);
        }
        $calendario = new Calendario($feria, $this->sitio);
        $response->getBody()->write($calendario->ics(new \DateTimeImmutable()));

        return $response
            ->withHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->withHeader('Content-Disposition', "attachment; filename=\"{$calendario->nombreArchivo()}\"");
    }
}
