<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Catalogo;
use App\Landing\Contenido;
use App\Landing\Feria;
use App\Landing\SinContenido;
use App\Landing\TextosDelCatalogo;
use App\Sitio;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

final class CatalogoController
{
    public function __construct(private Twig $view, private Catalogo $catalogo, private Contenido $contenido, private Sitio $sitio)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'catalogo/index.twig', [
            'categorias' => $this->catalogo->categorias(),
        ] + $this->textos() + $this->menu());
    }

    /** La lista de una Categoría o, con `subcategoria`, de una de sus Subcategorías (solo las que se ven en los chips). */
    public function categoria(Request $request, Response $response, array $args): Response
    {
        $categoria = $this->catalogo->categoria($args['categoria']) ?? throw new HttpNotFoundException($request);
        $subcategoria = null;
        if (isset($args['subcategoria'])) {
            $subcategorias = array_column($categoria['subcategorias'], null, 'slug');
            $subcategoria = $subcategorias[$args['subcategoria']] ?? throw new HttpNotFoundException($request);
        }

        return $this->view->render($response, 'catalogo/categoria.twig', [
            'categorias' => $this->catalogo->categorias(),
            'categoria' => $categoria,
            'subcategoria' => $subcategoria,
            'creaciones' => $this->catalogo->creaciones($categoria['slug'], $subcategoria['slug'] ?? null),
        ] + $this->menu());
    }

    /** El detalle de una Creación Publicada (una Oculta da 404). */
    public function creacion(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->catalogo->porSlug($args['slug']);
        if ($creacion === null || $creacion['estado'] !== 'publicada') {
            throw new HttpNotFoundException($request);
        }

        $textos = $this->textos();
        $link = $this->sitio->urlDeCreacion($request, $creacion['slug']);

        return $this->view->render($response, 'catalogo/creacion.twig', [
            'creacion' => $creacion,
            'parecidas' => $this->catalogo->parecidas($creacion),
            'whatsapp' => $this->sitio->whatsappUrl(TextosDelCatalogo::mensaje($textos['textos'], $creacion, $link)),
        ] + $textos + $this->menu());
    }

    /** El link a la Feria del menú («Feria 2026»), como en la landing: solo si hoy hay Feria */
    private function menu(): array
    {
        try {
            $documento = $this->contenido->documento();
        } catch (SinContenido) {
            return ['menu_feria' => null];
        }
        $feria = new Feria($documento['feria'], $this->sitio);

        return ['menu_feria' => $feria->hayFeria($documento['modo'], new \DateTimeImmutable()) ? $feria->menu() : null];
    }

    /**
     * Los textos del Catálogo (`textos`) y si están `textos_completos`: sin «Sobre nuestras creaciones»
     * y «Cómo comprar» no se muestran ni el bloque del pie ni los links del detalle.
     */
    private function textos(): array
    {
        $textos = $this->contenido->textosDelCatalogo();

        return ['textos' => $textos, 'textos_completos' => TextosDelCatalogo::completos($textos)];
    }
}
