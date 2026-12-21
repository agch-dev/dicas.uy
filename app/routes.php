<?php

declare(strict_types=1);

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CategoriasController;
use App\Http\Controllers\ContenidoController;
use App\Http\Controllers\CreacionesController;
use App\Http\Controllers\FeriaController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\IntrosController;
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
    // `buscar` también queda reservado: no es una Categoría
    $app->get('/catalogo/buscar', [CatalogoController::class, 'buscar']);
    // `producto` queda reservado para el detalle (/catalogo/producto/{slug}): no es una Categoría
    $app->get('/catalogo/producto/{slug:[a-z0-9-]+}', [CatalogoController::class, 'creacion']);
    $app->get('/catalogo/{categoria:(?!(?:producto|buscar)(?:/|$))[a-z0-9-]+}[/{subcategoria:[a-z0-9-]+}]', [CatalogoController::class, 'categoria']);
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
            $private->get('/creaciones', [CreacionesController::class, 'listado'])->setName('admin.creaciones');
            $private->get('/creaciones/nueva', [CreacionesController::class, 'nueva'])->setName('admin.creaciones.nueva');
            $private->post('/creaciones/nueva', [CreacionesController::class, 'guardar'])->setName('admin.creaciones.crear');
            // Por id y no por Código, que se puede cambiar
            $private->get('/creaciones/{id:[0-9]+}', [CreacionesController::class, 'editar'])->setName('admin.creaciones.editar');
            $private->post('/creaciones/{id:[0-9]+}', [CreacionesController::class, 'guardar'])->setName('admin.creaciones.guardar');
            $private->get('/creaciones/{id:[0-9]+}/historial', [CreacionesController::class, 'historial'])->setName('admin.creaciones.historial');
            $private->get('/creaciones/{id:[0-9]+}/fotos', [CreacionesController::class, 'fotos'])->setName('admin.creaciones.fotos');
            $private->post('/creaciones/{id:[0-9]+}/fotos', [CreacionesController::class, 'guardarFotos'])->setName('admin.creaciones.fotos.guardar');
            $private->post('/creaciones/{id:[0-9]+}/fotos/subir', [CreacionesController::class, 'subirFoto'])->setName('admin.creaciones.fotos.subir');
            $private->get('/creaciones/importacion', [ImportacionController::class, 'vistaPrevia'])->setName('admin.creaciones.importacion');
            $private->get('/creaciones/importacion/subir', [ImportacionController::class, 'formulario'])->setName('admin.creaciones.importacion.subir');
            $private->post('/creaciones/importacion/subir', [ImportacionController::class, 'subir'])->setName('admin.creaciones.importacion.subida');
            $private->get('/creaciones/importacion/anteriores', [ImportacionController::class, 'anteriores'])->setName('admin.creaciones.importacion.anteriores');
            $private->get('/creaciones/importacion/{id:[0-9]+}', [ImportacionController::class, 'ver'])->setName('admin.creaciones.importacion.ver');
            $private->post('/creaciones/importacion/{id:[0-9]+}/seleccion', [ImportacionController::class, 'seleccion'])->setName('admin.creaciones.importacion.seleccion');
            $private->post('/creaciones/importacion/{id:[0-9]+}/aplicar', [ImportacionController::class, 'aplicar'])->setName('admin.creaciones.importacion.aplicar');
            $private->post('/creaciones/importacion/{id:[0-9]+}/descartar', [ImportacionController::class, 'descartar'])->setName('admin.creaciones.importacion.descartar');
            // Las miniaturas de lo que subió el script del Takeout, que espera fuera de public/ hasta aplicarse
            $private->get('/creaciones/importacion/{id:[0-9]+}/medios/{codigo}/{posicion:[0-9]+}', [ImportacionController::class, 'medio'])->setName('admin.creaciones.importacion.medio');
            $private->get('/categorias', [CategoriasController::class, 'listado'])->setName('admin.categorias');
            $private->post('/categorias/orden', [CategoriasController::class, 'ordenar'])->setName('admin.categorias.orden');
            $private->get('/categorias/nueva', [CategoriasController::class, 'nueva'])->setName('admin.categorias.nueva');
            $private->post('/categorias/nueva', [CategoriasController::class, 'guardar'])->setName('admin.categorias.crear');
            $private->get('/categorias/{id:[0-9]+}', [CategoriasController::class, 'editar'])->setName('admin.categorias.editar');
            $private->post('/categorias/{id:[0-9]+}', [CategoriasController::class, 'guardar'])->setName('admin.categorias.guardar');
            $private->get('/contenido', [ContenidoController::class, 'editar'])->setName('admin.contenido');
            $private->post('/contenido', [ContenidoController::class, 'guardar'])->setName('admin.contenido.guardar');
            // La intro de una Categoría, o de una de sus Subcategorías, que se elige en Contenido del sitio → Catálogo
            $private->get('/contenido/intros/{categoria:[0-9]+}[/{subcategoria:[0-9]+}]', [IntrosController::class, 'editar'])->setName('admin.contenido.intro');
            $private->post('/contenido/intros/{categoria:[0-9]+}[/{subcategoria:[0-9]+}]', [IntrosController::class, 'guardar'])->setName('admin.contenido.intro.guardar');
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

    // Los llama el workflow de deploy después de subir los archivos
    $app->post('/_migrate', [MigrateController::class, 'run']);
    $app->post('/_miniaturas', [MigrateController::class, 'miniaturas']);
    // Se llama a mano, una vez, para la carga inicial de los textos web (ver README)
    $app->post('/_textos-web', [TextosWebController::class, 'cargar']);
};
