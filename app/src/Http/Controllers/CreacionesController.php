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
use App\Landing\Contenido;
use Closure;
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
     * Las fotos subidas desde el admin que todavía no se guardaron en un conjunto, por Creación y con la hora en que
     * se subieron: las únicas que se aceptan como fotos nuevas al guardarlo. Cada formulario manda las suyas
     * (`subidas[]`), así otra pestaña de la misma Creación no las toca: al guardar, las que no usó se borran.
     */
    private const SUBIDAS = 'creaciones_subidas';

    /** Una subida que no se guardó en este tiempo se borra cuando se sube otra foto (la pestaña quedó abandonada) */
    private const VIDA_SUBIDA = 24 * 3600;

    /** Los valores de una Creación nueva */
    private const NUEVA = [
        'codigo' => '', 'nombre' => '', 'descripcion_corta' => '', 'descripcion_larga' => '', 'medidas' => '',
        'precio' => '', 'estado' => Catalogo::OCULTA, 'disponibilidad' => 'disponible', 'destacada' => false,
        'fotos_con_ia' => false,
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
        $datos = [];
        foreach (array_keys(self::NUEVA) as $campo) {
            $valor = is_string($post[$campo] ?? null) ? $post[$campo] : '';
            $datos[$campo] = in_array($campo, Catalogo::BOOLEANOS, true) ? $valor === '1' : $valor;
        }
        // Cada lugar llega como «categoría» o «categoría/subcategoría»; el selector de «+ Agregar Clasificación» vacío no cuenta
        $clasificacion = [];
        foreach ((array) ($post['clasificacion'] ?? []) as $lugar) {
            if (is_string($lugar) && trim($lugar) !== '') {
                [$categoria, $subcategoria] = explode('/', trim($lugar), 2) + [1 => null];
                $clasificacion[] = [$categoria, $subcategoria];
            }
        }

        // El conjunto va solo si se tocó: en el celular la grilla está escondida dentro de este formulario y lo manda
        // tal como se abrió, y si mientras tanto una Importación cambió las fotos, guardar los textos no tiene que fallar
        $medios = null;
        $subidas = [];
        if ($creacion !== null && array_key_exists('medios_antes', $post)) {
            [$antes, $archivos, $subidas] = $this->medios($creacion['id'], $post);
            if ($archivos !== $antes) {
                $medios = ['antes' => $antes, 'archivos' => $archivos, 'subidas' => $subidas];
            }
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
                $creacion !== null ? $post : null,
            );
        }
        // Sin el conjunto, las fotos que se subieron en este formulario se descartaron
        $this->borrarSinUso($id, $medios !== null ? $sinUso : $subidas, $subidas);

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
        [$antes, $archivos, $subidas] = $this->medios($creacion['id'], $post);

        try {
            [$cambio, $sinUso] = $this->creaciones->guardarMedios($creacion['id'], $antes, $archivos, $subidas, self::AUTOR);
        } catch (CreacionInvalida $e) {
            return $this->view->render($response->withStatus(422), 'admin/creacion-fotos.twig', ['creacion' => $creacion] + $this->conjunto($creacion, $post) + [
                'errores' => $e->errores,
                'error' => 'No se guardó: revisá las fotos.',
            ]);
        }
        $this->borrarSinUso($creacion['id'], $sinUso, $subidas);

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
     * para el conjunto de esa Creación, que la usa recién cuando se guarda. Antes borra las subidas de esta sesión
     * que llevan más de VIDA_SUBIDA sin guardarse. Responde JSON: `archivo` y `miniatura` (201), o `error` (422).
     */
    public function subirFoto(Request $request, Response $response, array $args): Response
    {
        $creacion = $this->creacion($request, $args);
        $subida = $request->getUploadedFiles()['foto'] ?? null;

        $this->borrarSubidasViejas();

        try {
            $archivo = SubidaFallida::alProcesar(fn () => $this->imagenes->store(SubidaFallida::recibida($subida, 'la foto')), 'la foto');
        } catch (SubidaFallida $e) {
            return self::json($response->withStatus(422), ['error' => $e->getMessage()]);
        }
        $_SESSION[self::SUBIDAS][$creacion['id']][$archivo] = time();

        $base = RouteContext::fromRequest($request)->getBasePath();

        return self::json($response->withStatus(201), ['archivo' => $archivo, 'miniatura' => "{$base}/uploads/" . ImageStore::miniatura('foto', $archivo)]);
    }

    /**
     * El conjunto que muestran la tarjeta Fotos y Reels y la pantalla de fotos: `medios` ({tipo, archivo}, en orden)
     * y `medios_antes` (los archivos guardados al abrir el formulario, ver Creaciones::guardarMedios). Si el
     * formulario volvió con errores, el que se mandó: los archivos que no son de la Creación ni se subieron para
     * ella no se muestran.
     *
     * @return array{medios: list<array{tipo: string, archivo: string}>, medios_antes: string, subidas: list<string>}
     */
    private function conjunto(array $creacion, ?array $post = null): array
    {
        $tipos = array_column($creacion['medios'], 'tipo', 'archivo');
        if ($post === null || !array_key_exists('medios_antes', $post)) {
            return [
                'medios' => array_map(fn (array $medio) => ['tipo' => $medio['tipo'], 'archivo' => $medio['archivo']], $creacion['medios']),
                'medios_antes' => implode(' ', array_keys($tipos)),
                'subidas' => [],
            ];
        }

        [$antes, $archivos, $subidas] = $this->medios($creacion['id'], $post);
        $tipos += array_fill_keys($subidas, 'foto');
        $medios = [];
        foreach (array_unique($archivos) as $archivo) {
            if (isset($tipos[$archivo])) {
                $medios[] = ['tipo' => $tipos[$archivo], 'archivo' => $archivo];
            }
        }

        return ['medios' => $medios, 'medios_antes' => implode(' ', $antes), 'subidas' => $subidas];
    }

    /**
     * Los archivos de `medios_antes` y los de `medios[]`, como llegaron, y las fotos que se subieron desde este
     * formulario (`subidas[]`) y que la sesión todavía tiene anotadas para la Creación.
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private function medios(int $id, array $post): array
    {
        $lista = fn (mixed $valor) => array_values(array_filter((array) $valor, fn ($archivo) => is_string($archivo) && $archivo !== ''));
        $antes = preg_split('/\s+/', trim(is_string($post['medios_antes'] ?? null) ? $post['medios_antes'] : ''), flags: PREG_SPLIT_NO_EMPTY);
        $subidas = array_values(array_intersect(array_unique($lista($post['subidas'] ?? [])), array_keys($_SESSION[self::SUBIDAS][$id] ?? [])));

        return [$antes, $lista($post['medios'] ?? []), $subidas];
    }

    /**
     * Después de guardar: borra los archivos que dejaron de usarse y olvida las subidas de ese formulario, que ya se
     * usaron o se descartaron. Las de otra pestaña siguen esperando.
     *
     * @param list<string> $sinUso
     * @param list<string> $subidas
     */
    private function borrarSinUso(int $id, array $sinUso, array $subidas): void
    {
        foreach ($sinUso as $archivo) {
            $this->imagenes->delete($archivo);
        }
        $_SESSION[self::SUBIDAS][$id] = array_diff_key($_SESSION[self::SUBIDAS][$id] ?? [], array_flip($subidas));
    }

    /** Borra las subidas de esta sesión que llevan más de VIDA_SUBIDA sin guardarse, de cualquier Creación */
    private function borrarSubidasViejas(): void
    {
        foreach ($_SESSION[self::SUBIDAS] ?? [] as $id => $subidas) {
            foreach ($subidas as $archivo => $hora) {
                if ($hora < time() - self::VIDA_SUBIDA) {
                    $this->imagenes->delete($archivo);
                    unset($_SESSION[self::SUBIDAS][$id][$archivo]);
                }
            }
        }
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
