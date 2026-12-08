<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Mensajes;
use App\Catalogo;
use App\Http\Redirect;
use App\Importacion\ImportacionNoPendiente;
use App\Importacion\Motor;
use App\Importacion\Planilla;
use App\Importacion\Takeout;
use App\Importacion\VistaPrevia;
use DomainException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Stream;
use Slim\Views\Twig;

/**
 * La Importación en el admin, para las dos fuentes: subir la planilla, la vista previa de la pendiente (filtros,
 * casillas y Discrepancias, que se guardan en el momento), aplicarla o descartarla, y las anteriores con su resumen.
 * Las fotos del Takeout las sube el script (TakeoutController); acá se ven sus miniaturas y se aplica.
 */
final class ImportacionController
{
    /** El autor de los Cambios que registra una Importación aplicada desde el admin (tiene una sola clave). */
    private const AUTOR = 'Admin';

    private const RUTA = '/admin/creaciones/importacion';

    public function __construct(private Twig $view, private Motor $motor, private Takeout $takeout, private Catalogo $catalogo)
    {
    }

    /** La pendiente de la fuente elegida (por defecto, la que tenga una), o cómo empezar una si no hay. */
    public function vistaPrevia(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $pendientes = array_column($this->motor->pendientes(), null, 'fuente');
        $fuente = in_array($query['fuente'] ?? null, Motor::FUENTES, true)
            ? $query['fuente']
            : (isset($pendientes[Motor::PLANILLA]) || !isset($pendientes[Motor::TAKEOUT]) ? Motor::PLANILLA : Motor::TAKEOUT);
        $filtro = array_key_exists($query['filtro'] ?? '', VistaPrevia::FILTROS) ? $query['filtro'] : 'todas';
        $importacion = $pendientes[$fuente] ?? null;
        $vista = $importacion !== null ? new VistaPrevia($importacion, $this->catalogo->estructura()) : null;

        return $this->view->render($response, 'admin/importacion/vista-previa.twig', [
            'fuente' => $fuente,
            'filtro' => $filtro,
            'importacion' => $importacion,
            'subida' => $importacion !== null ? VistaPrevia::fechaYHora($importacion['created_at']) : null,
            'la_fuente' => $vista?->laFuente(),
            'contadores' => $vista?->contadores(),
            'grupos' => $vista?->grupos($filtro),
            'avisos_sueltos' => $vista?->avisosSueltos(),
            'resumen' => $vista?->resumen(),
            'otras_pendientes' => array_keys(array_diff_key($pendientes, [$fuente => true])),
            'anteriores' => count($this->motor->anteriores()),
        ]);
    }

    public function formulario(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/importacion/subir.twig');
    }

    /** Lee la planilla subida y abre con ella la Importación pendiente, que reemplaza a la que hubiera. */
    public function subir(Request $request, Response $response): Response
    {
        $subida = $request->getUploadedFiles()['planilla'] ?? null;
        if (!$subida instanceof UploadedFileInterface || $subida->getError() === UPLOAD_ERR_NO_FILE) {
            return $this->noSeSubio($response, 'Elegí la planilla (.ods).');
        }
        if ($subida->getError() !== UPLOAD_ERR_OK) {
            return $this->noSeSubio($response, 'No se pudo subir la planilla. Probá de nuevo.');
        }

        $archivo = tempnam(sys_get_temp_dir(), 'planilla');
        try {
            $subida->moveTo($archivo);
            $lectura = (new Planilla($this->catalogo->estructura()))->leer($archivo);
        } catch (DomainException $e) {
            return $this->noSeSubio($response, $e->getMessage());
        } finally {
            @unlink($archivo);
        }
        $nombre = basename((string) ($subida->getClientFilename() ?: 'planilla.ods'));
        $this->motor->abrir(Motor::PLANILLA, mb_substr($nombre, 0, 255), self::AUTOR, $lectura);

        return Redirect::to($request, self::RUTA . '?fuente=' . Motor::PLANILLA);
    }

    /**
     * Guarda en la pendiente lo que se marcó: `marcar[]`/`desmarcar[]` (Códigos de las casillas) y `tomar[]`/`mantener[]`
     * (Códigos en Discrepancia). Responde JSON con el resumen de la selección; 409 si ya no está pendiente.
     */
    public function seleccion(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $post = (array) $request->getParsedBody();
        $lista = fn (string $campo) => array_values(array_filter((array) ($post[$campo] ?? []), 'is_string'));

        try {
            $resumen = $this->motor->conPendiente($id, function (array $importacion) use ($id, $lista) {
                $seleccion = (new VistaPrevia($importacion))->elegir($lista('marcar'), $lista('desmarcar'), $lista('tomar'), $lista('mantener'));
                $this->motor->guardarSeleccion($id, $seleccion['elegidas'], $seleccion['tomar_la_fuente'], $seleccion['decididas']);
                $importacion['vista_previa']['seleccion'] = $seleccion;

                return (new VistaPrevia($importacion))->resumen();
            });
        } catch (ImportacionNoPendiente $e) {
            return self::json($response->withStatus(409), ['error' => $e->getMessage()]);
        }

        return self::json($response, array_intersect_key($resumen, array_flip(['seleccionadas', 'elegibles', 'por_elegir'])));
    }

