<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\FinancialFormulas as F;
use PHPUnit\Framework\TestCase;

/**
 * Fórmulas sueltas del motor financiero. Los valores esperados se calcularon por separado (script en Python)
 * y con casos de libro; la tolerancia es de un céntimo.
 */
class FinancialFormulasTest extends TestCase
{
    private const DELTA = 0.01;

    public function test_tasa_mensual_desde_tea(): void
    {
        $this->assertEqualsWithDelta(2.2104, F::monthlyRate(0.30) * 100, 0.0001);
    }

    public function test_cuota_y_cronograma_del_prestamo(): void
    {
        $this->assertEqualsWithDelta(568.47, F::loanPayment(10500, 0.30, 24), self::DELTA);

        $schedule = F::loanSchedule(10500, 0.30, 24);
        $this->assertCount(24, $schedule);
        $this->assertEqualsWithDelta(232.10, $schedule[0]['interes'], self::DELTA);
        $this->assertEqualsWithDelta(336.37, $schedule[0]['amortizacion'], self::DELTA);
        $this->assertEqualsWithDelta(2256.41, array_sum(array_column(array_slice($schedule, 0, 12), 'interes')), self::DELTA);
        $this->assertEqualsWithDelta(886.84, array_sum(array_column(array_slice($schedule, 12, 12), 'interes')), self::DELTA);
        $this->assertEqualsWithDelta(0.0, end($schedule)['saldo_final'], self::DELTA);
    }

    public function test_prestamo_con_periodo_de_gracia(): void
    {
        $schedule = F::loanSchedule(10000, 0.20, 12, 2);

        $this->assertCount(14, $schedule);
        // En la gracia solo se pagan intereses y el saldo no baja
        $this->assertEqualsWithDelta(153.09, $schedule[0]['cuota'], self::DELTA);
        $this->assertEqualsWithDelta(0.0, $schedule[1]['amortizacion'], self::DELTA);
        $this->assertEqualsWithDelta(10000, $schedule[1]['saldo_final'], self::DELTA);
        $this->assertEqualsWithDelta(918.57, $schedule[2]['cuota'], self::DELTA);
        $this->assertEqualsWithDelta(0.0, end($schedule)['saldo_final'], self::DELTA);
    }

    public function test_depreciacion_lineal(): void
    {
        $this->assertEqualsWithDelta(400, F::straightLineDepreciation(1200, 3), self::DELTA);
        $this->assertEqualsWithDelta(225, F::straightLineDepreciation(1800, 8), self::DELTA);
    }

    public function test_van_tir_y_recuperacion_de_libro(): void
    {
        $flows = [-1000, 300, 300, 300, 300, 300];

        $this->assertEqualsWithDelta(137.24, F::npv(0.10, $flows), self::DELTA);
        $this->assertEqualsWithDelta(15.24, F::irr($flows) * 100, self::DELTA);
        $this->assertEqualsWithDelta(3.33, F::payback($flows), self::DELTA);
        $this->assertEqualsWithDelta(4.26, F::payback($flows, 0.10), self::DELTA);
    }

    public function test_proyecto_rentable_de_control(): void
    {
        $flows = [-10000, 5000, 5000, 5000];

        $this->assertEqualsWithDelta(2434.26, F::npv(0.10, $flows), self::DELTA);
        $this->assertEqualsWithDelta(23.38, F::irr($flows) * 100, self::DELTA);
    }

    public function test_tir_no_existe_si_los_flujos_no_cambian_de_signo(): void
    {
        $this->assertNull(F::irr([-1000, -200, -100]));
        $this->assertNull(F::payback([-1000, -200, -100]));
    }

    public function test_precio_sin_igv(): void
    {
        $this->assertEqualsWithDelta(5.0847, F::priceWithoutIgv(6, true), 0.0001);
        $this->assertEqualsWithDelta(6.0, F::priceWithoutIgv(6, false), 0.0001);
    }

    public function test_impuesto_a_la_renta(): void
    {
        $this->assertEqualsWithDelta(13851.25, F::incomeTax('MYPE', 100000, 5350), self::DELTA);
        $this->assertEqualsWithDelta(5000.00, F::incomeTax('MYPE', 50000, 5350), self::DELTA);
        $this->assertEqualsWithDelta(0.0, F::incomeTax('MYPE', -3000, 5350), self::DELTA);
        $this->assertEqualsWithDelta(29500.00, F::incomeTax('GENERAL', 100000, 5350), self::DELTA);
    }

