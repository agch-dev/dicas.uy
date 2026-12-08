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

    /** @var ?list<array> */
    private ?array $pendientes = null;

    private ?RouteParserInterface $rutas = null;

    private ?string $rutaActual = null;

    /**
     * @param Closure(): int $totalCreaciones
     * @param Closure(): list<array> $importacionesPendientes las Importaciones empezadas sin aplicar ni descartar (una
     *        por fuente como mucho), cada una como la resume VistaPrevia::aviso: también las muestra el aviso de Creaciones
     */
    public function __construct(private Closure $totalCreaciones, private Closure $importacionesPendientes)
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
        return $this->importacionesPendientes() !== [];
    }

    /** @return list<array> ver el constructor */
    public function importacionesPendientes(): array
    {
        return $this->pendientes ??= ($this->importacionesPendientes)();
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
        $pendientes = count($this->importacionesPendientes());

        return $pendientes > 0
            ? $pendientes . ($pendientes === 1 ? ' pendiente' : ' pendientes')
            : (string) ($this->total ??= ($this->totalCreaciones)());
    }
}
