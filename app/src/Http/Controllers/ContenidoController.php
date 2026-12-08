<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Mensajes;
use App\Http\Redirect;
use App\Images\ImageStore;
use App\Landing\Contenido;
use App\Landing\DocumentoInvalido;
use App\Landing\Feria;
use App\Landing\Formulario;
use App\Landing\Validacion;
use App\Sitio;
use Closure;
use Intervention\Image\Exceptions\DecoderException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Views\Twig;

/**
 * «Contenido del sitio»: el formulario del documento de contenido de la landing. Guardar es publicar
 * (Contenido::guardar valida, guarda en la base y reescribe el snapshot).
 */
final class ContenidoController
{
    // El folleto y la foto para compartir son og:image, que no siempre acepta WebP
    private const CON_JPG = ['sitio.foto_compartir', 'feria.folleto'];

    /**
     * @param ImageStore $imagenes la de public/uploads/landing
     * @param Closure(): list<array{nombre: string, slug: string, imagen: ?string}> $categorias las del Catálogo
     */
    public function __construct(
        private Twig $view,
        private Contenido $contenido,
        private ImageStore $imagenes,
        private Sitio $sitio,
        private Closure $categorias,
    ) {
    }

    public function editar(Request $request, Response $response): Response
    {
        return $this->formulario($response, $this->contenido->documento());
    }

    public function guardar(Request $request, Response $response): Response
    {
        $anterior = $this->contenido->documento();
        $documento = Formulario::documento((array) $request->getParsedBody());
        $subidas = $request->getUploadedFiles()['archivo'] ?? [];

        // Cada imagen es la que se sube ahora o la que ya estaba guardada; un nombre que no existe no se acepta
        $erroresDeSubida = [];
        foreach (Formulario::imagenes($documento) as $ruta => $nombre) {
            $subida = $subidas[$ruta] ?? null;
            if ($subida instanceof UploadedFileInterface && $subida->getError() !== UPLOAD_ERR_NO_FILE) {
                $nuevo = $this->subir($subida, in_array($ruta, self::CON_JPG, true));
                if ($nuevo === null) {
                    $erroresDeSubida[$ruta] = $subida->getError() === UPLOAD_ERR_OK ? 'No es una imagen.' : 'No se pudo subir la imagen. Probá con una más liviana.';
                    continue;
                }
                $documento = Formulario::conValor($documento, $ruta, $nuevo);
            } elseif (!$this->imagenes->exists($nombre)) {
                $documento = Formulario::conValor($documento, $ruta, '');
            }
        }

        try {
            if ($erroresDeSubida) {
                throw new DocumentoInvalido($erroresDeSubida + Validacion::errores($documento));
            }
            $this->contenido->guardar($documento);
        } catch (DocumentoInvalido $e) {
            return $this->formulario($response->withStatus(422), $documento, $e->errores, 'No se publicó: revisá los campos marcados.');
        }

        // Las imágenes reemplazadas ya no las usa nadie (una misma imagen puede estar en más de un lugar)
        foreach (array_diff(Formulario::imagenes($anterior), Formulario::imagenes($documento)) as $vieja) {
            $this->imagenes->delete($vieja);
        }

        Mensajes::exito('Se publicó el contenido del sitio.');

        return Redirect::to($request, '/admin/contenido');
    }

    /** @param array<string, string> $errores los de Validacion::errores */
    private function formulario(Response $response, array $documento, array $errores = [], ?string $error = null): Response
    {
        $imagenesDeCategorias = [];
        foreach (($this->categorias)() as $categoria) {
            $imagenesDeCategorias[mb_strtolower($categoria['nombre'])] = $categoria['imagen'];
        }

        return $this->view->render($response, 'admin/contenido.twig', [
            'documento' => $documento,
            'errores' => $errores,
            'iconos' => Validacion::ICONOS,
            'derivado' => $this->derivado($documento),
            'imagenes_de_categorias' => $imagenesDeCategorias,
        ] + ($error !== null ? ['error' => $error] : []));
    }

    /** Lo que se arma solo a partir de los días y el modo, o null si los días tienen errores */
    private function derivado(array $documento): ?array
    {
        foreach (array_keys(Validacion::errores($documento)) as $ruta) {
            if ($ruta === 'modo' || str_starts_with($ruta, 'feria.dias')) {
                return null;
            }
        }

        $feria = new Feria($documento['feria'], $this->sitio);

        return [
            'fechas' => $feria->fechasEnTexto(),
            'menu' => $feria->menu(),
            'hoy' => Formulario::hoySeVe($documento, $this->sitio, new \DateTimeImmutable()),
        ];
    }

    private function subir(UploadedFileInterface $subida, bool $conJpg): ?string
    {
        if ($subida->getError() !== UPLOAD_ERR_OK) {
            return null;
        }

        try {
            return $this->imagenes->storeLarge((string) $subida->getStream(), withJpg: $conJpg);
        } catch (DecoderException) {
            return null;
        }
    }
}
