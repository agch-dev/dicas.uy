<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Products\ProductRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

final class GalleryController
{
    public function __construct(private ProductRepository $products, private Twig $view)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'gallery/index.twig', [
            'products' => $this->products->all(),
        ]);
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $product = $this->products->findBySlug($args['slug']);
        if ($product === null) {
            throw new HttpNotFoundException($request);
        }

        return $this->view->render($response, 'gallery/show.twig', ['product' => $product]);
    }
}