    public function test_planilla_segun_regimen_laboral(): void
    {
        $this->assertEqualsWithDelta(14780.40, F::annualPayroll(1130, 1, 'MICRO')['total'], self::DELTA);
        $this->assertEqualsWithDelta(22005.00, F::annualPayroll(1500, 1, 'PEQUENA')['total'], self::DELTA);
    }

    public function test_punto_de_equilibrio_con_varios_productos(): void
    {
        $result = F::breakEven(3000, [
            ['precio' => 10, 'cvu' => 4, 'participacion' => 60],
            ['precio' => 20, 'cvu' => 12, 'participacion' => 40],
        ]);

        $this->assertTrue($result['existe']);
        $this->assertEqualsWithDelta(441.18, $result['unidades'], self::DELTA);
        $this->assertEqualsWithDelta(264.71, $result['por_producto'][0], self::DELTA);
        $this->assertEqualsWithDelta(176.47, $result['por_producto'][1], self::DELTA);
    }

    public function test_wacc_con_escudo_fiscal(): void
    {
        // Aporte 5 000 al 15 %, préstamo 10 500 a TEA 30 %, Régimen MYPE (escudo del 10 %)
        $this->assertEqualsWithDelta(0.10, F::shieldTaxRate('MYPE'), 0.0001);
        $this->assertEqualsWithDelta(0.295, F::shieldTaxRate('GENERAL'), 0.0001);
        $this->assertEqualsWithDelta(23.129, F::wacc(5000, 10500, 0.15, 0.30, 0.10) * 100, 0.001);
        // Sin deuda, el WACC es el costo del capital propio
        $this->assertEqualsWithDelta(0.15, F::wacc(5000, 0, 0.15, 0.30, 0.10), 0.0001);
    }

    public function test_compensacion_de_perdidas(): void
    {
        // La pérdida del año 1 se descuenta de la utilidad del año 2
        $result = F::lossCarryforward([-10000, 30000, 5000]);
        $this->assertEqualsWithDelta(10000, $result[1]['compensada'], self::DELTA);
        $this->assertEqualsWithDelta(20000, $result[1]['base'], self::DELTA);
        $this->assertEqualsWithDelta(5000, $result[2]['base'], self::DELTA);

        // Se compensa por partes, año a año, hasta agotarla
        $partial = F::lossCarryforward([-10000, 4000, 3000, 8000]);
        $this->assertEqualsWithDelta(0, $partial[1]['base'], self::DELTA);
        $this->assertEqualsWithDelta(3000, $partial[3]['compensada'], self::DELTA);
        $this->assertEqualsWithDelta(5000, $partial[3]['base'], self::DELTA);

        // Después de 4 años, la pérdida ya no se compensa
        $expired = F::lossCarryforward([-1000, 0, 0, 0, 0, 500]);
        $this->assertEqualsWithDelta(0, $expired[5]['compensada'], self::DELTA);
        $this->assertEqualsWithDelta(500, $expired[5]['base'], self::DELTA);
    }

    public function test_punto_de_equilibrio_no_existe_si_el_precio_no_cubre_el_costo_variable(): void
    {
        $result = F::breakEven(3000, [['precio' => 5, 'cvu' => 6, 'participacion' => 100]]);

        $this->assertFalse($result['existe']);
        $this->assertNull($result['unidades']);
    }

    public function test_meses_por_pago_y_vida_util_por_defecto(): void
    {
        $this->assertSame(3, \App\Services\Finance\FinancialFormulas::monthsPerPayment('trimestral'));
        $this->assertSame(12, \App\Services\Finance\FinancialFormulas::monthsPerPayment('anual'));
        $this->assertSame(1, \App\Services\Finance\FinancialFormulas::monthsPerPayment(null));
        $this->assertEquals(4, \App\Services\Finance\FinancialFormulas::defaultUsefulLife('Laptop'));
        $this->assertEquals(5, \App\Services\Finance\FinancialFormulas::defaultUsefulLife('Camioneta de reparto'));
        $this->assertEquals(10, \App\Services\Finance\FinancialFormulas::defaultUsefulLife('Mesas y estantes'));
    }
}
