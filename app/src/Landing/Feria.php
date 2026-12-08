<?php

declare(strict_types=1);

namespace App\Landing;

use App\Sitio;

/**
 * Lo que se deriva de la sección `feria` del contenido de la landing: nada de esto se escribe a mano.
 */
final class Feria
{
    // En minúscula: solo el primero de una frase lleva mayúscula ("Vie 20 a dom 22")
    private const DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    private const DIAS_COMPLETOS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    private const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];

    /** @param array{titulo: string, dias: list<array{fecha: string, abre: string, cierra: string}>, calle: string, esquina?: string, barrio: string, mapa_url?: string} $feria */
    public function __construct(private array $feria, private Sitio $sitio)
    {
    }

    /** "Feria Navideña 2026": título de la sección, nombre en schema y en el .ics */
    public function tituloConAnio(): string
    {
        return "{$this->feria['titulo']} {$this->anio()}";
    }

    /** "Feria 2026", para el menú */
    public function menu(): string
    {
        return "Feria {$this->anio()}";
    }

    /** El link del menú de todo el sitio ("Feria 2026"), o null si hoy no hay Feria (ver hayFeria) */
    public function menuHoy(string $modo, \DateTimeImmutable $ahora): ?string
    {
        return $this->hayFeria($modo, $ahora) ? $this->menu() : null;
    }

    /** "Feria Navideña · 20, 21 y 22 de noviembre": la etiqueta de la Portada con Feria */
    public function etiquetaPortada(): string
    {
        return "{$this->feria['titulo']} · {$this->fechasEnTexto()}";
    }

    /** "20, 21 y 22 de noviembre": las fechas de la etiqueta, solas (el formulario del admin las muestra bajo los días) */
    public function fechasEnTexto(): string
    {
        // Cada día va con su número; el mes se nombra al cerrar los días de ese mes
        $partes = [];
        $fechas = $this->fechas();
        foreach ($fechas as $i => $fecha) {
            $ultimoDelMes = !isset($fechas[$i + 1]) || $fechas[$i + 1]->format('n') !== $fecha->format('n');
            $partes[] = $fecha->format('j') . ($ultimoDelMes ? ' de ' . self::mes($fecha) : '');
        }

        return self::lista($partes);
    }

    /** "22 nov": el último día, abreviado */
    public function ultimoDiaCorto(): string
    {
        $fechas = $this->fechas();
        $ultima = end($fechas);

        return $ultima->format('j') . ' ' . mb_substr(self::mes($ultima), 0, 3);
    }

    /** @return array{principal: string, secundario: string} el dato de fechas de la Portada con Feria: "Vie 20 a dom 22" / "de noviembre" */
    public function datoFechas(): array
    {
        $fechas = $this->fechas();
        $primera = $fechas[0];
        $ultima = end($fechas);

        $dias = array_map(fn (\DateTimeImmutable $fecha) => self::DIAS[(int) $fecha->format('w')] . ' ' . $fecha->format('j'), $fechas);
        $principal = count($fechas) > 1 && $this->sonConsecutivos()
            ? "{$dias[0]} a " . end($dias)
            : self::lista($dias);

        $secundario = 'de ' . self::mes($primera);
        if ($ultima->format('n') !== $primera->format('n')) {
            $secundario .= ' a ' . self::mes($ultima);
        }

        return ['principal' => self::mayuscula($principal), 'secundario' => $secundario];
    }

    /** @return array{principal: string, secundario: string} el dato de dirección de la Portada con Feria: "Yacó 1478" / "esq. Almería, Malvín" */
    public function datoDireccion(): array
    {
        return [
            'principal' => $this->feria['calle'],
            'secundario' => $this->esquina() !== '' ? "esq. {$this->esquina()}, {$this->feria['barrio']}" : $this->feria['barrio'],
        ];
    }

    /** "Yacó 1478 esq. Almería, Malvín, Montevideo": para el .ics, el schema y la búsqueda de Maps */
    public function direccionCompleta(): string
    {
        return "{$this->calleConEsquina()}, {$this->barrioConCiudad()}";
    }

    /** "Yacó 1478 esq. Almería": la dirección grande de «Dónde» y el lugar en el schema */
    public function calleConEsquina(): string
    {
        return $this->esquina() !== '' ? "{$this->feria['calle']} esq. {$this->esquina()}" : $this->feria['calle'];
    }

    /** "Malvín, Montevideo": debajo de la dirección en «Dónde» */
    public function barrioConCiudad(): string
    {
        return "{$this->feria['barrio']}, {$this->sitio->ciudad()}";
    }

    /** Nombre base de la imagen del folleto (ver Imagen) */
    public function folleto(): string
    {
        return $this->feria['folleto'];
    }

    /** El link de Maps cargado o, si no hay, una búsqueda de la dirección completa */
    public function mapaUrl(): string
    {
        return ($this->feria['mapa_url'] ?? '') !== ''
            ? $this->feria['mapa_url']
            : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($this->direccionCompleta());
    }

    /**
     * Cada día listo para mostrar en los horarios de la sección Feria: "20" / "Viernes" / "de noviembre" / "17 a 20 hs",
     * con la apertura y el cierre en Montevideo (para el schema y el .ics).
     * @return list<array{numero: string, nombre: string, mes: string, horario: string, abre: \DateTimeImmutable, cierra: \DateTimeImmutable}>
     */
    public function dias(): array
    {
        $zona = new \DateTimeZone($this->sitio->zonaHoraria);

        return array_map(function (array $dia) use ($zona): array {
            $abre = new \DateTimeImmutable("{$dia['fecha']} {$dia['abre']}", $zona);
            $cierra = new \DateTimeImmutable("{$dia['fecha']} {$dia['cierra']}", $zona);

            return [
                'numero' => $abre->format('j'),
                'nombre' => self::DIAS_COMPLETOS[(int) $abre->format('w')],
                'mes' => 'de ' . self::mes($abre),
                'horario' => self::horaCorta($abre) . ' a ' . self::horaCorta($cierra) . ' hs',
                'abre' => $abre,
                'cierra' => $cierra,
            ];
        }, $this->feria['dias']);
    }

    /**
     * Si la landing muestra la versión con Feria. En modo `auto`, hasta el último día inclusive (en Montevideo).
     * Depende de la hora, así que se resuelve en cada pedido y no se guarda en el snapshot.
     */
    public function hayFeria(string $modo, \DateTimeImmutable $ahora): bool
    {
        return match ($modo) {
            'feria' => true,
            'sin feria' => false,
            'auto' => $ahora->setTimezone(new \DateTimeZone($this->sitio->zonaHoraria))->format('Y-m-d') <= end($this->feria['dias'])['fecha'],
            default => throw new \InvalidArgumentException("Modo desconocido: «{$modo}» (tiene que ser uno de Validacion::MODOS)"),
        };
    }

    private function esquina(): string
    {
        return $this->feria['esquina'] ?? '';
    }

    private function anio(): string
    {
        return substr($this->feria['dias'][0]['fecha'], 0, 4);
    }

    /** @return list<\DateTimeImmutable> */
    private function fechas(): array
    {
        return array_map(
            fn (array $dia) => new \DateTimeImmutable($dia['fecha'], new \DateTimeZone($this->sitio->zonaHoraria)),
            $this->feria['dias'],
        );
    }

    private function sonConsecutivos(): bool
    {
        $fechas = $this->fechas();
        for ($i = 1; $i < count($fechas); $i++) {
            if ($fechas[$i - 1]->modify('+1 day')->format('Y-m-d') !== $fechas[$i]->format('Y-m-d')) {
                return false;
            }
        }

        return true;
    }

    /** ['a', 'b', 'c'] → "a, b y c" */
    private static function lista(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes ? implode(', ', $partes) . " y {$ultima}" : $ultima;
    }

    /** 17:00 → "17", 17:30 → "17:30" */
    private static function horaCorta(\DateTimeImmutable $hora): string
    {
        return $hora->format('i') === '00' ? $hora->format('G') : $hora->format('G:i');
    }

    private static function mes(\DateTimeImmutable $fecha): string
    {
        return self::MESES[(int) $fecha->format('n') - 1];
    }

    private static function mayuscula(string $texto): string
    {
        return mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
    }
}
