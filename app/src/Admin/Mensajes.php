<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Mensajes de guardado y de error del admin que tienen que sobrevivir a una redirección
 * (guardar → redirigir → mostrar). Viven en la sesión hasta que el marco los muestra, una sola vez.
 */
final class Mensajes
{
    public static function exito(string $texto): void
    {
        $_SESSION['mensajes'][] = ['tipo' => 'exito', 'texto' => $texto];
    }

    public static function error(string $texto): void
    {
        $_SESSION['mensajes'][] = ['tipo' => 'error', 'texto' => $texto];
    }

    /** @return list<array{tipo: 'exito'|'error', texto: string}> los pendientes, que dejan de estarlo */
    public static function sacar(): array
    {
        $mensajes = $_SESSION['mensajes'] ?? [];
        unset($_SESSION['mensajes']);

        return $mensajes;
    }
}
