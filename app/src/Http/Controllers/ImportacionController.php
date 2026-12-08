<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\Mensajes;
use App\Catalogo;
use App\Formato;
use App\Http\Redirect;
use App\Importacion\Fuente;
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
use Throwable;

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

    /** La planilla real pesa menos de 1 MB; esto deja margen sin aceptar cualquier cosa. */
    private const MAX_BYTES_PLANILLA = 10 * 1024 * 1024;

    /** Lo que puede decir el navegador de un .ods: algunos no saben el tipo y mandan uno genérico. */
    private const MIMES_DEL_NAVEGADOR = ['application/vnd.oasis.opendocument.spreadsheet', 'application/octet-stream', 'application/zip', 'application/x-zip-compressed', ''];

    private const NO_ES_ODS = 'El archivo no es una planilla .ods.';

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
            'fuentes' => Fuente::TEXTOS,
            'filtro' => $filtro,
            'importacion' => $importacion,
            'nombre' => $importacion !== null ? Fuente::nombre($importacion) : null,
            'subida' => $importacion !== null ? Formato::fechaYHora($importacion['created_at']) : null,
            'contadores' => $vista?->contadores(),
            'grupos' => $vista?->grupos($filtro),
            'avisos_sueltos' => $vista?->avisosSueltos(),
            'resumen' => $vista?->resumen(),
            'otras_pendientes' => array_keys(array_diff_key($pendientes, [$fuente => true])),
            'anteriores' => $this->motor->cuantasAnteriores(),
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
        $maximo = intdiv(self::MAX_BYTES_PLANILLA, 1024 * 1024);
        $nombre = $subida instanceof UploadedFileInterface ? basename((string) $subida->getClientFilename()) : '';
        $error = match (true) {
            !$subida instanceof UploadedFileInterface, $subida->getError() === UPLOAD_ERR_NO_FILE => 'Elegí la planilla (.ods).',
            in_array($subida->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true),
            $subida->getSize() > self::MAX_BYTES_PLANILLA => "La planilla pesa demasiado: tiene que pesar menos de {$maximo} MB.",
            $subida->getError() !== UPLOAD_ERR_OK => 'No se pudo subir la planilla. Probá de nuevo.',
            strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'ods',
            !in_array((string) $subida->getClientMediaType(), self::MIMES_DEL_NAVEGADOR, true) => self::NO_ES_ODS,
            default => null,
        };
        if ($error !== null) {
            return $this->noSeSubio($response, $error);
        }

        $archivo = tempnam(sys_get_temp_dir(), 'planilla');
        if ($archivo === false) {
            return $this->noSeSubio($response, 'No se pudo preparar la lectura de la planilla. Probá de nuevo.');
        }
        try {
            $subida->moveTo($archivo);
            // Planilla::leer comprueba el tipo que declara el archivo, no solo el que dice el navegador
            $lectura = (new Planilla($this->catalogo->estructura()))->leer($archivo);
        } catch (DomainException $e) {
            return $this->noSeSubio($response, $e->getMessage());
        } catch (Throwable $e) {
            error_log('No se pudo leer la planilla subida: ' . $e);

            return $this->noSeSubio($response, 'No se pudo leer la planilla. Revisá que se abra bien y probá de nuevo.');
        } finally {
            @unlink($archivo);
        }
        $this->motor->abrir(Motor::PLANILLA, mb_substr($nombre, 0, 255), self::AUTOR, $lectura);

        return Redirect::to($request, self::RUTA . '?fuente=' . Motor::PLANILLA);
    }

    /**
     * Guarda en la pendiente lo que se marcó: `marcar[]`/`desmarcar[]` (Códigos de las casillas) y `tomar[]`/`mantener[]`
     * (Códigos en Discrepancia). Responde JSON con el resumen de la selección; 409 si ya no está pendiente.
     */
    public function seleccion(Request $request, Response $response, array $args): Response
    {
        $post = (array) $request->getParsedBody();
        $lista = fn (string $campo) => array_values(array_filter((array) ($post[$campo] ?? []), 'is_string'));

        try {
            $resumen = $this->motor->cambiarSeleccion((int) $args['id'], $lista('marcar'), $lista('desmarcar'), $lista('tomar'), $lista('mantener'));
        } catch (ImportacionNoPendiente $e) {
            return self::json($response->withStatus(409), ['error' => $e->getMessage()]);
        }

        return self::json($response, array_intersect_key($resumen, array_flip(['seleccionadas', 'elegibles', 'por_elegir'])));
    }

    /** Aplica la pendiente con la selección guardada (la lee el motor con la Importación bloqueada) y muestra su resumen. */
    public function aplicar(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $importacion = $this->motor->importacion($id) ?? throw new HttpNotFoundException($request);

        try {
            $resumen = $this->motor->aplicar($id);
        } catch (ImportacionNoPendiente $e) {
            Mensajes::error($e->getMessage());

            return Redirect::to($request, self::RUTA . '?fuente=' . $importacion['fuente']);
        }
        $partes = array_filter([
            $resumen['creadas'] ? Formato::cantidad($resumen['creadas'], 'Creación nueva', 'Creaciones nuevas') : null,
            $resumen['actualizadas'] ? Formato::cantidad($resumen['actualizadas'], 'actualizada', 'actualizadas') : null,
            $resumen['salteadas'] ? Formato::cantidad(count($resumen['salteadas']), 'salteada', 'salteadas') : null,
        ]);
        Mensajes::exito('Se aplicó la Importación: ' . ($partes ? Formato::enumerar($partes) : 'no cambió nada') . '.');

        return Redirect::to($request, self::RUTA . "/{$id}");
    }

    /** Descarta la pendiente. Con `volver=creaciones` (desde el aviso), vuelve al listado de Creaciones. */
    public function descartar(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        $importacion = $this->motor->importacion($id) ?? throw new HttpNotFoundException($request);
        try {
            $this->motor->descartar($id);
            Mensajes::exito('Se descartó la Importación de ' . Fuente::nombre($importacion) . '.');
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
                fn (array $importacion) => $importacion + [
                    'nombre' => Fuente::nombre($importacion),
                    'subida' => Formato::fechaYHora($importacion['created_at']),
                ],
                $this->motor->anteriores(),
            ),
        ]);
    }

    /** Una Importación anterior con su resumen y las Creaciones que se saltearon; la pendiente va a la vista previa. */
    public function ver(Request $request, Response $response, array $args): Response
    {
        $importacion = $this->motor->importacion((int) $args['id']) ?? throw new HttpNotFoundException($request);
        if ($importacion['estado'] === 'pendiente' && !$importacion['vencio']) {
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

        return $this->view->render($response, 'admin/importacion/ver.twig', [
            'importacion' => $importacion,
            'nombre' => Fuente::nombre($importacion),
            'subida' => Formato::fechaYHora($importacion['created_at']),
            'salteadas' => array_map(
                fn ($codigo, string $motivo) => ['codigo' => (string) $codigo, 'nombre' => $plan[$codigo]['nombre'] ?? null, 'motivo' => $motivo],
                array_keys($salteadas),
                $salteadas,
            ),
            'anteriores' => $this->motor->cuantasAnteriores(),
        ]);
    }

    /** La miniatura de un medio que subió el script del Takeout (ver Takeout::miniatura). */
    public function medio(Request $request, Response $response, array $args): Response
    {
        $ruta = $this->takeout->miniatura((int) $args['id'], (string) $args['codigo'], (int) $args['posicion']);
        $archivo = $ruta !== null ? @fopen($ruta, 'rb') : false;
        if ($archivo === false) {
            throw new HttpNotFoundException($request);
        }

        return $response
            ->withHeader('Content-Type', 'image/webp')
            ->withHeader('Cache-Control', 'private, max-age=3600')
            ->withBody(new Stream($archivo));
    }

    private function noSeSubio(Response $response, string $error): Response
    {
        return $this->view->render($response->withStatus(422), 'admin/importacion/subir.twig', ['errores' => ['planilla' => $error]]);
    }

    private static function json(Response $response, mixed $datos): Response
    {
        $response->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
