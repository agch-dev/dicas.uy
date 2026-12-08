<?php

declare(strict_types=1);

namespace App\Admin;

use Closure;
use Slim\Interfaces\RouteParserInterface;

/**
 * Los ítems de la navegación del admin (sidebar en computadora, panel en celular).
 * Cada ítem es el nombre de una ruta de Slim: su link sale de routes.php y queda activo en esa ruta
 * y en las que cuelgan de ella ('admin.creaciones.editar' marca Creaciones).
 * Los datos que muestra se piden recién cuando se dibuja el marco, y una sola vez.
 */
final class Navegacion
{
    private const ITEMS = [
        'admin.creaciones' => ['texto' => 'Creaciones', 'icono' => 'shirt'],
        'admin.categorias' => ['texto' => 'Categorías', 'icono' => 'tags'],
        'admin.contenido' => ['texto' => 'Contenido del sitio', 'icono' => 'template'],
    ];

    private ?int $total = null;

    private ?bool $pendiente = null;

    private ?RouteParserInterface $rutas = null;

    private ?string $rutaActual = null;

    /**
     * @param Closure(): int $totalCreaciones
     * @param Closure(): bool $importacionPendiente si hay una Importación empezada sin aplicar ni descartar
     */
    public function __construct(private Closure $totalCreaciones, private Closure $importacionPendiente)
    {
    }

    /** La misma navegación, vista desde la ruta del pedido (null si no tiene nombre). */
    public function enRuta(RouteParserInterface $rutas, ?string $rutaActual): self
    {
        $navegacion = clone $this;
        $navegacion->rutas = $rutas;
        $navegacion->rutaActual = $rutaActual;

        return $navegacion;
    }

    public function importacionPendiente(): bool
    {
        return $this->pendiente ??= ($this->importacionPendiente)();
    }

    /**
     * @return list<array{texto: string, href: string, icono: string, activo: bool, nota: ?string, aviso: bool}>
     *         `nota` va a la derecha del ítem; `aviso` la resalta en dorado
     */
    public function items(): array
    {
        $items = [];
        foreach (self::ITEMS as $ruta => $item) {
            $items[] = $item + [
                'href' => $this->rutas?->urlFor($ruta) ?? '',
                'activo' => $this->rutaActual !== null
                    && ($this->rutaActual === $ruta || str_starts_with($this->rutaActual, $ruta . '.')),
                'nota' => $ruta === 'admin.creaciones' ? $this->notaCreaciones() : null,
                'aviso' => $ruta === 'admin.creaciones' && $this->importacionPendiente(),
            ];
        }

        return $items;
    }

    private function notaCreaciones(): string
    {
        return $this->importacionPendiente() ? '1 pendiente' : (string) ($this->total ??= ($this->totalCreaciones)());
    }
}
