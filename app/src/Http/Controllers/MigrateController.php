<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Migrator;
use App\Settings;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpForbiddenException;

/** Permite correr las migraciones en el hosting (no hay consola) con un token secreto. */
final class MigrateController
{
    public function __construct(private Migrator $migrator, private Settings $settings)
    {
    }

    public function run(Request $request, Response $response): Response
    {
        $token = $request->getHeaderLine('X-Migrate-Token');
        if ($this->settings->migrateToken === '' || !hash_equals($this->settings->migrateToken, $token)) {
            throw new HttpForbiddenException($request);
        }

        $response->getBody()->write(json_encode(['applied' => $this->migrator->run()]));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
