<?php

declare(strict_types=1);

use App\Admin\Navegacion;
use App\Catalogo;
use App\Database;
use App\Images\ImageStore;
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
$container->set(Sitio::class, fn () => Sitio::load(__DIR__ . '/sitio.php'));
// La landing lee el snapshot sin abrir conexión a la base: el PDO se pide solo si hay que regenerarlo
$container->set(Contenido::class, fn (Container $c) => new Contenido(fn () => $c->get(PDO::class), __DIR__ . '/var/landing.php'));
$container->set(Navegacion::class, fn (Container $c) => new Navegacion(
    fn () => $c->get(Catalogo::class)->total(),
    fn () => false, // la Importación pendiente llega con las pantallas de la Importación (#33)
));
$container->set(Twig::class, fn (Container $c) => Vistas::crear(
    $c->get(Sitio::class),
    $basePath,
    $settings->debug ? false : __DIR__ . '/cache/twig',
));

AppFactory::setContainer($container);
$app = AppFactory::create();
$app->setBasePath($basePath);

$app->addRoutingMiddleware();
(require __DIR__ . '/routes.php')($app);
$app->addErrorMiddleware($settings->debug, true, true);

return $app;
