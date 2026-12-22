<?php

namespace Tests\Unit;

use App\Services\CalculationService;
use PHPUnit\Framework\TestCase;

/**
 * Cada cifra del texto debe ir en una oración que nombre su propio concepto (el que tiene en los resultados del
 * cálculo): evita "el precio se mantiene en S/ 34 800" cuando 34 800 son las ventas.
 */
class MislabeledFiguresTest extends TestCase
{
    private const FACTS = <<<'TEXT'
- Año 1: ventas S/ 34 800.00; costo de ventas S/ 4 640.00; utilidad bruta S/ 30 160.00; gastos administrativos S/ 6 240.00.
- Merma: se pierde el 2.00 % de los insumos.
- Punto de equilibrio: 2 719 unidades al mes (S/ 21 000.00 en ventas al mes).
- Escenario probable: VAN S/ 30 894.26; TIR 26.45 %.
TEXT;

    public function test_detecta_una_cifra_con_el_concepto_equivocado(): void
    {
        $calc = new CalculationService();

        $this->assertArrayHasKey('S/ 34 800.00', $calc->mislabeledFigures('Se proyecta que el precio se mantiene en S/ 34 800.00 durante los cinco años.', self::FACTS));
        $this->assertArrayHasKey('S/ 4 640.00', $calc->mislabeledFigures('La utilidad bruta del año 1 es de S/ 4 640.00.', self::FACTS));
    }

    public function test_en_las_respuestas_del_estudiante_un_monto_va_con_lo_que_es(): void
    {
        $calc = new CalculationService();
        // Los datos registrados, como los arma FinancialExtractionService::registeredConceptsText
        $registered = "- Aporte de capital de Titular 30000\n- Préstamo o crédito o financiamiento de Caja Arequipa 63000\n- Préstamo o crédito o financiamiento de Caja Arequipa 40000\n- Sueldo o remuneración de Repartidor 1230";

        // El monto del segundo préstamo presentado como aporte
        $this->assertArrayHasKey('S/ 40,000.00', $calc->mislabeledFigures('Este aporte propio es de S/ 40,000.00, mientras que el préstamo es de S/ 63,000.00.', $registered, true));

        foreach ([
            'En el año 3 se pedirá un segundo préstamo de S/ 40,000 a la Caja Arequipa.',
            'El titular dispondrá un capital de S/ 30,000 en efectivo.',
            // El concepto va en un tramo anterior de la oración
            'Se contratarán dos repartidores más, cada uno con una remuneración igual a la de los iniciales, esto es S/ 1,230.',
            // Cifras que no son montos en soles no se revisan aquí (coinciden por casualidad)
            'La planta llena 200 bidones al día y el 3.3 % del mercado.',
        ] as $sentence) {
            $this->assertSame([], $calc->mislabeledFigures($sentence, $registered, true), $sentence);
        }
    }

    public function test_quitar_oraciones_sin_perder_cifras_del_estudiante(): void
    {
        $calc = new CalculationService();
        $text = 'El titular aporta S/ 30,000. Este aporte propio es de S/ 40,000.00. El préstamo es de S/ 63,000.';

        $this->assertSame('El titular aporta S/ 30,000. El préstamo es de S/ 63,000.', $calc->withoutSentencesContaining($text, ['S/ 40,000.00'], 'Yo pongo 30 000. Pido 63 000.'));
        // Si el estudiante escribió esa cifra en esta respuesta, no se quita
        $this->assertNull($calc->withoutSentencesContaining($text, ['S/ 40,000.00'], 'Yo pongo 30 000 y mi aporte total es 40 000.'));
    }

    public function test_acepta_su_concepto_sinonimos_y_siglas(): void
    {
        $calc = new CalculationService();
        $ok = [
            'En el primer año, las ventas alcanzan S/ 34 800.00 y la utilidad bruta es de S/ 30 160.00.',
            // Sinónimo: ingresos por ventas
            'Los ingresos del año 1 suman S/ 34 800.00, con un costo de ventas de S/ 4 640.00.',
            // El concepto está en el rótulo de la línea ("Merma")
            'Se considera una merma del 2.00 % en los insumos.',
            // El concepto va después de la cifra ("2 719 unidades")
            'El negocio necesita vender 2 719 unidades al mes para cubrir sus costos.',
            // Siglas de tres letras
            'El VAN es favorable, con S/ 30 894.26, y la TIR llega a 26.45 %.',
        ];
        foreach ($ok as $sentence) {
            $this->assertSame([], $calc->mislabeledFigures($sentence, self::FACTS), $sentence);
        }
    }
}
