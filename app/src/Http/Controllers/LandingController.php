<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\SesionAdmin;
use App\Landing\Contenido;
use App\Landing\DatosEstructurados;
use App\Landing\Feria;
use App\Landing\Menu;
use App\Landing\SinContenido;
use App\Landing\TextosDelSitio;
use App\Landing\Validacion;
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
            return $this->view->render($response->withStatus(503)->withHeader('Retry-After', '3600'), 'landing/en-preparacion.twig', [
                'titulo' => TextosDelSitio::POR_DEFECTO['sitio']['titulo'],
                'pie' => $this->contenido->pie(),
            ]);
        }
        $feria = new Feria($documento['feria'], $this->sitio);
        $modo = $this->modo($request, $documento['modo']);
        $ahora = new \DateTimeImmutable();
        // Sin Feria, la Feria puede no estar completa: la vista previa con Feria se ve sin ella, con un aviso.
        // Solo en la vista previa: con el modo guardado, auto o feria, la Feria siempre está completa.
        $hayFeria = $feria->hayFeria($modo, $ahora);
        $feriaIncompleta = $hayFeria && $modo !== $documento['modo'] && !Validacion::feriaCompleta($documento);
        $conFeria = $hayFeria && !$feriaIncompleta;

        return $this->view->render($response, 'landing/index.twig', [
            'contenido' => $documento,
            'pie' => $documento['pie'],
            'con_feria' => $conFeria,
            'feria_incompleta' => $feriaIncompleta,
            'og_image' => DatosEstructurados::imagenJpg($this->sitio, $conFeria ? $feria->folleto() : $documento['sitio']['foto_compartir']),
            'json_ld' => DatosEstructurados::json($this->sitio, $documento, $conFeria ? $feria : null),
            'feria' => $feria,
            'portada' => $conFeria ? $documento['portada_feria'] : $documento['portada_sin_feria'],
        ] + Menu::variables($documento, $conFeria ? $feria->menu() : null));
    }

    /** El modo del contenido o, si el admin pidió la vista previa de una versión, ese */
    private function modo(Request $request, string $modo): string
    {
        $pedido = $request->getQueryParams()['modo'] ?? null;
        $vistaPrevia = is_string($pedido) ? self::VISTA_PREVIA[$pedido] ?? null : null;

        return $vistaPrevia !== null && $this->sesionAdmin->activa($request) ? $vistaPrevia : $modo;
    }
}
