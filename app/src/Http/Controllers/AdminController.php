<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Redirect;
use App\Images\ImageStore;
use App\Products\ProductRepository;
use DomainException;
use Intervention\Image\Exceptions\DecoderException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Views\Twig;

final class AdminController
{
    public function __construct(
        private ProductRepository $products,
        private ImageStore $images,
        private Twig $view,
    ) {
    }

    public function index(Request $request, Response $response): Response
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return $this->view->render($response, 'admin/index.twig', [
            'products' => $this->products->all(),
            'flash' => $flash,
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $photos = array_filter(
            $request->getUploadedFiles()['photos'] ?? [],
            fn (UploadedFileInterface $photo) => $photo->getError() !== UPLOAD_ERR_NO_FILE,
        );

        $saved = [];
        try {
            $name = trim($data['name'] ?? '');
            if ($name === '') {
                throw new DomainException('El producto necesita un nombre.');
            }
            $price = $this->parsePrice($data['price'] ?? '');

            foreach ($photos as $photo) {
                $saved[] = $this->storePhoto($photo);
            }

            $this->products->create($name, trim($data['description'] ?? '') ?: null, $price, $saved);
        } catch (DomainException $e) {
            array_walk($saved, fn (string $image) => $this->images->delete($image));

            return $this->back($request, 'error', $e->getMessage());
        }

        return $this->back($request, 'ok', "Se guardó «{$name}».");
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        foreach ($this->products->delete((int) $args['id']) as $image) {
            $this->images->delete($image);
        }

        return $this->back($request, 'ok', 'Producto borrado.');
    }

    private function storePhoto(UploadedFileInterface $photo): string
    {
        $fileName = $photo->getClientFilename();

        if ($photo->getError() === UPLOAD_ERR_INI_SIZE) {
            throw new DomainException("La foto «{$fileName}» pesa demasiado.");
        }
        if ($photo->getError() !== UPLOAD_ERR_OK) {
            throw new DomainException("La foto «{$fileName}» no se pudo subir. Probá de nuevo.");
        }

        try {
            return $this->images->store($photo);
        } catch (DecoderException) {
            throw new DomainException("«{$fileName}» no parece ser una foto (se aceptan JPG, PNG, WebP, GIF).");
        }
    }

    /** Acepta "1500", "1.500", "1500,50" o "1.500,50". Vacío = sin precio. */
    private function parsePrice(string $input): ?string
    {
        $input = trim(str_replace(['$', ' '], '', $input));
        if ($input === '') {
            return null;
        }

        $normalized = str_replace(['.', ','], ['', '.'], $input);
        if (!is_numeric($normalized) || (float) $normalized < 0) {
            throw new DomainException("El precio «{$input}» no es válido. Escribilo solo con números, por ejemplo 1500.");
        }

        return $normalized;
    }

    private function back(Request $request, string $type, string $message): Response
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];

        return Redirect::to($request, '/admin');
    }
}
