<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Images\Miniaturas;
use App\Migrator;
use App\Settings;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpForbiddenException;

/** Lo que corre el deploy en el hosting (no hay consola), con un token secreto: las migraciones y la regeneración de miniaturas. */
final class MigrateController
{
    public function __construct(private Migrator $migrator, private Miniaturas $miniaturas, private Settings $settings)
    {
    }

    public function run(Request $request, Response $response): Response
    {
        $this->autorizar($request);

        return self::json($response, ['applied' => $this->migrator->run()]);
    }

    /** Una tanda de miniaturas, a partir de `?desde=` (ver Miniaturas::regenerar). Se repite con `siguiente` hasta que da null. */
    public function miniaturas(Request $request, Response $response): Response
    {
        $this->autorizar($request);

        return self::json($response, $this->miniaturas->regenerar((int) ($request->getQueryParams()['desde'] ?? 0)));
    }

    private function autorizar(Request $request): void
    {
        $token = $request->getHeaderLine('X-Migrate-Token');
        if ($this->settings->migrateToken === '' || !hash_equals($this->settings->migrateToken, $token)) {
            throw new HttpForbiddenException($request);
        }
    }

    private static function json(Response $response, array $datos): Response
    {
        $response->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
