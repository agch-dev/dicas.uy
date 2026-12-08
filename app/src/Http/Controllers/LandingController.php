<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\SesionAdmin;
use App\Landing\Contenido;
use App\Landing\DatosEstructurados;
use App\Landing\Feria;
use App\Landing\SinContenido;
use App\Sitio;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

final class LandingController
{
    /** Vista previa del admin: /?modo=feria y /?modo=sin-feria */
    private const VISTA_PREVIA = ['feria' => 'feria', 'sin-feria' => 'sin feria'];

    public function __construct(private Twig $view, private Contenido $contenido, private Sitio $sitio, private SesionAdmin $sesionAdmin)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        try {
            $documento = $this->contenido->documento();
        } catch (SinContenido) {
            // Todavía no se cargó el contenido desde el admin
            return $this->view->render($response->withStatus(503)->withHeader('Retry-After', '3600'), 'landing/en-preparacion.twig');
        }
        $feria = new Feria($documento['feria'], $this->sitio);
        $modo = $this->modo($request, $documento['modo']);
        $ahora = new \DateTimeImmutable();
        $conFeria = $feria->hayFeria($modo, $ahora);

        return $this->view->render($response, 'landing/index.twig', [
            'contenido' => $documento,
            'con_feria' => $conFeria,
            'menu_feria' => $feria->menuHoy($modo, $ahora),
            'og_image' => DatosEstructurados::imagenJpg($this->sitio, $conFeria ? $feria->folleto() : $documento['sitio']['foto_compartir']),
            'json_ld' => DatosEstructurados::json($this->sitio, $documento, $conFeria ? $feria : null),
            'feria' => $feria,
            'portada' => $conFeria ? $documento['portada_feria'] : $documento['portada_sin_feria'],
        ]);
    }

    /** El modo del contenido o, si el admin pidió la vista previa de una versión, ese */
    private function modo(Request $request, string $modo): string
    {
        $pedido = $request->getQueryParams()['modo'] ?? null;
        $vistaPrevia = is_string($pedido) ? self::VISTA_PREVIA[$pedido] ?? null : null;

        return $vistaPrevia !== null && $this->sesionAdmin->activa($request) ? $vistaPrevia : $modo;
    }
}
