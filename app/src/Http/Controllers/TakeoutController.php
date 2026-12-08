<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Importacion\ImportacionNoPendiente;
use App\Importacion\Motor;
use App\Importacion\Takeout;
use DomainException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * La API de la Importación de fotos que llama el script local: abre la Importación, le pide al servidor los hashes
 * que ya tiene, sube el conjunto de cada Creación y la cierra, que arma el plan para la vista previa del admin.
 * Aplicarla o descartarla queda para el admin. Responde JSON; los errores van en `error`.
 */
final class TakeoutController
{
    public function __construct(private Motor $motor, private Takeout $takeout)
    {
    }

    /** Abre una Importación del Takeout y descarta la pendiente anterior, con sus archivos. */
    public function abrir(Request $request, Response $response): Response
    {
        $id = $this->motor->abrir(Motor::TAKEOUT, null, Takeout::AUTOR);

        return self::json($response->withStatus(201), ['id' => $id]);
    }

    public function hashes(Request $request, Response $response): Response
    {
        return self::json($response, $this->takeout->hashes() ?: new \stdClass());
    }

    /** Recibe `medios[i][tipo]`, `medios[i][hash]` y, si hacen falta, los archivos `medios[i][<campo>]` (ver Takeout::ARCHIVOS). */
    public function subir(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        if ($error = $this->noEsDelTakeout($response, $id)) {
            return $error;
        }

        $medios = ((array) $request->getParsedBody())['medios'] ?? null;
        try {
            $aviso = $this->motor->conPendiente($id, function (array $importacion) use ($id, $args, $medios, $request) {
                if ($importacion['vista_previa']['cerrada'] ?? false) {
                    throw new ImportacionNoPendiente("La Importación {$id} ya está cerrada: abrí otra para subir más.");
                }

                return $this->takeout->subir($id, $args['codigo'], $medios, $request->getUploadedFiles()['medios'] ?? []);
            });
        } catch (ImportacionNoPendiente $e) {
            return self::noPendiente($response, $e);
        } catch (DomainException $e) {
            return self::json($response->withStatus(422), ['error' => $e->getMessage()]);
        }

        return self::json($response, ['codigo' => $args['codigo'], 'medios' => count($medios)] + ($aviso === null ? [] : ['aviso' => $aviso]));
    }

    /**
     * Arma el plan con lo subido (el conjunto de medios de cada Creación es un solo valor) y deja la Importación
     * cerrada, lista para la vista previa: ya no recibe más subidas. Cerrarla otra vez vuelve a armar el plan.
     */
    public function cerrar(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];
        if ($error = $this->noEsDelTakeout($response, $id)) {
            return $error;
        }

        try {
            $this->motor->conPendiente($id, fn () => $this->motor->planear($id, $this->takeout->lectura($id)));
        } catch (ImportacionNoPendiente $e) {
            return self::noPendiente($response, $e);
        }
        $plan = array_filter(
            $this->motor->importacion($id)['vista_previa']['creaciones'],
            fn (array $creacion) => $creacion['tipo'] !== Motor::NO_ESTA,
        );

        return self::json($response, [
            'id' => $id,
            'creaciones' => array_map(fn (array $creacion) => $creacion['tipo'], $plan) ?: new \stdClass(),
            'errores' => array_filter(array_map(fn (array $creacion) => $creacion['errores'] ?? null, $plan)) ?: new \stdClass(),
        ]);
    }

    /** La respuesta 404 si la Importación no existe o no es del Takeout; null si lo es. */
    private function noEsDelTakeout(Response $response, int $id): ?Response
    {
        $importacion = $this->motor->importacion($id);
        if ($importacion === null || $importacion['fuente'] !== Motor::TAKEOUT) {
            return self::json($response->withStatus(404), ['error' => "No existe la Importación del Takeout {$id}."]);
        }

        return null;
    }

    private static function noPendiente(Response $response, ImportacionNoPendiente $e): Response
    {
        return self::json($response->withStatus(409), ['error' => $e->getMessage()]);
    }

    private static function json(Response $response, mixed $datos): Response
    {
        $response->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
