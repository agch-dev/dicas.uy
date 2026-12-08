<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Historial;
use App\Admin\Mensajes;
use App\Cambios;
use App\Catalogo;
use App\CreacionInvalida;
use App\Creaciones;
use App\Formato;
use App\Http\Redirect;
use App\Images\ImageStore;
use App\Images\ImagenDemasiadoGrande;
use App\Landing\Contenido;
use Closure;
use Intervention\Image\Exceptions\DecoderException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Routing\RouteContext;
use Slim\Views\Twig;

/**
 * Creaciones del admin: el listado con sus filtros (y la entrada a la Importación), y la página de cada Creación
 * (o de una nueva) con su pestaña Historial. Después de guardar se regenera el snapshot de la landing, que cuenta
 * las Creaciones Publicadas de cada Categoría.
 */
final class CreacionesController
{
    /** El autor de los Cambios que se hacen desde el admin (tiene una sola clave) */
    private const AUTOR = 'Admin';

    private const SIN_SITIO = 'pero no se pudo actualizar el sitio: avisá si sigue mostrando lo anterior.';

    /**
     * Las fotos subidas desde el admin que todavía no se guardaron en un conjunto, por Creación: las únicas que se
     * aceptan como fotos nuevas al guardarlo. Las que no se usan se borran al guardar.
     */
    private const SUBIDAS = 'creaciones_subidas';

    /** Los valores de una Creación nueva */
    private const NUEVA = [
        'codigo' => '', 'nombre' => '', 'descripcion_corta' => '', 'descripcion_larga' => '', 'medidas' => '',
        'precio' => '', 'estado' => Catalogo::OCULTA, 'disponibilidad' => 'disponible', 'destacada' => false,
    ];

    /**
     * @param Closure(): list<array> $anteriores las Importaciones anteriores, como Motor::anteriores
     * @param string $uploads la carpeta de los medios (public/uploads), para ver si sus miniaturas siguen ahí
     * @param ImageStore $imagenes la de esa carpeta: procesa las fotos que se suben y borra las que dejan de usarse
     */
    public function __construct(
        private Twig $view,
        private Creaciones $creaciones,
        private Catalogo $catalogo,
        private Cambios $cambios,
        private Contenido $contenido,
        private Closure $anteriores,
        private string $uploads,
        private ImageStore $imagenes,
    ) {
    }

    public function listado(Request $request, Response $response): Response
    {
        $consulta = $request->getQueryParams();
        $filtros = [];
        foreach (['buscar', 'filtro', 'categoria', 'disponibilidad'] as $clave) {
            $valor = trim((string) ($consulta[$clave] ?? ''));
            if ($valor !== '' && !($clave === 'filtro' && !in_array($valor, Creaciones::FILTROS, true))) {
                $filtros[$clave] = $valor;
            }
        }
        $aplicadas = array_values(array_filter(($this->anteriores)(), fn (array $importacion) => $importacion['estado'] === 'aplicada'));

        return $this->view->render($response, 'admin/creaciones.twig', [
            'filtros' => $filtros,
            'creaciones' => $this->creaciones->listado($filtros),
            'contadores' => $this->creaciones->contadores($filtros),
            'resumen' => $this->creaciones->resumen(),
            'categorias' => $this->catalogo->estructura(),
            'importaciones_aplicadas' => [
                'cantidad' => count($aplicadas),
                'ultima' => $aplicadas !== [] ? Formato::fechaCorta($aplicadas[0]['created_at']) : null,
            ],
        ]);
    }

    public function nueva(Request $request, Response $response): Response
    {
        return $this->formulario($response, null, self::NUEVA, []);
    }

    public function editar(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);

