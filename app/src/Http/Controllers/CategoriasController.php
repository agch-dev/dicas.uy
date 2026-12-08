<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Mensajes;
use App\CategoriaInvalida;
use App\Categorias;
use App\Http\Redirect;
use App\Images\ImageStore;
use App\Images\ImagenDemasiadoGrande;
use App\Landing\Contenido;
use Intervention\Image\Exceptions\DecoderException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

/**
 * Categorías del admin: el listado (con su orden), y la página de cada Categoría con sus Subcategorías
 * y su imagen 5:2. Después de guardar se regenera el snapshot de la landing, que muestra sus nombres.
 */
final class CategoriasController
{
    /** Con menos de esto de ancho se avisa, pero se guarda igual */
    private const ANCHO_RECOMENDADO = 1600;

    /** Las imágenes subidas en un intento que volvió con errores: las únicas que se aceptan después como `imagen_nueva` */
    private const SUBIDAS = 'categorias_subidas';

    private const SIN_SITIO = 'pero no se pudo actualizar el sitio: avisá si sigue mostrando lo anterior.';

    /** @param ImageStore $imagenes la de public/uploads/categorias */
    public function __construct(
        private Twig $view,
        private Categorias $categorias,
        private ImageStore $imagenes,
        private Contenido $contenido,
    ) {
    }

