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
use App\Landing\SinContenido;
use App\Landing\TextosDelCatalogo;
use App\Landing\Validacion;
use App\Sitio;
use Closure;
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

    /** La Creación con la que se muestra la vista previa de las plantillas de WhatsApp */
    private const CREACION_DE_EJEMPLO = ['nombre' => 'Collar de flores', 'codigo' => 'ACC-010', 'slug' => 'collar-de-flores'];

    /** Sin contenido (el hosting no tiene SSH para la carga inicial), el primero se carga acá */
    private const SIN_CONTENIDO = 'Todavía no hay contenido cargado: completalo y guardá para publicar la landing.'
        . ' Las tarjetas de Creaciones eligen Categorías del Catálogo: si no hay ninguna, creala primero en Categorías.';

    private ?array $categoriasPorSlug = null;

    /**
     * @param ImageStore $imagenes la de public/uploads/landing
     * @param Closure(): list<array{nombre: string, slug: string, imagen: ?string}> $categorias las del Catálogo
     * @param Closure(): list<array> $intros todas las Categorías con todas sus Subcategorías, en el orden del admin
     *        (Categorias::todas): la subsección de intros del Catálogo elige una
     */
    public function __construct(
        private Twig $view,
        private Contenido $contenido,
        private ImageStore $imagenes,
        private Sitio $sitio,
        private Closure $categorias,
        private Closure $intros,
    ) {
    }

    public function editar(Request $request, Response $response): Response
    {
        $publicado = $this->publicado();

        return $this->formulario($request, $response, $publicado ?? Formulario::vacio(), aviso: $publicado === null ? self::SIN_CONTENIDO : null);
    }

    public function guardar(Request $request, Response $response): Response
    {
        $publicado = $this->publicado();
        $anterior = $publicado ?? Formulario::vacio();
        $documento = Formulario::documento((array) $request->getParsedBody());
        $subidas = $request->getUploadedFiles()['archivo'] ?? [];

        // Cada imagen es la que se sube ahora o la que ya estaba guardada; un nombre que no existe no se acepta
        $erroresDeSubida = [];
        $nuevas = [];
        try {
            foreach (Formulario::imagenes($documento) as $ruta => $nombre) {
                $subida = $subidas[$ruta] ?? null;
                if ($subida instanceof UploadedFileInterface && $subida->getError() !== UPLOAD_ERR_NO_FILE) {
                    try {
                        $nuevas[] = $nuevo = $this->subir($subida, in_array($ruta, self::CON_JPG, true));
                        $documento = Formulario::conValor($documento, $ruta, $nuevo);
                    } catch (SubidaFallida $e) {
                        $erroresDeSubida[$ruta] = $e->getMessage();
                    }
                } elseif (!$this->imagenes->exists($nombre)) {
                    $documento = Formulario::conValor($documento, $ruta, '');
                }
            }

            if ($erroresDeSubida) {
                throw new DocumentoInvalido($erroresDeSubida + Validacion::errores($documento, categorias: array_keys($this->categoriasPorSlug())));
            }
            $this->contenido->guardar($documento);
        } catch (DocumentoInvalido $e) {
            // Las imágenes recién subidas vuelven en el formulario para no tener que elegirlas de nuevo.
            // Si no se vuelve a guardar, quedan en uploads/landing sin que nada las use (ver README).
            return $this->formulario(
                $request,
                $response->withStatus(422),
                $documento,
                $e->errores,
                'No se publicó: revisá los campos marcados.',
                $publicado === null ? self::SIN_CONTENIDO : null,
            );
        } catch (\Throwable $e) {
            // No se publicó y no hay formulario que las muestre: no tienen que quedar
            foreach ($nuevas as $nueva) {
                $this->imagenes->delete($nueva);
            }
            throw $e;
        }

        // Las imágenes reemplazadas ya no las usa nadie (una misma imagen puede estar en más de un lugar)
        foreach (array_diff(Formulario::imagenes($anterior), Formulario::imagenes($documento)) as $vieja) {
            $this->imagenes->delete($vieja);
        }

        Mensajes::exito('Se publicó el contenido del sitio.');

        return Redirect::to($request, '/admin/contenido');
    }

    /** El documento publicado, o null si todavía no hay contenido */
    private function publicado(): ?array
    {
        try {
            return $this->contenido->documento();
        } catch (SinContenido) {
            return null;
        }
    }

    /** @param array<string, string> $errores los de Validacion::errores */
    private function formulario(Request $request, Response $response, array $documento, array $errores = [], ?string $error = null, ?string $aviso = null): Response
    {
        return $this->view->render($response, 'admin/contenido.twig', [
            'documento' => $documento,
            'errores' => $errores,
            'avisos' => Validacion::avisos($documento),
            'ejemplo' => $ejemplo = $this->ejemplo($request),
            'marcadores' => TextosDelCatalogo::MARCADORES,
            'vista_previa' => $this->vistaPrevia($documento['catalogo'], $ejemplo),
            'iconos' => Validacion::ICONOS,
            'derivado' => $this->derivado($documento),
            'categorias' => $this->categoriasPorSlug(),
            'intros' => ($this->intros)(),
        ] + ($error !== null ? ['error' => $error] : []) + ($aviso !== null ? ['aviso' => $aviso] : []));
    }

    /** Las Categorías del Catálogo por slug, con su imagen: cada tarjeta de Creaciones elige una. Se piden una vez por pedido. */
    private function categoriasPorSlug(): array
    {
        return $this->categoriasPorSlug ??= array_column(($this->categorias)(), null, 'slug');
    }

    /** La Creación de ejemplo con su `link` (en este sitio, como el del detalle), para la vista previa de las plantillas */
    private function ejemplo(Request $request): array
    {
        return self::CREACION_DE_EJEMPLO + ['link' => $this->sitio->urlDeCreacion($request, self::CREACION_DE_EJEMPLO['slug'])];
    }

    /** @return array<string, string> cada plantilla completada con la Creación de ejemplo */
    private function vistaPrevia(array $textos, array $ejemplo): array
    {
        $vistaPrevia = [];
        foreach (['whatsapp_creacion', 'whatsapp_sin_stock'] as $plantilla) {
            $vistaPrevia[$plantilla] = TextosDelCatalogo::completar($textos[$plantilla], $ejemplo['nombre'], $ejemplo['codigo'], $ejemplo['link']);
        }

        return $vistaPrevia;
    }

    /** Lo que se arma solo a partir de los días y el modo, o null si los días tienen errores; sin días, fechas y menu son null */
    private function derivado(array $documento): ?array
    {
        foreach (array_keys(Validacion::errores($documento)) as $ruta) {
            if ($ruta === 'modo' || str_starts_with($ruta, 'feria.dias')) {
                return null;
            }
        }

        $feria = new Feria($documento['feria'], $this->sitio);
        // Sin Feria puede no haber días: no hay fechas ni menú que mostrar
        $hayDias = $documento['feria']['dias'] !== [];

        return [
            'fechas' => $hayDias ? $feria->fechasEnTexto() : null,
            'menu' => $hayDias ? $feria->menu() : null,
            'hoy' => Formulario::hoySeVe($documento, $this->sitio, new \DateTimeImmutable()),
        ];
    }

    /** @throws SubidaFallida con el mensaje para mostrar junto al campo */
    private function subir(UploadedFileInterface $subida, bool $conJpg): string
    {
        SubidaFallida::recibida($subida);

        return SubidaFallida::alProcesar(fn () => $this->imagenes->storeLarge((string) $subida->getStream(), withJpg: $conJpg));
    }
}
