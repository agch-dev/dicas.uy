<?php

declare(strict_types=1);

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\MigrateController;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\SessionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app): void {
    // Sitio público
    $app->get('/', [GalleryController::class, 'index']);
    $app->get('/producto/{slug}', [GalleryController::class, 'show']);

    // Admin (los middleware corren de abajo hacia arriba: sesión → CSRF → login)
    $app->group('/admin', function (RouteCollectorProxy $admin) {
        $admin->get('/login', [AuthController::class, 'showLogin']);
        $admin->post('/login', [AuthController::class, 'login']);
        $admin->post('/logout', [AuthController::class, 'logout']);

        $admin->group('', function (RouteCollectorProxy $private) {
            $private->get('', [AdminController::class, 'index']);
            $private->post('/productos', [AdminController::class, 'store']);
            $private->post('/productos/{id:[0-9]+}/borrar', [AdminController::class, 'delete']);
        })->add(RequireAdmin::class);
    })->add(CsrfMiddleware::class)->add(SessionMiddleware::class);

    // Lo llama el workflow de deploy después de subir los archivos
    $app->post('/_migrate', [MigrateController::class, 'run']);
};