        return $this->formulario($response, $creacion, $creacion, self::pares($creacion['clasificacion']));
    }

    /** La pestaña Historial: los Cambios de la Creación, del más nuevo al más viejo. Solo lectura. */
    public function historial(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);
        $historial = $this->cambios->historial($creacion['id']);
        $legible = new Historial(
            $this->catalogo->lugares(),
            $this->catalogo->archivosDeMedios(Historial::hashes($historial)),
            fn (string $miniatura) => is_file("{$this->uploads}/{$miniatura}"),
        );

        return $this->view->render($response, 'admin/creacion-historial.twig', $this->cabecera($creacion) + [
            'historial' => $legible->cambios($historial),
        ]);
    }

    /**
     * Crea (sin `id`) o guarda la Creación con su Clasificación y, si la tarjeta Fotos y Reels vino en el formulario
     * (solo en una Creación guardada), su conjunto de fotos y Reels: todo con el botón Guardar, en un solo Cambio.
     */
    public function guardar(Request $request, Response $response, array $args): Response
    {
        $creacion = isset($args['id']) ? $this->creacion($request, $args) : null;

        $post = (array) $request->getParsedBody();
        $datos = ['destacada' => ($post['destacada'] ?? '') === '1'];
        foreach (array_keys(self::NUEVA) as $campo) {
            if ($campo !== 'destacada') {
                $datos[$campo] = is_string($post[$campo] ?? null) ? $post[$campo] : '';
            }
        }
        // Cada lugar llega como «categoría» o «categoría/subcategoría»; el selector de «+ Agregar Clasificación» vacío no cuenta
        $clasificacion = [];
        foreach ((array) ($post['clasificacion'] ?? []) as $lugar) {
            if (is_string($lugar) && trim($lugar) !== '') {
                [$categoria, $subcategoria] = explode('/', trim($lugar), 2) + [1 => null];
                $clasificacion[] = [$categoria, $subcategoria];
            }
        }

        $medios = null;
        if ($creacion !== null && array_key_exists('medios_antes', $post)) {
            [$antes, $archivos] = self::medios($post);
            $medios = ['antes' => $antes, 'archivos' => $archivos, 'subidas' => $this->subidas($creacion['id'])];
        }

        try {
            [$id, $cambio, $sinUso] = $this->creaciones->guardar($creacion['id'] ?? null, $datos, $clasificacion, self::AUTOR, $medios);
        } catch (CreacionInvalida $e) {
            return $this->formulario(
                $response->withStatus(422),
                $creacion,
                $datos,
                $clasificacion,
                $e->errores,
                'No se guardó: revisá los campos marcados.',
                $medios !== null ? $post : null,
            );
        }
        if ($medios !== null) {
            $this->sinUso($id, $sinUso);
        }

        // Sin cambios no hay nada que la landing tenga que mostrar distinto
        $guardada = 'Se guardó «' . trim($datos['nombre']) . '»';
        if (!$cambio) {
            Mensajes::exito('No había cambios.');
        } elseif ($this->regenerar()) {
            Mensajes::exito("{$guardada}.");
        } else {
            Mensajes::error("{$guardada}, " . self::SIN_SITIO);
        }

        return Redirect::to($request, "/admin/creaciones/{$id}");
    }

    /** La pantalla de las fotos y los Reels de una Creación (en el celular se entra desde «Ordenar y editar ›»). */
    public function fotos(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);

        return $this->view->render($response, 'admin/creacion-fotos.twig', ['creacion' => $creacion] + $this->conjunto($creacion));
    }

    /** Listo: guarda el conjunto de fotos y Reels (un solo Cambio) y borra del disco lo que dejó de usarse. */
    public function guardarFotos(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);
        $post = (array) $request->getParsedBody();
        [$antes, $archivos] = self::medios($post);

        try {
            [$cambio, $sinUso] = $this->creaciones->guardarMedios($creacion['id'], $antes, $archivos, $this->subidas($creacion['id']), self::AUTOR);
        } catch (CreacionInvalida $e) {
            return $this->view->render($response->withStatus(422), 'admin/creacion-fotos.twig', ['creacion' => $creacion] + $this->conjunto($creacion, $post) + [
                'errores' => $e->errores,
                'error' => 'No se guardó: revisá las fotos.',
            ]);
        }
        $this->sinUso($creacion['id'], $sinUso);

        if (!$cambio) {
            Mensajes::exito('No había cambios.');
        } elseif ($this->regenerar()) {
            Mensajes::exito('Se guardaron las fotos.');
        } else {
            Mensajes::error('Se guardaron las fotos, ' . self::SIN_SITIO);
        }

        return Redirect::to($request, "/admin/creaciones/{$creacion['id']}");
    }

    /**
     * Procesa una foto apenas se elige (la grande y la miniatura 3:4, ver ImageStore::store) y la anota en la sesión
     * para el conjunto de esa Creación, que la usa recién cuando se guarda. Responde JSON: `archivo` y `miniatura`
     * (201), o `error` (422).
     */
    public function subirFoto(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);
        $subida = $request->getUploadedFiles()['foto'] ?? null;

        try {
            if (!$subida instanceof UploadedFileInterface || $subida->getError() !== UPLOAD_ERR_OK) {
                throw new SubidaFallida('No se pudo subir la foto. Probá con una más liviana.');
            }
            $archivo = $this->guardarFoto($subida);
        } catch (SubidaFallida $e) {
            return self::json($response->withStatus(422), ['error' => $e->getMessage()]);
        }
        $_SESSION[self::SUBIDAS][$creacion['id']][] = $archivo;

        $base = RouteContext::fromRequest($request)->getBasePath();

        return self::json($response->withStatus(201), ['archivo' => $archivo, 'miniatura' => "{$base}/uploads/{$archivo}-thumb.webp"]);
    }

    /** @throws SubidaFallida con el mensaje para mostrar */
    private function guardarFoto(UploadedFileInterface $subida): string
    {
        try {
            return $this->imagenes->store($subida);
        } catch (ImagenDemasiadoGrande) {
            throw new SubidaFallida('La foto es demasiado grande (más de ' . ImageStore::MAX_PIXELS / 1_000_000 . ' megapíxeles).');
        } catch (DecoderException) {
            throw new SubidaFallida('No es una imagen.');
        } catch (\Exception) {
            throw new SubidaFallida('No se pudo procesar la foto.');
        }
    }

    /**
     * El conjunto que muestran la tarjeta Fotos y Reels y la pantalla de fotos: `medios` ({tipo, archivo}, en orden)
     * y `medios_antes` (los archivos guardados al abrir el formulario, ver Creaciones::guardarMedios). Si el
     * formulario volvió con errores, el que se mandó: los archivos que no son de la Creación ni se subieron para
     * ella no se muestran.
     *
     * @return array{medios: list<array{tipo: string, archivo: string}>, medios_antes: string}
     */
    private function conjunto(array $creacion, ?array $post = null): array
    {
        $tipos = array_column($creacion['medios'], 'tipo', 'archivo');
        if ($post === null) {
            return ['medios' => array_map(fn (array $medio) => ['tipo' => $medio['tipo'], 'archivo' => $medio['archivo']], $creacion['medios']), 'medios_antes' => implode(' ', array_keys($tipos))];
        }

        [$antes, $archivos] = self::medios($post);
        $tipos += array_fill_keys($this->subidas($creacion['id']), 'foto');
        $medios = [];
        foreach (array_unique($archivos) as $archivo) {
            if (isset($tipos[$archivo])) {
                $medios[] = ['tipo' => $tipos[$archivo], 'archivo' => $archivo];
            }
        }

        return ['medios' => $medios, 'medios_antes' => implode(' ', $antes)];
    }

    /** @return array{0: list<string>, 1: list<string>} los archivos de `medios_antes` y los de `medios[]`, como llegaron */
    private static function medios(array $post): array
    {
        $antes = preg_split('/\s+/', trim(is_string($post['medios_antes'] ?? null) ? $post['medios_antes'] : ''), flags: PREG_SPLIT_NO_EMPTY);
        $archivos = array_values(array_filter((array) ($post['medios'] ?? []), fn ($archivo) => is_string($archivo) && $archivo !== ''));

        return [$antes, $archivos];
    }

    /** @return list<string> las fotos subidas para la Creación que todavía no se guardaron */
    private function subidas(int $id): array
    {
        return $_SESSION[self::SUBIDAS][$id] ?? [];
    }

    /** Después de guardar el conjunto: borra los archivos que dejaron de usarse y olvida las subidas, ya usadas o borradas. */
    private function sinUso(int $id, array $archivos): void
    {
        foreach ($archivos as $archivo) {
            $this->imagenes->delete($archivo);
        }
        unset($_SESSION[self::SUBIDAS][$id]);
    }

    private static function json(Response $response, array $datos): Response
    {
        $response->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Regenera el snapshot de la landing, que cuenta las Creaciones Publicadas de cada Categoría. Lo que ya se guardó
     * en la base queda guardado aunque esto falle: se anota el error y el que llama lo avisa.
     */
    private function regenerar(): bool
    {
        try {
            $this->contenido->regenerar();

            return true;
        } catch (\Throwable $e) {
            error_log('No se pudo regenerar el snapshot de la landing después de guardar una Creación: ' . $e);

            return false;
        }
    }

    private function creacion(Request $request, array $args): array
    {
        return $this->catalogo->porId((int) $args['id']) ?? throw new HttpNotFoundException($request);
    }

    /**
     * @param ?array $creacion la guardada (null si es nueva): de ella salen la cabecera y las pestañas
     * @param array $valores lo que muestran los campos
     * @param list<array{0: string, 1: ?string}> $clasificacion los lugares que muestra la tarjeta Clasificación
     * @param array<string, string> $errores los de Creaciones::guardar, por campo
     * @param ?array $post el formulario que volvió con errores, si trajo las fotos: la tarjeta las muestra como venían
     */
    private function formulario(Response $response, ?array $creacion, array $valores, array $clasificacion, array $errores = [], ?string $error = null, ?array $post = null): Response
    {
        $lugares = array_map(fn (array $par) => $par[1] !== null ? "{$par[0]}/{$par[1]}" : $par[0], $clasificacion);

        return $this->view->render($response, 'admin/creacion.twig', ($creacion !== null ? $this->cabecera($creacion) + $this->conjunto($creacion, $post) : ['creacion' => null]) + [
            'valores' => $valores,
            'clasificacion' => $lugares,
            'opciones' => $this->catalogo->lugares(),
            'errores' => $errores,
        ] + ($error !== null ? ['error' => $error] : []));
    }

    /** Lo que muestran la cabecera y las pestañas de una Creación guardada */
    private function cabecera(array $creacion): array
    {
        $cambios = $this->cambios->resumen($creacion['id']);
        $principal = $creacion['clasificacion'][0] ?? null;

        return [
            'creacion' => $creacion,
            'principal' => $principal === null ? null : $principal['categoria'] . ($principal['subcategoria'] !== null ? " › {$principal['subcategoria']}" : ''),
            'cambios' => $cambios['cantidad'],
            'ultimo_cambio' => $cambios['ultimo'] === null ? null : [
                'fecha' => Formato::fechaCorta($cambios['ultimo']['fecha']),
                'origen' => $cambios['ultimo']['origen'],
            ],
        ];
    }

    /** @return list<array{0: string, 1: ?string}> la Clasificación de Catalogo::porId como pares de slugs */
    private static function pares(array $clasificacion): array
    {
        return array_map(fn (array $lugar) => [$lugar['categoria_slug'], $lugar['subcategoria_slug']], $clasificacion);
    }
}
