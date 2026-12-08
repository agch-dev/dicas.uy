<?php

declare(strict_types=1);

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\FeriaController;
use App\Http\Controllers\MigrateController;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\SessionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app): void {
    // Sitio público
    $app->get('/catalogo', [CatalogoController::class, 'index']);
    // `producto` queda reservado para el detalle (/catalogo/producto/{slug}): no es una Categoría
    $app->get('/catalogo/{categoria:(?!producto(?:/|$))[a-z0-9-]+}[/{subcategoria:[a-z0-9-]+}]', [CatalogoController::class, 'categoria']);
    $app->get('/feria.ics', [FeriaController::class, 'calendario']);

    // Admin (los middleware corren de abajo hacia arriba: sesión → CSRF → login)
    $app->group('/admin', function (RouteCollectorProxy $admin) {
        $admin->get('/login', [AuthController::class, 'showLogin']);
        $admin->post('/login', [AuthController::class, 'login']);
        $admin->post('/logout', [AuthController::class, 'logout']);

        $admin->group('', function (RouteCollectorProxy $private) {
            $private->get('', [AdminController::class, 'index']);
            $private->get('/creaciones', [AdminController::class, 'creaciones']);
            $private->get('/categorias', [AdminController::class, 'categorias']);
            $private->get('/contenido', [AdminController::class, 'contenido']);
            $private->get('/componentes', [AdminController::class, 'componentes']);
        })->add(RequireAdmin::class);
    })->add(CsrfMiddleware::class)->add(SessionMiddleware::class);

    // Lo llama el workflow de deploy después de subir los archivos
    $app->post('/_migrate', [MigrateController::class, 'run']);
};
