<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Mensajes;
use App\Categorias;
use App\Http\Redirect;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

/**
 * La intro de una Categoría o Subcategoría, que se elige en «Contenido del sitio» → Catálogo. Es la misma que edita la
 * página de la Categoría (ver docs/adr/0001-intro-de-categorias-en-la-base.md): se guarda sola, sin el resto del
 * contenido, y vuelve a la lista de intros.
 */
final class IntrosController
{
    public function __construct(private Twig $view, private Categorias $categorias)
    {
    }

    public function editar(Request $request, Response $response, array $args): Response
    {
        $lugar = $this->lugar($request, $args);

        return $this->view->render($response, 'admin/intro.twig', ['lugar' => $lugar]);
    }

    public function guardar(Request $request, Response $response, array $args): Response
    {
        $lugar = $this->lugar($request, $args);
        $intro = (string) (((array) $request->getParsedBody())['intro'] ?? '');

        $this->categorias->cambiarIntro((int) $lugar['categoria']['id'], self::subcategoria($args), $intro);

        $nombre = ($lugar['subcategoria'] ?? $lugar['categoria'])['nombre'];
        Mensajes::exito(trim($intro) === '' ? "«{$nombre}» quedó sin intro." : "Se guardó la intro de «{$nombre}».");

        return Redirect::to($request, '/admin/contenido#intros');
    }

    /** @throws HttpNotFoundException si no existe o la Subcategoría no es de esa Categoría */
    private function lugar(Request $request, array $args): array
    {
        return $this->categorias->lugar((int) $args['categoria'], self::subcategoria($args))
            ?? throw new HttpNotFoundException($request);
    }

    private static function subcategoria(array $args): ?int
    {
        return isset($args['subcategoria']) ? (int) $args['subcategoria'] : null;
    }
}
