<?php

declare(strict_types=1);

use App\Admin\Navegacion;
use App\Cambios;
use App\Catalogo;
use App\Categorias;
use App\Creaciones;
use App\Database;
use App\Http\Controllers\CategoriasController;
use App\Http\Controllers\ContenidoController;
use App\Http\Controllers\CreacionesController;
use App\Images\ImageStore;
use App\Importacion\Motor;
use App\Importacion\Takeout;
use App\Importacion\VistaPrevia;
use App\Landing\Contenido;
use App\Migrator;
use App\Settings;
use App\Sitio;
use App\Vistas;
use DI\Container;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Views\Twig;

require __DIR__ . '/vendor/autoload.php';

$settings = Settings::load(__DIR__ . '/config.php');

// URL donde vive el sitio: '' en la raíz del dominio, '/galeria' si está en una subcarpeta
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$publicDir = dirname($_SERVER['SCRIPT_FILENAME']);

$container = new Container();
$container->set(Settings::class, $settings);
$container->set(PDO::class, fn () => Database::connect($settings->db));
$container->set(Migrator::class, fn (Container $c) => new Migrator($c->get(PDO::class), __DIR__ . '/migrations'));
$container->set(ImageStore::class, fn () => new ImageStore($publicDir . '/uploads'));
// Los archivos que sube el script del Takeout esperan en var/takeout hasta que se aplica la Importación
$container->set(Takeout::class, fn (Container $c) => new Takeout($c->get(PDO::class), $publicDir . '/uploads', __DIR__ . '/var/takeout'));
// Cada Importación aplicada regenera una vez el snapshot de la landing (las cantidades de sus tarjetas)
$container->set(Motor::class, fn (Container $c) => new Motor(
    $c->get(PDO::class),
    [Motor::TAKEOUT => $c->get(Takeout::class)],
    fn () => $c->get(Contenido::class)->regenerar(),
));
$container->set(Sitio::class, fn () => Sitio::load(__DIR__ . '/sitio.php'));
// La landing lee el snapshot sin abrir conexión a la base: el PDO se pide solo si hay que regenerarlo
$container->set(Contenido::class, fn (Container $c) => new Contenido(fn () => $c->get(PDO::class), __DIR__ . '/var/landing.php'));
$container->set(ContenidoController::class, fn (Container $c) => new ContenidoController(
    $c->get(Twig::class),
    $c->get(Contenido::class),
    new ImageStore($publicDir . '/uploads/landing'),
    $c->get(Sitio::class),
    fn () => $c->get(Catalogo::class)->categorias(),
    fn () => $c->get(Categorias::class)->todas(),
));
// La imagen 5:2 de cada Categoría (imagen_categoria() en las vistas)
$container->set(CategoriasController::class, fn (Container $c) => new CategoriasController(
    $c->get(Twig::class),
    $c->get(Categorias::class),
    new ImageStore($publicDir . '/uploads/categorias'),
    $c->get(Contenido::class),
));
$container->set(Navegacion::class, fn (Container $c) => new Navegacion(
    fn () => $c->get(Catalogo::class)->total(),
    fn () => VistaPrevia::avisos($c->get(Motor::class)),
));
$container->set(CreacionesController::class, fn (Container $c) => new CreacionesController(
    $c->get(Twig::class),
    $c->get(Creaciones::class),
    $c->get(Catalogo::class),
    $c->get(Cambios::class),
    $c->get(Contenido::class),
    fn () => $c->get(Motor::class)->anteriores(),
    $publicDir . '/uploads',
    $c->get(ImageStore::class),
));
$container->set(Twig::class, fn (Container $c) => Vistas::crear(
    $c->get(Sitio::class),
    $basePath,
    $settings->debug ? false : __DIR__ . '/cache/twig',
    $publicDir . '/uploads',
));

AppFactory::setContainer($container);
$app = AppFactory::create();
$app->setBasePath($basePath);

$app->addRoutingMiddleware();
(require __DIR__ . '/routes.php')($app);
$app->addErrorMiddleware($settings->debug, true, true);

return $app;
