<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\SesionAdmin;
use App\Landing\Contenido;
use App\Landing\DatosEstructurados;
use App\Landing\Feria;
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
        $documento = $this->contenido->documento();
        $feria = new Feria($documento['feria'], $this->sitio);
        $conFeria = $feria->hayFeria($this->modo($request, $documento['modo']), new \DateTimeImmutable());

        return $this->view->render($response, 'landing/index.twig', [
            'c' => $documento,
            'con_feria' => $conFeria,
            'menu_feria' => $conFeria ? $feria->menu() : null,
            'og_image' => DatosEstructurados::imagenJpg($this->sitio, $conFeria ? $documento['feria']['folleto'] : $documento['sitio']['foto_compartir']),
            'json_ld' => DatosEstructurados::json($documento, $this->sitio, $conFeria),
            'feria' => $feria,
            'portada' => $conFeria ? $this->portadaConFeria($documento['portada_feria'], $feria) : $documento['portada_sin_feria'],
        ]);
    }

    /** La etiqueta y los dos datos de la Portada con Feria salen de los días y la dirección de la Feria */
    private function portadaConFeria(array $portada, Feria $feria): array
    {
        return [
            ...$portada,
            'etiqueta' => $feria->etiquetaPortada(),
            'datos' => [
                ['icono' => 'calendar', ...$feria->datoFechas()],
                ['icono' => 'map-pin', ...$feria->datoDireccion()],
            ],
        ];
    }

    /** El modo del contenido o, si el admin pidió la vista previa de una versión, ese */
    private function modo(Request $request, string $modo): string
    {
        $pedido = $request->getQueryParams()['modo'] ?? null;
        $vistaPrevia = is_string($pedido) ? self::VISTA_PREVIA[$pedido] ?? null : null;

        return $vistaPrevia !== null && $this->sesionAdmin->activa($request) ? $vistaPrevia : $modo;
    }
}
