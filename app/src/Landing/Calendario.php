<?php

declare(strict_types=1);

namespace App\Landing;

use App\Sitio;

/**
 * El calendario (.ics) de la Feria que baja el botón «Agendar»: un evento por día.
 * Mismo formato que el agendar.php de la landing anterior. No mira si la Feria ya pasó.
 */
final class Calendario
{
    private const DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

    private Feria $derivada;

    /** @param array{titulo: string, dias: list<array{fecha: string, abre: string, cierra: string}>, calle: string, esquina?: string, barrio: string, mapa_url?: string} $feria */
    public function __construct(private array $feria, private Sitio $sitio)
    {
        $this->derivada = new Feria($feria, $sitio);
    }

    /** "feria-dicas-2026-11-20.ics" */
    public function nombreArchivo(): string
    {
        return "feria-dicas-{$this->feria['dias'][0]['fecha']}.ics";
    }

    /** @param \DateTimeImmutable $ahora va en el DTSTAMP de cada evento */
    public function ics(\DateTimeImmutable $ahora): string
    {
        $titulo = $this->derivada->tituloConAnio();
        $lineas = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//DICAS//Feria//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::texto($titulo),
        ];

        $zona = new \DateTimeZone($this->sitio->zonaHoraria);
        foreach ($this->feria['dias'] as $dia) {
            $abre = new \DateTimeImmutable("{$dia['fecha']} {$dia['abre']}", $zona);
            $cierra = new \DateTimeImmutable("{$dia['fecha']} {$dia['cierra']}", $zona);
            $descripcion = self::DIAS[(int) $abre->format('w')] . " {$abre->format('j')}, "
                . self::hora($abre) . ' a ' . self::hora($cierra) . " hs. Instagram: @{$this->sitio->instagram}";

            array_push(
                $lineas,
                'BEGIN:VEVENT',
                "UID:feria-{$abre->format('Ymd')}@dicas.uy",
                'DTSTAMP:' . self::utc($ahora),
                'DTSTART:' . self::utc($abre),
                'DTEND:' . self::utc($cierra),
                'SUMMARY:' . self::texto("{$titulo} · DICAS"),
                'LOCATION:' . self::texto($this->derivada->direccionCompleta()),
                'DESCRIPTION:' . self::texto($descripcion),
                'URL:' . $this->derivada->mapaUrl(),
                'END:VEVENT',
            );
        }
        $lineas[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::plegar(...), $lineas)) . "\r\n";
    }

    private static function utc(\DateTimeImmutable $fecha): string
    {
        return $fecha->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /** '17:00' → '17', '19:30' → '19:30' */
    private static function hora(\DateTimeImmutable $hora): string
    {
        return $hora->format('i') === '00' ? $hora->format('G') : $hora->format('G:i');
    }

    /** Escapa lo que el formato .ics trata como especial */
    private static function texto(string $texto): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $texto);
    }

    /** Corta las líneas de más de 75 bytes (la continuación empieza con un espacio) sin partir una letra UTF-8 */
    private static function plegar(string $linea): string
    {
        $partes = [];
        while (strlen($linea) > 75) {
            $corte = 75;
            // Los bytes 10xxxxxx son la continuación de una letra: se corta antes de que empiece
            while ((ord($linea[$corte]) & 0xC0) === 0x80) {
                $corte--;
            }
            $partes[] = substr($linea, 0, $corte);
            $linea = ' ' . substr($linea, $corte);
        }
        $partes[] = $linea;

        return implode("\r\n", $partes);
    }
}
