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
use App\Landing\Contenido;
use Closure;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;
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

    /** Los valores de una Creación nueva */
    private const NUEVA = [
        'codigo' => '', 'nombre' => '', 'descripcion_corta' => '', 'descripcion_larga' => '', 'medidas' => '',
        'precio' => '', 'estado' => Catalogo::OCULTA, 'disponibilidad' => 'disponible', 'destacada' => false,
    ];

    /**
     * @param Closure(): list<array> $anteriores las Importaciones anteriores, como Motor::anteriores
     * @param string $uploads la carpeta de los medios (public/uploads), para ver si sus miniaturas siguen ahí
     */
    public function __construct(
        private Twig $view,
        private Creaciones $creaciones,
        private Catalogo $catalogo,
        private Cambios $cambios,
        private Contenido $contenido,
        private Closure $anteriores,
        private string $uploads,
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

    /** Crea (sin `id`) o guarda la Creación con su Clasificación, todo con el botón Guardar */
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

        try {
            [$id, $cambio] = $this->creaciones->guardar($creacion['id'] ?? null, $datos, $clasificacion, self::AUTOR);
        } catch (CreacionInvalida $e) {
            return $this->formulario(
                $response->withStatus(422),
                $creacion,
                $datos,
                $clasificacion,
                $e->errores,
                'No se guardó: revisá los campos marcados.',
            );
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
     */
    private function formulario(Response $response, ?array $creacion, array $valores, array $clasificacion, array $errores = [], ?string $error = null): Response
    {
        $lugares = array_map(fn (array $par) => $par[1] !== null ? "{$par[0]}/{$par[1]}" : $par[0], $clasificacion);

        return $this->view->render($response, 'admin/creacion.twig', ($creacion !== null ? $this->cabecera($creacion) : ['creacion' => null]) + [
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
