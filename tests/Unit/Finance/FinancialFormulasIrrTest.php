<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\FinancialFormulas;
use PHPUnit\Framework\TestCase;

class FinancialFormulasIrrTest extends TestCase
{
    public function test_tir_mayor_al_mil_por_ciento(): void
    {
        $flows = [-1170, 24820, 24625, 24427, 24224, 24887];
        $irr = FinancialFormulas::irr($flows);

        $this->assertNotNull($irr);
        $this->assertGreaterThan(10, $irr);
        $this->assertEqualsWithDelta(0, FinancialFormulas::npv($irr, $flows), 0.01);
    }

    public function test_tir_usual_y_sin_cambio_de_signo(): void
    {
        $flows = [-10000, 3000, 4000, 5000, 2000];
        $irr = FinancialFormulas::irr($flows);
        $this->assertGreaterThan(0.1, $irr);
        $this->assertLessThan(0.2, $irr);
        $this->assertEqualsWithDelta(0, FinancialFormulas::npv($irr, $flows), 0.01);
        $this->assertNull(FinancialFormulas::irr([1000, 2000, 3000]));
    }
}
