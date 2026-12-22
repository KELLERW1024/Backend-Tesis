<?php

namespace Tests\Unit;

use App\Services\CalculationService;
use PHPUnit\Framework\TestCase;

class ExaggerationsTest extends TestCase
{
    private const ESTUDIANTE = 'Los grupos no encuentran fácil un lugar cómodo. Cada vez más grupos buscan salir. Mis amigos siempre me piden la casa.';

    public function test_detecta_afirmaciones_que_el_estudiante_no_hizo(): void
    {
        $c = new CalculationService();

        $this->assertSame(['inexistencia'], $c->exaggerations('Existe una inexistencia de oferta accesible en la zona.', self::ESTUDIANTE));
        $this->assertSame(['garantiza'], $c->exaggerations('El servicio garantiza la higiene del local.', self::ESTUDIANTE));
        $this->assertSame(['sin duda'], $c->exaggerations('Es, sin duda, la opción preferida.', self::ESTUDIANTE));
    }

    public function test_respeta_lo_que_el_estudiante_si_dijo(): void
    {
        $c = new CalculationService();

        // "cada vez más grupos" justifica "creciente"
        $this->assertSame([], $c->exaggerations('Se observa una demanda creciente de espacios de reunión.', self::ESTUDIANTE));
        // Si el estudiante escribió "garantizo", la redacción puede decir "garantiza"
        $this->assertSame([], $c->exaggerations('El servicio garantiza la higiene.', 'Yo garantizo la limpieza del lugar.'));
        // Palabras normales no cuentan
        $this->assertSame([], $c->exaggerations('La empresa busca la seguridad de sus clientes y asegura el orden.', self::ESTUDIANTE));
    }
}
