<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Busqueda;
use App\Catalogo;
use App\Http\Redirect;
use App\Landing\Contenido;
use App\Landing\Feria;
use App\Landing\Menu;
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
            'textos' => $this->contenido->textosDelCatalogo(),
        ] + $this->menu());
    }

    /**
     * Una Categoría: sus Subcategorías o, si no tiene, sus Creaciones. Con `subcategoria`, las Creaciones de una
     * de sus Subcategorías (solo las que se ven en la Categoría).
     */
    public function categoria(Request $request, Response $response, array $args): Response
    {
        $categoria = $this->catalogo->categoria($args['categoria']) ?? throw new HttpNotFoundException($request);
        $subcategoria = null;
        if (isset($args['subcategoria'])) {
            $subcategorias = array_column($categoria['subcategorias'], null, 'slug');
            $subcategoria = $subcategorias[$args['subcategoria']] ?? throw new HttpNotFoundException($request);
        }

        $creaciones = $this->catalogo->creaciones($categoria['slug'], $subcategoria['slug'] ?? null);
        if ($subcategoria === null && $categoria['subcategorias'] !== []) {
            return $this->view->render($response, 'catalogo/subcategorias.twig', [
                'categoria' => $categoria,
                'cantidad' => count($creaciones),
            ] + $this->menu());
        }

        return $this->view->render($response, 'catalogo/categoria.twig', [
            'categoria' => $categoria,
            'subcategoria' => $subcategoria,
            'creaciones' => $creaciones,
        ] + $this->menu());
    }

    /** Los resultados de buscar `q` en el Catálogo. Sin nada que buscar, lleva al inicio del Catálogo. */
    public function buscar(Request $request, Response $response): Response
    {
        $busqueda = new Busqueda($request->getQueryParams()['q'] ?? '');
        if ($busqueda->texto === '') {
            return Redirect::to($request, '/catalogo');
        }

        $creaciones = $this->catalogo->buscar($busqueda);

        return $this->view->render($response, 'catalogo/buscar.twig', [
            'busqueda' => $busqueda->texto,
            'creaciones' => $creaciones,
            'lugares' => $this->catalogo->buscarLugares($busqueda),
            'categorias' => $creaciones === [] ? $this->catalogo->categorias() : [],
            'whatsapp' => $this->sitio->whatsappUrl("¡Hola! Busqué «{$busqueda->texto}» en el Catálogo de DICAS y no lo encontré. ¿Se podría hacer por encargo?"),
            'textos' => $this->contenido->textosDelCatalogo(),
        ] + $this->menu());
    }

    /** El detalle de una Creación Publicada (una Oculta da 404). */
    public function creacion(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->catalogo->porSlug($args['slug']);
        if ($creacion === null || $creacion['estado'] !== 'publicada') {
            throw new HttpNotFoundException($request);
        }

        $textos = $this->contenido->textosDelCatalogo();
        $link = $this->sitio->urlDeCreacion($request, $creacion['slug']);

        return $this->view->render($response, 'catalogo/creacion.twig', [
            'creacion' => $creacion,
            'parecidas' => $this->catalogo->parecidas($creacion),
            'whatsapp' => $this->sitio->whatsappUrl(TextosDelCatalogo::mensaje($textos, $creacion, $link)),
            'textos' => $textos,
            'hay_preguntas' => $this->contenido->preguntas() !== [],
            'sobre' => $this->contenido->sobre(),
        ] + $this->menu());
    }

    /**
     * Lo del menú y el pie: los links a las secciones de la landing, como en la landing (sin contenido, ninguno de los
     * opcionales) y los textos del pie (sin contenido, los de por defecto).
     */
    private function menu(): array
    {
        try {
            $documento = $this->contenido->documento();
        } catch (SinContenido) {
            return ['pie' => $this->contenido->pie()];
        }
        $feria = new Feria($documento['feria'], $this->sitio);

        return Menu::variables($documento, $feria->menuHoy($documento['modo'], new \DateTimeImmutable())) + ['pie' => $documento['pie']];
    }
}
