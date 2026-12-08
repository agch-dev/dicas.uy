<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Redirect;
use App\Settings;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

final class AuthController
{
    public function __construct(private Settings $settings, private Twig $view)
    {
    }

    public function showLogin(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'admin/login.twig');
    }

    public function login(Request $request, Response $response): Response
    {
        $password = (string) (((array) $request->getParsedBody())['password'] ?? '');

        if (!password_verify($password, $this->settings->adminPasswordHash)) {
            sleep(1); // frena a quien pruebe claves en masa
            return $this->view->render($response->withStatus(401), 'admin/login.twig', [
                'error' => 'La clave no es correcta.',
            ]);
        }

        session_regenerate_id(true);
        $_SESSION['admin'] = true;

        return Redirect::to($request, '/admin');
    }

    public function logout(Request $request, Response $response): Response
    {
        $_SESSION = [];
        session_regenerate_id(true);

        return Redirect::to($request, '/admin/login');
    }
}
