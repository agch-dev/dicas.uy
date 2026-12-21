<?php

declare(strict_types=1);

namespace Tests;

use App\Formato;
use PHPUnit\Framework\TestCase;

final class FormatoTest extends TestCase
{
    public function testLasFechasSeEscribenEnCastellano(): void
    {
        $this->assertSame('14 dic 2026, 11:20', Formato::fechaYHora('2026-12-14 11:20:00'));
        $this->assertSame('2 set', Formato::fechaCorta('2026-09-02 08:00:00'));
    }

    public function testLosPlazosSeDicenConPalabras(): void
    {
        $this->assertSame('recién', Formato::hace(0));
        $this->assertSame('hace 1 minuto', Formato::hace(1));
        $this->assertSame('hace 2 horas', Formato::hace(125));
        $this->assertSame('hace 3 días', Formato::hace(3 * 24 * 60));
        $this->assertSame('en 21 horas', Formato::dentroDe(1315));
        $this->assertSame('en menos de un minuto', Formato::dentroDe(0));
    }

    public function testCantidadesYListas(): void
    {
        $this->assertSame('1 Creación', Formato::cantidad(1, 'Creación', 'Creaciones'));
        $this->assertSame('0 Creaciones', Formato::cantidad(0, 'Creación', 'Creaciones'));
        $this->assertSame('a', Formato::enumerar(['a']));
        $this->assertSame('a y b', Formato::enumerar(['a', 'b']));
        $this->assertSame('a, b y c', Formato::enumerar([2 => 'a', 5 => 'b', 9 => 'c']));
        $this->assertSame('a, b o c', Formato::enumerar(['a', 'b', 'c'], 'o'));
        $this->assertSame('Publicada u Oculta', Formato::enumerar(['Publicada', 'Oculta'], 'o'));
    }

    public function testUnTextoDeVariasLineasEnUnaSola(): void
    {
        $this->assertSame('$ 300 c/u', Formato::enUnaLinea('$ 300 c/u'));
        $this->assertSame('1 x $300 / 5 x $250 c/u', Formato::enUnaLinea("1 x \$300 \r\n\n 5 x \$250 c/u\n"));
        $this->assertSame('', Formato::enUnaLinea(null));
    }
}
