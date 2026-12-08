<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Landing\Calendario;
use App\Landing\Contenido;
use App\Sitio;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class FeriaController
{
    public function __construct(private Contenido $contenido, private Sitio $sitio)
    {
    }

    /** El .ics del botón «Agendar»: sale aunque la Feria ya haya pasado o la landing esté sin Feria */
    public function calendario(Request $request, Response $response): Response
    {
        $calendario = new Calendario($this->contenido->documento()['feria'], $this->sitio);
        $response->getBody()->write($calendario->ics(new \DateTimeImmutable()));

        return $response
            ->withHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->withHeader('Content-Disposition', "attachment; filename=\"{$calendario->nombreArchivo()}\"");
    }
}