    /** Aplica la pendiente con la selección guardada y muestra su resumen. */
    public function aplicar(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $importacion = $this->motor->importacion($id) ?? throw new HttpNotFoundException($request);
        $seleccion = $importacion['vista_previa']['seleccion'] ?? [];

        try {
            $resumen = $this->motor->aplicar($id, $seleccion['elegidas'] ?? [], $seleccion['tomar_la_fuente'] ?? []);
        } catch (ImportacionNoPendiente $e) {
            Mensajes::error($e->getMessage());

            return Redirect::to($request, self::RUTA . '?fuente=' . $importacion['fuente']);
        }
        Mensajes::exito('Se aplicó la Importación: ' . self::cuantas($resumen) . '.');

        return Redirect::to($request, self::RUTA . "/{$id}");
    }

    /** Descarta la pendiente. Con `volver=creaciones` (desde el aviso), vuelve al listado de Creaciones. */
    public function descartar(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $importacion = $this->motor->importacion($id) ?? throw new HttpNotFoundException($request);
        try {
            $this->motor->descartar($id);
            Mensajes::exito('Se descartó la Importación de ' . self::nombre($importacion) . '.');
        } catch (ImportacionNoPendiente $e) {
            Mensajes::error($e->getMessage());
        }

        return Redirect::to($request, (((array) $request->getParsedBody())['volver'] ?? '') === 'creaciones'
            ? '/admin/creaciones'
            : self::RUTA . '?fuente=' . $importacion['fuente']);
    }

    public function anteriores(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/importacion/anteriores.twig', [
            'importaciones' => array_map(
                fn (array $importacion) => $importacion + ['subida' => VistaPrevia::fechaYHora($importacion['created_at'])],
                $this->motor->anteriores(),
            ),
        ]);
    }

    /** Una Importación anterior con su resumen y las Creaciones que se saltearon; la pendiente va a la vista previa. */
    public function una(Request $request, Response $response, array $args): Response
    {
        $importacion = $this->motor->importacion((int) $args['id']) ?? throw new HttpNotFoundException($request);
        if ($importacion['estado'] === 'pendiente' && $importacion['minutos'] < Motor::VIGENCIA_HORAS * 60) {
            return Redirect::to($request, self::RUTA . '?fuente=' . $importacion['fuente']);
        }

        $plan = $importacion['vista_previa']['creaciones'] ?? [];
        $salteadas = $importacion['vista_previa']['salteadas'] ?? [];
        foreach ($plan as $codigo => $creacion) {
            if ($creacion['tipo'] === Motor::ERROR && !isset($salteadas[$codigo])) {
                $salteadas[$codigo] = implode(' ', $creacion['errores']);
            }
        }
        ksort($salteadas, SORT_STRING);

        return $this->view->render($response, 'admin/importacion/una.twig', [
            'importacion' => $importacion,
            'nombre' => self::nombre($importacion),
            'subida' => VistaPrevia::fechaYHora($importacion['created_at']),
            'salteadas' => array_map(
                fn ($codigo, string $motivo) => ['codigo' => (string) $codigo, 'nombre' => $plan[$codigo]['nombre'] ?? null, 'motivo' => $motivo],
                array_keys($salteadas),
                $salteadas,
            ),
            'anteriores' => count($this->motor->anteriores()),
        ]);
    }

    /** La miniatura de un medio que subió el script del Takeout (ver Takeout::miniatura). */
    public function medio(Request $request, Response $response, array $args): Response
    {
        $importacion = $this->motor->importacion((int) $args['id']);
        $ruta = $importacion !== null && $importacion['fuente'] === Motor::TAKEOUT
            ? $this->takeout->miniatura((int) $args['id'], (string) $args['codigo'], (int) $args['posicion'])
            : null;
        if ($ruta === null) {
            throw new HttpNotFoundException($request);
        }

        return $response
            ->withHeader('Content-Type', 'image/webp')
            ->withHeader('Cache-Control', 'private, max-age=3600')
            ->withBody(new Stream(fopen($ruta, 'rb')));
    }

    private function noSeSubio(Response $response, string $error): Response
    {
        return $this->view->render($response->withStatus(422), 'admin/importacion/subir.twig', ['error' => $error]);
    }

    /** «catalogo.ods» o «fotos (Takeout)». */
    private static function nombre(array $importacion): string
    {
        return $importacion['fuente'] === Motor::TAKEOUT ? 'fotos (Takeout)' : (string) $importacion['archivo'];
    }

    /** «1 Creación nueva, 2 actualizadas y 1 salteada», o «no cambió nada». */
    private static function cuantas(array $resumen): string
    {
        $partes = array_filter([
            $resumen['creadas'] ? $resumen['creadas'] . ($resumen['creadas'] === 1 ? ' Creación nueva' : ' Creaciones nuevas') : null,
            $resumen['actualizadas'] ? $resumen['actualizadas'] . ($resumen['actualizadas'] === 1 ? ' actualizada' : ' actualizadas') : null,
            $resumen['salteadas'] ? count($resumen['salteadas']) . (count($resumen['salteadas']) === 1 ? ' salteada' : ' salteadas') : null,
        ]);
        if ($partes === []) {
            return 'no cambió nada';
        }
        $ultima = array_pop($partes);

        return $partes === [] ? $ultima : implode(', ', $partes) . ' y ' . $ultima;
    }

    private static function json(Response $response, mixed $datos): Response
    {
        $response->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
