<?php

declare(strict_types=1);

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CategoriasController;
use App\Http\Controllers\ContenidoController;
use App\Http\Controllers\FeriaController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MigrateController;
use App\Http\Controllers\TakeoutController;
use App\Http\Controllers\TextosWebController;
use App\Http\Middleware\CsrfMiddleware;
use App\Http\Middleware\MarcoAdmin;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireTakeoutToken;
use App\Http\Middleware\SessionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return function (App $app): void {
    // Sitio público
    $app->get('/', [LandingController::class, 'index']);
    $app->get('/catalogo', [CatalogoController::class, 'index']);
    // `producto` queda reservado para el detalle (/catalogo/producto/{slug}): no es una Categoría
    $app->get('/catalogo/producto/{slug:[a-z0-9-]+}', [CatalogoController::class, 'creacion']);
    $app->get('/catalogo/{categoria:(?!producto(?:/|$))[a-z0-9-]+}[/{subcategoria:[a-z0-9-]+}]', [CatalogoController::class, 'categoria']);
    $app->get('/feria.ics', [FeriaController::class, 'calendario']);

    // Admin (los middleware corren de abajo hacia arriba: sesión → CSRF → marco → login).
    // Cada pantalla tiene nombre 'admin.<algo>': la navegación lo usa para el link y el ítem activo.
    // Las pantallas sin datos propios usan AdminController::pantalla, que dibuja admin/<algo>.twig.
    $app->group('/admin', function (RouteCollectorProxy $admin) {
        $admin->get('/login', [AuthController::class, 'showLogin']);
        $admin->post('/login', [AuthController::class, 'login']);
        $admin->post('/logout', [AuthController::class, 'logout']);

        $admin->group('', function (RouteCollectorProxy $private) {
            $private->get('', [AdminController::class, 'index']);
            $private->get('/creaciones', [AdminController::class, 'pantalla'])->setName('admin.creaciones');
            $private->get('/categorias', [CategoriasController::class, 'listado'])->setName('admin.categorias');
            $private->post('/categorias/orden', [CategoriasController::class, 'ordenar'])->setName('admin.categorias.orden');
            $private->get('/categorias/nueva', [CategoriasController::class, 'nueva'])->setName('admin.categorias.nueva');
            $private->post('/categorias/nueva', [CategoriasController::class, 'guardar'])->setName('admin.categorias.crear');
            $private->get('/categorias/{id:[0-9]+}', [CategoriasController::class, 'editar'])->setName('admin.categorias.editar');
            $private->post('/categorias/{id:[0-9]+}', [CategoriasController::class, 'guardar'])->setName('admin.categorias.guardar');
            $private->get('/contenido', [ContenidoController::class, 'editar'])->setName('admin.contenido');
            $private->post('/contenido', [ContenidoController::class, 'guardar'])->setName('admin.contenido.guardar');
            $private->get('/muestrario', [AdminController::class, 'muestrario'])->setName('admin.muestrario');
        })->add(RequireAdmin::class);
    })->add(MarcoAdmin::class)->add(CsrfMiddleware::class)->add(SessionMiddleware::class);

    // API del admin para el script local del Takeout: token en vez de sesión, sin CSRF (ver RequireTakeoutToken)
    $app->group('/admin/api/importaciones/takeout', function (RouteCollectorProxy $takeout) {
        $takeout->post('', [TakeoutController::class, 'abrir']);
        $takeout->get('/hashes', [TakeoutController::class, 'hashes']);
        $takeout->post('/{id:[0-9]+}/creaciones/{codigo}', [TakeoutController::class, 'subir']);
        $takeout->post('/{id:[0-9]+}/cerrar', [TakeoutController::class, 'cerrar']);
    })->add(RequireTakeoutToken::class);

    // Lo llama el workflow de deploy después de subir los archivos
    $app->post('/_migrate', [MigrateController::class, 'run']);
    // Se llama a mano, una vez, para la carga inicial de los textos web (ver README)
    $app->post('/_textos-web', [TextosWebController::class, 'cargar']);
};
