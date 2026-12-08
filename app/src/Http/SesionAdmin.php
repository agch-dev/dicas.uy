<?php

declare(strict_types=1);

namespace App\Http;

use Closure;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Si quien pide una página pública tiene sesión de admin. Las páginas públicas no abren sesión:
 * se lee (y se cierra enseguida) solo si el pedido trae la cookie de sesión.
 */
final class SesionAdmin
{
    /** @param ?Closure(): array $leer devuelve los datos de la sesión; por defecto, los de la sesión de PHP */
    public function __construct(private ?Closure $leer = null)
    {
    }

    public function activa(ServerRequestInterface $request): bool
    {
        if (!isset($request->getCookieParams()[session_name()])) {
            return false;
        }

        $sesion = $this->leer !== null ? ($this->leer)() : self::leerSesion();

        return !empty($sesion['admin']);
    }

    private static function leerSesion(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start(['read_and_close' => true, 'use_strict_mode' => true]);
        }

        return $_SESSION ?? [];
    }
}