    public function listado(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/categorias.twig', [
            'categorias' => $this->categorias->todas(),
        ]);
    }

    /** El orden nuevo, que manda el listado al soltar una fila: `orden[]` con todos los ids. Sin redirección. */
    public function ordenar(Request $request, Response $response): Response
    {
        try {
            $this->categorias->ordenar((array) (((array) $request->getParsedBody())['orden'] ?? []));
        } catch (CategoriaInvalida) {
            return $response->withStatus(422);
        }
        if (!$this->regenerar()) {
            $response->getBody()->write('Se guardó el orden, ' . self::SIN_SITIO);

            return $response->withStatus(202)->withHeader('Content-Type', 'text/plain; charset=utf-8');
        }

        return $response->withStatus(204);
    }

    public function nueva(Request $request, Response $response): Response
    {
        return $this->formulario($response, null, ['nombre' => '', 'intro' => '', 'slug' => null, 'imagen' => null, 'cantidad' => 0], []);
    }

    public function editar(Request $request, Response $response, array $args): Response
    {
        $categoria = $this->categorias->una((int) $args['id']) ?? throw new HttpNotFoundException($request);

        return $this->formulario($response, $categoria, $categoria, $categoria['subcategorias']);
    }

    /** Crea (sin `id`) o guarda la Categoría con sus Subcategorías y su imagen, todo con el botón Guardar */
    public function guardar(Request $request, Response $response, array $args): Response
    {
        $id = isset($args['id']) ? (int) $args['id'] : null;
        $categoria = $id !== null ? $this->categorias->una($id) ?? throw new HttpNotFoundException($request) : null;

        $post = (array) $request->getParsedBody();
        $datos = ['nombre' => (string) ($post['nombre'] ?? ''), 'intro' => (string) ($post['intro'] ?? '')];
        $subcategorias = array_values(array_map(fn ($sub) => [
            'id' => ctype_digit((string) ($sub['id'] ?? '')) ? (int) $sub['id'] : null,
            'nombre' => (string) ($sub['nombre'] ?? ''),
            'intro' => (string) ($sub['intro'] ?? ''),
            'visible' => ($sub['visible'] ?? '0') === '1',
            'borrar' => ($sub['borrar'] ?? '') === '1',
        ], array_filter((array) ($post['subcategorias'] ?? []), 'is_array')));

        // La imagen es la que se sube ahora o la que se subió en un intento que volvió con errores (y que nadie usa:
        // se anota en la sesión). Cualquier otro nombre, por ejemplo la imagen de otra Categoría, no se acepta.
        $subida = $request->getUploadedFiles()['imagen'] ?? null;
        $subidaAhora = $subida instanceof UploadedFileInterface && $subida->getError() !== UPLOAD_ERR_NO_FILE;
        $nueva = null;
        $aviso = null;
        $errores = [];
        if ($subidaAhora) {
            try {
                [$nueva, $aviso] = $this->subir($subida, is_array($post['recorte'] ?? null) ? $post['recorte'] : null);
            } catch (SubidaFallida $e) {
                $errores['imagen'] = $e->getMessage();
            }
        } elseif (in_array($post['imagen_nueva'] ?? null, $_SESSION[self::SUBIDAS] ?? [], true) && $this->imagenes->exists($post['imagen_nueva'])) {
            $nueva = $post['imagen_nueva'];
        }
        if ($nueva !== null) {
            $datos['imagen'] = $nueva;
        } elseif (($post['quitar_imagen'] ?? '') === '1') {
            $datos['imagen'] = null;
        }

        // Datos, Subcategorías e imagen se guardan juntos, en una transacción
        try {
            if ($errores) {
                throw new CategoriaInvalida($errores + $this->categorias->errores($id, $datos, $subcategorias));
            }
            $anterior = null;
            if ($id === null) {
                $id = $this->categorias->crear($datos, $subcategorias);
            } else {
                $anterior = $this->categorias->guardar($id, $datos, $subcategorias);
            }
        } catch (CategoriaInvalida $e) {
            if ($nueva !== null) {
                $_SESSION[self::SUBIDAS] = array_values(array_unique([...$_SESSION[self::SUBIDAS] ?? [], $nueva]));
            }
            // La imagen recién subida vuelve en el formulario para no tener que elegirla de nuevo
            // (si no se vuelve a guardar, queda en uploads/categorias sin que nada la use, como en Contenido del sitio)
            $mostrada = ($categoria ?? ['slug' => null, 'cantidad' => 0]) + ['imagen_nueva' => $nueva];

            return $this->formulario(
                $response->withStatus(422),
                $categoria,
                ['nombre' => $datos['nombre'], 'intro' => $datos['intro']] + $mostrada,
                $this->conSusCreaciones($subcategorias, $categoria['subcategorias'] ?? []),
                $e->errores,
                'No se guardó: revisá los campos marcados.',
            );
        } catch (\Throwable $e) {
            if ($nueva !== null && $subidaAhora) {
                $this->imagenes->delete($nueva);
            }
            throw $e;
        }

        $_SESSION[self::SUBIDAS] = array_values(array_diff($_SESSION[self::SUBIDAS] ?? [], [$nueva]));
        if ($anterior !== null) {
            $this->imagenes->delete($anterior);
        }

        $guardada = 'Se guardó «' . trim($datos['nombre']) . '»';
        if ($this->regenerar()) {
            Mensajes::exito("{$guardada}." . ($aviso !== null ? " {$aviso}" : ''));
        } else {
            Mensajes::error("{$guardada}, " . self::SIN_SITIO);
        }

        return Redirect::to($request, "/admin/categorias/{$id}");
    }

    /**
     * Regenera el snapshot de la landing, que muestra los nombres de las Categorías. Lo que ya se guardó en la base
     * queda guardado aunque esto falle: se anota el error y el que llama lo avisa.
     */
    private function regenerar(): bool
    {
        try {
            $this->contenido->regenerar();

            return true;
        } catch (\Throwable $e) {
            error_log('No se pudo regenerar el snapshot de la landing después de guardar Categorías: ' . $e);

            return false;
        }
    }

    /**
     * @param ?array $categoria la guardada (null si es nueva)
     * @param array $valores lo que muestran los campos: nombre, intro, slug, imagen, cantidad e imagen_nueva
     * @param array $errores los de Categorias::errores, más `imagen`
     */
    private function formulario(Response $response, ?array $categoria, array $valores, array $subcategorias, array $errores = [], ?string $error = null): Response
    {
        return $this->view->render($response, 'admin/categoria.twig', [
            'categoria' => $categoria,
            'valores' => $valores,
            'subcategorias' => $subcategorias,
            'errores' => $errores,
            'ancho_recomendado' => self::ANCHO_RECOMENDADO,
        ] + ($error !== null ? ['error' => $error] : []));
    }

    /** Las Subcategorías que volvieron con errores, con lo que no viene en el formulario (slug y Creaciones) */
    private function conSusCreaciones(array $subcategorias, array $guardadas): array
    {
        $guardadas = array_column($guardadas, null, 'id');

        return array_map(fn (array $sub) => $sub + ($guardadas[$sub['id']] ?? ['creaciones' => 0, 'slug' => null]), $subcategorias);
    }

    /**
     * @return array{string, ?string} el nombre de la imagen guardada y, si es angosta, el aviso
     * @throws SubidaFallida con el mensaje para mostrar junto al campo
     */
    private function subir(UploadedFileInterface $subida, ?array $recorte): array
    {
        if ($subida->getError() !== UPLOAD_ERR_OK) {
            throw new SubidaFallida('No se pudo subir la imagen. Probá con una más liviana.');
        }

        $original = (string) $subida->getStream();
        try {
            $nombre = $this->imagenes->storeRecorte($original, $recorte, Categorias::PROPORCION_IMAGEN);
        } catch (ImagenDemasiadoGrande) {
            throw new SubidaFallida('La imagen es demasiado grande (más de ' . ImageStore::MAX_PIXELS / 1_000_000 . ' megapíxeles).');
        } catch (DecoderException) {
            throw new SubidaFallida('No es una imagen.');
        } catch (\Exception) {
            throw new SubidaFallida('No se pudo procesar la imagen.');
        }

        $ancho = @getimagesizefromstring($original)[0] ?? null;
        $aviso = $ancho !== null && $ancho < self::ANCHO_RECOMENDADO
            ? "La imagen tiene {$ancho} px de ancho: se va a ver mejor con " . self::ANCHO_RECOMENDADO . ' o más.'
            : null;

        return [$nombre, $aviso];
    }
}
